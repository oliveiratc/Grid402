<?php
declare(strict_types=1);

require __DIR__ . '/helpers_server.php';

$cases = [
    ['pass', 'pass', '/pass', false, true, true],
    ['pass_slash', 'pass', '/pass/', false, true, true],
    ['no_referer', 'pass', null, false, true, true],
    ['playground', 'playground_429', '/pass', false, true, false],
    ['dossie', 'dossie_kyb', '/pass', false, true, false],
    ['lote', 'lote_cnpj', '/pass', false, true, false],
    ['no_source', null, '/pass', false, true, false],
    ['sandbox', 'pass', '/pass', true, true, false],
    ['provider_qa', 'pass', '/pass', false, false, false],
    ['provider_unknown', 'pass', '/pass', false, null, false],
    ['provider_invalid', 'pass', '/pass', false, 'invalid', false],
];
$root = sys_get_temp_dir() . '/grid402_pix_coverage_' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);

foreach ($cases as [$name, $source, $refererPath, $sandbox, $liveMode, $measured]) {
    $storage = $root . '/' . $name;
    mkdir($storage, 0700);
    $server = grid402_start_server([
        'docroot' => __DIR__ . '/../public_html',
        'router' => __DIR__ . '/fixtures/pass_pix_coverage_router.php',
        'probe' => '/__pix_coverage_fixture',
        'env' => [
            'GRID402_STORAGE_DIR' => $storage,
            'GRID402_MP_SANDBOX' => $sandbox ? 'true' : 'false',
            'GRID402_MP_ACCESS_TOKEN' => '',
            'GRID402_MP_FALLBACK_PAYER_EMAIL' => '',
            'GRID402_DISABLE_TELEGRAM' => '1',
            'GRID402_FIXTURE_LIVE_MODE' => $liveMode === null ? 'unknown' : (is_string($liveMode) ? $liveMode : ($liveMode ? 'true' : 'false')),
        ],
    ]);
    try {
        $headers = ['Content-Type: application/json'];
        if ($refererPath !== null) {
            $headers[] = 'Referer: ' . $server['base_url'] . $refererPath;
        }
        $body = ['tier' => 'micro'];
        if ($source !== null) {
            $body['source'] = $source;
        }
        $request = static function (array $extraHeaders = []) use ($server, $headers, $body): array {
            $mergedHeaders = array_merge($headers, $extraHeaders);
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $mergedHeaders),
                'content' => json_encode($body, JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
                'timeout' => 8,
            ]]);
            $response = file_get_contents($server['base_url'] . '/api/v1/pass/mp-pix', false, $context);
            return is_string($response) ? (json_decode($response, true) ?: []) : [];
        };
        $first = $request();
        $againHeaders = !empty($first['claim_secret']) ? ['X-Grid402-Claim: ' . (string) $first['claim_secret']] : [];
        $again = $name === 'pass' ? $request($againHeaders) : null;
        $auditRaw = file_get_contents($server['base_url'] . '/__pix_coverage_fixture');
        $audit = is_string($auditRaw) ? json_decode($auditRaw, true) : null;
        $ordersRaw = file_get_contents($storage . '/mp_orders.json');
        $disk = is_string($ordersRaw) ? json_decode($ordersRaw, true) : null;
        $orders = $disk['orders'] ?? [];
        $order = is_array($orders) ? reset($orders) : null;
        $passed = ($first['ok'] ?? false) === true && count($orders) === 1
            && ($order['source'] ?? null) === ($source ?? 'direct')
            && isset($order['pix_measurement_ref']) === $measured
            && is_int($disk['pix_measurement_started_at'] ?? null) === $measured
            && ($audit['coverage'] ?? null) === $measured
            && ($audit['generated'] ?? null) === ($measured ? 1 : null)
            && ($audit['today_display'] ?? null) === ($measured ? 'Ainda no prazo' : 'Sem cobertura');
        $classifiable = $source === 'pass' && !$sandbox;
        $class = $classifiable ? ($liveMode === true ? 'confirmed' : ($liveMode === false ? null : 'unclassified')) : null;
        $passed = $passed && ($order['pix_measurement_class'] ?? null) === $class
            && is_int($disk['pix_measurement_v2_started_at'] ?? null) === $classifiable
            && ($audit['v2_coverage'] ?? null) === $classifiable
            && ($audit['v2_today'] ?? null) === ($classifiable
                ? ['confirmed' => $class === 'confirmed' ? 1 : 0, 'unclassified' => $class === 'unclassified' ? 1 : 0]
                : null)
            && is_array($audit) && array_key_exists('v2_previous_day', $audit) && $audit['v2_previous_day'] === null
            && ($audit['v2_partial_day'] ?? null) === ($classifiable
                ? (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d') : null);
        if ($again !== null) {
            $passed = $passed && ($again['reused'] ?? false) === true
                && ($again['order_id'] ?? null) === ($first['order_id'] ?? null);
        }
        if (!$passed) {
            throw new RuntimeException("Coverage assertion failed: {$name}");
        }
        echo "PASS {$name}\n";
    } finally {
        grid402_stop_server($server);
    }
}

$storage = $root . '/mixed';
mkdir($storage, 0700);
$server = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/fixtures/pass_pix_coverage_router.php',
    'probe' => '/__pix_coverage_fixture',
    'env' => [
        'GRID402_STORAGE_DIR' => $storage,
        'GRID402_MP_SANDBOX' => 'false',
        'GRID402_MP_ACCESS_TOKEN' => '',
        'GRID402_DISABLE_TELEGRAM' => '1',
    ],
]);
try {
    foreach ([['micro', 'true'], ['starter', 'unknown'], ['pro', 'false']] as [$tier, $mode]) {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-Fixture-Mode: {$mode}",
            'content' => json_encode(['tier' => $tier, 'source' => 'pass'], JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
        ]]);
        $raw = file_get_contents($server['base_url'] . '/api/v1/pass/mp-pix', false, $context);
        if (!is_string($raw) || (json_decode($raw, true)['ok'] ?? false) !== true) {
            throw new RuntimeException('Mixed fixture order creation failed');
        }
    }
    $audit = json_decode((string) file_get_contents($server['base_url'] . '/__pix_coverage_fixture'), true);
    $disk = json_decode((string) file_get_contents($storage . '/mp_orders.json'), true);
    if (count($disk['orders'] ?? []) !== 3 || ($audit['v2_today'] ?? null) !== ['confirmed' => 1, 'unclassified' => 1]
        || $audit['v2_previous_day'] !== null || !$audit['v2_partial_label']) {
        throw new RuntimeException('Mixed-day classification or partial coverage failed');
    }
    echo "PASS mixed_day\n";
    $legacyTime = time() - 86400;
    $disk['pix_measurement_started_at'] = $legacyTime;
    $disk['orders']['synthetic_legacy'] = [
        'source' => 'pass', 'method' => 'pix', 'sandbox' => false, 'status' => 'pending',
        'created_at' => $legacyTime, 'expires_at' => gmdate('c', time() + 3600),
        'pix_measurement_ref' => str_repeat('a', 32),
    ];
    file_put_contents($storage . '/mp_orders.json', json_encode($disk, JSON_THROW_ON_ERROR));
    $legacyAudit = json_decode((string) file_get_contents($server['base_url'] . '/__pix_coverage_fixture'), true);
    if (($legacyAudit['v2_today'] ?? null) !== ['confirmed' => 1, 'unclassified' => 1]
        || $legacyAudit['v2_previous_day'] !== null) {
        throw new RuntimeException('Legacy order was reclassified');
    }
    echo "PASS legacy_unchanged\n";
    file_put_contents($storage . '/mp_orders.json', '{invalid');
    $unavailable = json_decode((string) file_get_contents($server['base_url'] . '/__pix_coverage_fixture'), true);
    if (($unavailable['v2_coverage'] ?? null) !== false || $unavailable['v2_today'] !== null) {
        throw new RuntimeException('Invalid storage must render N/D');
    }
    echo "PASS invalid_storage_nd\n";
} finally {
    grid402_stop_server($server);
}
