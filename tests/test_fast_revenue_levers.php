<?php
/**
 * Grid402 - Suíte Black-Box de Aceitação: Alavancas de Faturamento Rápido (Orçamento Zero)
 *
 * Cobre os contratos da SPEC.md para M1, M2 e M3:
 *  1. Invariantes do repositório (35 serviços, 37 tools MCP, zero `&` em discovery) + entregáveis M1.
 *  2. M2: /verificar (SSR, Zero-DB/Zero-PII, amostra assinada via POST /api/v1/verify, adulteração, divergência ?hash=),
 *         /trust?verify=<hash> e anti-XSS.
 *  3. M2: /dossie-kyb?solicitar=1&solicitante=... (sanitização, selectPixTier('micro'), sem auto-débito onload,
 *         gerador de link de homologação reversa) e /lote-cnpj (contrato de VM + upsell dinâmico + export n8n).
 *  4. M3: GET /api/v1/tools/domain-check via HTTP (CORS OPTIONS 204, 405 Allow: GET, 400 pré-cota,
 *         403 ForbiddenHost para localhost pré-cota, 429 + Retry-After + upgrade_urls).
 *  5. M3: Testes in-process de public_html/services/domain_health_tool.php com $GLOBALS['grid402_tools_domain_probe']
 *         (score/veredito determinístico, NO_A_RECORD sem 403 falso, SSRF 403 em A/AAAA privados sem debitar cota,
 *          fail-closed 503 sem debitar cota, contrato JSON 200/429).
 *  6. M3: /diagnostico-dominio (SSR SEO/LGPD, anti-XSS, Zero-PII, CTAs Pix/Stripe/n8n/MCP).
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;

function frl_assert(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [OK] {$msg}\n";
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$msg}\n");
    }
}

function frl_rmdir_recursive(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            frl_rmdir_recursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function frl_http(string $method, string $url, array $headers = [], ?string $body = null): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrLen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $rawStr = is_string($raw) ? $raw : '';
    $hdrRaw = substr($rawStr, 0, $hdrLen);
    $respBody = substr($rawStr, $hdrLen);

    $hdrMap = [];
    foreach (explode("\r\n", $hdrRaw) as $line) {
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $k = strtolower(trim(substr($line, 0, $pos)));
            $v = trim(substr($line, $pos + 1));
            $hdrMap[$k] = $v;
        }
    }

    $decoded = @json_decode($respBody, true);
    return [
        'status' => $status,
        'headers' => $hdrMap,
        'body' => $respBody,
        'json' => is_array($decoded) ? $decoded : null,
    ];
}

function frl_storage_contains_plaintext(string $storageDir, array $needles): ?string {
    if (!is_dir($storageDir)) {
        return null;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storageDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $content = (string) @file_get_contents($file->getPathname());
        foreach ($needles as $needle) {
            if ($needle !== '' && stripos($content, $needle) !== false) {
                return $file->getFilename() . ' contém "' . $needle . '"';
            }
        }
    }
    return null;
}

$root = dirname(__DIR__);
$publicDir = $root . '/public_html';
$tmpStorageDir = sys_get_temp_dir() . '/grid402_fast_levers_' . getmypid() . '_' . bin2hex(random_bytes(4));
@mkdir($tmpStorageDir, 0775, true);

putenv('GRID402_STORAGE_DIR=' . $tmpStorageDir);
putenv('GRID402_TESTING=1');
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_TOOLS_DOMAIN_DAILY_LIMIT=3');
putenv('GRID402_SOLANA_X402_ENABLED=false');

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
if (!defined('GRID402_TESTING')) {
    define('GRID402_TESTING', true);
}

require_once __DIR__ . '/helpers_server.php';
require_once $publicDir . '/config.php';
require_once $publicDir . '/services/tools_rate_limit.php';
require_once $publicDir . '/services/oracle_signer.php';

$server = null;
register_shutdown_function(static function () use (&$server, $tmpStorageDir): void {
    if (is_array($server)) {
        grid402_stop_server($server);
    }
    frl_rmdir_recursive($tmpStorageDir);
});

// =========================================================================
// BLOCO 1: Invariantes do Repositório & Entregáveis M1
// =========================================================================
echo "=== [1/6] Invariantes do Repositório & Entregáveis M1 ===\n";

$servicesCatalog = grid402_get_utility_services();
frl_assert(count($servicesCatalog) === 35, 'Catálogo mantém exatamente 35 serviços em grid402_get_utility_services()');

$mcpToolsJs = (string) @file_get_contents($root . '/mcp/tools.mjs');
preg_match_all('/name:\s*[\'"](grid402_[a-z0-9_]+)[\'"]/', $mcpToolsJs, $mcpMatches);
$mcpToolNames = array_values(array_unique($mcpMatches[1] ?? []));
frl_assert(count($mcpToolNames) === 37, 'mcp/tools.mjs mantém exatamente 37 ferramentas MCP');

$protectedDocs = [
    'README.md',
    'mcp/README.md',
    'integrations/agentkit/README.md',
    'smithery.yaml',
    'public_html/llms.txt',
    'public_html/llms-full.txt',
];
foreach ($protectedDocs as $relDoc) {
    $docPath = $root . '/' . $relDoc;
    $docContent = (string) @file_get_contents($docPath);
    frl_assert($docContent !== '' && !str_contains($docContent, '&'), "Documentação protegida {$relDoc} existe e não contém '&'");
}

$llmsTxt = (string) @file_get_contents($publicDir . '/llms.txt');
frl_assert(
    str_contains($llmsTxt, '/verificar') && str_contains($llmsTxt, '/diagnostico-dominio'),
    'public_html/llms.txt referencia /verificar e /diagnostico-dominio'
);

$sitemapXml = (string) @file_get_contents($publicDir . '/sitemap.xml');
frl_assert(
    str_contains($sitemapXml, '/verificar') && str_contains($sitemapXml, '/diagnostico-dominio'),
    'public_html/sitemap.xml inclui /verificar e /diagnostico-dominio'
);

$m1DocPath = $root . '/docs/revenue/ALAVANCAS_FATURAMENTO_RAPIDO.md';
$m1Doc = (string) @file_get_contents($m1DocPath);
frl_assert($m1Doc !== '' && strlen($m1Doc) > 1500, 'Playbook docs/revenue/ALAVANCAS_FATURAMENTO_RAPIDO.md criado e substancial');
frl_assert(
    str_contains($m1Doc, 'LIA.md') && (stripos($m1Doc, '14 dias') !== false || stripos($m1Doc, '14d') !== false),
    'Playbook M1 referencia conformidade LIA.md e plano acionável de 14 dias'
);
frl_assert(
    str_contains($m1Doc, '/verificar') && str_contains($m1Doc, '/diagnostico-dominio') && str_contains($m1Doc, '/dossie-kyb'),
    'Playbook M1 referencia /verificar, /diagnostico-dominio e /dossie-kyb'
);

$queueJsonRaw = (string) @file_get_contents($root . '/automation/organic/queue.json');
$queueJson = @json_decode($queueJsonRaw, true);
$queueItems = is_array($queueJson['items'] ?? null) ? $queueJson['items'] : [];
$weeksFound = [];
foreach ($queueItems as $qItem) {
    if (isset($qItem['week'])) {
        $weeksFound[(int) $qItem['week']] = true;
    }
}
$all12Weeks = true;
for ($w = 1; $w <= 12; $w++) {
    if (empty($weeksFound[$w])) {
        $all12Weeks = false;
    }
}
frl_assert(is_array($queueJson) && $all12Weeks && count($queueItems) >= 12, 'automation/organic/queue.json válido preservando semanas 1–12');

// Sobe servidor HTTP local isolado para os blocos E2E HTTP
$server = grid402_start_server([
    'router' => __DIR__ . '/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_STORAGE_DIR' => $tmpStorageDir,
        'GRID402_TESTING' => '1',
        'GRID402_DISABLE_TELEGRAM' => '1',
        'GRID402_TOOLS_DOMAIN_DAILY_LIMIT' => '3',
        'GRID402_SOLANA_X402_ENABLED' => 'false',
    ],
]);
$baseUrl = $server['base_url'];

// =========================================================================
// BLOCO 2: M2 — Fluxo /verificar, /trust?verify= e POST /api/v1/verify
// =========================================================================
echo "\n=== [2/6] M2: Fluxo /verificar, /trust?verify= e POST /api/v1/verify ===\n";

$verResp = frl_http('GET', $baseUrl . '/verificar');
frl_assert($verResp['status'] === 200, 'GET /verificar retorna HTTP 200');
frl_assert(!str_contains($verResp['body'], 'fonts.googleapis.com'), '/verificar não carrega Google Fonts externo');
frl_assert(preg_match_all('/<h1\b/i', $verResp['body']) === 1, '/verificar possui exatamente 1 tag <h1>');
frl_assert(
    str_contains($verResp['body'], 'rel="canonical" href="https://grid402.online/verificar"'),
    '/verificar expõe canonical absoluto https://grid402.online/verificar'
);
frl_assert(
    str_contains($verResp['body'], 'Zero-DB') && str_contains($verResp['body'], 'Zero-PII'),
    '/verificar explicita política Zero-DB e Zero-PII'
);
frl_assert(
    str_contains($verResp['body'], '/api/v1/verify') && str_contains($verResp['body'], '/dossie-kyb') && str_contains($verResp['body'], '/lote-cnpj'),
    '/verificar conecta ao POST /api/v1/verify e CTAs /dossie-kyb + /lote-cnpj'
);

$samplePayload = [
    'status' => 'success',
    'service' => 'dossier',
    'is_sample_demo' => true,
    'cnpj' => '00.000.000/0001-91',
    'company' => ['razao_social' => 'BANCO DO BRASIL SA (AMOSTRA)'],
];
grid402_sign_data($samplePayload, true);
$sampleHash = strtolower(ltrim((string) ($samplePayload['_oracle_proof']['data_hash'] ?? ''), '0x'));
$sampleHashShort = substr($sampleHash, 0, 16);

$verVerifyOk = frl_http(
    'POST',
    $baseUrl . '/api/v1/verify',
    ['Content-Type: application/json'],
    json_encode($samplePayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
);
frl_assert(
    $verVerifyOk['status'] === 200 && ($verVerifyOk['json']['valid'] ?? false) === true,
    'POST /api/v1/verify aprova amostra assinada com grid402_sign_data(..., true)'
);

$tamperedPayload = $samplePayload;
$tamperedPayload['company']['razao_social'] = 'EMPRESA ADULTERADA LTDA';
$verVerifyTampered = frl_http(
    'POST',
    $baseUrl . '/api/v1/verify',
    ['Content-Type: application/json'],
    json_encode($tamperedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
);
frl_assert(
    $verVerifyTampered['status'] === 200 && ($verVerifyTampered['json']['valid'] ?? true) === false,
    'POST /api/v1/verify rejeita JSON adulterado com valid=false'
);

// Verifica que a amostra embutida no SSR de /verificar também usa sandbox: true e é verificável
$hasSsrSignedSample = str_contains($verResp['body'], '"is_sample_demo":true') && str_contains($verResp['body'], '"sandbox":true');
frl_assert($hasSsrSignedSample, '/verificar embute amostra SSR assinada com is_sample_demo=true e sandbox=true');

$verHashResp = frl_http('GET', $baseUrl . '/verificar?hash=' . $sampleHashShort);
frl_assert(
    $verHashResp['status'] === 200 && str_contains(strtolower($verHashResp['body']), $sampleHashShort),
    'GET /verificar?hash=<16hex> exibe card de rastreio do QR Code com o prefixo do hash'
);
frl_assert(
    str_contains($verHashResp['body'], '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90') && str_contains($verHashResp['body'], 'data_hash'),
    '/verificar?hash=... exibe carteira signatária oficial e lógica de checagem cruzada com data_hash'
);

$verXssResp = frl_http('GET', $baseUrl . '/verificar?hash=' . rawurlencode('<script>alert(1)</script>'));
frl_assert(
    $verXssResp['status'] === 200 && !str_contains($verXssResp['body'], '<script>alert(1)</script>'),
    'GET /verificar?hash=<script>... bloqueia/sanitiza payload XSS'
);

$trustResp = frl_http('GET', $baseUrl . '/trust?verify=' . $sampleHashShort);
frl_assert($trustResp['status'] === 200, 'GET /trust?verify=<hash16> retorna HTTP 200');
frl_assert(
    str_contains($trustResp['body'], '/verificar?hash=' . $sampleHashShort) && str_contains($trustResp['body'], 'Zero-DB'),
    '/trust?verify=... exibe aviso Zero-DB/Zero-PII e link direto para /verificar?hash=<hash16>'
);

$trustXssResp = frl_http('GET', $baseUrl . '/trust?verify=' . rawurlencode('"><script>alert(1)</script>'));
frl_assert(
    $trustXssResp['status'] === 200 && !str_contains($trustXssResp['body'], '<script>alert(1)</script>'),
    'GET /trust?verify=<script>... não reflete XSS bruto'
);

frl_assert(
    frl_storage_contains_plaintext($tmpStorageDir, ['EMPRESA ADULTERADA LTDA', 'BANCO DO BRASIL SA (AMOSTRA)']) === null,
    'Zero-PII: nenhum payload submetido ao /api/v1/verify foi persistido no storage'
);

// =========================================================================
// BLOCO 3: M2 — Homologação Reversa (/dossie-kyb) & Upsell (/lote-cnpj)
// =========================================================================
echo "\n=== [3/6] M2: Homologação Reversa (/dossie-kyb) & Upsell (/lote-cnpj) ===\n";

$solicitanteMalicioso = 'Construtora Alfa Ltda https://evil-phishing.example <script>alert(9)</script>';
$dossieSolicitarResp = frl_http(
    'GET',
    $baseUrl . '/dossie-kyb?cnpj=00000000000191&solicitar=1&solicitante=' . rawurlencode($solicitanteMalicioso)
);
frl_assert($dossieSolicitarResp['status'] === 200, 'GET /dossie-kyb?cnpj=...&solicitar=1 retorna HTTP 200');
frl_assert(
    str_contains($dossieSolicitarResp['body'], 'Solicita') && str_contains($dossieSolicitarResp['body'], 'Homologa') && str_contains($dossieSolicitarResp['body'], 'Construtora Alfa Ltda'),
    '/dossie-kyb?solicitar=1 renderiza banner de Solicitação de Homologação com nome do solicitante'
);
frl_assert(
    !str_contains($dossieSolicitarResp['body'], '<script>alert(9)</script>') && !str_contains($dossieSolicitarResp['body'], 'evil-phishing.example'),
    '/dossie-kyb sanitiza tags HTML e remove URLs externas de ?solicitante='
);
frl_assert(
    str_contains($dossieSolicitarResp['body'], "selectPixTier('micro')") && str_contains($dossieSolicitarResp['body'], 'solicitar'),
    '/dossie-kyb?solicitar=1 sincroniza selectPixTier(\'micro\') e protege contra auto-débito no onload'
);
frl_assert(
    str_contains($dossieSolicitarResp['body'], 'Pedir Dossi') && str_contains($dossieSolicitarResp['body'], 'WhatsApp'),
    '/dossie-kyb expõe gerador inline de link de Homologação Reversa + texto copiável'
);

$loteResp = frl_http('GET', $baseUrl . '/lote-cnpj');
frl_assert($loteResp['status'] === 200, 'GET /lote-cnpj retorna HTTP 200');
$vmScriptMatchCount = preg_match_all('/<script>\s*\(function \(\) \{[\s\S]*?\}\)\(\);\s*<\/script>/', $loteResp['body']);
frl_assert($vmScriptMatchCount === 1, '/lote-cnpj preserva exatamente 1 bloco <script>(function () { ... })();</script> para a VM');
frl_assert(
    str_contains($loteResp['body'], 'id="monthly-subscriptions-cta"')
        && str_contains($loteResp['body'], 'pro_monthly')
        && str_contains($loteResp['body'], 'fleet_monthly')
        && (stripos($loteResp['body'], 'n8n') !== false),
    '/lote-cnpj enriquece #monthly-subscriptions-cta com projeção dinâmica e exportação n8n'
);

frl_assert(
    frl_storage_contains_plaintext($tmpStorageDir, ['Construtora Alfa', 'evil-phishing']) === null,
    'Zero-PII: parâmetros de ?solicitante= não são persistidos no storage'
);

// =========================================================================
// BLOCO 4: M3 — GET /api/v1/tools/domain-check via HTTP (php -S)
// =========================================================================
echo "\n=== [4/6] M3: GET /api/v1/tools/domain-check via HTTP (php -S) ===\n";

$optDomain = frl_http('OPTIONS', $baseUrl . '/api/v1/tools/domain-check');
frl_assert(
    $optDomain['status'] === 204 && !empty($optDomain['headers']['access-control-allow-origin']),
    'OPTIONS /api/v1/tools/domain-check retorna HTTP 204 com headers CORS'
);

$postDomain = frl_http('POST', $baseUrl . '/api/v1/tools/domain-check');
frl_assert(
    $postDomain['status'] === 405 && strtoupper((string) ($postDomain['headers']['allow'] ?? '')) === 'GET',
    'POST /api/v1/tools/domain-check retorna HTTP 405 com header Allow: GET'
);

$missingDomain = frl_http('GET', $baseUrl . '/api/v1/tools/domain-check');
frl_assert(
    $missingDomain['status'] === 400 && ($missingDomain['json']['error'] ?? '') === 'InvalidDomain',
    'GET /api/v1/tools/domain-check sem domínio retorna HTTP 400 InvalidDomain'
);

$invalidDomain = frl_http('GET', $baseUrl . '/api/v1/tools/domain-check?domain=not_a_valid_fqdn');
frl_assert(
    $invalidDomain['status'] === 400 && ($invalidDomain['json']['error'] ?? '') === 'InvalidDomain',
    'GET /api/v1/tools/domain-check?domain=not_a_valid_fqdn retorna HTTP 400 InvalidDomain'
);

$ssrfLocalhost = frl_http('GET', $baseUrl . '/api/v1/tools/domain-check?domain=localhost');
frl_assert(
    $ssrfLocalhost['status'] === 403 && ($ssrfLocalhost['json']['error'] ?? '') === 'ForbiddenHost',
    'GET /api/v1/tools/domain-check?domain=localhost retorna HTTP 403 ForbiddenHost pré-cota'
);

$quotaAfterPreChecks = grid402_tools_rate_limit_check('domain_check', '127.0.0.1', 3, false);
frl_assert(
    ($quotaAfterPreChecks['used'] ?? -1) === 0,
    'Requisições 400 e 403 não consumiram cota diária em tools_rate_limit.json (used=0)'
);

// Semeia 3 consumos no storage isolado para testar HTTP 429 sem depender de DNS/TLS externo
for ($i = 0; $i < 3; $i++) {
    grid402_tools_rate_limit_check('domain_check', '127.0.0.1', 3, true);
}

$limitHttp = frl_http('GET', $baseUrl . '/api/v1/tools/domain-check?domain=example.com');
$limitJson = $limitHttp['json'] ?? [];
$upgradeUrls = is_array($limitJson['upgrade_urls'] ?? null) ? $limitJson['upgrade_urls'] : [];
frl_assert(
    $limitHttp['status'] === 429
        && ($limitJson['error'] ?? '') === 'DailyLimitExceeded'
        && !empty($limitHttp['headers']['retry-after'])
        && ($limitJson['quota_remaining_today'] ?? -1) === 0,
    'HTTP 429 retorna DailyLimitExceeded, Retry-After e quota_remaining_today=0'
);
frl_assert(
    ($upgradeUrls['pix_micro'] ?? '') === '/pass?tier=micro&method=pix'
        && ($upgradeUrls['pix_starter'] ?? '') === '/pass?tier=starter&method=pix'
        && ($upgradeUrls['stripe_usd'] ?? '') === '/pass?tier=starter_usd&lang=en'
        && ($upgradeUrls['api_endpoint'] ?? '') === '/api/v1/domain-audit',
    'HTTP 429 expõe upgrade_urls canônico (pix_micro, pix_starter, stripe_usd, api_endpoint)'
);

// =========================================================================
// BLOCO 5: M3 — Testes In-Process de domain_health_tool.php (probe offline)
// =========================================================================
echo "\n=== [5/6] M3: Testes In-Process de domain_health_tool.php ===\n";

$domainToolPath = $publicDir . '/services/domain_health_tool.php';
frl_assert(is_file($domainToolPath), 'Arquivo public_html/services/domain_health_tool.php existe');

if (is_file($domainToolPath)) {
    require_once $domainToolPath;
}
$hasDomainToolFn = function_exists('grid402_tools_domain_check_execute');
frl_assert($hasDomainToolFn, 'Função grid402_tools_domain_check_execute() disponível para testes in-process');

if ($hasDomainToolFn) {
    $probeIp = '198.51.100.77';

    // 5.1 Domínio saudável completo (score 100)
    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return [
            'a_records' => ['93.184.216.34'],
            'aaaa_records' => [],
            'has_a_record' => true,
            'has_mx' => true,
            'has_spf' => true,
            'has_dmarc' => true,
            'ssl_valid' => true,
            'ssl_days_remaining' => 90,
            'ssl_issuer' => "Let's Encrypt",
        ];
    };
    $resHealthy = grid402_tools_domain_check_execute(['domain' => 'https://example.com/'], $probeIp);
    $pHealthy = $resHealthy['payload'] ?? [];
    $sHealthy = (int) ($resHealthy['status'] ?? 0);
    frl_assert(
        $sHealthy === 200
            && ($pHealthy['ok'] ?? false) === true
            && ($pHealthy['domain'] ?? '') === 'example.com'
            && ($pHealthy['health_score'] ?? -1) === 100
            && ($pHealthy['verdict'] ?? '') === 'HEALTHY'
            && ($pHealthy['quota_remaining_today'] ?? -1) === 2
            && ($pHealthy['quota_limit_per_day'] ?? -1) === 3,
        'Probe saudável normaliza URL, retorna HTTP 200, health_score=100, verdict=HEALTHY e quota_remaining_today=2'
    );
    $cta = is_array($pHealthy['upgrade_cta'] ?? null) ? $pHealthy['upgrade_cta'] : [];
    frl_assert(
        ($cta['pix_starter_url'] ?? '') === '/pass?tier=starter&method=pix'
            && ($cta['pix_micro_url'] ?? '') === '/pass?tier=micro&method=pix'
            && ($cta['stripe_usd_url'] ?? '') === '/pass?tier=starter_usd&lang=en'
            && ($cta['full_api_endpoint'] ?? '') === '/api/v1/domain-audit'
            && ($cta['credits_per_full_audit'] ?? 0) === 3
            && is_array($pHealthy['locked_insights'] ?? null),
        'Resposta 200 inclui locked_insights e upgrade_cta completo'
    );

    // 5.2 SSRF via registro A privado e AAAA loopback (NÃO deve debitar cota)
    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return [
            'a_records' => ['93.184.216.34', '10.0.0.12'],
            'aaaa_records' => [],
            'has_a_record' => true,
            'has_mx' => true,
            'has_spf' => true,
            'has_dmarc' => true,
            'ssl_valid' => true,
        ];
    };
    $resSsrfA = grid402_tools_domain_check_execute(['domain' => 'internal-a.example'], $probeIp);
    frl_assert(
        (int) ($resSsrfA['status'] ?? 0) === 403 && (($resSsrfA['payload']['error'] ?? '') === 'ForbiddenHost'),
        'SSRF em registro A privado retorna HTTP 403 ForbiddenHost'
    );

    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return [
            'a_records' => [],
            'aaaa_records' => ['::1'],
            'has_a_record' => false,
            'has_mx' => false,
            'has_spf' => false,
            'has_dmarc' => false,
            'ssl_valid' => false,
        ];
    };
    $resSsrfAaaa = grid402_tools_domain_check_execute(['domain' => 'internal-aaaa.example'], $probeIp);
    frl_assert(
        (int) ($resSsrfAaaa['status'] ?? 0) === 403 && (($resSsrfAaaa['payload']['error'] ?? '') === 'ForbiddenHost'),
        'SSRF em registro AAAA loopback retorna HTTP 403 ForbiddenHost'
    );

    $quotaAfterSsrf = grid402_tools_rate_limit_check('domain_check', $probeIp, 3, false);
    frl_assert(($quotaAfterSsrf['used'] ?? -1) === 1, 'Bloqueios SSRF 403 não debitaram cota (used permanece 1)');

    // 5.3 Fail-Closed 503 sem debitar cota
    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return ['unavailable' => true];
    };
    $res503 = grid402_tools_domain_check_execute(['domain' => 'down.example'], $probeIp);
    frl_assert(
        (int) ($res503['status'] ?? 0) === 503 && (($res503['payload']['error'] ?? '') === 'UpstreamUnavailable'),
        'Probe indisponível retorna HTTP 503 UpstreamUnavailable'
    );
    $quotaAfter503 = grid402_tools_rate_limit_check('domain_check', $probeIp, 3, false);
    frl_assert(($quotaAfter503['used'] ?? -1) === 1, 'Falha 503 Fail-Closed não debitou cota (used permanece 1)');

    // 5.4 Sem registro A/AAAA (domínio só com MX) — NÃO pode retornar 403 falso
    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return [
            'a_records' => [],
            'aaaa_records' => [],
            'has_a_record' => false,
            'has_mx' => true,
            'has_spf' => true,
            'has_dmarc' => false,
            'ssl_valid' => false,
            'ssl_days_remaining' => null,
            'ssl_issuer' => null,
        ];
    };
    $resNoA = grid402_tools_domain_check_execute(['domain' => 'mailonly.example'], $probeIp);
    $pNoA = $resNoA['payload'] ?? [];
    $sNoA = (int) ($resNoA['status'] ?? 0);
    $findingCodes = array_map(static fn ($f) => (string) ($f['code'] ?? ''), is_array($pNoA['findings'] ?? null) ? $pNoA['findings'] : []);
    frl_assert(
        $sNoA === 200
            && ($pNoA['summary']['has_a_record'] ?? true) === false
            && in_array('NO_A_RECORD', $findingCodes, true)
            && in_array('MISSING_DMARC', $findingCodes, true),
        'Domínio sem registro A/AAAA retorna HTTP 200 com has_a_record=false, NO_A_RECORD e MISSING_DMARC (sem 403 falso)'
    );

    // 5.5 3ª chamada válida + 4ª chamada retorna 429
    $GLOBALS['grid402_tools_domain_probe'] = static function (string $domain): array {
        return [
            'a_records' => ['93.184.216.34'],
            'aaaa_records' => [],
            'has_a_record' => true,
            'has_mx' => true,
            'has_spf' => true,
            'has_dmarc' => false,
            'ssl_valid' => true,
            'ssl_days_remaining' => 72,
            'ssl_issuer' => "Let's Encrypt",
        ];
    };
    $resThird = grid402_tools_domain_check_execute(['domain' => 'nodmarc.example'], $probeIp);
    $pThird = $resThird['payload'] ?? [];
    $sThird = (int) ($resThird['status'] ?? 0);
    frl_assert(
        $sThird === 200
            && ($pThird['health_score'] ?? -1) === 85
            && ($pThird['verdict'] ?? '') === 'ATTENTION'
            && ($pThird['quota_remaining_today'] ?? -1) === 0,
        '3ª chamada (sem DMARC) retorna health_score=85, verdict=ATTENTION e quota_remaining_today=0'
    );

    $resFourth = grid402_tools_domain_check_execute(['domain' => 'overquota.example'], $probeIp);
    $pFourth = $resFourth['payload'] ?? [];
    $sFourth = (int) ($resFourth['status'] ?? 0);
    frl_assert(
        $sFourth === 429
            && ($pFourth['error'] ?? '') === 'DailyLimitExceeded'
            && is_array($pFourth['upgrade_urls'] ?? null),
        '4ª chamada no mesmo IP retorna HTTP 429 DailyLimitExceeded com upgrade_urls'
    );

    unset($GLOBALS['grid402_tools_domain_probe']);
}

// =========================================================================
// BLOCO 6: M3 — Página SSR /diagnostico-dominio
// =========================================================================
echo "\n=== [6/6] M3: Página SSR /diagnostico-dominio ===\n";

$diagResp = frl_http('GET', $baseUrl . '/diagnostico-dominio');
frl_assert($diagResp['status'] === 200, 'GET /diagnostico-dominio retorna HTTP 200');
frl_assert(!str_contains($diagResp['body'], 'fonts.googleapis.com'), '/diagnostico-dominio não carrega Google Fonts externo');
frl_assert(preg_match_all('/<h1\b/i', $diagResp['body']) === 1, '/diagnostico-dominio possui exatamente 1 tag <h1>');
frl_assert(
    str_contains($diagResp['body'], 'rel="canonical" href="https://grid402.online/diagnostico-dominio"'),
    '/diagnostico-dominio expõe canonical absoluto https://grid402.online/diagnostico-dominio'
);
$diagDecodedBody = html_entity_decode($diagResp['body'], ENT_QUOTES, 'UTF-8');
frl_assert(
    str_contains($diagDecodedBody, '/api/v1/tools/domain-check')
        && str_contains($diagDecodedBody, '/pass?tier=starter&method=pix')
        && str_contains($diagDecodedBody, '/pass?tier=starter_usd&lang=en')
        && (stripos($diagDecodedBody, 'n8n') !== false || stripos($diagDecodedBody, 'mcp') !== false),
    '/diagnostico-dominio conecta ao /api/v1/tools/domain-check e expõe CTAs Pix, Stripe e n8n/MCP'
);

$diagXssResp = frl_http('GET', $baseUrl . '/diagnostico-dominio?domain=' . rawurlencode('"><script>alert(7)</script>'));
frl_assert(
    $diagXssResp['status'] === 200 && !str_contains($diagXssResp['body'], '<script>alert(7)</script>'),
    'GET /diagnostico-dominio?domain=<script>... bloqueia/sanitiza XSS'
);

frl_assert(
    frl_storage_contains_plaintext($tmpStorageDir, ['mailonly.example', 'internal-a.example', 'overquota.example']) === null,
    'Zero-PII: nenhum domínio testado foi persistido em texto claro no storage'
);

echo "\n--------------------------------------------------\n";
echo "Resultado Final: {$passed} aprovados | {$failed} falhas\n";
exit($failed > 0 ? 1 : 0);
