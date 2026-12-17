<?php
/**
 * Grid402 // Suite Definitiva de Gateway, Checkout Claims HttpOnly, Batch Bazaar e Vitrine Home (Fase 2)
 *
 * Cobre integralmente as correcoes aplicadas em:
 * - public_html/index.php
 * - public_html/.htaccess
 * - public_html/router.php
 * - public_html/services/promo_pass.php
 * - public_html/pricing.json
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

$passed = 0;
$failed = 0;

function g2_assert(bool $cond, string $label, string $detail = ''): void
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

function g2_http(string $method, string $url, array $headers = [], ?string $body = null, ?string $cookieFile = null): array
{
    $respHeaders = [];
    $setCookies = [];
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$respHeaders, &$setCookies): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $k = strtolower(trim($parts[0]));
                $v = trim($parts[1]);
                if ($k === 'set-cookie') {
                    $setCookies[] = $v;
                }
                $respHeaders[$k] = $v;
            }
            return $len;
        },
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    if ($cookieFile !== null) {
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $bodyStr = is_string($raw) ? $raw : '';
    $json = json_decode($bodyStr, true);
    return [
        'code' => $code,
        'headers' => $respHeaders,
        'set_cookies' => $setCookies,
        'body' => $bodyStr,
        'json' => is_array($json) ? $json : null,
    ];
}

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_gw_def_' . bin2hex(random_bytes(5));
@mkdir($tmpDir, 0775, true);

$server = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/../public_html/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_PRIVATE_DIR' => $tmpDir,
        'GRID402_STORAGE_DIR' => $tmpDir,
        'GRID402_CRON_SECRET' => 'test_cron_secret_gateway_definitive_2026',
        'GRID402_MP_SANDBOX' => 'true',
        'GRID402_MP_PIX_DEDUPE_SECONDS' => '1200',
        'GRID402_MP_PIX_RATE_LIMIT_10M' => '10',
        'GRID402_SOLANA_X402_ENABLED' => 'false',
        'GRID402_POLYGON_CAUD_ENABLED' => 'false',
        'GRID402_DISABLE_TELEGRAM' => '1',
        'GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP' => 'false',
    ],
]);

$baseUrl = $server['base_url'];
$cookieA = $tmpDir . DIRECTORY_SEPARATOR . 'cookies_browser_a.txt';
$cookieB = $tmpDir . DIRECTORY_SEPARATOR . 'cookies_browser_b.txt';

echo "====================================================================\n";
echo "  Grid402: Suite Definitiva de Gateway, Claims HttpOnly, Batch e Home\n";
echo "====================================================================\n\n";

try {
    // 1. Checkout Claims HttpOnly Cookie + Anti-IDOR + Pix Dedupe Seguro (P0-2)
    echo "=== [1] Checkout Claims HttpOnly Cookie, Anti-IDOR e Pix Dedupe Seguro ===\n";
    $pixA1 = g2_http(
        'POST',
        "{$baseUrl}/api/v1/pass/mp-pix",
        ['Content-Type: application/json'],
        json_encode(['tier' => 'micro', 'source' => 'pass']),
        $cookieA
    );
    $orderA = (string) ($pixA1['json']['order_id'] ?? '');
    $claimA = (string) ($pixA1['json']['claim_secret'] ?? '');
    $claimCookieSet = '';
    foreach ($pixA1['set_cookies'] as $sc) {
        if (str_starts_with($sc, 'g402_checkout_claims=')) {
            $claimCookieSet = $sc;
        }
    }
    g2_assert(
        $pixA1['code'] === 200 && !empty($pixA1['json']['ok']) && $orderA !== '' && preg_match('/^[a-f0-9]{64}$/', $claimA) === 1,
        '1a. POST /api/v1/pass/mp-pix cria ordem e retorna claim_secret de 64 hex',
        substr($pixA1['body'], 0, 200)
    );
    g2_assert(
        $claimCookieSet !== ''
        && stripos($claimCookieSet, 'httponly') !== false
        && stripos($claimCookieSet, 'samesite=lax') !== false
        && stripos($claimCookieSet, 'path=/') !== false,
        '1b. mp-pix define cookie HttpOnly; SameSite=Lax; Path=/ g402_checkout_claims',
        $claimCookieSet
    );

    // 1c. Mesmo navegador (com cookie HttpOnly) reutiliza a ordem pendente sem gerar cobranca duplicada
    $pixA2 = g2_http(
        'POST',
        "{$baseUrl}/api/v1/pass/mp-pix",
        ['Content-Type: application/json'],
        json_encode(['tier' => 'micro', 'source' => 'pass']),
        $cookieA
    );
    g2_assert(
        $pixA2['code'] === 200
        && !empty($pixA2['json']['reused'])
        && (string) ($pixA2['json']['order_id'] ?? '') === $orderA,
        '1c. Mesmo navegador com cookie HttpOnly deduplica corretamente (reused=true, mesmo order_id)',
        substr($pixA2['body'], 0, 200)
    );

    // 1d. Outro navegador (SEM cookie e SEM header, mesma rede NAT/IP) NAO recebe reused sem claim; cria nova ordem
    $pixB1 = g2_http(
        'POST',
        "{$baseUrl}/api/v1/pass/mp-pix",
        ['Content-Type: application/json'],
        json_encode(['tier' => 'micro', 'source' => 'pass']),
        $cookieB
    );
    $orderB = (string) ($pixB1['json']['order_id'] ?? '');
    $claimB = (string) ($pixB1['json']['claim_secret'] ?? '');
    g2_assert(
        $pixB1['code'] === 200
        && empty($pixB1['json']['reused'])
        && $orderB !== ''
        && $orderB !== $orderA
        && preg_match('/^[a-f0-9]{64}$/', $claimB) === 1,
        '1d. Outro navegador sem posse nao reutiliza ordem alheia; gera nova ordem com claim_secret proprio',
        substr($pixB1['body'], 0, 200)
    );

    // 1e. Aprovar ordem A usando apenas cookie HttpOnly (sem X-Grid402-Claim) e validar entrega vs anti-IDOR
    $approveA = g2_http(
        'POST',
        "{$baseUrl}/api/v1/pass/mp-sandbox-approve",
        ['Content-Type: application/json'],
        json_encode(['order_id' => $orderA]),
        $cookieA
    );
    g2_assert(
        $approveA['code'] === 200 && !empty($approveA['json']['ok']),
        '1e. mp-sandbox-approve aceita posse via cookie HttpOnly',
        substr($approveA['body'], 0, 200)
    );

    $statusByCookie = g2_http('GET', "{$baseUrl}/api/v1/pass/mp-status?order_id=" . urlencode($orderA), [], null, $cookieA);
    $issuedTokenA = (string) ($statusByCookie['json']['pass_token'] ?? '');
    g2_assert(
        $statusByCookie['code'] === 200
        && ($statusByCookie['json']['status'] ?? '') === 'approved'
        && str_starts_with($issuedTokenA, 'pass_g402_'),
        '1f. mp-status entrega pass_token usando apenas cookie HttpOnly (mesmo sem sessionStorage/header)',
        substr($statusByCookie['body'], 0, 200)
    );

    $statusByHeader = g2_http('GET', "{$baseUrl}/api/v1/pass/mp-status?order_id=" . urlencode($orderA), ["X-Grid402-Claim: {$claimA}"]);
    g2_assert(
        $statusByHeader['code'] === 200
        && ($statusByHeader['json']['pass_token'] ?? '') === $issuedTokenA,
        '1g. mp-status mantem 100% compatibilidade com header X-Grid402-Claim sem cookie',
        substr($statusByHeader['body'], 0, 200)
    );

    $statusNoAuth = g2_http('GET', "{$baseUrl}/api/v1/pass/mp-status?order_id=" . urlencode($orderA));
    $statusWrongBrowser = g2_http('GET', "{$baseUrl}/api/v1/pass/mp-status?order_id=" . urlencode($orderA), [], null, $cookieB);
    g2_assert(
        $statusNoAuth['code'] === 200
        && ($statusNoAuth['json']['status'] ?? '') === 'approved'
        && !isset($statusNoAuth['json']['pass_token'])
        && $statusWrongBrowser['code'] === 200
        && !isset($statusWrongBrowser['json']['pass_token']),
        '1h. Anti-IDOR preservado: sem cookie/header ou com cookie de outro navegador omite pass_token'
    );

    // 1i. Stripe session-status entrega pass_token via cookie HttpOnly mapeado por session_id e bloqueia IDOR
    $stClaim = bin2hex(random_bytes(32));
    $stOrderId = 'st_ord_testcookie1234';
    $stSessionId = 'cs_test_cookie_delivery_01';
    $stPassToken = 'pass_g402_stripecookie01_0123456789abcdef';
    file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'stripe_orders.json', json_encode([
        'version' => 1,
        'orders' => [
            $stOrderId => [
                'order_id' => $stOrderId,
                'stripe_session_id' => $stSessionId,
                'tier' => 'starter_usd',
                'label' => 'Starter USD',
                'amount_cents' => 500,
                'amount_usd' => 5.0,
                'currency' => 'usd',
                'credits' => 1000,
                'ttl_days' => 180,
                'status' => 'approved',
                'pass_token' => $stPassToken,
                'claim_hash' => hash('sha256', $stClaim),
                'sandbox' => true,
            ],
        ],
        'session_map' => [
            $stSessionId => $stOrderId,
        ],
    ], JSON_PRETTY_PRINT));
    $stripeCookieVal = rtrim(strtr(base64_encode((string) json_encode([$stSessionId => $stClaim])), '+/', '-_'), '=');
    $stWithCookie = g2_http(
        'GET',
        "{$baseUrl}/api/v1/pass/stripe-session-status?session_id=" . urlencode($stSessionId),
        ["Cookie: g402_checkout_claims={$stripeCookieVal}"]
    );
    $stWithoutCookie = g2_http(
        'GET',
        "{$baseUrl}/api/v1/pass/stripe-session-status?session_id=" . urlencode($stSessionId)
    );
    g2_assert(
        $stWithCookie['code'] === 200
        && ($stWithCookie['json']['pass_token'] ?? '') === $stPassToken
        && $stWithoutCookie['code'] === 200
        && !isset($stWithoutCookie['json']['pass_token']),
        '1i. stripe-session-status entrega pass_token via cookie HttpOnly (por session_id) e bloqueia sem posse',
        substr($stWithCookie['body'], 0, 200)
    );

    // 2. POST /api/v1/batch compatível com CDP Bazaar (P1-Chain-5)
    echo "\n=== [2] POST /api/v1/batch CDP Bazaar 402 Preflight ===\n";
    $batchEmptyUnpaid = g2_http('POST', "{$baseUrl}/api/v1/batch", ['Content-Type: application/json'], '');
    $batchPrHdr = (string) ($batchEmptyUnpaid['headers']['payment-required'] ?? '');
    $batchPrDecoded = $batchPrHdr !== '' ? json_decode((string) base64_decode($batchPrHdr, true), true) : null;
    g2_assert(
        $batchEmptyUnpaid['code'] === 402
        && (int) ($batchEmptyUnpaid['json']['required_raw_units'] ?? 0) === 5000
        && is_array($batchPrDecoded)
        && ($batchPrDecoded['x402Version'] ?? 0) === 2
        && ($batchPrDecoded['extensions']['bazaar']['info']['input']['method'] ?? '') === 'POST',
        '2a. POST /api/v1/batch com body vazio e sem pagamento retorna HTTP 402 + PAYMENT-REQUIRED Bazaar',
        "HTTP={$batchEmptyUnpaid['code']} body=" . substr($batchEmptyUnpaid['body'], 0, 200)
    );

    $batchEmptyPaid = g2_http('POST', "{$baseUrl}/api/v1/batch", ['Content-Type: application/json', 'X-Payment: demo'], '');
    g2_assert(
        $batchEmptyPaid['code'] === 400 && ($batchEmptyPaid['json']['error'] ?? '') === 'MissingBatchPayload',
        '2b. POST /api/v1/batch com credencial de pagamento e body vazio retorna HTTP 400 MissingBatchPayload antes de debitar',
        "HTTP={$batchEmptyPaid['code']} body=" . substr($batchEmptyPaid['body'], 0, 180)
    );
    $batchEmptyItemsPaid = g2_http('POST', "{$baseUrl}/api/v1/batch", ['Content-Type: application/json', 'X-Payment: demo'], '{"items":[]}');
    g2_assert(
        $batchEmptyItemsPaid['code'] === 400 && ($batchEmptyItemsPaid['json']['error'] ?? '') === 'EmptyBatchItems',
        '2b2. POST /api/v1/batch com credencial de pagamento e items=[] retorna HTTP 400 EmptyBatchItems antes de debitar',
        "HTTP={$batchEmptyItemsPaid['code']} body=" . substr($batchEmptyItemsPaid['body'], 0, 180)
    );

    $batchTwoItemsUnpaid = g2_http(
        'POST',
        "{$baseUrl}/api/v1/batch",
        ['Content-Type: application/json'],
        json_encode(['items' => [
            ['service' => 'dns', 'params' => ['domain' => 'base.org']],
            ['service' => 'holidays', 'params' => ['year' => 2026]],
        ]])
    );
    g2_assert(
        $batchTwoItemsUnpaid['code'] === 402 && (int) ($batchTwoItemsUnpaid['json']['required_raw_units'] ?? 0) === 10000,
        '2c. POST /api/v1/batch com 2 itens validos sem pagamento retorna HTTP 402 com soma exata (10000 raw)',
        "HTTP={$batchTwoItemsUnpaid['code']} raw=" . ($batchTwoItemsUnpaid['json']['required_raw_units'] ?? 'null')
    );

    // 3. Bugs x402 / CORS / Headers (P1-Chain-8, P2-Chain-11, P2-Chain-12, P2-Checkout-2)
    echo "\n=== [3] Headers CORS, Solana condicional, resource.description e /api/v1/pass raw_amount ===\n";
    $optForex = g2_http('OPTIONS', "{$baseUrl}/api/v1/forex");
    $exposeHdr = (string) ($optForex['headers']['access-control-expose-headers'] ?? '');
    $agentProtoHdr = (string) ($optForex['headers']['x-agent-protocol'] ?? '');
    g2_assert(
        $optForex['code'] === 204
        && str_contains($exposeHdr, 'X-Pass-Credits-Remaining')
        && str_contains($exposeHdr, 'X-Pass-Credits-Debited'),
        '3a. Access-Control-Expose-Headers inclui X-Pass-Credits-Remaining e X-Pass-Credits-Debited',
        $exposeHdr
    );
    g2_assert(
        $agentProtoHdr !== '' && !str_contains(strtolower($agentProtoHdr), 'solana'),
        '3b. X-Agent-Protocol omite solana quando GRID402_SOLANA_X402_ENABLED=false',
        $agentProtoHdr
    );

    $badSigResp = g2_http('GET', "{$baseUrl}/api/v1/forex", ['PAYMENT-SIGNATURE: e30=']);
    $badSigPr = json_decode((string) base64_decode((string) ($badSigResp['headers']['payment-required'] ?? ''), true), true);
    $badSigDesc = (string) ($badSigPr['resource']['description'] ?? '');
    $badSigAccept = (string) ($badSigResp['headers']['x-accept-payment'] ?? '');
    g2_assert(
        $badSigResp['code'] === 400
        && $badSigDesc !== ''
        && !str_contains(strtolower($badSigDesc), 'prova de pagamento invalida'),
        '3c. Falha 400/402 preserva resource.description canonica no header PAYMENT-REQUIRED (nao sobrescreve com erro PT-BR)',
        $badSigDesc
    );
    g2_assert(
        $badSigAccept !== ''
        && !str_contains(strtolower($badSigAccept), 'solana')
        && !str_contains(strtolower($badSigAccept), 'caud'),
        '3d. X-Accept-Payment em falha x402 omite solana e caud quando desabilitados',
        $badSigAccept
    );

    $indexSrc = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
    g2_assert(
        str_contains($indexSrc, "\$validation['raw_amount']") && str_contains($indexSrc, "\$validation['settled_amount']"),
        '3e. /api/v1/pass le $validation[raw_amount] antes de settled_amount'
    );
    g2_assert(
        str_contains($indexSrc, 'if (data.claim_secret)')
        && str_contains($indexSrc, 'pendingTier === pgInlinePixTier'),
        '3f. Playground inline protege gravacao de claim_secret e valida pending.tier antes de restaurar Pix'
    );

    // 4. Vitrine da Home / + Stripe USD $5 + Contagens 37 Tools / 35 APIs (P1-Funnel-5)
    echo "\n=== [4] Home /, CTA Stripe USD $5, Badges 37 Tools / 35 APIs e Ordenacao da Vitrine ===\n";
    $homeRes = g2_http('GET', "{$baseUrl}/", ['Accept: text/html']);
    $homeHtml = $homeRes['body'];
    g2_assert(
        $homeRes['code'] === 200
        && str_contains($homeHtml, '/pass?tier=starter_usd&amp;lang=en#stripe-usd-section')
        && str_contains($homeHtml, 'Stripe USD $5'),
        '4a. Hero da Home exibe CTA visivel para Stripe USD $5'
    );
    g2_assert(
        str_contains($homeHtml, 'mcprush • Grade A (37 Tools)')
        && !str_contains($homeHtml, 'mcprush • Grade A (30 Tools)')
        && !str_contains($homeHtml, 'Todas as 32 APIs')
        && !str_contains($homeHtml, '27_APIs'),
        '4b. Home atualizou badges para 37 Tools / 35 APIs e removeu contagens antigas'
    );

    preg_match_all('/data-service-card="([^"]+)"/', $homeHtml, $cardMatches);
    $cardIds = $cardMatches[1] ?? [];
    $topSix = array_slice($cardIds, 0, 6);
    g2_assert(
        count($cardIds) === 35
        && $topSix === ['dossier', 'kyb-audit', 'cnpj', 'compliance', 'ofac', 'lei'],
        '4c. Vitrine #services preserva todos os 35 cards e prioriza flagship KYB/Compliance no topo',
        'count=' . count($cardIds) . ' top6=' . implode(',', $topSix)
    );

    $promoSrc = (string) file_get_contents(__DIR__ . '/../public_html/services/promo_pass.php');
    $pricingRaw = (string) file_get_contents(__DIR__ . '/../public_html/pricing.json');
    $pricingJson = json_decode($pricingRaw, true);
    g2_assert(
        str_contains($promoSrc, '35 APIs') && !str_contains($promoSrc, '32 APIs')
        && is_array($pricingJson) && str_contains($pricingRaw, 'all 35 microservices') && !str_contains($pricingRaw, 'all 32 microservices'),
        '4d. promo_pass.php e pricing.json atualizados para 35 APIs / 35 microservices e JSON valido'
    );

    // 5. Redirect 301 /verificador-email -> /verificador-email-b2b (P2)
    echo "\n=== [5] Redirect 301 /verificador-email -> /verificador-email-b2b ===\n";
    $redirRes = g2_http('GET', "{$baseUrl}/verificador-email");
    $htaccessSrc = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
    g2_assert(
        $redirRes['code'] === 301 && ($redirRes['headers']['location'] ?? '') === '/verificador-email-b2b',
        '5a. router.php redireciona /verificador-email com HTTP 301 para /verificador-email-b2b',
        "HTTP={$redirRes['code']} Location=" . ($redirRes['headers']['location'] ?? '')
    );
    g2_assert(
        str_contains($htaccessSrc, 'RewriteRule ^verificador-email/?$ /verificador-email-b2b [R=301,L]'),
        '5b. .htaccess define RewriteRule 301 de /verificador-email para /verificador-email-b2b'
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

echo "\n====================================================================\n";
echo "  Resumo Gateway Definitivo: {$passed} passou | {$failed} falhou\n";
echo "====================================================================\n";
exit($failed === 0 ? 0 : 1);
