<?php
/**
 * Grid402 - Testes Adversariais e de Regressão (Gate 2 Challenger)
 *
 * Executa sondas de fronteira e segurança em armazenamento isolado temporário
 * (GRID402_STORAGE_DIR) sem tocar em public_html/private_data/.
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;

function ch_assert(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [OK] {$msg}\n";
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$msg}\n");
    }
}

function ch_rmdir_recursive(string $dir): void {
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
            ch_rmdir_recursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function ch_http(string $method, string $url, array $headers = [], ?string $body = null): array {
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
            $hdrMap[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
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

$root = dirname(__DIR__);
$publicDir = $root . '/public_html';
$tmpStorageDir = sys_get_temp_dir() . '/grid402_challenger_' . getmypid() . '_' . bin2hex(random_bytes(4));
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
require_once $publicDir . '/services/domain_health_tool.php';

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

register_shutdown_function(static function () use ($server, $tmpStorageDir): void {
    grid402_stop_server($server);
    ch_rmdir_recursive($tmpStorageDir);
});

$baseUrl = $server['base_url'];

echo "=== [1/4] Domain-Check Anti-SSRF, Validação & Métodos HTTP ===\n";
$ssrfInputs = [
    'http://127.0.0.1:8080/foo',
    '0.0.0.0',
    '[::1]',
    '::1',
    '[::ffff:127.0.0.1]',
    '169.254.169.254',
    '10.0.0.1',
    'LOCALHOST',
    'localhost.localdomain',
];

foreach ($ssrfInputs as $target) {
    $res = ch_http('GET', $baseUrl . '/api/v1/tools/domain-check?domain=' . rawurlencode($target));
    ch_assert(
        $res['status'] === 403 && (($res['json']['error'] ?? '') === 'ForbiddenHost'),
        "SSRF bloqueado com HTTP 403 ForbiddenHost para '{$target}' (obtido HTTP {$res['status']})"
    );
}

$quotaAfterSsrf = grid402_tools_rate_limit_check('domain_check', '127.0.0.1', 3, false);
ch_assert(($quotaAfterSsrf['used'] ?? -1) === 0, 'Nenhuma sonda SSRF (incluindo localhost.localdomain) consumiu cota (used=0)');

$invalidInputs = [
    'a..b.com',
    str_repeat('a.', 130) . 'com',
];
foreach ($invalidInputs as $badDomain) {
    $res = ch_http('GET', $baseUrl . '/api/v1/tools/domain-check?domain=' . rawurlencode($badDomain));
    ch_assert(
        $res['status'] === 400 && (($res['json']['error'] ?? '') === 'InvalidDomain'),
        'Domínio inválido rejeitado com HTTP 400 InvalidDomain'
    );
}

foreach (['POST', 'PUT', 'DELETE'] as $badMethod) {
    $res = ch_http($badMethod, $baseUrl . '/api/v1/tools/domain-check?domain=example.com');
    ch_assert(
        $res['status'] === 405 && strtoupper((string) ($res['headers']['allow'] ?? '')) === 'GET',
        "Método {$badMethod} retorna HTTP 405 com Allow: GET"
    );
}

$optRes = ch_http('OPTIONS', $baseUrl . '/api/v1/tools/domain-check');
ch_assert(
    $optRes['status'] === 204 && !empty($optRes['headers']['access-control-allow-origin']),
    'OPTIONS /api/v1/tools/domain-check retorna HTTP 204 com CORS'
);

// 503 Fail-Closed & 429 in-process com IP dedicado
$ipIsolated = '203.0.113.99';
$GLOBALS['grid402_tools_domain_probe'] = static fn(string $d): array => ['unavailable' => true];
$res503 = grid402_tools_domain_check_execute(['domain' => 'example.com'], $ipIsolated);
$q503 = grid402_tools_rate_limit_check('domain_check', $ipIsolated, 3, false);
ch_assert(
    $res503['status'] === 503 && ($q503['used'] ?? -1) === 0,
    'HTTP 503 Fail-Closed preserva cota intacta (used=0)'
);
unset($GLOBALS['grid402_tools_domain_probe']);

echo "\n=== [2/4] /verificar, /trust?verify= & POST /api/v1/verify ===\n";
$verPage = ch_http('GET', $baseUrl . '/verificar');
preg_match('/<script id="g402-official-sample" type="application\/json">(.*?)<\/script>/s', $verPage['body'], $mSample);
$ssrSample = json_decode(html_entity_decode($mSample[1] ?? '', ENT_QUOTES, 'UTF-8'), true);
ch_assert(
    is_array($ssrSample) && ($ssrSample['is_sample_demo'] ?? false) === true && ($ssrSample['_oracle_proof']['sandbox'] ?? false) === true,
    'Amostra SSR em /verificar possui is_sample_demo=true e sandbox=true (sem assinatura mainnet)'
);

$verifyDemo = ch_http('POST', $baseUrl . '/api/v1/verify', ['Content-Type: application/json'], json_encode($ssrSample));
ch_assert(
    $verifyDemo['status'] === 200 && ($verifyDemo['json']['valid'] ?? false) === true && ($verifyDemo['json']['sandbox'] ?? false) === true,
    'POST /api/v1/verify valida amostra SSR com sandbox=true'
);

$tamperSandbox = $ssrSample;
$tamperSandbox['_oracle_proof']['sandbox'] = false;
$rTamperSb = ch_http('POST', $baseUrl . '/api/v1/verify', ['Content-Type: application/json'], json_encode($tamperSandbox));
ch_assert(
    $rTamperSb['status'] === 200 && ($rTamperSb['json']['valid'] ?? true) === false,
    'POST /api/v1/verify rejeita adulteração de sandbox=true para sandbox=false'
);

$rOver = ch_http('POST', $baseUrl . '/api/v1/verify', ['Content-Type: application/json'], json_encode(['pad' => str_repeat('A', 70000)]));
ch_assert($rOver['status'] === 413, 'POST /api/v1/verify rejeita payload > 64 KB com HTTP 413');

$rMalformed = ch_http('POST', $baseUrl . '/api/v1/verify', ['Content-Type: application/json'], '{malformed');
ch_assert($rMalformed['status'] === 400, 'POST /api/v1/verify rejeita JSON malformado com HTTP 400');

foreach (['"><script>alert(1)</script>', 'javascript:alert(1)', 'abcd1234" onclick="alert(1)'] as $xssPayload) {
    $rv = ch_http('GET', $baseUrl . '/verificar?hash=' . rawurlencode($xssPayload));
    $rt = ch_http('GET', $baseUrl . '/trust?verify=' . rawurlencode($xssPayload));
    ch_assert(
        !str_contains($rv['body'], $xssPayload) && !str_contains($rt['body'], $xssPayload),
        "/verificar e /trust não refletem payload XSS/URI '{$xssPayload}'"
    );
}

echo "\n=== [3/4] /dossie-kyb?solicitar=1 Anti-XSS & Anti-Phishing em ?solicitante= ===\n";
$phishingPayloads = [
    'https://evil.com/phish' => 'evil.com',
    'Empresa bit.ly/phish123 Ltda' => 'bit.ly',
    'Empresa evil.com/login Ltda' => 'evil.com',
    'javascript:alert(1)' => 'javascript:',
];

foreach ($phishingPayloads as $input => $forbiddenToken) {
    $res = ch_http(
        'GET',
        $baseUrl . '/dossie-kyb?solicitar=1&cnpj=00000000000191&solicitante=' . rawurlencode($input)
    );
    preg_match('/Solicitante informado:\s*<strong>(.*?)<\/strong>/s', $res['body'], $mShown);
    $shownText = $mShown[1] ?? '';
    ch_assert(
        stripos($shownText, $forbiddenToken) === false,
        "/dossie-kyb remove vetor de phishing/URI '{$forbiddenToken}' de ?solicitante= (exibido: '{$shownText}')"
    );
}

echo "\n=== [4/4] Paridade de Rotas ===\n";
foreach (['/verificar', '/verificar/', '/diagnostico-dominio', '/diagnostico-dominio/'] as $route) {
    $r = ch_http('GET', $baseUrl . $route);
    ch_assert($r['status'] === 200, "Rota {$route} retorna HTTP 200");
}

echo "\n--------------------------------------------------\n";
echo "Resultado Challenger: {$passed} aprovados | {$failed} falhas\n";
exit($failed > 0 ? 1 : 0);
