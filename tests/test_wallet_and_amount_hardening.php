<?php
/**
 * Suite de seguranca: blindagem de carteiras recebedoras, precisao uint256,
 * gate CAUD Polygon, Stripe, Mercado Pago e top-up Web3.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g402_hardening_' . getmypid();
@mkdir($tmpDir, 0775, true);

putenv('GRID402_STORAGE_DIR=' . $tmpDir);
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_POLYGON_CAUD_ENABLED=false');

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/x402.php';
require_once __DIR__ . '/../public_html/facilitator.php';
require_once __DIR__ . '/../public_html/services/multichain.php';
require_once __DIR__ . '/../public_html/services/pass.php';
require_once __DIR__ . '/../public_html/services/pass_checkout.php';
require_once __DIR__ . '/../public_html/services/stripe.php';
require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/mp_subscriptions.php';

$passed = 0;
$failed = 0;

function h_assert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failed++;
    }
}

echo "=== GRID402 - TESTES DE BLINDAGEM DE CARTEIRAS E VALORES ===\n\n";

// 1. Validacao e pinning de carteiras
echo "[1/6] Validacao e pinning de carteiras recebedoras...\n";
h_assert(grid402_is_valid_evm_recipient('0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90'), 'Aceita carteira EVM canonica');
h_assert(!grid402_is_valid_evm_recipient('0x0000000000000000000000000000000000000000'), 'Rejeita endereco EVM zero');
h_assert(!grid402_is_valid_evm_recipient('0xa31ca8fbabbdac7ab34fb045ae2fc2019ba9356c'), 'Rejeita carteira EVM legada 1');
h_assert(!grid402_is_valid_evm_recipient('0xa31c31069c43ac1c0075a93c325b0dcd7744356c'), 'Rejeita carteira EVM legada 2');
h_assert(!grid402_is_valid_evm_recipient('not_a_wallet'), 'Rejeita carteira EVM malformada');
h_assert(grid402_is_valid_solana_address('CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C'), 'Aceita carteira Solana canonica');
h_assert(!grid402_is_valid_solana_address('0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90'), 'Rejeita endereco EVM como Solana');

$cfgPath = str_replace('\\', '/', (string) realpath(__DIR__ . '/../public_html/config.php'));
$runBootCheck = static function (array $env) use ($cfgPath): array {
    $procEnv = getenv();
    if (!is_array($procEnv)) {
        $procEnv = [];
    }
    foreach ($env as $k => $v) {
        $procEnv[$k] = $v;
    }
    $cmd = [PHP_BINARY, '-r', "define('GRID402_EXEC', true); require '{$cfgPath}'; echo 'BOOT_OK';"];
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $desc, $pipes, null, $procEnv);
    $stdout = '';
    $stderr = '';
    if (is_resource($proc)) {
        @fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        $exit = proc_close($proc);
    } else {
        $exit = 1;
    }
    return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
};
$r1 = $runBootCheck(['GRID402_WALLET_ADDRESS' => '0xa31ca8fbabbdac7ab34fb045ae2fc2019ba9356c']);
h_assert($r1['exit'] !== 0 && str_contains($r1['stdout'] . $r1['stderr'], 'GRID402_WALLET_ADDRESS'), 'Boot fail-closed com carteira EVM legada no env', "exit={$r1['exit']} err=" . trim($r1['stderr']));
$r2 = $runBootCheck(['GRID402_WALLET_ADDRESS' => '0x0000000000000000000000000000000000000000']);
h_assert($r2['exit'] !== 0 && str_contains($r2['stdout'] . $r2['stderr'], 'GRID402_WALLET_ADDRESS'), 'Boot fail-closed com carteira EVM zero no env', "exit={$r2['exit']} err=" . trim($r2['stderr']));
$r3 = $runBootCheck(['GRID402_WALLET_PIN_SHA256' => str_repeat('0', 64)]);
h_assert($r3['exit'] !== 0 && str_contains($r3['stdout'] . $r3['stderr'], 'GRID402_WALLET_PIN_SHA256'), 'Boot fail-closed quando GRID402_WALLET_PIN_SHA256 diverge', "exit={$r3['exit']} err=" . trim($r3['stderr']));
$canonPin = hash('sha256', '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90');
$r4 = $runBootCheck(['GRID402_WALLET_PIN_SHA256' => $canonPin]);
h_assert($r4['exit'] === 0 && str_contains($r4['stdout'], 'BOOT_OK'), 'Boot aprovado quando GRID402_WALLET_PIN_SHA256 confere', "exit={$r4['exit']} err=" . trim($r4['stderr']));
$r5 = $runBootCheck(['GRID402_SOLANA_WALLET_ADDRESS' => 'invalid!solana']);
h_assert($r5['exit'] !== 0 && str_contains($r5['stdout'] . $r5['stderr'], 'GRID402_SOLANA_WALLET_ADDRESS'), 'Boot fail-closed com carteira Solana invalida no env', "exit={$r5['exit']} err=" . trim($r5['stderr']));

// 2. Precisao uint256 e overflow ERC-20
echo "\n[2/6] Precisao uint256 e bloqueio de overflow ERC-20...\n";
h_assert(grid402_parse_erc20_amount_dec('0x0000000000000000000000000000000000000000000000000000000000001388') === '5000', 'Parse ERC-20 0x1388 = 5000');
h_assert(grid402_parse_erc20_amount_dec('0x8000000000000000') === '9223372036854775808', 'Parse ERC-20 2^63 sem sinal negativo');
h_assert(grid402_dec_cmp('9223372036854775808', '5000') === 1, 'Comparacao decimal exata 2^63 > 5000');
h_assert(grid402_dec_add('999999999999999', '1') === '1000000000000000', 'Soma decimal exata sem overflow');
h_assert(grid402_parse_erc20_amount_dec('0xzzzz') === null, 'Rejeita hex ERC-20 malformado');

$transferTopic = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
$paddedTo = '0x000000000000000000000000' . substr(GRID402_WALLET_ADDRESS, 2);
$paddedFrom = '0x0000000000000000000000001111111111111111111111111111111111111111';
$now = time();
$overflowReceipt = [
    'status' => '0x1',
    'from' => '0x1111111111111111111111111111111111111111',
    'blockNumber' => '0x100',
    'blockTimestamp' => '0x' . dechex($now - 60),
    'logs' => [[
        'address' => GRID402_USDC_CONTRACT,
        'topics' => [$transferTopic, $paddedFrom, $paddedTo],
        'data' => '0x8000000000000000',
    ]],
];
$ovRes = grid402_verify_evm_receipt_usdc($overflowReceipt, 'base', 5000, GRID402_WALLET_ADDRESS, $now);
h_assert(empty($ovRes['valid']) && ($ovRes['error'] ?? '') === 'InvalidTransferAmount', 'Multichain rejeita log ERC-20 com overflow uint64/uint256', json_encode($ovRes));

$validReceipt = $overflowReceipt;
$validReceipt['logs'][0]['data'] = '0x00000000000000000000000000000000000000000000000000000000001e8480'; // 2 USDC
$okRes = grid402_verify_evm_receipt_usdc($validReceipt, 'base', 2000000, GRID402_WALLET_ADDRESS, $now);
h_assert(!empty($okRes['valid']) && (int) ($okRes['raw_amount'] ?? 0) === 2000000, 'Multichain aceita transferencia valida de 2 USDC', json_encode($okRes));

// 3. Gate CAUD Polygon e overflow EIP-3009
echo "\n[3/6] Gate CAUD Polygon e overflow EIP-3009...\n";
$caudAsset = '0xB1EF313E3119e13f827E14D7c90E03180ac828ed';
$caudDecoded = [
    'kind' => 'evm',
    'auth_type' => 'permit2',
    'version' => 2,
    'scheme' => 'exact',
    'network' => 'eip155:137',
    'asset' => strtolower($caudAsset),
    'permit2_token' => strtolower($caudAsset),
    'permit2_spender' => '0x1111111111111111111111111111111111111111',
    'authorization' => [
        'from' => '0x1111111111111111111111111111111111111111',
        'to' => GRID402_WALLET_ADDRESS,
        'value' => '1500000',
        'validAfter' => (string) ($now - 60),
        'validBefore' => (string) ($now + 300),
        'nonce' => '1',
    ],
];
$caudValOff = grid402_validate_exact_requirements($caudDecoded, 10000, $now);
h_assert(empty($caudValOff['valid']), 'CAUD Polygon Permit2 rejeitado quando GRID402_POLYGON_CAUD_ENABLED=false', json_encode($caudValOff));

$caudReqsOff = grid402_build_payment_requirements(2, 10000, 'https://grid402.online/api/v1/abn', 'eip155:137', 'permit2', ['name' => 'CAUD'], ['asset' => $caudAsset, 'amount' => '1500000']);
h_assert(strtolower((string) ($caudReqsOff['asset'] ?? '')) === '0x3c499c542cef5e3811e1192ce70d8cc03d5c3359', 'build_payment_requirements nao trata CAUD como ativo valido quando desligado', json_encode($caudReqsOff));

$hugeEip3009 = [
    'x402Version' => 2,
    'accepted' => ['scheme' => 'exact', 'network' => 'eip155:8453', 'asset' => GRID402_USDC_CONTRACT, 'payTo' => GRID402_WALLET_ADDRESS, 'amount' => '5000'],
    'payload' => [
        'signature' => '0x' . str_repeat('ab', 65),
        'authorization' => [
            'from' => '0x1111111111111111111111111111111111111111',
            'to' => GRID402_WALLET_ADDRESS,
            'value' => '99999999999999999999999999',
            'validAfter' => (string) ($now - 60),
            'validBefore' => (string) ($now + 300),
            'nonce' => '0x' . str_repeat('12', 32),
        ],
    ],
];
$hugeCheck = grid402_validate_exact_requirements(grid402_decode_x402_payload(base64_encode((string) json_encode($hugeEip3009))), 5000, $now);
h_assert(empty($hugeCheck['valid']), 'Rejeita autorizacao EIP-3009 acima de 15 digitos decimais', json_encode($hugeCheck));

putenv('GRID402_POLYGON_CAUD_ENABLED=true');
$_ENV['GRID402_POLYGON_CAUD_ENABLED'] = 'true';
$caudPassPayload = base64_encode((string) json_encode([
    'x402Version' => 2,
    'accepted' => ['scheme' => 'exact', 'network' => 'eip155:137', 'asset' => $caudAsset, 'payTo' => GRID402_WALLET_ADDRESS, 'amount' => '300000000'],
    'payload' => [
        'signature' => '0x' . str_repeat('cd', 65),
        'permit2Authorization' => [
            'from' => '0x1111111111111111111111111111111111111111',
            'spender' => '0x2222222222222222222222222222222222222222',
            'permitted' => ['token' => $caudAsset, 'amount' => '300000000'],
            'nonce' => '42',
            'deadline' => (string) ($now + 300),
            'witness' => ['to' => GRID402_WALLET_ADDRESS, 'validAfter' => (string) ($now - 60)],
        ],
    ],
]));
$caudPassRes = grid402_verify_exact_payment($caudPassPayload, 2000000, 'https://grid402.online/api/v1/pass', $now);
h_assert(empty($caudPassRes['valid']), 'CAUD Polygon bloqueado em /api/v1/pass mesmo com flag ligada', json_encode($caudPassRes));
putenv('GRID402_POLYGON_CAUD_ENABLED=false');
unset($_ENV['GRID402_POLYGON_CAUD_ENABLED']);

// 4. Stripe hardening
echo "\n[4/6] Endurecimento Stripe (valor zero, moeda, sessao desconhecida)...\n";
$GLOBALS['grid402_stripe_secret_key_override'] = 'sk_test_mock_hardening';
$GLOBALS['grid402_stripe_transport'] = static fn(string $url, array $h, string $b, string $m): array => [
    'http_code' => 200,
    'body' => json_encode(['id' => 'cs_test_hard_001', 'url' => 'https://checkout.stripe.com/pay/cs_test_hard_001', 'livemode' => false]),
    'error' => '',
];
$stOrd = grid402_stripe_create_checkout('starter_usd');
h_assert(!empty($stOrd['ok']), 'Ordem Stripe criada para teste');

$zeroRes = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_hard_001',
    'mode' => 'payment',
    'payment_status' => 'paid',
    'amount_total' => 0,
    'currency' => 'usd',
    'metadata' => ['order_id' => $stOrd['order_id'], 'tier' => 'starter_usd'],
]);
h_assert(empty($zeroRes['ok']) && ($zeroRes['error'] ?? '') === 'InsufficientAmount', 'Stripe rejeita amount_total=0', json_encode($zeroRes));

$nprRes = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_hard_001',
    'mode' => 'payment',
    'payment_status' => 'no_payment_required',
    'amount_total' => 0,
    'currency' => 'usd',
    'metadata' => ['order_id' => $stOrd['order_id'], 'tier' => 'starter_usd'],
]);
h_assert(empty($nprRes['ok']) && ($nprRes['error'] ?? '') === 'ZeroAmountNotAccepted', 'Stripe rejeita no_payment_required', json_encode($nprRes));

$currRes = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_hard_001',
    'mode' => 'payment',
    'payment_status' => 'paid',
    'amount_total' => 500,
    'currency' => 'jpy',
    'metadata' => ['order_id' => $stOrd['order_id'], 'tier' => 'starter_usd'],
]);
h_assert(empty($currRes['ok']) && ($currRes['error'] ?? '') === 'CurrencyMismatch', 'Stripe rejeita moeda divergente (jpy != usd)', json_encode($currRes));

$foreignRes = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_foreign_999',
    'mode' => 'payment',
    'payment_status' => 'paid',
    'amount_total' => 500,
    'currency' => 'usd',
    'metadata' => ['external_app' => 'other_product'],
]);
h_assert(!empty($foreignRes['ok']) && !empty($foreignRes['ignored']), 'Stripe ignora sessao desconhecida sem metadados Grid402', json_encode($foreignRes));

$paidOk = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_hard_001',
    'mode' => 'payment',
    'payment_status' => 'paid',
    'amount_total' => 500,
    'currency' => 'usd',
    'metadata' => ['order_id' => $stOrd['order_id'], 'tier' => 'starter_usd'],
]);
h_assert(!empty($paidOk['ok']) && !empty($paidOk['pass_token']), 'Stripe aprova pagamento legitimo de 500 USD cents', json_encode($paidOk));

// Assinatura Stripe: rejeita no_payment_required e moeda divergente
$GLOBALS['grid402_stripe_transport'] = static fn(string $url, array $h, string $b, string $m): array => [
    'http_code' => 200,
    'body' => json_encode(['id' => 'cs_test_sub_hard_001', 'url' => 'https://checkout.stripe.com/pay/cs_test_sub_hard_001', 'livemode' => false]),
    'error' => '',
];
$stSub = grid402_stripe_create_checkout('pro_monthly_usd');
$subZero = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_sub_hard_001',
    'mode' => 'subscription',
    'payment_status' => 'no_payment_required',
    'amount_total' => 0,
    'currency' => 'usd',
    'subscription' => 'sub_hard_001',
    'metadata' => ['subscription_id' => $stSub['subscription_id'], 'tier' => 'pro_monthly_usd'],
]);
h_assert(empty($subZero['ok']) && ($subZero['error'] ?? '') === 'ZeroAmountNotAccepted', 'Stripe subscription rejeita no_payment_required');
$subCurr = grid402_stripe_process_checkout_session([
    'id' => 'cs_test_sub_hard_001',
    'mode' => 'subscription',
    'payment_status' => 'paid',
    'amount_total' => 1500,
    'currency' => 'eur',
    'subscription' => 'sub_hard_001',
    'metadata' => ['subscription_id' => $stSub['subscription_id'], 'tier' => 'pro_monthly_usd'],
]);
h_assert(empty($subCurr['ok']) && ($subCurr['error'] ?? '') === 'CurrencyMismatch', 'Stripe subscription rejeita moeda divergente (eur != usd)');

unset($GLOBALS['grid402_stripe_secret_key_override'], $GLOBALS['grid402_stripe_transport']);

// 5. Mercado Pago hardening
echo "\n[5/6] Endurecimento Mercado Pago (ts, moeda, collector_id, finance_pack atomico)...\n";
$secret = 'mp_test_wh_secret_123';
$badSigZeroTs = hash_hmac('sha256', 'id:12345;request-id:r1;ts:0;', $secret);
h_assert(!grid402_mp_verify_webhook_signature("ts=0,v1={$badSigZeroTs}", 'r1', '12345', $secret), 'MP rejeita webhook com ts=0 mesmo com HMAC valido');
$badSigAlphaTs = hash_hmac('sha256', 'id:12345;request-id:r1;ts:abc;', $secret);
h_assert(!grid402_mp_verify_webhook_signature("ts=abc,v1={$badSigAlphaTs}", 'r1', '12345', $secret), 'MP rejeita webhook com ts nao numerico');

$GLOBALS['grid402_mp_sandbox_override'] = false;
$GLOBALS['grid402_mp_collector_id_override'] = '999888777';
$GLOBALS['grid402_mp_http_transport'] = static fn(string $m, string $p, ?array $b = null, ?string $ik = null): array => [
    'status' => 200,
    'data' => [
        'id' => 777001,
        'status' => 'approved',
        'currency_id' => 'USD',
        'collector_id' => '999888777',
        'transaction_amount' => 12.0,
        'external_reference' => 'mp_ord_curr',
        'live_mode' => true,
    ],
    'error' => '',
];
$mpUsdRes = grid402_mp_sync_payment('777001', 'mp_ord_curr');
h_assert(empty($mpUsdRes['ok']) && ($mpUsdRes['error'] ?? '') === 'CurrencyMismatch', 'MP rejeita pagamento com currency_id != BRL', json_encode($mpUsdRes));

$GLOBALS['grid402_mp_http_transport'] = static fn(string $m, string $p, ?array $b = null, ?string $ik = null): array => [
    'status' => 200,
    'data' => [
        'id' => 777002,
        'status' => 'approved',
        'currency_id' => 'BRL',
        'collector_id' => '111222333',
        'transaction_amount' => 12.0,
        'external_reference' => 'mp_ord_col',
        'live_mode' => true,
    ],
    'error' => '',
];
$mpColRes = grid402_mp_sync_payment('777002', 'mp_ord_col');
h_assert(empty($mpColRes['ok']) && ($mpColRes['error'] ?? '') === 'CollectorMismatch', 'MP rejeita collector_id divergente quando configurado', json_encode($mpColRes));

unset($GLOBALS['grid402_mp_collector_id_override']);

// Mercado Pago zero/<=0 guard e webhook preapproval rejeitando moeda/collector sem mutar status=active
$zeroOrdId = 'mp_ord_zero_' . bin2hex(random_bytes(3));
grid402_mp_with_orders(static function (array &$store) use ($zeroOrdId): array {
    $store['orders'][$zeroOrdId] = [
        'order_id' => $zeroOrdId,
        'tier' => 'starter',
        'label' => 'Starter',
        'credits' => 400,
        'ttl_days' => 180,
        'amount_brl' => 12.0,
        'raw_usdc_units' => 2000000,
        'status' => 'pending',
        'sandbox' => false,
    ];
    return [true, true];
});
$zeroFinRes = grid402_mp_finalize_approved_order($zeroOrdId, 'mp_zero_pay_1', 0.0, false);
h_assert(empty($zeroFinRes['ok']) && ($zeroFinRes['error'] ?? '') === 'InsufficientAmount', 'MP ordem rejeita paidAmount <= 0 com InsufficientAmount', json_encode($zeroFinRes));

$GLOBALS['grid402_mp_token_override'] = 'APP_USR-test-sub-hardening';
$GLOBALS['grid402_mp_collector_id_override'] = '999888777';
$GLOBALS['grid402_mp_http_transport'] = static fn(string $m, string $p, ?array $b = null, ?string $ik = null): array => [
    'status' => 201,
    'data' => ['id' => 'pre_hard_001', 'init_point' => 'https://mp.test/pre_hard_001'],
    'error' => '',
];
$subHard = grid402_mp_sub_create('pro_monthly', 'subhard@example.com');
$subHardId = (string) ($subHard['subscription_id'] ?? '');
$zeroCycleRes = grid402_mp_sub_apply_paid_cycle($subHardId, 'auth_zero_1', 0.0, false);
h_assert(empty($zeroCycleRes['ok']) && ($zeroCycleRes['error'] ?? '') === 'InsufficientAmount', 'MP assinatura rejeita ciclo com paidAmount <= 0', json_encode($zeroCycleRes));

$GLOBALS['grid402_mp_http_transport'] = static fn(string $m, string $p, ?array $b = null, ?string $ik = null): array => [
    'status' => 200,
    'data' => [
        'id' => 'pre_hard_001',
        'status' => 'authorized',
        'external_reference' => $subHardId,
        'collector_id' => '999888777',
        'auto_recurring' => ['currency_id' => 'USD', 'transaction_amount' => 29.0],
    ],
    'error' => '',
];
$preCurrRes = grid402_mp_sub_handle_webhook_event('subscription_preapproval', 'pre_hard_001');
$subSnapshotAfterCurr = grid402_mp_with_subscriptions(static fn(array &$s): array => [$s['subscriptions'][$subHardId] ?? null, false]);
h_assert(
    empty($preCurrRes['ok'])
        && ($preCurrRes['error'] ?? '') === 'CurrencyMismatch'
        && ($subSnapshotAfterCurr['status'] ?? '') === 'pending',
    'MP preapproval webhook rejeita CurrencyMismatch sem marcar status=active',
    json_encode(['res' => $preCurrRes, 'status' => $subSnapshotAfterCurr['status'] ?? null])
);

$GLOBALS['grid402_mp_http_transport'] = static fn(string $m, string $p, ?array $b = null, ?string $ik = null): array => [
    'status' => 200,
    'data' => [
        'id' => 'pre_hard_001',
        'status' => 'authorized',
        'external_reference' => $subHardId,
        'collector_id' => '111222333',
        'auto_recurring' => ['currency_id' => 'BRL', 'transaction_amount' => 29.0],
    ],
    'error' => '',
];
$preColRes = grid402_mp_sub_handle_webhook_event('subscription_preapproval', 'pre_hard_001');
$subSnapshotAfterCol = grid402_mp_with_subscriptions(static fn(array &$s): array => [$s['subscriptions'][$subHardId] ?? null, false]);
h_assert(
    empty($preColRes['ok'])
        && ($preColRes['error'] ?? '') === 'CollectorMismatch'
        && ($subSnapshotAfterCol['status'] ?? '') === 'pending',
    'MP preapproval webhook rejeita CollectorMismatch sem marcar status=active',
    json_encode(['res' => $preColRes, 'status' => $subSnapshotAfterCol['status'] ?? null])
);
unset($GLOBALS['grid402_mp_token_override'], $GLOBALS['grid402_mp_collector_id_override']);

$GLOBALS['grid402_mp_sandbox_override'] = true;
$GLOBALS['grid402_mp_http_transport'] = static function (string $m, string $p, ?array $b = null, ?string $ik = null): array {
    if ($m === 'POST' && $p === '/v1/payments') {
        return [
            'status' => 201,
            'data' => [
                'id' => 888001,
                'status' => 'pending',
                'live_mode' => false,
                'date_of_expiration' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 1800),
                'point_of_interaction' => ['transaction_data' => ['qr_code' => '000201...', 'qr_code_base64' => 'AAA']],
            ],
            'error' => '',
        ];
    }
    return ['status' => 404, 'data' => [], 'error' => ''];
};
$fpOrd = grid402_mp_create_pix('finance_pack');
$fpAppr = grid402_mp_sandbox_approve((string) ($fpOrd['order_id'] ?? ''));
$fpSt = grid402_get_session_pass_status((string) ($fpAppr['pass_token'] ?? ''));
h_assert(
    !empty($fpAppr['ok'])
    && ($fpSt['tier'] ?? '') === 'finance_pack'
    && !empty($fpSt['locked_limits'])
    && (int) ($fpSt['credits_total'] ?? 0) === 10000
    && ($fpSt['allowed_endpoints'] ?? []) === grid402_mp_finance_pack_endpoints(),
    'finance_pack emitido atomicamente com 10000 creditos, locked_limits=true e allowed_endpoints restritos',
    json_encode($fpSt)
);
unset($GLOBALS['grid402_mp_http_transport'], $GLOBALS['grid402_mp_sandbox_override']);

// 6. Top-up Web3 bloqueado em passes locked_limits / sandbox / finance_pack
echo "\n[6/6] Bloqueio de top-up Web3 em passes sandbox / locked_limits / finance_pack...\n";
$sbxPass = grid402_issue_session_pass('demo', 5000, true);
$tuSbx = grid402_emitir_passe_por_tx('0x' . str_repeat('1', 64), 'base', (string) $sbxPass['pass_token']);
h_assert(empty($tuSbx['ok']) && ($tuSbx['error'] ?? '') === 'LockedLimitsTopupRejected', 'pass_checkout bloqueia top-up Web3 em pass sandbox', json_encode($tuSbx));

$tuFin = grid402_emitir_passe_por_tx('0x' . str_repeat('2', 64), 'base', (string) $fpAppr['pass_token']);
h_assert(empty($tuFin['ok']) && ($tuFin['error'] ?? '') === 'LockedLimitsTopupRejected', 'pass_checkout bloqueia top-up Web3 em finance_pack', json_encode($tuFin));

// Limpeza
foreach (glob($tmpDir . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmpDir);

echo "\nRESULTADO: {$passed} aprovados, {$failed} falhas\n";
exit($failed > 0 ? 1 : 0);
