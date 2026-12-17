<?php
/**
 * Grid402 // Suite Funcional — Desbloqueio de Monetizacao, Paywalls e CRO
 *
 * Valida em servidor local isolado (Zero-DB em tempdir, zero chamadas de rede externas):
 * 1. /mcp.php: desafio @x402/mcp imediato na 1a chamada sem prova (sem auto-trial silencioso),
 *    expondo facilitator dinamico (CDP quando configurado) e stripe_credit_card_usd.
 * 2. /api/v1/tools/anbima-calc: cota diaria 5/dia (erro 400 nao consome cota; 6a retorna 429).
 * 3. HTTP 402 HTML Paywall para navegadores humanos vs JSON x402 para M2M/cURL/?format=json.
 * 4. /pass e /dossie-kyb: clickwrap sticky desmarcado por padrao, prioridade visual BRL com ?method=pix,
 *    mantendo #stripe-usd-section e #brl-packages-section visiveis.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

$passed = 0;
$failed = 0;

function mu_assert(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function mu_http(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $respHeaders = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$respHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'code' => $code,
        'headers' => $respHeaders,
        'body' => is_string($raw) ? $raw : '',
    ];
}

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_mu_' . bin2hex(random_bytes(5));
@mkdir($tmpDir, 0775, true);

$server = grid402_start_server([
    'router' => __DIR__ . '/../public_html/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_PRIVATE_DIR' => $tmpDir,
        'GRID402_STORAGE_DIR' => $tmpDir,
        'GRID402_CRON_SECRET' => 'test_cron_secret_monetization_unblock_2026',
        'GRID402_ADMIN_PASS_HASH' => password_hash('TestPass123!', PASSWORD_BCRYPT),
        'GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP' => 'false',
        'GRID402_TOOLS_ANBIMA_DAILY_LIMIT' => '5',
        'GRID402_CDP_API_KEY_ID' => 'organizations/test/apiKeys/test-key-id',
        'GRID402_CDP_API_KEY_SECRET' => "-----BEGIN EC PRIVATE KEY-----\nTEST\n-----END EC PRIVATE KEY-----",
    ],
]);

$baseUrl = $server['base_url'];

try {
    echo "\n=== [1] MCP @x402/mcp imediato + facilitador dinamico + Stripe USD ===\n";
    $mcp1 = mu_http('POST', "{$baseUrl}/mcp.php", ['Content-Type: application/json'], json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'grid402_holidays', 'arguments' => ['year' => 2026]],
    ]));
    $mcp1Json = json_decode($mcp1['body'], true) ?: [];
    $mcp1MetaErr = $mcp1Json['result']['_meta']['x402/error'] ?? [];
    $mcp1Text = (string) ($mcp1Json['result']['content'][0]['text'] ?? '');

    mu_assert(
        'POST /mcp.php 1a chamada sem prova retorna isError=true com _meta[x402/error] e PAYMENT-REQUIRED',
        $mcp1['code'] === 200
        && ($mcp1Json['result']['isError'] ?? false) === true
        && ($mcp1MetaErr['x402Version'] ?? 0) === 2
        && ($mcp1MetaErr['price_usdc'] ?? '') === '0.0050'
        && !empty($mcp1['headers']['payment-required']),
        substr($mcp1['body'], 0, 220)
    );
    mu_assert(
        'Desafio MCP reflete facilitador CDP configurado e expoe stripe_credit_card_usd',
        str_contains($mcp1Text, 'https://api.cdp.coinbase.com/platform')
        && !empty($mcp1MetaErr['fiat_and_card_checkout']['stripe_credit_card_usd'])
        && str_contains($mcp1Text, '/pass?tier=starter_usd'),
        substr($mcp1Text, 0, 240)
    );

    echo "\n=== [2] Rate limit 5/dia e paywall 429 em /api/v1/tools/anbima-calc ===\n";
    $rAnbimaErr = mu_http('GET', "{$baseUrl}/api/v1/tools/anbima-calc?mode=range&start_date=2026-99-99&end_date=2026-12-31");
    mu_assert('Parametro invalido em anbima-calc retorna 400 sem gastar cota', $rAnbimaErr['code'] === 400);

    for ($i = 1; $i <= 5; $i++) {
        $rOk = mu_http('GET', "{$baseUrl}/api/v1/tools/anbima-calc?mode=project&start_date=2026-12-23&days=2");
        $dOk = json_decode($rOk['body'], true) ?: [];
        mu_assert(
            "anbima-calc {$i}/5 retorna 200 com quota_remaining_today=" . (5 - $i),
            $rOk['code'] === 200 && (int) ($dOk['quota_remaining_today'] ?? -1) === (5 - $i),
            "code={$rOk['code']}"
        );
    }

    $rAnbima429 = mu_http('GET', "{$baseUrl}/api/v1/tools/anbima-calc?mode=project&start_date=2026-12-23&days=2");
    $d429 = json_decode($rAnbima429['body'], true) ?: [];
    mu_assert(
        '6a chamada anbima-calc retorna HTTP 429 com upgrade_urls.finance_pack',
        $rAnbima429['code'] === 429
        && ($d429['error'] ?? '') === 'DailyLimitExceeded'
        && ($d429['upgrade_urls']['finance_pack'] ?? '') === '/pass?tier=finance_pack&method=pix',
        $rAnbima429['body']
    );

    echo "\n=== [3] HTTP 402 HTML Paywall para navegadores vs JSON para agentes/cURL ===\n";
    $rHtml402 = mu_http('GET', "{$baseUrl}/api/v1/forex", [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Sec-Fetch-Mode: navigate',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
    ]);
    mu_assert(
        'GET /api/v1/forex com Accept: text/html e UA navegador retorna HTTP 402 HTML com header PAYMENT-REQUIRED e CTA Pix',
        $rHtml402['code'] === 402
        && str_contains(strtolower($rHtml402['headers']['content-type'] ?? ''), 'text/html')
        && !empty($rHtml402['headers']['payment-required'])
        && str_contains($rHtml402['body'], '/pass?tier=micro&amp;method=pix&amp;ref=http402')
        && substr_count($rHtml402['body'], '<h1') === 1,
        'ct=' . ($rHtml402['headers']['content-type'] ?? '') . ', code=' . $rHtml402['code']
    );

    $rJson402 = mu_http('GET', "{$baseUrl}/api/v1/forex", [
        'Accept: application/json',
        'User-Agent: Mozilla/5.0 Chrome/131.0.0.0',
    ]);
    $jJson402 = json_decode($rJson402['body'], true);
    mu_assert(
        'GET /api/v1/forex com Accept: application/json mantem 402 JSON x402',
        $rJson402['code'] === 402
        && str_contains(strtolower($rJson402['headers']['content-type'] ?? ''), 'application/json')
        && is_array($jJson402) && ($jJson402['x402Version'] ?? 0) === 2
    );

    $rCurl402 = mu_http('GET', "{$baseUrl}/api/v1/forex", [
        'Accept: text/html, */*',
        'User-Agent: curl/8.5.0',
    ]);
    $jCurl402 = json_decode($rCurl402['body'], true);
    mu_assert(
        'GET /api/v1/forex com UA curl/8.5.0 continua recebendo 402 JSON',
        $rCurl402['code'] === 402
        && str_contains(strtolower($rCurl402['headers']['content-type'] ?? ''), 'application/json')
        && is_array($jCurl402)
    );

    $rFormatJson402 = mu_http('GET', "{$baseUrl}/api/v1/forex?format=json", [
        'Accept: text/html',
        'User-Agent: Mozilla/5.0 Chrome/131.0.0.0',
    ]);
    mu_assert(
        'GET /api/v1/forex?format=json forca 402 JSON mesmo com Accept: text/html',
        $rFormatJson402['code'] === 402
        && str_contains(strtolower($rFormatJson402['headers']['content-type'] ?? ''), 'application/json')
    );

    echo "\n=== [4] CRO & Conformidade em /pass e /dossie-kyb ===\n";
    $rPassPix = mu_http('GET', "{$baseUrl}/pass?tier=starter&method=pix");
    mu_assert(
        '/pass?tier=starter&method=pix prioriza #brl-packages-section via order:-1 mantendo #stripe-usd-section, clickwrap sticky desmarcado e CRO do modal Pix',
        $rPassPix['code'] === 200
        && str_contains($rPassPix['body'], 'id="brl-packages-section" aria-label="BRL Packages (Mercado Pago Pix and Card)" style="order:-1;"')
        && str_contains($rPassPix['body'], 'id="stripe-usd-section"')
        && str_contains($rPassPix['body'], 'id="pass-clickwrap-consent"')
        && str_contains($rPassPix['body'], 'id="mp-pix-countdown"')
        && str_contains($rPassPix['body'], 'id="btn-mp-verify-now"')
        && str_contains($rPassPix['body'], 'g402_pending_mp_pix')
        && str_contains($rPassPix['body'], 'visibilitychange')
        && !str_contains($rPassPix['body'], 'id="pass-clickwrap-consent" name="legal_consent" value="1" required style="width:16px;height:16px;margin-top:.18rem;accent-color:#10B981;flex-shrink:0;" checked'),
        'code=' . $rPassPix['code'] . ', len=' . strlen($rPassPix['body'])
    );

    $rDossie = mu_http('GET', "{$baseUrl}/dossie-kyb");
    mu_assert(
        '/dossie-kyb mantem clickwrap desmarcado e adiciona destaque visual + timer e recuperacao mobile no Pix',
        $rDossie['code'] === 200
        && str_contains($rDossie['body'], 'id="kyb-clickwrap-consent"')
        && str_contains($rDossie['body'], 'clickwrap-warn')
        && str_contains($rDossie['body'], 'id="kyb-pix-countdown"')
        && str_contains($rDossie['body'], 'id="btn-verify-pix-now"')
        && str_contains($rDossie['body'], 'id="btn-copy-pix" class="btn btn-pix"')
        && str_contains($rDossie['body'], 'g402_pending_kyb_pix')
        && str_contains($rDossie['body'], 'visibilitychange')
        && !str_contains($rDossie['body'], 'id="kyb-clickwrap-consent" name="legal_consent" value="1" required style="width:16px;height:16px;margin-top:.18rem;accent-color:#10B981;flex-shrink:0;" checked')
    );

    echo "\n=== [5] Telemetria /admin: Page Views Humanos por Rota (Zero-DB) ===\n";
    $humanUa = ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36'];
    mu_http('GET', "{$baseUrl}/pass?tier=starter&method=pix", $humanUa);
    mu_http('GET', "{$baseUrl}/dossie-kyb", $humanUa);
    mu_http('GET', "{$baseUrl}/calculadora-dias-uteis-anbima", $humanUa);
    mu_http('GET', "{$baseUrl}/dossie-kyb", ['User-Agent: Googlebot/2.1 (+http://www.google.com/bot.html)']);

    $metricsJsonPath = $tmpDir . DIRECTORY_SEPARATOR . 'metrics.json';
    $metricsData = is_file($metricsJsonPath) ? (json_decode((string) file_get_contents($metricsJsonPath), true) ?: []) : [];
    $byRoute = is_array($metricsData['page_views_by_route'] ?? null) ? $metricsData['page_views_by_route'] : [];
    mu_assert(
        'Visitas humanas gravam page_views_by_route normalizado (/pass, /dossie-kyb, /calculadora-dias-uteis-anbima) e ignoram Googlebot',
        (int) ($byRoute['/pass'] ?? 0) >= 1
        && (int) ($byRoute['/dossie-kyb'] ?? 0) === 1
        && (int) ($byRoute['/calculadora-dias-uteis-anbima'] ?? 0) === 1,
        json_encode($byRoute)
    );

    if (!defined('GRID402_EXEC')) {
        define('GRID402_EXEC', true);
    }
    require_once __DIR__ . '/../public_html/metrics.php';
    $summaryRoutes = grid402_get_page_views_by_route_summary($metricsData, grid402_metrics_today());
    $summaryMap = [];
    foreach ($summaryRoutes as $sr) {
        $summaryMap[$sr['route']] = $sr;
    }
    $cockpitSrc = (string) file_get_contents(__DIR__ . '/../public_html/includes/admin_cockpit_view.php');
    mu_assert(
        'Resumo por rota identifica papeis no funil e admin_cockpit_view.php renderiza tabela em tempo real',
        ($summaryMap['/dossie-kyb']['role'] ?? '') === 'Gerador Dossiê KYB (PDF)'
        && ($summaryMap['/calculadora-dias-uteis-anbima']['role'] ?? '') === 'Isca ANBIMA (5 grátis/dia → Pix)'
        && (int) ($summaryMap['/dossie-kyb']['today'] ?? 0) === 1
        && str_contains($cockpitSrc, 'id="panel-page-views-by-route"')
        && str_contains($cockpitSrc, 'id="page-views-by-route-tbody"'),
        json_encode($summaryMap)
    );
} finally {
    grid402_stop_server($server);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($tmpDir);
}

echo "\n=================================================================\n";
echo "  MONETIZATION UNBLOCK SUITE: {$passed} PASSOU | {$failed} FALHOU\n";
echo "=================================================================\n";
exit($failed > 0 ? 1 : 0);
