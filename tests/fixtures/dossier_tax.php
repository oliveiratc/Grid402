<?php

declare(strict_types=1);

$fixture = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$mode = $fixture['mode'] ?? 'live';
$sandbox = $mode === 'sandbox';
$cnpj = $sandbox ? '11111111000191' : '00000000000191';
$storage = getcwd() . '/storage';
mkdir($storage);
putenv('GRID402_STORAGE_DIR=' . $storage);

require getcwd() . '/services/dossier.php';

$provider = $fixture['provider'] ?? 'brasilapi.com.br';
$payload = $fixture['payload'] ?? ['opcao_pelo_simples' => false, 'opcao_pelo_mei' => false];
$available = $mode !== 'sandbox' && $mode !== 'unavailable';
$company = ['razao_social' => 'Empresa sintética', 'situacao_cadastral' => 'ATIVA', 'capital_social' => 1000];
$hosts = [];
$GLOBALS['grid402_cnpj_http_transport'] = static function (string $url) use (&$hosts, &$available, &$payload, $provider, $company): array {
    $host = parse_url($url, PHP_URL_HOST);
    $hosts[] = $host;
    $ok = $available && $host === $provider;
    return ['http_code' => $ok ? 200 : 503, 'data' => $ok ? $company + $payload : null];
};
$GLOBALS['grid402_compliance_http_transport'] = static fn(): array => [
    'ok' => true, 'status' => 200, 'data' => [], 'error' => null,
];

$paths = [];
foreach (['cnpj', 'simples', 'dossier'] as $service) {
    $paths[$service] = "$storage/{$service}_{$cnpj}.json";
}
$legacyTax = ['opcao_pelo_simples' => false, 'opcao_pelo_mei' => false, 'regime_resumido' => 'NAO_OPTANTE'];
if ($mode === 'legacy_cnpj') {
    grid402_atomic_write($paths['cnpj'], $company + $legacyTax + [
        'cnpj' => $cnpj, 'success' => true, 'schema_version' => 2,
    ]);
} elseif ($mode === 'legacy_simples') {
    grid402_atomic_write($paths['simples'], [
        'cnpj' => $cnpj, 'success' => true, 'schema_version' => 2,
        'optante_simples' => false, 'optante_simei' => false, 'situacao_atual' => 'NAO_OPTANTE',
    ]);
} elseif ($mode === 'legacy_dossier') {
    grid402_atomic_write($paths['dossier'], [
        'cnpj_raw' => $cnpj, 'success' => true, 'schema_version' => 2, 'company' => $company,
        'verdict' => ['status' => 'APPROVED', 'score' => 100], 'tax_regime' => $legacyTax,
    ]);
}

$initial = grid402_service_dossier($cnpj, false, $sandbox);
$outage = $recovered = $cached = null;
$saved = [];
foreach ($paths as $service => $path) {
    $saved[$service] = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : null;
}

$retryHosts = [];
$storedDuringFailure = null;
if ($mode === 'new_cache') {
    $available = false;
    $hosts = [];
    $cached = grid402_service_dossier($cnpj);
    $retryHosts = $hosts;
} elseif ($mode === 'recover') {
    // Expire the synthetic cadastral cache into its stale-if-error window.
    touch($paths['cnpj'], time() - 8 * 86400);
    unlink($paths['simples']);
    unlink($paths['dossier']);
    $available = false;
    $outage = grid402_service_dossier($cnpj);
    $storedDuringFailure = [is_file($paths['simples']), is_file($paths['dossier'])];

    $available = true;
    $hosts = [];
    $payload = ['opcao_pelo_simples' => true, 'opcao_pelo_mei' => null];
    $recovered = grid402_service_dossier($cnpj);
    $retryHosts = $hosts;
}

echo json_encode([
    'initial' => $initial, 'cached' => $cached, 'outage' => $outage, 'recovered' => $recovered,
    'saved' => $saved, 'retry_hosts' => $retryHosts, 'stored_during_failure' => $storedDuringFailure,
], JSON_THROW_ON_ERROR);
