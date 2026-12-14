<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers_server.php';

$dir = sys_get_temp_dir() . '/grid402_pix_http_' . bin2hex(random_bytes(6));
mkdir($dir);
$orders = $dir . '/mp_orders.json';
$passes = $dir . '/session_passes.json';
$cookie = $dir . '/cookie.txt';
$ref = 'mp_ord_synthetic_1234';
$payment = 'synthetic-payment-42';
$credential = 'SECRET_SYNTHETIC_PASS';
file_put_contents($orders, json_encode(['orders' => ['one' => [
    'order_id' => $ref, 'method' => 'pix', 'status' => 'approved', 'sandbox' => false,
    'mp_payment_id' => $payment, 'tier' => 'micro', 'credits' => 50,
]]]));
file_put_contents($passes, json_encode(['pass-one' => [
    'tx_hash' => 'mp_pay_' . $payment, 'credits_total' => 450,
    'credits_remaining' => 413, 'pass_token' => $credential,
    'opening_statement' => ['endpoint' => 'mercadopago_pix', 'outcome' => 'topup',
        'credits_debited' => 0, 'credits_credited' => 50, 'credits_after' => 50],
]]));
file_put_contents($dir . '/wallet_balance_cache.json', json_encode([
    'cached_at' => time(), 'usdc_balance' => 0, 'eth_balance' => 0, 'rpc_operational' => true,
]));

$request = static function (string $url, ?array $post = null) use ($cookie): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    if (!is_string($raw)) throw new RuntimeException('HTTP request failed');
    return ['code' => $code, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize)];
};
$assert = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$server = null;
try {
    $server = grid402_start_server(['docroot' => __DIR__ . '/../public_html',
        'router' => __DIR__ . '/../public_html/router.php', 'probe' => '/admin',
        'env' => ['GRID402_STORAGE_DIR' => $dir, 'GRID402_DISABLE_TELEGRAM' => '1']]);
    $url = $server['base_url'] . '/admin';
    $anonymous = $request($url);
    $assert($anonymous['code'] === 200 && str_contains($anonymous['body'], 'Configurar Acesso'), 'Anonymous setup page missing');
    foreach (['pix-issuance-panel', $ref, $payment, $credential, 'mp_ord…1234'] as $secret) {
        $assert(!str_contains($anonymous['body'], $secret), 'Anonymous body leaked fixture');
    }
    preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/', $anonymous['body'], $match);
    $assert(isset($match[1]), 'CSRF token missing');
    $setup = $request($url, ['username' => 'synthetic_admin', 'password' => 'Synthetic#Password42',
        'password_confirm' => 'Synthetic#Password42', 'csrf_token' => $match[1]]);
    $assert($setup['code'] === 302, 'Normal setup did not establish session');
    $dashboard = $request($url);
    $assert($dashboard['code'] === 200 && str_contains($dashboard['body'], 'pix-issuance-panel'), 'Authenticated panel missing');
    foreach (['mp_ord…1234', 'micro', 'Emissão confirmada', '>50<', '>1<'] as $wanted) {
        $assert(str_contains($dashboard['body'], $wanted), 'Authenticated result missing: ' . $wanted);
    }
    foreach ([$ref, $payment, $credential] as $secret) {
        $assert(!str_contains($dashboard['body'], $secret), 'Authenticated body leaked identifier');
    }
    file_put_contents($passes, json_encode(['pass-one' => [
        'tx_hash' => 'mp_pay_' . $payment, 'credits_total' => 450,
        'credits_remaining' => 413, 'pass_token' => $credential,
    ]]));
    $withoutOpening = $request($url);
    $assert($withoutOpening['code'] === 200 && str_contains($withoutOpening['body'], 'Vínculo localizado')
        && preg_match('/<td>micro<\/td><td>50<\/td><td>N\/D<\/td><td>1<\/td><td>Vínculo localizado<\/td>/', $withoutOpening['body']) === 1,
        'Recharge without opening evidence must show linked pass and unknown original credits');
    file_put_contents($passes, '{invalid');
    $invalid = $request($url);
    $assert($invalid['code'] === 200 && str_contains($invalid['body'], 'pix-issuance-panel') && str_contains($invalid['body'], '>N/D<'), 'Invalid source not N/D');
    file_put_contents($passes, '{}');
    $empty = $request($url);
    $assert($empty['code'] === 200 && str_contains($empty['body'], 'Nenhum passe localizado'), 'Empty valid source not identified');
    echo "admin Pix HTTP: anonymous, authenticated, invalid and empty source OK\n";
} finally {
    if ($server !== null) grid402_stop_server($server);
    foreach (glob($dir . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
    @rmdir($dir);
}
