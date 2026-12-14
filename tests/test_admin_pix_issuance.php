<?php
declare(strict_types=1);
require_once __DIR__ . '/../public_html/services/admin_pix_issuance.php';

$dir = sys_get_temp_dir() . '/grid402_pix_issuance_' . bin2hex(random_bytes(6));
mkdir($dir);
$ordersFile = $dir . '/orders.json';
$passesFile = $dir . '/passes.json';
$order = ['order_id' => 'mp_ord_synthetic_1234', 'method' => 'pix', 'status' => 'approved', 'sandbox' => false,
    'mp_payment_id' => 'payment-synthetic', 'tier' => 'micro', 'credits' => 50];
$opening = ['endpoint' => 'mercadopago_pix', 'outcome' => 'topup', 'credits_debited' => 0,
    'credits_credited' => 50, 'credits_after' => 50];
$pass = ['tx_hash' => 'mp_pay_payment-synthetic', 'credits_total' => 450, 'credits_remaining' => 412,
    'topup_refs' => ['mp_order_recharge' => ['credits' => 400]], 'opening_statement' => $opening,
    'pass_token' => 'SECRET_SYNTHETIC'];
$write = static function (array $orders, ?array $passes) use ($ordersFile, $passesFile): void {
    file_put_contents($ordersFile, json_encode(['orders' => $orders]));
    if ($passes === null) { @unlink($passesFile); return; }
    file_put_contents($passesFile, json_encode($passes));
};
$check = static function (string $expected, ?int $count, ?int $credits) use ($ordersFile, $passesFile): void {
    $rows = grid402_admin_pix_issuance_rows($ordersFile, $passesFile);
    if (count($rows) !== 1 || $rows[0]['state'] !== $expected || $rows[0]['passes'] !== $count || $rows[0]['original'] !== $credits) {
        throw new RuntimeException('Unexpected result: ' . json_encode($rows));
    }
    $html = grid402_admin_render_pix_issuance($rows);
    if (str_contains($html, 'SECRET_SYNTHETIC') || str_contains($html, 'payment-synthetic') || str_contains($html, 'mp_ord_synthetic_1234')) {
        throw new RuntimeException('Sensitive identifier leaked');
    }
};
try {
    $write(['order' => $order], ['a' => $pass]);
    $check('Emissão confirmada', 1, 50);
    $write(['order' => $order], ['a' => array_diff_key($pass, ['opening_statement' => true])]);
    $check('Vínculo localizado', 1, null);
    $write(['order' => $order], []);
    $check('Nenhum passe localizado', 0, null);
    $write(['order' => $order], ['a' => $pass, 'b' => $pass]);
    $check('Divergência', 2, null);
    $write(['order' => $order], ['a' => array_replace($pass, ['opening_statement' => array_replace($opening, ['credits_credited' => 49, 'credits_after' => 49])])]);
    $check('Divergência', 1, 49);
    $write(['order' => $order], ['a' => array_replace($pass, ['credits_total' => 49])]);
    $check('Emissão confirmada', 1, 50);
    $write(['order' => array_replace($order, ['mp_payment_id' => null])], ['a' => $pass]);
    $check('N/D', null, null);
    $write(['order' => $order], null);
    $check('N/D', null, null);
    $write(['recharge' => array_replace($order, ['topup_token' => 'SECRET_SYNTHETIC', 'topup_applied' => true])], ['a' => $pass]);
    if (grid402_admin_pix_issuance_rows($ordersFile, $passesFile) !== []) {
        throw new RuntimeException('Recharge order was treated as new issuance');
    }
    // Rendering is reached only after the existing admin login branch exits.
    $adminSource = file_get_contents(__DIR__ . '/../public_html/admin.php');
    $loginGuard = strpos($adminSource, 'if (!$isLoggedIn) {', strpos($adminSource, '// Se não estiver logado'));
    $panelCall = strpos($adminSource, 'grid402_admin_render_pix_issuance(grid402_admin_pix_issuance_rows(');
    if ($loginGuard === false || $panelCall === false || $panelCall < $loginGuard || !str_contains(substr($adminSource, $loginGuard, $panelCall - $loginGuard), 'exit;')) {
        throw new RuntimeException('Panel is not behind the admin login branch');
    }
    echo "admin Pix issuance fixtures: OK\n";
} finally {
    @unlink($ordersFile); @unlink($passesFile); @rmdir($dir);
}
