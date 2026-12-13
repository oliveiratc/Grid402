<?php
/**
 * Testes E2E do Checkout Mercado Pago (Pix + Checkout Pro + Webhook + Idempotencia + Sandbox)
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$dir = t_bootstrap('settle');
require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/trend_analyzer.php';

echo "=== TESTES DE CHECKOUT MERCADO PAGO (SESSION PASS) ===\n\n";

echo "[1] Renderizacao da pagina /pass com pacotes BRL:\n";
ob_start();
require __DIR__ . '/../public_html/pass.php';
$passHtml = (string) ob_get_clean();
t_assert('Exibe Starter R$ 12,00', str_contains($passHtml, '12,00'));
t_assert('Exibe Pro R$ 29,00', str_contains($passHtml, '29,00'));
t_assert('Exibe Fleet R$ 115,00', str_contains($passHtml, '115,00'));
t_assert('Exibe botoes Pix e Cartao', (str_contains($passHtml, 'Pagar com Pix') || str_contains($passHtml, 'Pay with Pix')) && (str_contains($passHtml, 'Pagar com Cartão') || str_contains($passHtml, 'Pay with Card')));

echo "\n[2] Gateway nao configurado fora do sandbox -> 503:\n";
$GLOBALS['grid402_mp_sandbox_override'] = false;
$GLOBALS['grid402_mp_token_override'] = '';
$GLOBALS['grid402_mp_http_transport'] = null;
$noCfg = grid402_mp_create_pix('pro');
t_assert('Retorna HTTP 503 sem token e sem sandbox', $noCfg['ok'] === false && $noCfg['code'] === 503);

echo "\n[3] Pacote invalido -> 400:\n";
$badTier = grid402_mp_create_pix('inexistente');
t_assert('Retorna HTTP 400 para tier inexistente', $badTier['ok'] === false && $badTier['code'] === 400);

echo "\n[4] Pix transparente com transporte mockado:\n";
$captured = [];
$approvalDate = '2025-01-15T03:00:01.125Z';
$approvalTimestamp = (new DateTimeImmutable($approvalDate))->getTimestamp();
$reportCutoff = (new DateTimeImmutable('2025-01-15T12:00:00-03:00'))->getTimestamp();
$previousDayCutoff = $approvalTimestamp - 2;
$readOrder = static fn(string $id): array => grid402_mp_with_orders(
    static fn(array &$store): array => [$store['orders'][$id], false]
);
$GLOBALS['grid402_mp_token_override'] = 'APP_USR-test-token';
$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path, ?array $body, ?string $idemKey) use (&$captured, &$approvalDate): array {
    $captured[] = compact('method', 'path', 'body', 'idemKey');
    if ($method === 'POST' && $path === '/v1/payments') {
        return [
            'status' => 201,
            'data' => [
                'id' => 99887766,
                'status' => 'pending',
                'date_of_expiration' => '2026-11-15T12:00:00Z',
                'point_of_interaction' => [
                    'transaction_data' => [
                        'qr_code' => '000201PIXMOCK',
                        'qr_code_base64' => base64_encode('PNG_MOCK'),
                        'ticket_url' => 'https://mp.test/ticket/99887766',
                    ],
                ],
            ],
            'error' => '',
        ];
    }
    if ($method === 'POST' && $path === '/checkout/preferences') {
        return [
            'status' => 201,
            'data' => [
                'id' => 'pref_mock_123',
                'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref_mock_123',
            ],
            'error' => '',
        ];
    }
    if ($method === 'GET' && $path === '/v1/payments/99887766') {
        $lastPixOrder = $captured[0]['body']['external_reference'] ?? '';
        return [
            'status' => 200,
            'data' => [
                'id' => 99887766,
                'status' => 'approved',
                'transaction_amount' => 29.00,
                'external_reference' => $lastPixOrder,
                'live_mode' => true,
                'payment_method_id' => 'pix',
                'date_approved' => $approvalDate,
            ],
            'error' => '',
        ];
    }
    return ['status' => 404, 'data' => [], 'error' => 'Not found'];
};

$pixRes = grid402_mp_create_pix('pro', 'dev@empresa.com.br');
t_assert('Pix criado com sucesso (200)', $pixRes['ok'] === true && $pixRes['code'] === 200);
t_assert('Valor BRL e 29.00 e qr_code presente', $pixRes['amount_brl'] === 29.0 && $pixRes['qr_code'] === '000201PIXMOCK');

grid402_mp_with_orders(static function (array &$store) use ($pixRes, $approvalTimestamp): array {
    $store['orders'][$pixRes['order_id']]['created_at'] = $approvalTimestamp - 3600;
    return [true, true];
});

echo "\n[5] Checkout Pro (Cartao) para Fleet:\n";
$prefRes = grid402_mp_create_checkout_pro('fleet');
t_assert('Checkout Pro criado com checkout_url', $prefRes['ok'] === true && str_contains($prefRes['checkout_url'], 'pref_mock_123'));
$prefBody = $captured[1]['body'] ?? [];
t_assert('Preferencia envia unit_price 115 BRL', ($prefBody['items'][0]['unit_price'] ?? 0) === 115.0 && ($prefBody['items'][0]['currency_id'] ?? '') === 'BRL');
t_assert('Preferencia envia external_reference igual ao order_id', ($prefBody['external_reference'] ?? '') === $prefRes['order_id']);

echo "\n[6] Webhook HMAC invalido -> 401 e valido -> emite pass_g402_...:\n";
$secret = 'whsec_teste_grid402';
$GLOBALS['grid402_mp_webhook_secret_override'] = $secret;
$badWh = grid402_mp_handle_webhook(
    ['x-signature' => 'ts=1700000000,v1=assinatura_falsa', 'x-request-id' => 'req-1'],
    json_encode(['type' => 'payment', 'data' => ['id' => '99887766']]),
    []
);
t_assert('Assinatura HMAC invalida retorna 401', $badWh['ok'] === false && $badWh['code'] === 401);

$nowTs = time();
$ts = (string) $nowTs;
$reqId = 'req-2';
$dataId = '99887766';
$sig = hash_hmac('sha256', "id:{$dataId};request-id:{$reqId};ts:{$ts};", $secret);
$okWh = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $reqId],
    json_encode(['type' => 'payment', 'data' => ['id' => $dataId]]),
    []
);
t_assert('Webhook valido aprova e retorna sucesso', $okWh['ok'] === true && $okWh['status'] === 'approved');

t_assert('Webhook persiste date_approved como epoch e mantém o contrato externo',
    ($readOrder($pixRes['order_id'])['approved_at'] ?? null) === $approvalTimestamp
    && !array_key_exists('approved_at', $okWh));
$report = grid402_read_billing_funnel_metrics($dir, $reportCutoff);
t_assert('Pix criado ontem entra no dia BRT da aprovação, separado da coorte de criação',
    $report['orders_approved_today'] === 1
    && $report['approved_revenue_today_brl'] === 29.0
    && $report['recent_7d']['created'] === 1
    && $report['last_approved_at_brt'] === '15/01/2025 00:00');

$pollInitial = grid402_mp_get_order_status($pixRes['order_id']);
$expectedPassToken = $pollInitial['pass_token'] ?? '';
t_assert('Polling do comprador em mp-status retorna pass_g402_...', str_starts_with((string) $expectedPassToken, 'pass_g402_'));

echo "\n[7] Polling e Webhook repetido (Idempotencia estrita):\n";
$poll1 = grid402_mp_get_order_status($pixRes['order_id']);
$approvalDate = '2025-01-15T03:05:00Z';
$wh2 = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $reqId],
    json_encode(['type' => 'payment', 'data' => ['id' => $dataId]]),
    []
);
t_assert('Polling retorna o mesmo pass_token', ($poll1['pass_token'] ?? '') === $expectedPassToken);
t_assert('Segundo webhook retorna idempotente', $wh2['ok'] === true && !empty($wh2['idempotent']));
$passesJson = @json_decode((string) file_get_contents(GRID402_FILE_PASSES), true) ?: [];
t_assert('Apenas 1 Session Pass emitido no registro', count($passesJson) === 1);
t_assert('Webhook repetido com outra data preserva a primeira aprovação',
    ($readOrder($pixRes['order_id'])['approved_at'] ?? null) === $approvalTimestamp);

echo "\n[8] Modo Sandbox e bloqueio 403 em producao:\n";
$blockedApprove = grid402_mp_sandbox_approve($pixRes['order_id']);
t_assert('mp-sandbox-approve bloqueado com 403 fora do sandbox', $blockedApprove['ok'] === false && $blockedApprove['code'] === 403);

$GLOBALS['grid402_mp_sandbox_override'] = true;
$GLOBALS['grid402_mp_http_transport'] = null;
$sbxPix = grid402_mp_create_pix('starter');
t_assert('Pix em sandbox gera QR SVG simulado', $sbxPix['ok'] === true && $sbxPix['sandbox'] === true && $sbxPix['qr_code'] !== '');
$sbxApprove = grid402_mp_sandbox_approve($sbxPix['order_id']);
t_assert('Aprovacao sandbox emite pass_g402_... marcado como sandbox', $sbxApprove['ok'] === true && str_starts_with((string) $sbxApprove['pass_token'], 'pass_g402_') && $sbxApprove['sandbox'] === true);

$prodPassStatus = grid402_get_session_pass_status($expectedPassToken);
t_assert('Token Pro de producao possui 1200 creditos em grid402_get_session_pass_status', !empty($prodPassStatus['valid']) && (int) $prodPassStatus['credits_remaining'] === 1200);
$passStatus = grid402_get_session_pass_status($sbxApprove['pass_token']);
t_assert('Token emitido em sandbox funciona em grid402_get_session_pass_status (teto 3 creditos Sandbox V-01)', !empty($passStatus['valid']) && (int) $passStatus['credits_remaining'] === 3 && !empty($passStatus['locked_limits']));

$mpMetrics = grid402_get_metrics();
t_assert('Compra aprovada no Mercado Pago registra receita equivalente em USDC (5.0000 USDC Pro) sem duplicar no replay', abs(((float)($mpMetrics['total_revenue_usdc'] ?? 0)) - 5.0) < 0.0001 && (($mpMetrics['payment_sources']['mercadopago'] ?? 0) === 1));

echo "\n[9] Datas do Pix próximas da meia-noite, inválidas e legadas:\n";
$GLOBALS['grid402_mp_sandbox_override'] = false;
$paymentFixtures = [];
$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path) use (&$paymentFixtures): array {
    if ($method !== 'GET') {
        return ['status' => 404, 'data' => [], 'error' => 'Unexpected fixture request'];
    }
    foreach ($paymentFixtures as $payment) {
        if ($path === '/v1/payments/' . $payment['id']) {
            return ['status' => 200, 'data' => $payment, 'error' => ''];
        }
        if (str_starts_with($path, '/v1/payments/search?external_reference=' . $payment['external_reference'] . '&')) {
            return ['status' => 200, 'data' => ['results' => [$payment]], 'error' => ''];
        }
    }
    return ['status' => 404, 'data' => [], 'error' => 'Unknown fixture payment'];
};
$seedPayment = static function (string $id, array $fields = [], array $stored = []) use (&$paymentFixtures, $approvalTimestamp): string {
    $orderId = 'mp_ord_' . $id;
    $paymentFixtures[$id] = $fields + [
        'id' => $id,
        'external_reference' => $orderId,
        'status' => 'approved',
        'live_mode' => true,
        'transaction_amount' => 12.0,
        'payment_method_id' => 'pix',
    ];
    grid402_mp_with_orders(static function (array &$store) use ($orderId, $stored, $approvalTimestamp): array {
        $store['orders'][$orderId] = $stored + [
            'order_id' => $orderId,
            'status' => 'pending',
            'method' => 'pix',
            'label' => 'Starter',
            'tier' => 'starter',
            'credits' => 400,
            'ttl_days' => 180,
            'amount_brl' => 12.0,
            'raw_usdc_units' => 2000000,
            'sandbox' => false,
            'created_at' => $approvalTimestamp - 3600,
            'updated_at' => $approvalTimestamp - 3600,
        ];
        return [true, true];
    });
    return $orderId;
};

$beforeMidnight = $seedPayment('1001', ['date_approved' => '2025-01-15T02:59:59.500+00:00'], ['method' => 'checkout_pro']);
$lookup = grid402_mp_get_order_status($beforeMidnight);
$currentDay = grid402_read_billing_funnel_metrics($dir, $reportCutoff);
t_assert('Busca por referência confirma Pix anterior à meia-noite de Brasília, mesmo em outro dia UTC',
    !empty($lookup['ok']) && ($readOrder($beforeMidnight)['approved_at'] ?? null) === $previousDayCutoff
    && $currentDay['orders_approved_today'] === 1
    && $currentDay['approved_revenue_today_brl'] === 29.0);
// A leitura histórica fica completa ao excluir o pedido que seria aprovado no dia seguinte.
$snapshotDir = $dir . '/before_midnight';
mkdir($snapshotDir);
file_put_contents($snapshotDir . '/mp_orders.json', json_encode(['orders' => [$readOrder($beforeMidnight)]], JSON_THROW_ON_ERROR));
$previousDay = grid402_read_billing_funnel_metrics($snapshotDir, $previousDayCutoff);
t_assert('Relatório BRT agrupa 02:59:59 UTC no dia de Brasília anterior',
    $previousDay['orders_approved_today'] === 1
    && $previousDay['last_approved_at_brt'] === '14/01/2025 23:59');

$paymentFixtures['1001']['status'] = 'refunded';
grid402_mp_sync_payment('1001', $beforeMidnight);
t_assert('Atualização posterior do provedor não altera a data registrada',
    ($readOrder($beforeMidnight)['approved_at'] ?? null) === $previousDayCutoff);

foreach ([
    '1002' => [],
    '1003' => ['date_approved' => '2025-02-30T01:00:00-03:00'],
    '1004' => ['date_approved' => '2025-01-15T03:00:00'],
    '1005' => ['payment_method_id' => 'visa', 'date_approved' => '2025-01-15T03:00:01Z'],
] as $id => $fields) {
    $orderId = $seedPayment((string) $id, $fields);
    $approved = grid402_mp_sync_payment((string) $id, $orderId);
    t_assert('Aprovação sem data Pix comprovada mantém aprovação e omite approved_at',
        ($approved['status'] ?? null) === 'approved' && !array_key_exists('approved_at', $readOrder($orderId)));
}

$legacyPix = $seedPayment('1006', ['date_approved' => '2025-01-15T03:00:01Z'], [
    'status' => 'approved',
    'pass_token' => $expectedPassToken,
    'updated_at' => $approvalTimestamp,
]);
$legacyReplay = grid402_mp_sync_payment('1006', $legacyPix);
$report = grid402_read_billing_funnel_metrics($dir, $reportCutoff);
$legacy = grid402_read_billing_funnel_metrics($dir, $reportCutoff, legacy: true);
t_assert('Reentrega não preenche pedido anterior já aprovado sem approved_at',
    !empty($legacyReplay['idempotent']) && !array_key_exists('approved_at', $readOrder($legacyPix)));
t_assert('Relatório novo exibe subtotal com data comprovada, mantendo a semântica do contrato legado',
    $report['today_approvals_partial'] === true
    && $report['orders_approved_today'] === 1 && $report['approved_revenue_today_brl'] === 29.0
    && $legacy['orders_approved_today'] === 1 && $legacy['approved_revenue_today_brl'] === 12.0);

t_rmdir($dir);
t_finish('RESULTADO FINAL (Mercado Pago Checkout)');
