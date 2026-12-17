<?php
declare(strict_types=1);

if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403);
    exit;
}

$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path): array {
    if ($method !== 'POST' || $path !== '/v1/payments') {
        throw new RuntimeException('Unexpected provider request');
    }
    $payment = [
        'id' => 93837123,
        'status' => 'pending',
        'date_of_expiration' => gmdate('c', time() + 1800),
        'point_of_interaction' => ['transaction_data' => [
            'qr_code' => 'SYNTHETIC_NO_PAYMENT',
            'qr_code_base64' => base64_encode('SYNTHETIC_NO_QR'),
            'ticket_url' => 'https://example.invalid/synthetic',
        ]],
    ];
    $mode = $_SERVER['HTTP_X_FIXTURE_MODE'] ?? getenv('GRID402_FIXTURE_LIVE_MODE');
    if ($mode !== 'unknown') {
        $payment['live_mode'] = $mode === 'invalid' ? 'unknown' : $mode !== 'false';
    }
    return ['status' => 201, 'data' => $payment, 'error' => ''];
};

if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/__pix_coverage_fixture') {
    define('GRID402_ADMIN_LIBRARY_ONLY', true);
    require dirname(__DIR__, 2) . '/public_html/admin.php';
    $funnel = grid402_trend_pass_pix_funnel(grid402_mp_orders_file(), time());
    $html = grid402_admin_render_pass_pix_funnel($funnel);
    $today = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
    $label = substr($today, 8, 2) . '/' . substr($today, 5, 2);
    preg_match('~<tr><td>' . preg_quote($label, '~') . '(?:[^<]*)</td><td>([^<]+)</td>~', $html, $row);
    header('Content-Type: application/json');
    echo json_encode([
        'coverage' => $funnel['coverage_brt'] !== null,
        'generated' => $funnel['days'][$today]['open']['generated'] ?? null,
        'today_display' => $row[1] ?? null,
        'v2_coverage' => $funnel['v2_coverage_brt'] !== null,
        'v2_today' => $funnel['v2_days'][$today],
        'v2_previous_day' => $funnel['v2_days'][(new DateTimeImmutable($today, new DateTimeZone('America/Sao_Paulo')))->modify('-1 day')->format('Y-m-d')],
        'v2_partial_day' => $funnel['v2_partial_day'],
        'v2_partial_label' => str_contains($html, 'Parcial desde ' . $funnel['v2_partial_from']),
    ], JSON_THROW_ON_ERROR);
    return true;
}

return require dirname(__DIR__, 2) . '/public_html/router.php';
