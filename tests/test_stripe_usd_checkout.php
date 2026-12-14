<?php
/**
 * Grid402 - Suíte de Verificação OpenSpec: add-stripe-usd-checkout-bilingual
 *
 * Cobre todos os cenários (GIVEN/WHEN/THEN) das 4 delta specs:
 * 1. human-revenue-funnel: Checkout Stripe USD (3 tiers, statement_descriptor=GRID402, top-up compatível/bloqueio locked_limits=true, fail-safe 503),
 *    validação HMAC Stripe-Signature (válida, adulterada -> 400, expirada > 300s -> 400),
 *    idempotência em checkout.session.completed / invoice.paid / customer.subscription.deleted, e-mail bilíngue EN/PT Zero-PII.
 * 2. i18n: /pass bilíngue (#monthly-subscriptions, #stripe-usd-section, dicionário pt/en e fluxo ?stripe_session_id=).
 * 3. admin-dashboard: Funil e MRR em USD ao lado do BRL em trend_analyzer.php e admin.php (real + estado vazio).
 * 4. mcp-server: CHECKOUT_OPTIONS em mcp/tools.mjs destacando cartão USD nativo em https://grid402.online/pass.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('UMAMI_API_CLIENT_ENDPOINT=');
putenv('UMAMI_WEBSITE_ID=');

require_once __DIR__ . '/../public_html/services/mailer.php';
require_once __DIR__ . '/../public_html/services/stripe.php';

if (!defined('GRID402_ADMIN_LIBRARY_ONLY')) {
    define('GRID402_ADMIN_LIBRARY_ONLY', true);
}
require_once __DIR__ . '/../public_html/admin.php';

$passed = 0;
$failed = 0;

function suc_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

function suc_sign_stripe(string $payload, string $secret, int $timestamp): string {
    $sig = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    return 't=' . $timestamp . ',v1=' . $sig;
}

echo "=== SUITE DE VERIFICACAO: CHECKOUT STRIPE USD & /PASS BILINGUE ===\n\n";

// -----------------------------------------------------------------------------
// 1. Modo fail-safe sem chave Stripe
// -----------------------------------------------------------------------------
echo "[1/7] Testando modo fail-safe sem GRID402_STRIPE_SECRET_KEY:\n";
$GLOBALS['grid402_stripe_secret_key_override'] = '';
$GLOBALS['grid402_stripe_webhook_secret_override'] = '';
$failSafeRes = grid402_stripe_create_checkout('starter_usd', 'dev@acmecorp.io');
suc_assert(
    ($failSafeRes['ok'] ?? true) === false && (int) ($failSafeRes['code'] ?? 0) === 503,
    'Sem GRID402_STRIPE_SECRET_KEY retorna HTTP 503 limpo (StripeNotConfigured)'
);

$noWebhookSecretRes = grid402_stripe_handle_webhook(['Stripe-Signature' => 't=123,v1=abc'], '{}');
suc_assert(
    ($noWebhookSecretRes['ok'] ?? true) === false && (int) ($noWebhookSecretRes['code'] ?? 0) === 503,
    'Webhook sem GRID402_STRIPE_WEBHOOK_SECRET retorna HTTP 503 limpo'
);

// -----------------------------------------------------------------------------
// 2. Criação de checkout Stripe USD + statement_descriptor + bloqueio top-up
// -----------------------------------------------------------------------------
echo "\n[2/7] Testando criacao de checkout USD (3 tiers), statement_descriptor e bloqueio locked_limits:\n";
$GLOBALS['grid402_stripe_secret_key_override'] = 'sk_test_mock_grid402_12345';
$GLOBALS['grid402_stripe_webhook_secret_override'] = 'whsec_test_mock_grid402_67890';
$stripeApiCalls = [];

$GLOBALS['grid402_stripe_transport'] = static function (string $url, array $headers, ?string $body, string $method = 'POST') use (&$stripeApiCalls): array {
    parse_str((string) $body, $parsedBody);
    $stripeApiCalls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'params' => $parsedBody];
    $idx = count($stripeApiCalls);
    $mode = (string) ($parsedBody['mode'] ?? 'payment');
    return [
        'http_code' => 200,
        'error' => '',
        'body' => json_encode([
            'id' => 'cs_test_session_' . $idx,
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_session_' . $idx,
            'mode' => $mode,
            'livemode' => true,
        ]),
    ];
};

$starterCheckout = grid402_stripe_create_checkout('starter_usd', 'alice@acmecorp.io');
suc_assert(
    !empty($starterCheckout['ok'])
    && str_starts_with((string) ($starterCheckout['checkout_url'] ?? ''), 'https://checkout.stripe.com/')
    && (int) ($starterCheckout['amount_cents'] ?? 0) === 500
    && (int) ($starterCheckout['credits'] ?? 0) === 1000,
    'starter_usd cria checkout ($5 / 1.000 cr) com checkout_url valido'
);
$firstParams = $stripeApiCalls[0]['params'] ?? [];
suc_assert(
    ($firstParams['payment_intent_data']['statement_descriptor'] ?? '') === 'GRID402'
    && ($firstParams['line_items'][0]['price_data']['currency'] ?? '') === 'usd',
    'starter_usd envia currency=usd e payment_intent_data[statement_descriptor]=GRID402'
);

$proCheckout = grid402_stripe_create_checkout('pro_monthly_usd', 'pro@acmecorp.io');
$fleetCheckout = grid402_stripe_create_checkout('fleet_monthly_usd', 'fleet@acmecorp.io');
suc_assert(
    !empty($proCheckout['ok']) && ($proCheckout['mode'] ?? '') === 'subscription' && (int) ($proCheckout['amount_cents'] ?? 0) === 1500
    && !empty($fleetCheckout['ok']) && ($fleetCheckout['mode'] ?? '') === 'subscription' && (int) ($fleetCheckout['amount_cents'] ?? 0) === 4900,
    'pro_monthly_usd ($15/mes) e fleet_monthly_usd ($49/mes) criam sessoes subscription'
);

// Cria pass com locked_limits=true (ex: finance_pack/promo) e verifica bloqueio de top-up
$lockedPass = grid402_issue_session_pass('test_mp_locked_' . bin2hex(random_bytes(4)), 2000000, false);
$lockedToken = (string) ($lockedPass['pass_token'] ?? '');
$lockedPassId = grid402_pass_verify_token_format($lockedToken);
$spFile = GRID402_FILE_PASSES;
$spData = json_decode((string) file_get_contents($spFile), true);
if (is_array($spData) && $lockedPassId !== null && isset($spData[$lockedPassId])) {
    $spData[$lockedPassId]['tier'] = 'finance_pack';
    $spData[$lockedPassId]['locked_limits'] = true;
    $spData[$lockedPassId]['allowed_endpoints'] = ['forex', 'workdays', 'holidays', 'indicators'];
    file_put_contents($spFile, json_encode($spData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}
$blockedTopup = grid402_stripe_create_checkout('starter_usd', 'alice@acmecorp.io', $lockedToken);
suc_assert(
    ($blockedTopup['ok'] ?? true) === false && (int) ($blockedTopup['code'] ?? 0) === 400,
    'Top-up em Session Pass com locked_limits=true e bloqueado com HTTP 400'
);

// Cria pass irrestrito compativel e valida top-up aceito
$compatPass = grid402_issue_session_pass('test_compat_' . bin2hex(random_bytes(4)), 2000000, false);
$compatToken = (string) ($compatPass['pass_token'] ?? '');
$compatTopup = grid402_stripe_create_checkout('starter_usd', 'bob@acmecorp.io', $compatToken);
suc_assert(
    !empty($compatTopup['ok']) && ($compatTopup['topup_pass_token'] ?? '') === $compatToken,
    'Top-up em Session Pass compativel e aceito na criacao do checkout'
);

// -----------------------------------------------------------------------------
// 3. Validação HMAC Stripe-Signature (válida, inválida, expirada > 300s)
// -----------------------------------------------------------------------------
echo "\n[3/7] Testando validacao criptografica Stripe-Signature (HMAC-SHA256):\n";
$secret = 'whsec_test_mock_grid402_67890';
$now = time();
$dummyPayload = json_encode(['id' => 'evt_1', 'type' => 'ping', 'data' => ['object' => []]]);

$badSigRes = grid402_stripe_handle_webhook(
    ['Stripe-Signature' => 't=' . $now . ',v1=' . str_repeat('a', 64)],
    (string) $dummyPayload
);
suc_assert(($badSigRes['ok'] ?? true) === false && (int) ($badSigRes['code'] ?? 0) === 400, 'Assinatura adulterada rejeitada com HTTP 400');

$expiredSig = suc_sign_stripe((string) $dummyPayload, $secret, $now - 305);
$expiredRes = grid402_stripe_handle_webhook(['Stripe-Signature' => $expiredSig], (string) $dummyPayload);
suc_assert(($expiredRes['ok'] ?? true) === false && (int) ($expiredRes['code'] ?? 0) === 400, 'Timestamp expirado (>300s) rejeitado com HTTP 400');

// -----------------------------------------------------------------------------
// 4. Idempotência de webhook (checkout.session.completed + invoice.paid) + E-mail EN Zero-PII
// -----------------------------------------------------------------------------
echo "\n[4/7] Testando idempotencia em checkout.session.completed, invoice.paid e e-mail EN Zero-PII:\n";
$GLOBALS['grid402_resend_api_key_override'] = 're_test_stripe_key';
$sentEmails = [];
$GLOBALS['grid402_mailer_transport'] = static function (string $url, array $headers, string $body) use (&$sentEmails): array {
    $decoded = json_decode($body, true);
    $sentEmails[] = $decoded;
    return ['http_code' => 200, 'body' => '{"id":"re_msg_1"}', 'error' => ''];
};

// A) Avulso starter_usd
$starterSessionId = (string) $starterCheckout['session_id'];
$paymentEvent = json_encode([
    'id' => 'evt_pay_1',
    'type' => 'checkout.session.completed',
    'data' => [
        'object' => [
            'id' => $starterSessionId,
            'mode' => 'payment',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_1',
            'amount_total' => 500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_details' => ['email' => 'alice@acmecorp.io', 'name' => 'Alice Dev'],
            'metadata' => ['order_id' => $starterCheckout['order_id'], 'tier' => 'starter_usd'],
        ],
    ],
]);
$paySig = suc_sign_stripe((string) $paymentEvent, $secret, time());
$payWh1 = grid402_stripe_handle_webhook(['Stripe-Signature' => $paySig], (string) $paymentEvent);
$payWh2 = grid402_stripe_handle_webhook(['Stripe-Signature' => $paySig], (string) $paymentEvent);

suc_assert(
    !empty($payWh1['ok']) && (int) ($payWh1['code'] ?? 0) === 200 && !empty($payWh1['pass_token'])
    && !empty($payWh2['ok']) && (int) ($payWh2['code'] ?? 0) === 200 && ($payWh1['pass_token'] === ($payWh2['pass_token'] ?? '')),
    'checkout.session.completed emite pass unico e replay HTTP 200 e idempotente'
);
suc_assert(count($sentEmails) === 1, 'Replay do webhook nao dispara segundo e-mail (count=1)');
$starterStatement = grid402_pass_repository()->getStatement((string) ($payWh1['pass_token'] ?? ''), ['endpoint' => 'stripe_usd']);
suc_assert(
    count($starterStatement['entries'] ?? []) === 1
    && ($starterStatement['entries'][0]['credits_credited'] ?? null) === 1000,
    'Primeira compra avulsa aparece uma unica vez no extrato do passe'
);

$repo = grid402_pass_repository();
$exactFixture = $repo->issueExactPass('stripe_issuance_contract_fixture', 100, 12, 'starter_usd', 5.0, false, [
    'endpoint' => 'stripe_usd',
    'outcome' => 'topup',
]);
$exactToken = (string) $exactFixture['pass_token'];
$repo->updatePassLimits($exactToken, 20);
$usedFixture = $repo->consumePass($exactToken, 10000, 'cnpj');
$beforeExact = $repo->getPassStatus($exactToken);
$beforeStatement = $repo->getStatement($exactToken);
$retriedExact = $repo->issueExactPass('stripe_issuance_contract_fixture', 100, 12, 'starter_usd', 5.0, false, [
    'endpoint' => 'stripe_usd',
    'outcome' => 'topup',
]);
$afterExact = $repo->getPassStatus($exactToken);
suc_assert(
    !empty($usedFixture['valid']) && $beforeExact['credits_remaining'] === 98
    && $retriedExact['pass_token'] === $exactToken
    && $afterExact['credits_remaining'] === $beforeExact['credits_remaining']
    && $afterExact['daily_credit_limit'] === 20
    && $afterExact['expires_epoch'] === $beforeExact['expires_epoch']
    && $repo->getStatement($exactToken)['entries'] === $beforeStatement['entries'],
    'Repetir operacao de emissao devolve o passe existente sem alterar saldo, validade, limites ou extrato'
);

$firstEmail = $sentEmails[0] ?? [];
suc_assert(
    str_contains((string) ($firstEmail['subject'] ?? ''), 'Your Grid402 Session Pass is ready')
    && str_contains((string) ($firstEmail['html'] ?? ''), (string) $payWh1['pass_token'])
    && str_contains((string) ($firstEmail['html'] ?? ''), 'Expires at:'),
    'E-mail enviado em ingles via template email_session_pass_en.html com token emitido'
);

// Zero-PII: customer_email deve ser limpo em stripe_orders.json e ausente no log
$ordersRaw = (string) @file_get_contents(grid402_stripe_orders_file());
$logsRaw = (string) @file_get_contents($tmpDir . '/requests.jsonl');
suc_assert(
    !str_contains($ordersRaw, 'alice@acmecorp.io') && !str_contains($logsRaw, 'alice@acmecorp.io'),
    'Politica Zero-PII: customer_email limpo de stripe_orders.json apos envio e ausente nos logs'
);

// B) Top-up compativel em starter_usd
$compatSessionId = (string) $compatTopup['session_id'];
$topupEvent = json_encode([
    'id' => 'evt_topup_1',
    'type' => 'checkout.session.completed',
    'data' => [
        'object' => [
            'id' => $compatSessionId,
            'mode' => 'payment',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_topup_1',
            'amount_total' => 500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_details' => ['email' => 'bob@acmecorp.io', 'name' => 'Bob'],
            'metadata' => ['order_id' => $compatTopup['order_id'], 'tier' => 'starter_usd', 'topup_pass_token' => $compatToken],
        ],
    ],
]);
$topupSig = suc_sign_stripe((string) $topupEvent, $secret, time());
$topupWh1 = grid402_stripe_handle_webhook(['Stripe-Signature' => $topupSig], (string) $topupEvent);
$topupWh2 = grid402_stripe_handle_webhook(['Stripe-Signature' => $topupSig], (string) $topupEvent);
$compatStatus = grid402_get_session_pass_status($compatToken);
suc_assert(
    !empty($topupWh1['ok']) && !empty($topupWh2['ok']) && (int) ($compatStatus['credits_remaining'] ?? 0) === 1400,
    'Top-up starter_usd adiciona 1.000 cr (400 -> 1.400) exatamente 1 vez mesmo com replay'
);

// C) Assinatura mensal pro_monthly_usd: checkout.session.completed + invoice.paid (mesma fatura e renovacao) + deleted
$proSessionId = (string) $proCheckout['session_id'];
$subCompletedEvent = json_encode([
    'id' => 'evt_sub_1',
    'type' => 'checkout.session.completed',
    'data' => [
        'object' => [
            'id' => $proSessionId,
            'mode' => 'subscription',
            'payment_status' => 'paid',
            'subscription' => 'sub_stripe_live_001',
            'invoice' => 'in_stripe_001',
            'amount_total' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_details' => ['email' => 'pro@acmecorp.io', 'name' => 'Pro User'],
            'metadata' => ['subscription_id' => $proCheckout['subscription_id'], 'tier' => 'pro_monthly_usd'],
        ],
    ],
]);
$subSig = suc_sign_stripe((string) $subCompletedEvent, $secret, time());
$subWh1 = grid402_stripe_handle_webhook(['Stripe-Signature' => $subSig], (string) $subCompletedEvent);
$subToken = (string) ($subWh1['pass_token'] ?? '');

// invoice.paid com MESMA invoice in_stripe_001 deve ser idempotente (3.500 cr, nao 7.000)
$invSameEvent = json_encode([
    'id' => 'evt_inv_1',
    'type' => 'invoice.paid',
    'data' => [
        'object' => [
            'id' => 'in_stripe_001',
            'subscription' => 'sub_stripe_live_001',
            'amount_paid' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_email' => 'pro@acmecorp.io',
        ],
    ],
]);
$invSameSig = suc_sign_stripe((string) $invSameEvent, $secret, time());
grid402_stripe_handle_webhook(['Stripe-Signature' => $invSameSig], (string) $invSameEvent);
$subPassSt1 = grid402_get_session_pass_status($subToken);
suc_assert(
    $subToken !== '' && (int) ($subPassSt1['credits_remaining'] ?? 0) === 3500,
    'Assinatura pro_monthly_usd credita 3.500 cr e ignora invoice.paid duplicada (in_stripe_001)'
);

$subInitialStatement = grid402_pass_repository()->getStatement($subToken, ['endpoint' => 'stripe_subscription']);
suc_assert(
    count($subInitialStatement['entries'] ?? []) === 1
    && ($subInitialStatement['entries'][0]['credits_credited'] ?? null) === 3500,
    'Primeira emissao da assinatura aparece uma unica vez no extrato'
);

// Renovacao ciclo 2 (in_stripe_002) adiciona +3.500 cr (total 7.000 cr) no mesmo pass
$invCycle2Event = json_encode([
    'id' => 'evt_inv_2',
    'type' => 'invoice.paid',
    'data' => [
        'object' => [
            'id' => 'in_stripe_002',
            'subscription' => 'sub_stripe_live_001',
            'amount_paid' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_email' => 'pro@acmecorp.io',
        ],
    ],
]);
$invCycle2Sig = suc_sign_stripe((string) $invCycle2Event, $secret, time());
grid402_stripe_handle_webhook(['Stripe-Signature' => $invCycle2Sig], (string) $invCycle2Event);
$subPassSt2 = grid402_get_session_pass_status($subToken);
suc_assert(
    (int) ($subPassSt2['credits_remaining'] ?? 0) === 7000,
    'Renovacao invoice.paid (in_stripe_002) acumula +3.500 cr (total 7.000 cr) no mesmo token'
);

// Consulta GET /api/v1/pass/stripe-session-status
$statusRes = grid402_stripe_get_session_status($starterSessionId);
suc_assert(
    !empty($statusRes['ok']) && ($statusRes['status'] ?? '') === 'approved' && ($statusRes['pass_token'] ?? '') === $payWh1['pass_token'],
    'stripe-session-status devolve token emitido para tela de retorno'
);

// Cancelamento customer.subscription.deleted marca canceled sem apagar creditos
$subDelEvent = json_encode([
    'id' => 'evt_sub_del_1',
    'type' => 'customer.subscription.deleted',
    'data' => ['object' => ['id' => 'sub_stripe_live_001', 'metadata' => ['subscription_id' => $proCheckout['subscription_id']]]],
]);
$subDelSig = suc_sign_stripe((string) $subDelEvent, $secret, time());
$subDelRes = grid402_stripe_handle_webhook(['Stripe-Signature' => $subDelSig], (string) $subDelEvent);
$subPassAfterDel = grid402_get_session_pass_status($subToken);
suc_assert(
    ($subDelRes['status'] ?? '') === 'canceled' && (int) ($subPassAfterDel['credits_remaining'] ?? 0) === 7000,
    'customer.subscription.deleted marca assinatura canceled preservando 7.000 cr ja pagos'
);

// Regressão PT-BR em mailer.php
$ptMailCountBefore = count($sentEmails);
$ptRes = grid402_mailer_send_session_pass('carlos@empresa.com.br', [
    'pass_token' => 'pass_g402_pt_test_123',
    'tier' => 'starter',
    'credits_total' => 400,
    'amount_display' => 'R$ 12,00',
    'expires_at' => '2027-06-01',
    'lang' => 'pt-BR',
]);
$ptEmail = $sentEmails[$ptMailCountBefore] ?? [];
suc_assert(
    ($ptRes['sent'] ?? false) === true && str_contains((string) ($ptEmail['subject'] ?? ''), 'Seu Session Pass Grid402'),
    'Regressao PT-BR: mailer.php preserva template e assunto em portugues para Mercado Pago'
);

// -----------------------------------------------------------------------------
// 5. Internacionalização de public_html/pass.php (i18n spec)
// -----------------------------------------------------------------------------
echo "\n[5/7] Testando internacionalizacao completa em public_html/pass.php:\n";
$passSrc = (string) file_get_contents(__DIR__ . '/../public_html/pass.php');
suc_assert(
    str_contains($passSrc, 'id="stripe-usd-section"')
    && str_contains($passSrc, 'id="monthly-subscriptions"')
    && str_contains($passSrc, 'data-i18n="pass.subs.title"')
    && str_contains($passSrc, 'data-i18n="pass.stripe.title"')
    && str_contains($passSrc, '/api/v1/pass/stripe-checkout')
    && str_contains($passSrc, '/api/v1/pass/stripe-session-status')
    && str_contains($passSrc, 'stripe_session_id')
    && !str_contains($passSrc, "brlSec.style.display = forceShowBrl ? '' : 'none'"),
    'pass.php contem #stripe-usd-section, #monthly-subscriptions com data-i18n, endpoints Stripe e nunca esconde Pix/BRL em EN'
);

// Dedup bidirecional ciclo 1: checkout.session.completed sem invoice seguido de invoice.paid nao duplica creditos
$subC1Res = grid402_stripe_create_checkout('pro_monthly_usd', 'cycle1@example.com');
$subC1SessId = (string) ($subC1Res['session_id'] ?? '');
$evC1NoInv = (string) json_encode([
    'id' => 'evt_c1_noinv',
    'type' => 'checkout.session.completed',
    'data' => [
        'object' => [
            'id' => $subC1SessId,
            'mode' => 'subscription',
            'payment_status' => 'paid',
            'amount_total' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'subscription' => 'sub_stripe_c1_dedup',
            'invoice' => '',
            'customer_details' => ['email' => 'cycle1@example.com'],
            'metadata' => ['subscription_id' => $subC1Res['subscription_id'] ?? '', 'tier' => 'pro_monthly_usd'],
        ],
    ],
]);
$hookC1NoInv = grid402_stripe_handle_webhook(['Stripe-Signature' => suc_sign_stripe($evC1NoInv, $secret, time())], $evC1NoInv);
$tokC1 = (string) ($hookC1NoInv['pass_token'] ?? '');
$balC1Before = (int) (grid402_get_session_pass_status($tokC1)['credits_remaining'] ?? 0);

$evC1Inv1 = (string) json_encode([
    'id' => 'evt_c1_inv1',
    'type' => 'invoice.paid',
    'data' => [
        'object' => [
            'id' => 'in_stripe_c1_dedup_001',
            'subscription' => 'sub_stripe_c1_dedup',
            'amount_paid' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_email' => 'cycle1@example.com',
        ],
    ],
]);
$hookC1InvPaid = grid402_stripe_handle_webhook(['Stripe-Signature' => suc_sign_stripe($evC1Inv1, $secret, time())], $evC1Inv1);
$balC1AfterInv1 = (int) (grid402_get_session_pass_status($tokC1)['credits_remaining'] ?? 0);

$evC1Inv2 = (string) json_encode([
    'id' => 'evt_c1_inv2',
    'type' => 'invoice.paid',
    'data' => [
        'object' => [
            'id' => 'in_stripe_c1_dedup_002',
            'subscription' => 'sub_stripe_c1_dedup',
            'amount_paid' => 1500,
            'currency' => 'usd',
            'livemode' => true,
            'customer_email' => 'cycle1@example.com',
        ],
    ],
]);
$hookC1Inv2 = grid402_stripe_handle_webhook(['Stripe-Signature' => suc_sign_stripe($evC1Inv2, $secret, time())], $evC1Inv2);
$balC1AfterInv2 = (int) (grid402_get_session_pass_status($tokC1)['credits_remaining'] ?? 0);
suc_assert(
    !empty($hookC1NoInv['ok'])
    && !empty($hookC1InvPaid['idempotent'])
    && $balC1Before === 3500
    && $balC1AfterInv1 === 3500
    && empty($hookC1Inv2['idempotent'])
    && $balC1AfterInv2 === 7000,
    'Dedup bidirecional ciclo 1 impede credito duplicado entre session sem invoice e invoice.paid, mantendo renovacao ciclo 2 (3500 -> 3500 -> 7000)'
);

// Verificar payment_source=stripe gravado em requests.jsonl
$logLines = file_exists(GRID402_FILE_REQUEST_LOGS) ? (string) file_get_contents(GRID402_FILE_REQUEST_LOGS) : '';
suc_assert(
    str_contains($logLines, '"payment_source":"stripe"'),
    'stripe.php registra payment_source=stripe na telemetria JSONL'
);

// Verificar que x402.php anuncia stripe_credit_card_usd nos desafios 402
$x402Src = (string) file_get_contents(__DIR__ . '/../public_html/x402.php');
suc_assert(
    str_contains($x402Src, "'stripe_credit_card_usd'") && str_contains($x402Src, "'stripe_usd_url'"),
    'x402.php anuncia stripe_credit_card_usd nos desafios 402 e stripe_usd_url no 429'
);

// -----------------------------------------------------------------------------
// 6. Painel /admin e trend_analyzer.php com vendas e MRR USD (admin-dashboard spec)
// -----------------------------------------------------------------------------
echo "\n[6/7] Testando funil e MRR USD no trend_analyzer.php e admin.php:\n";
$usdTestDir = sys_get_temp_dir() . '/grid402_usd_admin_' . bin2hex(random_bytes(4));
mkdir($usdTestDir, 0775, true);
file_put_contents($usdTestDir . '/stripe_orders.json', json_encode([
    'orders' => [
        'ord_1' => ['order_id' => 'ord_1', 'status' => 'approved', 'amount_usd' => 5.00, 'sandbox' => false, 'created_at' => time()],
        'ord_2' => ['order_id' => 'ord_2', 'status' => 'pending', 'amount_usd' => 5.00, 'sandbox' => false, 'created_at' => time()],
        'ord_sb' => ['order_id' => 'ord_sb', 'status' => 'approved', 'amount_usd' => 49.00, 'sandbox' => true, 'created_at' => time()],
    ],
]));
file_put_contents($usdTestDir . '/stripe_subscriptions.json', json_encode([
    'subscriptions' => [
        'sub_1' => ['subscription_id' => 'sub_1', 'status' => 'active', 'amount_usd' => 15.00, 'sandbox' => false],
        'sub_sb' => ['subscription_id' => 'sub_sb', 'status' => 'active', 'amount_usd' => 49.00, 'sandbox' => true],
    ],
]));

$funnelReal = grid402_read_billing_funnel_metrics($usdTestDir);
$stripeBlock = $funnelReal['stripe_usd'] ?? [];
suc_assert(
    (int) ($stripeBlock['orders_total'] ?? -1) === 2
    && (int) ($stripeBlock['orders_approved'] ?? -1) === 1
    && abs((float) ($stripeBlock['conversion_rate'] ?? 0) - 50.0) < 0.01
    && (int) ($stripeBlock['active_subscriptions'] ?? -1) === 1
    && abs((float) ($stripeBlock['mrr_usd'] ?? 0) - 15.0) < 0.01,
    'trend_analyzer.php calcula 2 checkouts, 1 pago (50,0%), 1 assinatura ativa e MRR $ 15.00 ignorando sandbox'
);

$overviewReal = grid402_admin_collect_billing_overview(['totals' => []], $usdTestDir);
$htmlReal = grid402_admin_render_billing_funnel_section($overviewReal);
suc_assert(
    str_contains($htmlReal, '50,0%') && str_contains($htmlReal, '1 / 2') && str_contains($htmlReal, '$ 15.00'),
    'admin.php renderiza conversao USD 50,0% (1 / 2) e MRR $ 15.00'
);

$emptyTestDir = sys_get_temp_dir() . '/grid402_usd_empty_' . bin2hex(random_bytes(4));
mkdir($emptyTestDir, 0775, true);
$overviewEmpty = grid402_admin_collect_billing_overview(['totals' => []], $emptyTestDir);
$htmlEmpty = grid402_admin_render_billing_funnel_section($overviewEmpty);
suc_assert(
    str_contains($htmlEmpty, 'id="funnel-usd-revenue">N/D') && str_contains($htmlEmpty, '(N/D / N/D)'),
    'admin.php exibe N/D quando a fonte Stripe está ausente'
);

// -----------------------------------------------------------------------------
// 7. CHECKOUT_OPTIONS no MCP (mcp-server spec)
// -----------------------------------------------------------------------------
echo "\n[7/7] Testando CHECKOUT_OPTIONS em mcp/tools.mjs:\n";
$mcpToolsSrc = (string) file_get_contents(__DIR__ . '/../mcp/tools.mjs');
suc_assert(
    str_contains($mcpToolsSrc, 'credit_card_usd')
    && str_contains($mcpToolsSrc, 'https://grid402.online/pass')
    && str_contains($mcpToolsSrc, '$5')
    && str_contains($mcpToolsSrc, '$15/mo')
    && str_contains($mcpToolsSrc, '$49/mo'),
    'mcp/tools.mjs expoe credit_card_usd ($5 / $15/mo / $49/mo) em https://grid402.online/pass'
);

echo "\n=== RESUMO STRIPE USD & /PASS BILINGUE: {$passed} PASSOU | {$failed} FALHOU ===\n";
exit($failed === 0 ? 0 : 1);
