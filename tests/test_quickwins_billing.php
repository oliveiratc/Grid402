<?php
/**
 * Grid402 - Testes dos Quick Wins de Billing & Funil
 *
 * Valida:
 * (a) Bloqueio de top-up de finance_pack em Session Pass irrestrito (criação + webhook defensivo)
 *     e permissão em Session Pass já restrito ao finance_pack;
 * (b) Campanha MCPTRY50 evergreen (ativa após 08/12/2026 até 31/12/2027) e copy atualizada (33 tools / 31 APIs);
 * (c) Seção de cupom sempre visível em /pass mesmo sem ?promo= na URL;
 * (d) trend_analyzer.php sem números hardcoded (20/3/1 ou linkedin/post2_n8n), lendo mp_orders.json e mp_subscriptions.json reais.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

putenv('GRID402_FILE_PROMO_CLAIMS=' . $tmpDir . '/promo_claims.json');
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('UMAMI_API_CLIENT_ENDPOINT=');
putenv('UMAMI_WEBSITE_ID=');

if (!defined('GRID402_TRENDS_HISTORY_FILE')) {
    define('GRID402_TRENDS_HISTORY_FILE', $tmpDir . '/trends_history.json');
}

require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/promo_pass.php';
require_once __DIR__ . '/../public_html/services/trend_analyzer.php';

$mpOrdersFile = grid402_mp_orders_file();
$mpSubsFile = defined('GRID402_FILE_MP_SUBSCRIPTIONS')
    ? (string) GRID402_FILE_MP_SUBSCRIPTIONS
    : (rtrim((string) GRID402_PRIVATE_DIR, '/\\') . '/mp_subscriptions.json');

$GLOBALS['grid402_mp_sandbox_override'] = true;

$passed = 0;
$failed = 0;

function qw_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

echo "=== Testes Quick Wins de Billing & Funil ===\n";

// ---------------------------------------------------------------------------
// (a) Bloqueio de arbitragem do finance_pack no top-up
// ---------------------------------------------------------------------------
echo "\n[A] Bloqueio de arbitragem do finance_pack no top-up\n";

// Emite um Session Pass irrestrito (starter, 400 créditos, allowed_endpoints = [])
$unrestrictedPass = grid402_issue_session_pass('tx_unrestricted_starter_001', 2000000, false);
$unrestrictedToken = (string) ($unrestrictedPass['pass_token'] ?? '');
qw_assert($unrestrictedToken !== '', 'Session Pass irrestrito emitido para teste');

$statusBefore = grid402_get_session_pass_status($unrestrictedToken);
qw_assert(
    !empty($statusBefore['ok']) && (int) ($statusBefore['credits_remaining'] ?? 0) === 400 && empty($statusBefore['allowed_endpoints']),
    'Pass irrestrito inicia com 400 créditos e allowed_endpoints vazio'
);

// 1. Bloqueio na criação da ordem Pix (HTTP 400)
$pixBlocked = grid402_mp_create_pix('finance_pack', 'cliente@exemplo.com', $unrestrictedToken);
qw_assert(
    empty($pixBlocked['ok']) && (int) ($pixBlocked['code'] ?? 0) === 400 && ($pixBlocked['error'] ?? '') === 'IncompatibleTopupTier',
    'mp-pix bloqueia top-up de finance_pack em pass irrestrito com HTTP 400 IncompatibleTopupTier'
);

// 2. Bloqueio na criação da ordem Checkout Pro (HTTP 400)
$checkoutBlocked = grid402_mp_create_checkout_pro('finance_pack', 'cliente@exemplo.com', $unrestrictedToken);
qw_assert(
    empty($checkoutBlocked['ok']) && (int) ($checkoutBlocked['code'] ?? 0) === 400 && ($checkoutBlocked['error'] ?? '') === 'IncompatibleTopupTier',
    'mp-checkout bloqueia top-up de finance_pack em pass irrestrito com HTTP 400 IncompatibleTopupTier'
);

// 3. Bloqueio defensivo no webhook/confirmação (forjando ordem pendente em mp_orders.json)
$forgedOrderId = 'mp_ord_forged_finpack_001';
grid402_mp_with_orders(static function (array &$store) use ($forgedOrderId, $unrestrictedToken): array {
    $store['orders'][$forgedOrderId] = [
        'order_id' => $forgedOrderId,
        'tier' => 'finance_pack',
        'label' => 'Passe Financeiro & Automação',
        'amount_brl' => 29.90,
        'raw_usdc_units' => 5000000,
        'credits' => 10000,
        'ttl_days' => 365,
        'method' => 'pix',
        'status' => 'pending',
        'sandbox' => true,
        'mp_payment_id' => 'pay_forged_001',
        'mp_preference_id' => null,
        'pass_token' => null,
        'topup_token' => $unrestrictedToken,
        'topup_applied' => false,
        'created_at' => time(),
        'updated_at' => time(),
    ];
    return [true, true];
});

$finalizeBlocked = grid402_mp_finalize_approved_order($forgedOrderId, 'pay_forged_001', 29.90, true);
qw_assert(
    empty($finalizeBlocked['ok']) && (int) ($finalizeBlocked['code'] ?? 0) === 400 && ($finalizeBlocked['error'] ?? '') === 'IncompatibleTopupTier',
    'Webhook/finalização bloqueia defensivamente top-up de finance_pack em pass irrestrito'
);

$statusAfterBlocked = grid402_get_session_pass_status($unrestrictedToken);
qw_assert(
    (int) ($statusAfterBlocked['credits_remaining'] ?? 0) === 400,
    'Pass irrestrito permanece com exatamente 400 créditos (nunca recebe 10.000 créditos irrestritos)'
);

// 4. Caso legítimo: cria um finance_pack novo e faz top-up de finance_pack nele
$newFinOrder = grid402_mp_create_pix('finance_pack', 'fin@exemplo.com', '');
qw_assert(!empty($newFinOrder['ok']) && !empty($newFinOrder['order_id']), 'Criação de novo finance_pack funciona normalmente');
$newFinApproved = grid402_mp_sandbox_approve((string) $newFinOrder['order_id']);
$finToken = (string) ($newFinApproved['pass_token'] ?? '');
qw_assert(!empty($newFinApproved['ok']) && $finToken !== '', 'Emissão de novo finance_pack aprovada');

$finTopupOrder = grid402_mp_create_pix('finance_pack', 'fin@exemplo.com', $finToken);
qw_assert(
    !empty($finTopupOrder['ok']) && ($finTopupOrder['mode'] ?? '') === 'topup',
    'Top-up de finance_pack em pass já restrito ao finance_pack é permitido na criação'
);
$finTopupApproved = grid402_mp_sandbox_approve((string) ($finTopupOrder['order_id'] ?? ''));
qw_assert(
    !empty($finTopupApproved['ok']) && !empty($finTopupApproved['topup_applied']) && (int) ($finTopupApproved['credits_remaining'] ?? 0) === 20000,
    'Top-up de finance_pack em pass finance_pack credita corretamente (10.000 -> 20.000)'
);

// ---------------------------------------------------------------------------
// (b) MCPTRY50 desativado por padrão (e reativável via GRID402_PROMO_MCPTRY50_ENABLED=true)
// ---------------------------------------------------------------------------
echo "\n[B] Campanha MCPTRY50 desativada por padrão + copy atualizada\n";

$afterOldEnd = strtotime('2026-12-15T12:00:00Z');
$promoDefault = grid402_promo_get_status('MCPTRY50', $afterOldEnd);
qw_assert(
    !empty($promoDefault['ok']) && empty($promoDefault['campaign']['active']),
    'MCPTRY50 vem desativado por padrão (active=false)'
);
$claimDefault = grid402_promo_claim_pass('MCPTRY50', '198.51.100.99', $afterOldEnd);
qw_assert(
    empty($claimDefault['ok'])
    && (int) ($claimDefault['code'] ?? 0) === 410
    && ($claimDefault['error'] ?? '') === 'PromoDisabled',
    'Tentativa de resgate de MCPTRY50 desativado retorna HTTP 410 PromoDisabled'
);

putenv('GRID402_PROMO_MCPTRY50_ENABLED=true');
$promoAfterOld = grid402_promo_get_status('MCPTRY50', $afterOldEnd);
qw_assert(
    !empty($promoAfterOld['ok'])
    && !empty($promoAfterOld['campaign']['active'])
    && empty($promoAfterOld['campaign']['expired'])
    && ($promoAfterOld['campaign']['ends_at'] ?? '') === '2027-12-31T23:59:59Z',
    'Quando reativado via env, MCPTRY50 permanece ativo em 15/12/2026 com ends_at 2027-12-31T23:59:59Z'
);

$desc = (string) ($promoAfterOld['campaign']['description'] ?? '');
qw_assert(
    str_contains($desc, '34 tools / 32 APIs') && !str_contains($desc, '27 tools'),
    'Copy de MCPTRY50 atualizada para "34 tools / 32 APIs" (sem "27 tools")'
);

$afterNewEnd = strtotime('2028-01-01T00:00:01Z');
$promoExpired = grid402_promo_get_status('MCPTRY50', $afterNewEnd);
qw_assert(
    !empty($promoExpired['ok']) && empty($promoExpired['campaign']['active']) && !empty($promoExpired['campaign']['expired']),
    'MCPTRY50 expira corretamente após 2027-12-31T23:59:59Z'
);
putenv('GRID402_PROMO_MCPTRY50_ENABLED');

// ---------------------------------------------------------------------------
// (c) /pass NÃO exibe caixa promocional nem MCPTRY50 quando campanha está desativada
// ---------------------------------------------------------------------------
echo "\n[C] /pass oculta seção promocional quando campanha está desativada\n";

$_GET = [];
ob_start();
require __DIR__ . '/../public_html/pass.php';
$passHtmlNoPromo = (string) ob_get_clean();
qw_assert(
    !str_contains($passHtmlNoPromo, 'id="promo-claim-section"')
    && !str_contains($passHtmlNoPromo, 'MCPTRY50'),
    'Renderização real de /pass sem campanha ativa não exibe #promo-claim-section nem MCPTRY50'
);

// ---------------------------------------------------------------------------
// (d) trend_analyzer.php sem hardcoded (20/3/1 e linkedin/post2_n8n)
// ---------------------------------------------------------------------------
echo "\n[D] trend_analyzer.php sem valores hardcoded e lendo dados reais\n";

// Limpa arquivos de pedidos/assinaturas para testar estado sem dados (unavailable)
@unlink($mpOrdersFile);
@unlink($mpSubsFile);

$umamiEmpty = grid402_fetch_umami_stats('2026-12-15');
$funnelEmpty = $umamiEmpty['funnel'] ?? [];
qw_assert(
    ($funnelEmpty['source'] ?? '') === 'unavailable'
    && (int) ($funnelEmpty['orders_created'] ?? -1) === 0
    && (int) ($funnelEmpty['orders_approved'] ?? -1) === 0
    && !isset($funnelEmpty['home'])
    && ($umamiEmpty['utm'] ?? null) === null,
    'Sem arquivos de pedidos, trend_analyzer retorna source=unavailable, zeros honestos e utm=null (sem 20/3/1 nem linkedin/post2_n8n)'
);

// Popula mp_orders.json (2 reais aprovadas, 1 real pendente, 1 sandbox ignorada) e mp_subscriptions.json (1 ativa, 1 cancelada, 1 sandbox)
file_put_contents($mpOrdersFile, json_encode([
    'orders' => [
        'ord_1' => ['status' => 'approved', 'amount_brl' => 12.00, 'sandbox' => false],
        'ord_2' => ['status' => 'approved', 'amount_brl' => 29.00, 'sandbox' => false],
        'ord_3' => ['status' => 'pending', 'amount_brl' => 4.90, 'sandbox' => false],
        'ord_sbx' => ['status' => 'approved', 'amount_brl' => 115.00, 'sandbox' => true],
    ],
]));
file_put_contents($mpSubsFile, json_encode([
    'subscriptions' => [
        'sub_1' => ['status' => 'authorized', 'amount_brl' => 29.00, 'sandbox' => false],
        'sub_2' => ['status' => 'cancelled', 'amount_brl' => 99.00, 'sandbox' => false],
        'sub_sbx' => ['status' => 'authorized', 'amount_brl' => 99.00, 'sandbox' => true],
    ],
]));

$umamiReal = grid402_fetch_umami_stats('2026-12-15');
$funnelReal = $umamiReal['funnel'] ?? [];
qw_assert(
    ($funnelReal['source'] ?? '') === 'real_orders'
    && (int) ($funnelReal['orders_created'] ?? -1) === 3
    && (int) ($funnelReal['orders_approved'] ?? -1) === 2
    && (int) ($funnelReal['orders_pending'] ?? -1) === 1
    && abs((float) ($funnelReal['approved_revenue_brl'] ?? 0) - 41.00) < 0.01
    && (int) ($funnelReal['subscriptions_active'] ?? -1) === 1
    && abs((float) ($funnelReal['mrr_brl'] ?? 0) - 29.00) < 0.01,
    'Com mp_orders.json e mp_subscriptions.json reais, trend_analyzer calcula funil e MRR reais ignorando sandbox'
);

$snapshot = grid402_generate_trend_snapshot('2026-12-15', true);
$snapshotJson = (string) json_encode($snapshot);
qw_assert(
    !str_contains($snapshotJson, 'post2_n8n')
    && !str_contains($snapshotJson, '"linkedin"')
    && ($snapshot['funnel']['source'] ?? '') === 'real_orders'
    && (int) ($snapshot['funnel']['orders_approved'] ?? -1) === 2,
    'Snapshot de tendências não contém strings hardcoded antigas (linkedin/post2_n8n) e expõe funil real'
);

echo "\nResultado: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
