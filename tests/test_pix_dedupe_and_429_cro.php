<?php
/**
 * Grid402 - Testes do Passo 1 (CRO 429 bilingue + Deduplicacao/Rate Limit/Expiracao/Source do Pix + Recorte 7d no /admin)
 */

declare(strict_types=1);

define('GRID402_ADMIN_LIBRARY_ONLY', true);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

putenv('GRID402_MP_SANDBOX=false');
putenv('GRID402_MP_ACCESS_TOKEN=TEST_TOKEN_PIX_CRO');
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_MP_PIX_DEDUPE_SECONDS=1200');
putenv('GRID402_MP_PIX_RATE_LIMIT_10M=2');

require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/trend_analyzer.php';
require_once __DIR__ . '/../public_html/admin.php';

$passed = 0;
$failed = 0;

function p1_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.42';

$transportCalls = 0;
$capturedPayloads = [];
$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path, ?array $body = null, ?string $idem = null) use (&$transportCalls, &$capturedPayloads): array {
    $transportCalls++;
    if ($body !== null) {
        $capturedPayloads[] = $body;
    }
    $pid = 900000 + $transportCalls;
    return [
        'status' => 201,
        'data' => [
            'id' => $pid,
            'status' => 'pending',
            'date_of_expiration' => $body['date_of_expiration'] ?? gmdate('Y-m-d\TH:i:s.000\Z', time() + 1800),
            'point_of_interaction' => [
                'transaction_data' => [
                    'qr_code' => '000201PIXCODE_' . $pid,
                    'qr_code_base64' => base64_encode('FAKE_PNG_' . $pid),
                    'ticket_url' => 'https://mp.example/ticket/' . $pid,
                ],
            ],
        ],
    ];
};

// 1. Criacao inicial com source + date_of_expiration
$r1 = grid402_mp_create_pix('micro', 'dev1@example.com', '', 'playground_429');
p1_assert(!empty($r1['ok']) && ($r1['code'] ?? 0) === 200, '1a. Primeira criacao Pix retorna HTTP 200 ok');
p1_assert(($r1['reused'] ?? true) === false, '1b. Primeira criacao tem reused=false');
p1_assert(($r1['source'] ?? '') === 'playground_429', '1c. Source playground_429 persistido e retornado');
p1_assert($transportCalls === 1, '1d. Transport chamado exatamente 1 vez');

$expSent = (string) ($capturedPayloads[0]['date_of_expiration'] ?? '');
$expTs = $expSent !== '' ? strtotime($expSent) : false;
p1_assert(
    $expSent !== '' && $expTs !== false && ($expTs - time()) >= 1700 && ($expTs - time()) <= 1900,
    '1e. Payload enviado ao MP contem date_of_expiration (~30 min no futuro)'
);

// 2. Deduplicacao (mesmo IP + tier + email + topup)
$r2 = grid402_mp_create_pix('micro', 'dev1@example.com', '', 'playground_429');
p1_assert(
    !empty($r2['ok']) && ($r2['reused'] ?? false) === true && ($r2['order_id'] ?? '') === ($r1['order_id'] ?? ''),
    '2a. Segunda chamada identica reutiliza mesmo order_id com reused=true'
);
p1_assert($transportCalls === 1, '2b. Deduplicacao evita segunda chamada ao gateway MP');

$ordersDisk = json_decode((string) file_get_contents(GRID402_FILE_MP_ORDERS), true);
p1_assert(count($ordersDisk['orders'] ?? []) === 1, '2c. mp_orders.json permanece com exatamente 1 ordem apos reuso');

// 3. Tier diferente cria nova ordem (2a ordem dentro do limite=2)
$r3 = grid402_mp_create_pix('starter', 'dev1@example.com', '', 'pass');
p1_assert(
    !empty($r3['ok']) && ($r3['reused'] ?? true) === false && ($r3['order_id'] ?? '') !== ($r1['order_id'] ?? ''),
    '3a. Tier diferente cria nova ordem Pix (reused=false)'
);
p1_assert(($r3['source'] ?? '') === 'pass', '3b. Source pass persistido corretamente');
p1_assert($transportCalls === 2, '3c. Transport chamado 2 vezes ate aqui');

// 4. Rate limit por IP (limite=2 em 10 min -> 3a criacao distinta retorna 429)
$r4 = grid402_mp_create_pix('pro', 'dev2@example.com', '', 'dossie_kyb');
p1_assert(
    empty($r4['ok']) && ($r4['code'] ?? 0) === 429 && ($r4['error'] ?? '') === 'PixRateLimitExceeded' && (int) ($r4['retry_after'] ?? 0) > 0,
    '4. Terceira criacao distinta no mesmo IP e bloqueada com HTTP 429 PixRateLimitExceeded'
);
p1_assert($transportCalls === 2, '4b. Rate limit bloqueia antes de chamar o gateway MP');

// 5. Funil trend_analyzer + admin HTML com recent_7d e orders_by_source
$now = time();
$ordersJson = [
    'version' => 1,
    'orders' => [
        'ord_old_legacy' => [
            'order_id' => 'ord_old_legacy',
            'tier' => 'micro',
            'amount_brl' => 4.90,
            'status' => 'pending',
            'sandbox' => false,
            'created_at' => $now - (12 * 86400),
            'updated_at' => $now - (12 * 86400),
        ],
        'ord_recent_pass' => [
            'order_id' => 'ord_recent_pass',
            'tier' => 'starter',
            'amount_brl' => 12.00,
            'status' => 'approved',
            'source' => 'pass',
            'sandbox' => false,
            'created_at' => $now - 3600,
            'updated_at' => $now - 3500,
        ],
        'ord_recent_pg' => [
            'order_id' => 'ord_recent_pg',
            'tier' => 'micro',
            'amount_brl' => 4.90,
            'status' => 'pending',
            'source' => 'playground_429',
            'sandbox' => false,
            'created_at' => $now - 600,
            'updated_at' => $now - 600,
        ],
    ],
];
file_put_contents($tmpDir . '/mp_orders.json', json_encode($ordersJson));

$funnel = grid402_read_billing_funnel_metrics($tmpDir, $now);
p1_assert(
    ($funnel['recent_7d']['created'] ?? -1) === 2 && ($funnel['recent_7d']['approved'] ?? -1) === 1 && ($funnel['recent_7d']['conversion_rate_pct'] ?? -1) === 50.0,
    '5a. trend_analyzer calcula recorte recent_7d (1/2 = 50.0%)'
);
p1_assert(
    ($funnel['orders_by_source']['pass']['approved'] ?? -1) === 1
    && ($funnel['orders_by_source']['playground_429']['created'] ?? -1) === 1
    && ($funnel['orders_by_source']['legacy']['created'] ?? -1) === 1,
    '5b. trend_analyzer agrupa ordens por origem (pass, playground_429, legacy)'
);

$overview = grid402_admin_collect_billing_overview([], $tmpDir, $now);
$html = grid402_admin_render_billing_funnel_section($overview);
p1_assert(
    str_contains($html, 'id="funnel-brl-cro-breakdown"')
    && str_contains($html, 'id="funnel-recent-7d"')
    && str_contains($html, '1 aprovados / 2 gerados (50,0%')
    && str_contains($html, '<code>playground_429</code>')
    && str_contains($html, '<code>pass</code>')
    && str_contains($html, '<code>legacy</code>'),
    '5c. admin.php renderiza #funnel-brl-cro-breakdown com recorte 7d e chips de origem'
);

// 6. x402.php 429 sem autopix=1 legado
for ($i = 0; $i < 3; $i++) {
    grid402_validate_payment('demo', null, '198.51.100.77');
}
$rl429 = grid402_validate_payment('demo', null, '198.51.100.77');
p1_assert(
    ($rl429['code'] ?? 0) === 429
    && str_contains((string) ($rl429['quick_pix_pass_url'] ?? ''), '/pass?tier=micro&method=pix')
    && !str_contains((string) ($rl429['quick_pix_pass_url'] ?? ''), 'autopix=1'),
    '6. x402.php 429 emite quick_pix_pass_url sem autopix=1 legado'
);

// 7. Verificacao estatica do Card 429 bilingue + Stripe USD em index.php e i18n.js
$indexSrc = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
$i18nSrc = (string) file_get_contents(__DIR__ . '/../public_html/assets/js/i18n.js');
p1_assert(
    str_contains($indexSrc, 'id="pg-rl-stripe-checkout"')
    && str_contains($indexSrc, '/pass?tier=starter_usd&amp;lang=en')
    && str_contains($indexSrc, 'id="pg-rl-pix-countdown"')
    && str_contains($indexSrc, 'id="btn-pg-rl-verify-pix"')
    && str_contains($indexSrc, "source: 'playground_429'")
    && str_contains($indexSrc, 'verifyPlaygroundInlinePixNow'),
    '7a. index.php contem Card 429 com Stripe USD, timer Pix, verificacao manual e source playground_429'
);
p1_assert(
    str_contains($i18nSrc, "'playground.rl.stripe.cta'")
    && str_contains($i18nSrc, "'playground.rl.pix.verify_btn'")
    && str_contains($i18nSrc, "getElementById('pg-rl-checkout-flow')"),
    '7b. i18n.js contem traducoes playground.rl.* e ordenacao PT/EN do Card 429'
);

// Limpeza
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

echo "\nResultado: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
