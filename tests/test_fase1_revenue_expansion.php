<?php
/**
 * Suite de Testes E2E: Fase 1 — Lote CSV de CNPJs, Recarga/Assinatura Recorrente e Ferramentas Isca SEO
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
require_once __DIR__ . '/helpers_server.php';

$dir = t_bootstrap('settle');
require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/mp_subscriptions.php';
require_once __DIR__ . '/../public_html/services/pass_checkout.php';
require_once __DIR__ . '/../public_html/services/backup_manager.php';
require_once __DIR__ . '/../public_html/includes/nav.php';

echo "=== TESTES DA FASE 1 (LOTE CSV + RECARGA + ASSINATURAS + ISCAS SEO) ===\n\n";

// ---------------------------------------------------------------------------
// [1] Motor topUpPass() em PassStorageInterface / JsonFlockPassRepository
// ---------------------------------------------------------------------------
echo "[1] Motor atomico topUpPass():\n";
$issued = grid402_issue_session_pass('0x' . str_repeat('a1', 32), 2000000, false); // starter: 400 cr, 180d
$tok = (string) ($issued['pass_token'] ?? '');
t_assert('Pass starter emitido com 400 creditos', $tok !== '' && (int) $issued['credits_total'] === 400);

$limitsRes = grid402_update_session_pass_limits($tok, 500, ['cnpj', 'dossier', 'workdays']);
t_assert('Spend Controls configurados', !empty($limitsRes['ok']) && (int) $limitsRes['daily_credit_limit'] === 500);

$topup1 = grid402_topup_session_pass($tok, 400, 220, 'ref_order_001', ['source' => 'mercadopago_pix', 'outcome' => 'topup']);
t_assert('topUpPass soma creditos e estende validade', !empty($topup1['ok']) && empty($topup1['idempotent']) && (int) $topup1['credits_remaining'] === 800 && (int) $topup1['credits_total'] === 800);

$statusAfterTopup = grid402_get_session_pass_status($tok);
t_assert('Spend Controls preservados apos top-up', (int) ($statusAfterTopup['daily_credit_limit'] ?? 0) === 500 && ($statusAfterTopup['allowed_endpoints'] ?? []) === ['cnpj', 'dossier', 'workdays']);

$topupReplay = grid402_topup_session_pass($tok, 400, 220, 'ref_order_001', ['source' => 'mercadopago_pix', 'outcome' => 'topup']);
t_assert('Replay com mesmo idempotencyRef nao duplica creditos', !empty($topupReplay['ok']) && !empty($topupReplay['idempotent']) && (int) $topupReplay['credits_remaining'] === 800);

$stmtAfter = grid402_get_session_pass_statement($tok, ['outcome' => 'topup']);
t_assert('Extrato registra outcome topup sem duplicar replay', !empty($stmtAfter['ok']) && count($stmtAfter['entries'] ?? []) === 1);

$badTopup = grid402_topup_session_pass('pass_g402_invalido_0000', 100, 30, 'ref_bad');
t_assert('Token invalido rejeitado em topUpPass', $badTopup['ok'] === false && (int) $badTopup['code'] === 400);

// ---------------------------------------------------------------------------
// [2] Recarga no mesmo token via Mercado Pago (Pix + Checkout Pro + Webhook)
// ---------------------------------------------------------------------------
echo "\n[2] Recarga no mesmo token via Pix / Checkout Pro / Web3:\n";
$GLOBALS['grid402_mp_sandbox_override'] = false;
$GLOBALS['grid402_mp_token_override'] = 'APP_USR-test-token';
$GLOBALS['grid402_mp_webhook_secret_override'] = 'whsec_test_secret_123';
$mpCalls = [];

$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path, ?array $body, ?string $idemKey) use (&$mpCalls): array {
    $mpCalls[] = compact('method', 'path', 'body');
    if ($method === 'POST' && $path === '/v1/payments') {
        return [
            'status' => 201,
            'data' => [
                'id' => 55443322,
                'status' => 'pending',
                'point_of_interaction' => ['transaction_data' => ['qr_code' => '000201TOPUP', 'qr_code_base64' => base64_encode('SVG')]],
            ],
            'error' => '',
        ];
    }
    if ($method === 'GET' && $path === '/v1/payments/55443322') {
        $extRef = '';
        foreach ($mpCalls as $c) {
            if ($c['method'] === 'POST' && $c['path'] === '/v1/payments' && !empty($c['body']['external_reference'])) {
                $extRef = (string) $c['body']['external_reference'];
            }
        }
        return [
            'status' => 200,
            'data' => [
                'id' => 55443322,
                'status' => 'approved',
                'transaction_amount' => 12.00,
                'external_reference' => $extRef,
                'live_mode' => true,
            ],
            'error' => '',
        ];
    }
    if ($method === 'POST' && $path === '/preapproval') {
        return [
            'status' => 201,
            'data' => [
                'id' => '2c938084_test_sub_01',
                'status' => 'pending',
                'init_point' => 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=2c938084_test_sub_01',
            ],
            'error' => '',
        ];
    }
    if ($method === 'GET' && str_starts_with($path, '/authorized_payments/auth_pay_001')) {
        $subExt = '';
        foreach ($mpCalls as $c) {
            if ($c['method'] === 'POST' && $c['path'] === '/preapproval' && !empty($c['body']['external_reference'])) {
                $subExt = (string) $c['body']['external_reference'];
            }
        }
        return [
            'status' => 200,
            'data' => [
                'id' => 'auth_pay_001',
                'status' => 'processed',
                'preapproval_id' => '2c938084_test_sub_01',
                'external_reference' => $subExt,
                'transaction_amount' => 29.00,
                'live_mode' => true,
            ],
            'error' => '',
        ];
    }
    if ($method === 'GET' && str_starts_with($path, '/authorized_payments/auth_pay_002')) {
        $subExt = '';
        foreach ($mpCalls as $c) {
            if ($c['method'] === 'POST' && $c['path'] === '/preapproval' && !empty($c['body']['external_reference'])) {
                $subExt = (string) $c['body']['external_reference'];
            }
        }
        return [
            'status' => 200,
            'data' => [
                'id' => 'auth_pay_002',
                'status' => 'processed',
                'preapproval_id' => '2c938084_test_sub_01',
                'external_reference' => $subExt,
                'transaction_amount' => 29.00,
                'live_mode' => true,
            ],
            'error' => '',
        ];
    }
    if ($method === 'PUT' && $path === '/preapproval/2c938084_test_sub_01') {
        return ['status' => 200, 'data' => ['id' => '2c938084_test_sub_01', 'status' => 'cancelled'], 'error' => ''];
    }
    return ['status' => 404, 'data' => [], 'error' => 'NotFound'];
};

$callsBeforeBad = count($mpCalls);
$badTopupPix = grid402_mp_create_pix('starter', '', 'pass_g402_invalido_1234');
t_assert('topup_token invalido rejeitado pre-gateway (HTTP 400)', $badTopupPix['ok'] === false && (int) $badTopupPix['code'] === 400 && count($mpCalls) === $callsBeforeBad);

$ghostToken = 'pass_g402_live00000000_' . grid402_pass_sign_id('live00000000');
$notFoundTopupPix = grid402_mp_create_pix('starter', '', $ghostToken);
t_assert('topup_token inexistente rejeitado pre-gateway (HTTP 404)', $notFoundTopupPix['ok'] === false && (int) $notFoundTopupPix['code'] === 404 && count($mpCalls) === $callsBeforeBad);

$pixTopup = grid402_mp_create_pix('starter', '', $tok);
t_assert('Pix com topup_token valido criado com mode=topup', !empty($pixTopup['ok']) && ($pixTopup['mode'] ?? '') === 'topup' && ($pixTopup['topup_token'] ?? '') === $tok);

$tsHook = (string) time();
$dataId = '55443322';
$reqId = 'req_topup_001';
$manifest = "id:{$dataId};request-id:{$reqId};ts:{$tsHook};";
$sigHex = hash_hmac('sha256', $manifest, 'whsec_test_secret_123');
$whRes = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$tsHook},v1={$sigHex}", 'x-request-id' => $reqId],
    json_encode(['type' => 'payment', 'data' => ['id' => $dataId]]),
    []
);
t_assert('Webhook aprova Pix e recarrega o mesmo token (1200 cr)', !empty($whRes['ok']) && !empty($whRes['topup_applied']) && ($whRes['pass_token'] ?? '') === $tok && (int) ($whRes['credits_remaining'] ?? 0) === 1200);

$pollTopup = grid402_mp_get_order_status((string) $pixTopup['order_id']);
t_assert('Polling mp-status confirma topup_applied no mesmo token sem duplicar', !empty($pollTopup['ok']) && !empty($pollTopup['topup_applied']) && ($pollTopup['pass_token'] ?? '') === $tok && (int) ($pollTopup['credits_remaining'] ?? 0) === 1200);

// Top-up Web3 em pass_checkout.php com token invalido
$badWeb3Topup = grid402_emitir_passe_por_tx('0x' . str_repeat('b2', 32), 'base', 'pass_g402_invalido_1234');
t_assert('pass-emitir com topup_token invalido rejeitado (HTTP 400)', $badWeb3Topup['ok'] === false && (int) $badWeb3Topup['code'] === 400);

// ---------------------------------------------------------------------------
// [3] Assinatura Mensal Recorrente BRL (Mercado Pago Preapproval)
// ---------------------------------------------------------------------------
echo "\n[3] Assinatura Mensal Recorrente BRL (Mercado Pago Preapproval):\n";
$badSubEmail = grid402_mp_sub_create('pro_monthly', 'email-invalido');
t_assert('Assinatura sem e-mail valido retorna HTTP 400', $badSubEmail['ok'] === false && (int) $badSubEmail['code'] === 400);

$badSubPlan = grid402_mp_sub_create('plano_inexistente', 'financeiro@empresa.com.br');
t_assert('Assinatura com plano invalido retorna HTTP 400', $badSubPlan['ok'] === false && (int) $badSubPlan['code'] === 400);

$subRes = grid402_mp_sub_create('pro_monthly', 'financeiro@empresa.com.br');
t_assert('Assinatura pro_monthly criada com sucesso', !empty($subRes['ok']) && ($subRes['plan'] ?? '') === 'pro_monthly' && !empty($subRes['init_point']));
$subId = (string) $subRes['subscription_id'];

$subRawDisk = (string) file_get_contents(grid402_mp_subscriptions_file());
t_assert('Zero-PII: e-mail completo nao salvo em mp_subscriptions.json', !str_contains($subRawDisk, 'financeiro@empresa.com.br') && str_contains($subRawDisk, 'payer_email_hash'));

// Webhook ciclo #1 (subscription_authorized_payment)
$auth1 = 'auth_pay_001';
$sigAuth1 = hash_hmac('sha256', "id:{$auth1};request-id:req_s1;ts:{$tsHook};", 'whsec_test_secret_123');
$whSub1 = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$tsHook},v1={$sigAuth1}", 'x-request-id' => 'req_s1'],
    json_encode(['type' => 'subscription_authorized_payment', 'data' => ['id' => $auth1]]),
    []
);
t_assert('Ciclo #1 credita 1.500 creditos e emite pass_token', !empty($whSub1['ok']) && ($whSub1['status'] ?? '') === 'active' && !empty($whSub1['pass_token']) && (int) ($whSub1['credits_remaining'] ?? 0) === 1500);
$subToken = (string) $whSub1['pass_token'];

// Replay ciclo #1 (idempotencia)
$whSub1Replay = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$tsHook},v1={$sigAuth1}", 'x-request-id' => 'req_s1'],
    json_encode(['type' => 'subscription_authorized_payment', 'data' => ['id' => $auth1]]),
    []
);
t_assert('Replay do mesmo authorized_payment_id nao duplica creditos', !empty($whSub1Replay['ok']) && !empty($whSub1Replay['idempotent']));
$subPassSt1 = grid402_get_session_pass_status($subToken);
t_assert('Saldo apos replay continua exatamente 1.500 creditos', (int) ($subPassSt1['credits_remaining'] ?? 0) === 1500);

// Cancelamento exige token vinculado
$wrongCancel = grid402_mp_sub_cancel($subId, $tok);
t_assert('Cancelamento com token divergente retorna HTTP 403', $wrongCancel['ok'] === false && (int) $wrongCancel['code'] === 403);

$okCancel = grid402_mp_sub_cancel($subId, $subToken);
t_assert('Cancelamento com token titular retorna HTTP 200 e status cancelled', !empty($okCancel['ok']) && ($okCancel['status'] ?? '') === 'cancelled');

// Ciclo #2 apos cancelamento deve ser bloqueado
$auth2 = 'auth_pay_002';
$sigAuth2 = hash_hmac('sha256', "id:{$auth2};request-id:req_s2;ts:{$tsHook};", 'whsec_test_secret_123');
$whSub2AfterCancel = grid402_mp_handle_webhook(
    ['x-signature' => "ts={$tsHook},v1={$sigAuth2}", 'x-request-id' => 'req_s2'],
    json_encode(['type' => 'subscription_authorized_payment', 'data' => ['id' => $auth2]]),
    []
);
t_assert('Assinatura cancelada bloqueia novos creditos (HTTP 409)', $whSub2AfterCancel['ok'] === false && (int) $whSub2AfterCancel['code'] === 409);

// Bloqueio sandbox de assinatura em producao
$blockedSbxSub = grid402_mp_sub_sandbox_approve($subId);
t_assert('mp-subscription-sandbox-approve bloqueado fora do sandbox (HTTP 403)', $blockedSbxSub['ok'] === false && (int) $blockedSbxSub['code'] === 403);

// Modo sandbox assinatura funciona
$GLOBALS['grid402_mp_sandbox_override'] = true;
$GLOBALS['grid402_mp_http_transport'] = null;
$subFleetSbx = grid402_mp_sub_create('fleet_monthly', 'fleet@empresa.com.br');
t_assert('Assinatura fleet_monthly sandbox criada', !empty($subFleetSbx['ok']) && !empty($subFleetSbx['sandbox']));
$subFleetApproved = grid402_mp_sub_sandbox_approve((string) $subFleetSbx['subscription_id']);
t_assert('Aprovacao sandbox fleet_monthly credita 6.000 creditos', !empty($subFleetApproved['ok']) && (int) ($subFleetApproved['credits_remaining'] ?? 0) === 6000);
$subFleetCycle2 = grid402_mp_sub_sandbox_approve((string) $subFleetSbx['subscription_id']);
t_assert('2o ciclo cumulativo fleet_monthly soma para 12.000 creditos no mesmo token',
    !empty($subFleetCycle2['ok'])
    && (int) ($subFleetCycle2['credits_remaining'] ?? 0) === 12000
    && ($subFleetCycle2['pass_token'] ?? '') === ($subFleetApproved['pass_token'] ?? '')
);
$GLOBALS['grid402_mp_sandbox_override'] = false;

// ---------------------------------------------------------------------------
// [4] Backup allowlist + Admin stats Zero-PII
// ---------------------------------------------------------------------------
echo "\n[4] Backup allowlist + Admin stats sanitizados:\n";
t_assert('mp_subscriptions.json consta na allowlist de backup', in_array('mp_subscriptions.json', grid402_backup_allowlist(), true));

$subStats = grid402_mp_sub_admin_stats();
t_assert('Admin stats contabiliza assinaturas, renovacoes e topups sem PII',
    isset($subStats['active_count'], $subStats['mrr_brl'], $subStats['renewals_total'], $subStats['topups_total'])
    && (int) $subStats['topups_total'] >= 1
    && !str_contains(json_encode($subStats), 'financeiro@empresa.com.br')
    && !str_contains(json_encode($subStats), 'pass_g402_')
);

// ---------------------------------------------------------------------------
// [5] Testes HTTP reais via servidor PHP embutido (rotas, headers saldo baixo e iscas SEO)
// ---------------------------------------------------------------------------
echo "\n[5] Servidor HTTP local (headers saldo baixo, ferramentas SEO e paginas SSR):\n";

$lowPass = grid402_issue_session_pass('0x' . str_repeat('c3', 32), 2000000, false); // 400 cr
$lowTok = (string) $lowPass['pass_token'];
// Consome ate restar 21 creditos (abaixo do threshold max(20, 15% de 400 = 60))
for ($i = 0; $i < 379; $i++) {
    grid402_consume_session_pass($lowTok, 5000, 'workdays');
}
$highPass = grid402_issue_session_pass('0x' . str_repeat('d4', 32), 2000000, false); // 400 cr confortavel
$highTok = (string) $highPass['pass_token'];

$server = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_PRIVATE_DIR' => $dir,
        'GRID402_STORAGE_DIR' => $dir,
        'GRID402_FACILITATOR_MODE' => 'settle',
        'GRID402_MP_SANDBOX' => 'true',
        'GRID402_TOOLS_EMAIL_DAILY_LIMIT' => '5',
    ],
]);

function f1_http(string $method, string $url, array $headers = [], ?string $body = null): array {
    $ch = curl_init($url);
    $respHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_HEADERFUNCTION => static function ($curl, $hdrLine) use (&$respHeaders): int {
            $len = strlen($hdrLine);
            $parts = explode(':', $hdrLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'headers' => $respHeaders, 'body' => $raw];
}

try {
    $base = $server['base_url'];

    // 5a. Cabecalhos de saldo baixo vs saldo confortavel
    $rLow = f1_http('GET', $base . '/api/v1/workdays?start_date=2026-12-23&days=5', ['Accept: application/json', 'X-Payment: ' . $lowTok]);
    t_assert('Saldo baixo emite X-Grid402-Credits-Remaining, Low-Balance e Topup-Url',
        $rLow['code'] === 200
        && ($rLow['headers']['x-grid402-credits-remaining'] ?? '') === '20'
        && ($rLow['headers']['x-grid402-low-balance'] ?? '') === 'true'
        && str_contains($rLow['headers']['x-grid402-topup-url'] ?? '', '/pass?topup=' . rawurlencode($lowTok))
    );

    $reqLogPath = $dir . '/requests.jsonl';
    $reqLogRaw = is_file($reqLogPath) ? (string) file_get_contents($reqLogPath) : '';
    t_assert('Token nao vaza no arquivo requests.jsonl', !str_contains($reqLogRaw, $lowTok) && !str_contains($reqLogRaw, 'topup='));

    $rHigh = f1_http('GET', $base . '/api/v1/workdays?start_date=2026-12-23&days=5', ['Accept: application/json', 'X-Payment: ' . $highTok]);
    t_assert('Saldo confortavel (399 cr) omite X-Grid402-Low-Balance',
        $rHigh['code'] === 200
        && ($rHigh['headers']['x-grid402-credits-remaining'] ?? '') === '399'
        && !isset($rHigh['headers']['x-grid402-low-balance'])
    );

    // 5b. Endpoint /api/v1/tools/anbima-calc
    $rAnbimaRange = f1_http('GET', $base . '/api/v1/tools/anbima-calc?mode=range&start_date=2026-12-23&end_date=2026-12-28');
    $dAnbimaRange = json_decode($rAnbimaRange['body'], true);
    t_assert('anbima-calc range retorna workdays e holidays_in_range sem exigir pagamento',
        $rAnbimaRange['code'] === 200 && !empty($dAnbimaRange['ok']) && isset($dAnbimaRange['workdays'], $dAnbimaRange['holidays_in_range'])
    );

    $rAnbimaProj = f1_http('GET', $base . '/api/v1/tools/anbima-calc?mode=project&start_date=2026-12-23&days=5');
    $dAnbimaProj = json_decode($rAnbimaProj['body'], true);
    t_assert('anbima-calc D+5 retorna target_date valido', $rAnbimaProj['code'] === 200 && !empty($dAnbimaProj['target_date']));

    $rAnbimaBad = f1_http('GET', $base . '/api/v1/tools/anbima-calc?mode=range&start_date=9999-99-99&end_date=2026-12-28');
    t_assert('anbima-calc rejeita data invalida com HTTP 400', $rAnbimaBad['code'] === 400);

    // Continua consumindo as 3 chamadas restantes da cota 5/dia (erro 400 acima nao pode ter gasto cota)
    for ($an = 3; $an <= 5; $an++) {
        $rAnOk = f1_http('GET', $base . '/api/v1/tools/anbima-calc?mode=check&date=2026-12-23');
        $dAnOk = json_decode($rAnOk['body'], true);
        t_assert("anbima-calc chamada {$an}/5 retorna 200 e quota_remaining_today=" . (5 - $an),
            $rAnOk['code'] === 200
            && !empty($dAnOk['ok'])
            && (int) ($dAnOk['quota_remaining_today'] ?? -1) === (5 - $an)
        );
    }

    $rAnbima6 = f1_http('GET', $base . '/api/v1/tools/anbima-calc?mode=check&date=2026-12-23');
    $dAnbima6 = json_decode($rAnbima6['body'], true);
    t_assert('6a chamada anbima-calc retorna HTTP 429 com CTA finance_pack',
        $rAnbima6['code'] === 429
        && (int) ($dAnbima6['quota_remaining_today'] ?? -1) === 0
        && str_contains((string) ($dAnbima6['upgrade_urls']['finance_pack'] ?? ''), '/pass?tier=finance_pack&method=pix')
    );

    // 5c. Endpoint /api/v1/tools/email-check (cota 5/dia, 400 nao consome cota, 429 na 6a, Zero-PII)
    $rEmailBad = f1_http('POST', $base . '/api/v1/tools/email-check', ['Content-Type: application/json'], json_encode(['email' => 'invalido']));
    t_assert('email-check rejeita e-mail malformado com HTTP 400', $rEmailBad['code'] === 400);

    for ($n = 1; $n <= 5; $n++) {
        $rEm = f1_http('POST', $base . '/api/v1/tools/email-check', ['Content-Type: application/json'], json_encode(['email' => "tester{$n}@mailinator.com"]));
        $dEm = json_decode($rEm['body'], true);
        t_assert("email-check chamada {$n}/5 retorna 200 e quota_remaining_today=" . (5 - $n),
            $rEm['code'] === 200
            && !empty($dEm['ok'])
            && ($dEm['disposable'] ?? false) === true
            && (int) ($dEm['quota_remaining_today'] ?? -1) === (5 - $n)
        );
    }

    $rEmail6 = f1_http('POST', $base . '/api/v1/tools/email-check', ['Content-Type: application/json'], json_encode(['email' => 'tester6@mailinator.com']));
    $dEmail6 = json_decode($rEmail6['body'], true);
    t_assert('6a chamada email-check retorna HTTP 429 com CTA Pix',
        $rEmail6['code'] === 429
        && (int) ($dEmail6['quota_remaining_today'] ?? -1) === 0
        && str_contains((string) ($dEmail6['upgrade_urls']['pix_starter'] ?? ''), '/pass?tier=starter&method=pix')
    );

    $rlFile = $dir . '/tools_rate_limit.json';
    $rlRaw = is_file($rlFile) ? (string) file_get_contents($rlFile) : '';
    t_assert('Zero-PII: e-mails consultados nao constam em tools_rate_limit.json ou requests.jsonl',
        !str_contains($rlRaw, 'tester1@mailinator.com') && !str_contains($reqLogRaw, 'tester1@mailinator.com')
    );

    // 5d. Paginas SSR (/lote-cnpj, /calculadora-dias-uteis-anbima, /verificador-email-b2b, /pass, /sitemap.xml)
    $rLote = f1_http('GET', $base . '/lote-cnpj');
    t_assert('/lote-cnpj renderiza HTTP 200 PT-BR com 1 <h1>, modos 2/10 cr, teto 500 e OWASP CSV',
        $rLote['code'] === 200
        && str_contains($rLote['body'], '<html lang="pt-BR">')
        && substr_count($rLote['body'], '<h1') === 1
        && str_contains($rLote['body'], '500')
        && str_contains($rLote['body'], 'csvSafeCell')
    );

    $rCalcPage = f1_http('GET', $base . '/calculadora-dias-uteis-anbima');
    t_assert('/calculadora-dias-uteis-anbima renderiza HTTP 200 PT-BR com JSON-LD, paywall anbima-limit-card e CTA finance_pack',
        $rCalcPage['code'] === 200
        && str_contains($rCalcPage['body'], '<html lang="pt-BR">')
        && str_contains($rCalcPage['body'], 'WebApplication')
        && str_contains($rCalcPage['body'], 'id="anbima-limit-card"')
        && str_contains($rCalcPage['body'], '/pass?tier=finance_pack&method=pix')
    );

    $rEmailPage = f1_http('GET', $base . '/verificador-email-b2b');
    t_assert('/verificador-email-b2b renderiza HTTP 200 PT-BR com JSON-LD e CTA starter Pix',
        $rEmailPage['code'] === 200
        && str_contains($rEmailPage['body'], '<html lang="pt-BR">')
        && str_contains($rEmailPage['body'], 'WebApplication')
        && str_contains($rEmailPage['body'], '/pass?tier=starter&method=pix')
    );

    $rPassTopup = f1_http('GET', $base . '/pass?topup=' . rawurlencode($tok));
    t_assert('/pass?topup=... exibe 32 APIs, seletor de recarga, planos mensais e remove email obrigatorio do banner',
        $rPassTopup['code'] === 200
        && str_contains($rPassTopup['body'], 'Browse all 32 APIs')
        && !str_contains($rPassTopup['body'], 'Fill in your email above')
        && str_contains($rPassTopup['body'], 'pro_monthly')
        && str_contains($rPassTopup['body'], 'fleet_monthly')
        && str_contains($rPassTopup['body'], $tok)
    );

    // 5e. Fluxo HTTP completo de Assinatura Mensal em Sandbox
    $rHttpSub = f1_http('POST', $base . '/api/v1/pass/mp-subscribe', ['Content-Type: application/json'], json_encode(['plan' => 'pro_monthly', 'email' => 'ops@empresa.com.br']));
    $dHttpSub = json_decode($rHttpSub['body'], true);
    t_assert('HTTP POST /api/v1/pass/mp-subscribe cria assinatura sandbox', $rHttpSub['code'] === 200 && !empty($dHttpSub['ok']) && !empty($dHttpSub['subscription_id']));
    $httpSubId = (string) ($dHttpSub['subscription_id'] ?? '');
    $httpSubClaim = (string) ($dHttpSub['claim_secret'] ?? '');
    $subClaimHeaders = $httpSubClaim !== '' ? ['X-Grid402-Claim: ' . $httpSubClaim] : [];

    $rHttpSubApp = f1_http('POST', $base . '/api/v1/pass/mp-subscription-sandbox-approve', array_merge(['Content-Type: application/json'], $subClaimHeaders), json_encode(['subscription_id' => $httpSubId]));
    $dHttpSubApp = json_decode($rHttpSubApp['body'], true);
    t_assert('HTTP POST /api/v1/pass/mp-subscription-sandbox-approve credita 1500 cr', $rHttpSubApp['code'] === 200 && !empty($dHttpSubApp['pass_token']) && (int) ($dHttpSubApp['credits_remaining'] ?? 0) === 1500);
    $httpSubTok = (string) ($dHttpSubApp['pass_token'] ?? '');

    $rHttpSubSt = f1_http('GET', $base . '/api/v1/pass/mp-subscription-status?subscription_id=' . rawurlencode($httpSubId), $subClaimHeaders);
    $dHttpSubSt = json_decode($rHttpSubSt['body'], true);
    t_assert('HTTP GET /api/v1/pass/mp-subscription-status retorna active e 1500 cr', $rHttpSubSt['code'] === 200 && ($dHttpSubSt['status'] ?? '') === 'active' && (int) ($dHttpSubSt['credits_remaining'] ?? 0) === 1500);

    $rHttpSubCancelBad = f1_http('POST', $base . '/api/v1/pass/mp-subscription-cancel', ['Content-Type: application/json'], json_encode(['subscription_id' => $httpSubId, 'pass_token' => $tok]));
    t_assert('HTTP POST /api/v1/pass/mp-subscription-cancel rejeita token divergente com 403', $rHttpSubCancelBad['code'] === 403);

    $rHttpSubCancelOk = f1_http('POST', $base . '/api/v1/pass/mp-subscription-cancel', ['Content-Type: application/json'], json_encode(['subscription_id' => $httpSubId, 'pass_token' => $httpSubTok]));
    $dHttpSubCancelOk = json_decode($rHttpSubCancelOk['body'], true);
    t_assert('HTTP POST /api/v1/pass/mp-subscription-cancel cancela com token titular (200)', $rHttpSubCancelOk['code'] === 200 && ($dHttpSubCancelOk['status'] ?? '') === 'cancelled');
} finally {
    grid402_stop_server($server);
}

$sitemap = (string) file_get_contents(__DIR__ . '/../public_html/sitemap.xml');
t_assert('sitemap.xml contem todas as novas URLs',
    str_contains($sitemap, 'https://grid402.online/lote-cnpj')
    && str_contains($sitemap, 'https://grid402.online/calculadora-dias-uteis-anbima')
    && str_contains($sitemap, 'https://grid402.online/verificador-email-b2b')
);

ob_start();
grid402_render_public_nav(['active' => '/lote-cnpj']);
$navHtml = (string) ob_get_clean();
t_assert('nav.php inclui atalho /lote-cnpj', str_contains($navHtml, 'href="/lote-cnpj"'));

echo "\nTodos os testes da Fase 1 passaram com sucesso!\n";
