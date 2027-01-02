<?php
/**
 * Testes offline — Bônus de 50% na 1ª recarga + Cupons de criadores (Zero-DB & Zero-PII)
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

$tmpDir = sys_get_temp_dir() . '/grid402_h1_promo_' . bin2hex(random_bytes(5));
@mkdir($tmpDir, 0700, true);
putenv('GRID402_STORAGE_DIR=' . $tmpDir);
putenv('GRID402_FILE_FIRST_TOPUP_PROMO=' . $tmpDir . '/first_topup_promo.json');
putenv('GRID402_FILE_PASSES=' . $tmpDir . '/session_passes.json');
putenv('GRID402_FILE_MP_ORDERS=' . $tmpDir . '/mp_orders.json');
putenv('GRID402_DISABLE_TELEGRAM=1');

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/first_topup_promo.php';
require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/stripe.php';

$pass = 0;
$fail = 0;
function ok(bool $c, string $m): void {
    global $pass, $fail;
    if ($c) { $pass++; echo "[PASS] {$m}\n"; } else { $fail++; echo "[FAIL] {$m}\n"; }
}

$GLOBALS['grid402_first_topup_enabled_override'] = true;
$GLOBALS['grid402_first_topup_coupons_override'] = [
    'CRIADOR50' => ['partner' => 'criador_br', 'max_claims' => 2, 'enabled' => true],
    'UMSO' => ['partner' => 'scarce', 'max_claims' => 1, 'enabled' => true],
];

// 1. Matemática de bônus exata (sem dupla multiplicação)
$expected = [
    'micro' => [50, 25, 75],
    'starter' => [400, 200, 600],
    'pro' => [1200, 600, 1800],
    'fleet' => [6000, 3000, 9000],
    'starter_usd' => [1000, 500, 1500],
];
foreach ($expected as $tier => [$base, $bonus, $total]) {
    $prev = grid402_first_topup_preview($tier, 'criador50');
    ok(!empty($prev['eligible']) && $prev['base_credits'] === $base && $prev['bonus_credits'] === $bonus && $prev['total_credits'] === $total,
        "preview {$tier}: {$base}+{$bonus}={$total}");
}

// 2. Exclusões obrigatórias
ok(empty(grid402_first_topup_preview('finance_pack', 'CRIADOR50')['eligible']), 'finance_pack excluded');
ok(empty(grid402_first_topup_preview('pro_monthly_usd', 'CRIADOR50')['eligible']), 'pro_monthly_usd excluded');
ok(empty(grid402_first_topup_preview('fleet_monthly_usd', 'CRIADOR50')['eligible']), 'fleet_monthly_usd excluded');
ok(empty(grid402_first_topup_preview('starter', 'CRIADOR50', 'pass_g402_existing_123')['eligible']), 'topup_token excluded');

// 3. Reserva + Zero-PII + Anti-abuso por email_hmac e ip_hmac
$r1 = grid402_first_topup_reserve('ord_1', 'starter', 'CRIADOR50', 'Dev@Empresa.COM.BR', '', '203.0.113.10');
ok(!empty($r1['applied']) && $r1['bonus_credits'] === 200 && $r1['total_credits'] === 600, 'reserve #1 starter 600 cr');

$rawJson = (string) file_get_contents($tmpDir . '/first_topup_promo.json');
ok(!str_contains($rawJson, 'dev@empresa.com.br') && !str_contains($rawJson, 'Dev@Empresa') && !str_contains($rawJson, '203.0.113.10'),
    'Zero-PII: no raw email or IP stored on disk');

$rDupEmail = grid402_first_topup_reserve('ord_2', 'pro', 'CRIADOR50', 'dev@empresa.com.br', '', '198.51.100.99');
ok(empty($rDupEmail['applied']) && ($rDupEmail['reason'] ?? '') === 'first_topup_already_used', 'duplicate email blocked even from new IP');

$rDupIp = grid402_first_topup_reserve('ord_3', 'pro', 'CRIADOR50', 'outro@empresa.com.br', '', '203.0.113.10');
ok(empty($rDupIp['applied']) && ($rDupIp['reason'] ?? '') === 'first_topup_already_used', 'duplicate IP blocked even with new email');

// 4. Teto global (UMSO max_claims = 1) + liberação
$u1 = grid402_first_topup_reserve('ord_u1', 'micro', 'UMSO', 'a@test.com', '', '192.0.2.1');
$u2 = grid402_first_topup_reserve('ord_u2', 'micro', 'UMSO', 'b@test.com', '', '192.0.2.2');
ok(!empty($u1['applied']) && empty($u2['applied']) && ($u2['reason'] ?? '') === 'coupon_exhausted', 'global max_claims=1 enforced');
grid402_first_topup_release('ord_u1');
$u3 = grid402_first_topup_reserve('ord_u3', 'micro', 'UMSO', 'b@test.com', '', '192.0.2.2');
ok(!empty($u3['applied']), 'release frees global cap');

// 5. Efetivação idempotente
$red1 = grid402_first_topup_redeem('ord_1');
$red2 = grid402_first_topup_redeem('ord_1');
ok(!empty($red1['ok']) && empty($red1['idempotent']) && !empty($red2['ok']) && !empty($red2['idempotent']), 'redeem idempotent on duplicate webhook');

// 6. Integração ponta a ponta com Mercado Pago Pix sandbox
$GLOBALS['grid402_mp_sandbox_override'] = true;
$pix = grid402_mp_create_pix('pro', 'novo@cliente.com.br', '', 'pass', false, false, 'CRIADOR50');
ok(!empty($pix['ok']) && !empty($pix['promo_applied']) && (int) $pix['base_credits'] === 1200 && (int) $pix['bonus_credits'] === 600 && (int) $pix['credits'] === 1800,
    'mp_create_pix applies +50% on Pro (1200 -> 1800 cr)');

// 7. Integração desativada quando flag false
$GLOBALS['grid402_first_topup_enabled_override'] = false;
ok(empty(grid402_first_topup_preview('starter', 'CRIADOR50')['eligible']), 'disabled flag blocks bonus');

// Cleanup
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $file) {
    $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
}
@rmdir($tmpDir);

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
