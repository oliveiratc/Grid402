<?php
/**
 * Testes deterministicos de resolucao DNS e anti-SSRF para x402_guard.php.
 * Nenhuma consulta DNS real ou trafego de rede externo e realizado.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/x402_guard.php';

$passed = 0;
function assert_dns(bool $cond, string $msg): void {
    global $passed;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    $passed++;
}

$validPayTo = '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';
$canonicalBaseUsdc = '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';
$baseChallenge = [
    'x402Version' => 2,
    'resource' => ['url' => 'https://api.fixture.test/v1/data'],
    'accepts' => [[
        'scheme' => 'exact',
        'network' => 'eip155:8453',
        'asset' => $canonicalBaseUsdc,
        'amount' => '10000',
        'payTo' => $validPayTo,
    ]],
];

// 1. Validacao estatica padrao (sem DNS) bloqueia wildcards e IPs privados/ofuscados
foreach ([
    'http://127.0.0.1.nip.io/admin',
    'https://169-254-169-254.sslip.io/meta',
    'https://sub.localtest.me/x',
    'http://2130706433/internal',
    'http://169.254.169.254/latest/meta-data',
    'http://[::1]/secret',
    'http://[::ffff:127.0.0.1]/secret',
    'file:///etc/passwd',
] as $url) {
    $res = grid402_x402_guard_check_url_ssrf($url);
    assert_dns(!$res['safe'] && ($res['error_code'] ?? '') === 'SSRF_BLOCKED' && ($res['http_code'] ?? 0) === 400, "Estatico deve bloquear {$url}");
}

// 2. Modo padrao (require_dns=false) nao consulta rede e informa dns_checked=false
$defaultOk = grid402_service_x402_guard([
    'targetUrl' => 'https://api.fixture.test/v1/data',
    'challenge' => $baseChallenge,
], true);
assert_dns($defaultOk['verdict'] === 'ALLOW', 'Modo estatico padrao deve permitir hostname publico valido');
assert_dns(($defaultOk['enrichment']['dns_checked'] ?? null) === false, 'dns_checked deve ser false no modo estatico');
assert_dns(($defaultOk['enrichment']['dns_status'] ?? '') === 'not_requested_static_only', 'dns_status deve ser not_requested_static_only');

// 3. Politica exigindo DNS sem resolvedor limitado -> fail-closed (503 / DNS_RESOLUTION_UNAVAILABLE)
$noResolverBody = json_encode([
    'targetUrl' => 'https://api.fixture.test/v1/data',
    'challenge' => $baseChallenge,
    'policy' => ['requireDnsResolution' => true],
]) ?: '';
$noResolverCheck = grid402_x402_guard_validate_input($noResolverBody);
assert_dns(!$noResolverCheck['ok'] && ($noResolverCheck['code'] ?? 0) === 503 && ($noResolverCheck['error'] ?? '') === 'DNS_RESOLUTION_UNAVAILABLE', 'Sem resolvedor limitado deve falhar fechado (503 pre-cobranca)');

// 4. Dominio publico (A e AAAA)
$pubResolver = static fn (string $h, int $t): array => [
    ['ip' => '93.184.216.34'],
    ['ipv6' => '2606:2800:220:1:248:1893:25c8:1946'],
];
$pubRes = grid402_service_x402_guard([
    'targetUrl' => 'https://api.fixture.test/v1/data',
    'challenge' => $baseChallenge,
    'policy' => ['requireDnsResolution' => true],
], true, ['dns_resolver' => $pubResolver, 'dns_timeout_ms' => 250]);
assert_dns($pubRes['verdict'] === 'ALLOW' && ($pubRes['enrichment']['dns_checked'] ?? false) === true && ($pubRes['enrichment']['dns_status'] ?? '') === 'public', 'A/AAAA publicos devem retornar ALLOW com dns_checked=true');

// 5. IPv4 privado e metadata (10.x, 192.168.x, 169.254.169.254) -> DNS_PRIVATE_IP (400)
foreach (['10.0.0.5', '192.168.1.1', '169.254.169.254', '127.0.0.1'] as $privIp) {
    $privResolver = static fn (string $h, int $t): array => [['ip' => $privIp]];
    $chk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $privResolver]);
    assert_dns(!$chk['ok'] && ($chk['code'] ?? 0) === 400 && ($chk['error'] ?? '') === 'DNS_PRIVATE_IP', "IPv4 privado {$privIp} deve falhar com 400 DNS_PRIVATE_IP");
}

// 6. IPv6 privado/reservado (::1, fc00::1, ::ffff:169.254.169.254) -> DNS_PRIVATE_IP (400)
foreach (['::1', 'fc00::1', 'fe80::1', '::ffff:169.254.169.254'] as $privV6) {
    $privV6Resolver = static fn (string $h, int $t): array => [['ipv6' => $privV6]];
    $chk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $privV6Resolver]);
    assert_dns(!$chk['ok'] && ($chk['code'] ?? 0) === 400 && ($chk['error'] ?? '') === 'DNS_PRIVATE_IP', "IPv6 privado {$privV6} deve falhar com 400 DNS_PRIVATE_IP");
}

// 7. Mistura publico + privado -> DNS_PRIVATE_IP (400)
$mixedResolver = static fn (string $h, int $t): array => [['ip' => '93.184.216.34'], ['ip' => '127.0.0.1']];
$mixedChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $mixedResolver]);
assert_dns(!$mixedChk['ok'] && ($mixedChk['code'] ?? 0) === 400 && ($mixedChk['error'] ?? '') === 'DNS_PRIVATE_IP', 'Misto publico+privado deve falhar com 400 DNS_PRIVATE_IP');

// 8. Resposta vazia / NXDOMAIN ([]) -> DNS_RESOLUTION_EMPTY (503, inconclusivo, fail-closed)
$emptyResolver = static fn (string $h, int $t): array => [];
$emptyChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $emptyResolver]);
assert_dns(!$emptyChk['ok'] && ($emptyChk['code'] ?? 0) === 503 && ($emptyChk['error'] ?? '') === 'DNS_RESOLUTION_EMPTY', 'Resposta vazia deve falhar com 503 DNS_RESOLUTION_EMPTY');

// 9. Timeout simulado (flag e tempo decorrido) -> DNS_RESOLUTION_TIMEOUT (503)
$timeoutFlagResolver = static fn (string $h, int $t): array => ['timeout' => true];
$timeoutChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $timeoutFlagResolver, 'dns_timeout_ms' => 50]);
assert_dns(!$timeoutChk['ok'] && ($timeoutChk['code'] ?? 0) === 503 && ($timeoutChk['error'] ?? '') === 'DNS_RESOLUTION_TIMEOUT', 'Timeout simulado deve falhar com 503 DNS_RESOLUTION_TIMEOUT');

$slowResolver = static function (string $h, int $t): array {
    usleep(30_000); // 30ms > budget de 10ms
    return [['ip' => '93.184.216.34']];
};
$slowChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $slowResolver, 'dns_timeout_ms' => 10]);
assert_dns(!$slowChk['ok'] && ($slowChk['code'] ?? 0) === 503 && ($slowChk['error'] ?? '') === 'DNS_RESOLUTION_TIMEOUT', 'Orcamento excedido deve falhar com 503 DNS_RESOLUTION_TIMEOUT');

// 10. DNS indisponivel (false e excecao) -> DNS_RESOLUTION_UNAVAILABLE (503)
$falseResolver = static fn (string $h, int $t): bool => false;
$falseChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $falseResolver]);
assert_dns(!$falseChk['ok'] && ($falseChk['code'] ?? 0) === 503 && ($falseChk['error'] ?? '') === 'DNS_RESOLUTION_UNAVAILABLE', 'DNS false deve falhar com 503 DNS_RESOLUTION_UNAVAILABLE');

$throwResolver = static function (string $h, int $t): array {
    throw new RuntimeException('resolver down');
};
$throwChk = grid402_x402_guard_validate_input($noResolverBody, null, ['dns_resolver' => $throwResolver]);
assert_dns(!$throwChk['ok'] && ($throwChk['code'] ?? 0) === 503 && ($throwChk['error'] ?? '') === 'DNS_RESOLUTION_UNAVAILABLE', 'Excecao DNS deve falhar com 503 DNS_RESOLUTION_UNAVAILABLE');

// 11. Verdict BLOCK no servico direto (quando chamado com DNS inconclusivo)
$svcEmpty = grid402_service_x402_guard([
    'targetUrl' => 'https://api.fixture.test/v1/data',
    'challenge' => $baseChallenge,
    'policy' => ['requireDnsResolution' => true],
], true, ['dns_resolver' => $emptyResolver]);
assert_dns($svcEmpty['verdict'] === 'BLOCK' && ($svcEmpty['reasons'][0]['code'] ?? '') === 'DNS_RESOLUTION_EMPTY', 'Servico direto deve retornar BLOCK com DNS_RESOLUTION_EMPTY');

// 12. Regressao Fase 2D: requireDnsResolution=true sem targetUrl nem resource.url verificavel
$challengeNoResource = [
    'x402Version' => 2,
    'accepts' => $baseChallenge['accepts'],
];

// 12a. Ambas as URLs ausentes -> HTTP 400 DNS_TARGET_REQUIRED (pre-paywall) e BLOCK no servico
$bothMissingPayload = ['challenge' => $challengeNoResource, 'policy' => ['requireDnsResolution' => true]];
$bothMissingBody = json_encode($bothMissingPayload) ?: '';
$bothMissingChk = grid402_x402_guard_validate_input($bothMissingBody);
assert_dns(!$bothMissingChk['ok'] && ($bothMissingChk['code'] ?? 0) === 400 && ($bothMissingChk['error'] ?? '') === 'DNS_TARGET_REQUIRED', 'Ambas ausentes com DNS obrigatorio devem falhar com 400 DNS_TARGET_REQUIRED');
$bothMissingMcp = grid402_x402_guard_validate_input($bothMissingBody, $bothMissingPayload);
assert_dns(!$bothMissingMcp['ok'] && ($bothMissingMcp['error'] ?? '') === 'DNS_TARGET_REQUIRED', 'Caminho MCP tambem deve rejeitar antes da cobranca');
$bothMissingSvc = grid402_service_x402_guard($bothMissingPayload, true);
assert_dns($bothMissingSvc['verdict'] === 'BLOCK' && ($bothMissingSvc['reasons'][0]['code'] ?? '') === 'DNS_TARGET_REQUIRED' && ($bothMissingSvc['enrichment']['dns_status'] ?? '') === 'missing_target', 'Servico deve retornar BLOCK DNS_TARGET_REQUIRED');

// 12b. Tipos invalidos / vazio em targetUrl com DNS obrigatorio -> 400 INVALID_TARGET_URL e BLOCK
foreach ([123, ['https://a.test'], true, '   '] as $badTarget) {
    $badPayload = ['targetUrl' => $badTarget, 'challenge' => $challengeNoResource, 'policy' => ['requireDnsResolution' => true]];
    $badBody = json_encode($badPayload) ?: '';
    $badChk = grid402_x402_guard_validate_input($badBody);
    assert_dns(!$badChk['ok'] && ($badChk['code'] ?? 0) === 400 && ($badChk['error'] ?? '') === 'INVALID_TARGET_URL', 'targetUrl invalida com DNS obrigatorio deve falhar com 400 INVALID_TARGET_URL');
    $badSvc = grid402_service_x402_guard($badPayload, true);
    assert_dns($badSvc['verdict'] === 'BLOCK' && ($badSvc['reasons'][0]['code'] ?? '') === 'INVALID_TARGET_URL', 'Servico deve bloquear targetUrl invalida com DNS obrigatorio');
}

// 12c. Apenas uma URL valida (somente targetUrl OU somente resource.url) com resolvedor publico -> ALLOW
$onlyTarget = grid402_service_x402_guard([
    'targetUrl' => 'https://api.fixture.test/v1/data',
    'challenge' => $challengeNoResource,
    'policy' => ['requireDnsResolution' => true],
], true, ['dns_resolver' => $pubResolver]);
assert_dns($onlyTarget['verdict'] === 'ALLOW' && ($onlyTarget['enrichment']['dns_checked'] ?? false) === true && ($onlyTarget['enrichment']['dns_status'] ?? '') === 'public', 'Somente targetUrl valida com DNS publico deve retornar ALLOW');

$onlyResource = grid402_service_x402_guard([
    'challenge' => $baseChallenge,
    'policy' => ['requireDnsResolution' => true],
], true, ['dns_resolver' => $pubResolver]);
assert_dns($onlyResource['verdict'] === 'ALLOW' && ($onlyResource['enrichment']['dns_checked'] ?? false) === true && ($onlyResource['enrichment']['dns_status'] ?? '') === 'public', 'Somente resource.url valida com DNS publico deve retornar ALLOW');

// 12d. IP publico literal com DNS obrigatorio e sem resolvedor -> ALLOW com dns_checked=false, dns_status=ip_literal
$ipLiteralPayload = [
    'targetUrl' => 'https://93.184.216.34/v1/data',
    'challenge' => $challengeNoResource,
    'policy' => ['requireDnsResolution' => true],
];
$ipLitChk = grid402_x402_guard_validate_input(json_encode($ipLiteralPayload) ?: '');
assert_dns($ipLitChk['ok'], 'IP publico literal deve passar pre-validacao mesmo sem resolvedor DNS');
$ipLitSvc = grid402_service_x402_guard($ipLiteralPayload, true);
assert_dns($ipLitSvc['verdict'] === 'ALLOW' && ($ipLitSvc['enrichment']['dns_checked'] ?? null) === false && ($ipLitSvc['enrichment']['dns_status'] ?? '') === 'ip_literal', 'IP publico literal nao deve alegar consulta DNS');

// 12e. Modo estatico legado (requireDnsResolution ausente) sem URLs -> preserva compatibilidade
$legacyChk = grid402_x402_guard_validate_input(json_encode(['challenge' => $challengeNoResource]) ?: '');
assert_dns($legacyChk['ok'], 'Modo estatico legado sem URLs deve preservar ok=true');
$legacySvc = grid402_service_x402_guard(['challenge' => $challengeNoResource], true);
assert_dns($legacySvc['verdict'] === 'ALLOW' && ($legacySvc['enrichment']['dns_checked'] ?? null) === false && ($legacySvc['enrichment']['dns_status'] ?? '') === 'not_requested_static_only', 'Modo estatico legado deve retornar ALLOW sem alegar DNS');

echo "OK: {$passed} assercoes deterministicas de DNS/anti-SSRF passaram (zero rede externa)!\n";
