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
            'live_mode' => true,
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

$visibilityFile = grid402_mp_pix_visibility_file(GRID402_FILE_MP_ORDERS);
p1_assert(grid402_mp_record_pix_visibility(str_repeat('f', 32)) === 404
    && !file_exists(GRID402_FILE_MP_ORDERS) && !file_exists($visibilityFile . '.lock'),
    'Referência desconhecida não cria arquivo de pedidos nem lock de telemetria');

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

// /pass measures only orders originally created there, even across checkout deduplication.
$_SERVER['REMOTE_ADDR'] = '203.0.113.43';
$lote = grid402_mp_create_pix('micro', 'lote@example.invalid', '', 'lote_cnpj');
$beforeReuse = $transportCalls;
$reusedLote = grid402_mp_create_pix('micro', 'lote@example.invalid', '', 'pass', true);
p1_assert(($reusedLote['reused'] ?? false) && $reusedLote['order_id'] === $lote['order_id']
    && $reusedLote['source'] === 'lote_cnpj' && !isset($reusedLote['measurement_ref'])
    && $transportCalls === $beforeReuse, 'Pix do Lote mantém origem, sem referência nem nova cobrança em /pass');

$visibilityLock = fopen($visibilityFile . '.lock', 'c');
p1_assert(flock($visibilityLock, LOCK_EX | LOCK_NB), 'Fixture adquire lock de telemetria');
$measured = grid402_mp_create_pix('starter', 'lote@example.invalid', '', 'pass', true);
$reference = (string) ($measured['measurement_ref'] ?? '');
$beforeReuse = $transportCalls;
$reusedPass = grid402_mp_create_pix('starter', 'lote@example.invalid', '', 'pass', true);
p1_assert(preg_match('/\A[0-9a-f]{32}\z/', $reference) === 1 && $reference !== $measured['order_id']
    && ($reusedPass['measurement_ref'] ?? null) === $reference && $transportCalls === $beforeReuse,
    'Criação medida em /pass gera referência opaca estável na reutilização');

$pays = [$lote['mp_payment_id'] => $lote, $measured['mp_payment_id'] => $measured];
$GLOBALS['grid402_mp_http_transport'] = static function (string $method, string $path) use ($pays): array {
    $pid = basename($path);
    $order = $pays[$pid] ?? null;
    if ($method !== 'GET' || $order === null) {
        return ['status' => 404, 'data' => [], 'error' => 'Unexpected fixture request'];
    }
    return ['status' => 200, 'data' => ['id' => $pid, 'status' => 'approved', 'payment_method_id' => 'pix',
        'external_reference' => $order['order_id'], 'transaction_amount' => $order['amount_brl'], 'live_mode' => true],
        'error' => ''];
};
$loteApproved = grid402_mp_sync_payment($lote['mp_payment_id']);
p1_assert(grid402_mp_record_pix_visibility($reference) === 503 && !file_exists($visibilityFile),
    'Telemetria ocupada devolve erro de reenvio sem gravar');
$measureApproved = grid402_mp_get_order_status($measured['order_id']);
p1_assert(($measureApproved['status'] ?? '') === 'approved'
    && (grid402_mp_get_order_status($measured['order_id'])['pass_token'] ?? null) === $measureApproved['pass_token'],
    'Criação, confirmação e consulta seguem com lock de telemetria retido');
flock($visibilityLock, LOCK_UN);
fclose($visibilityLock);
$measureReplay = grid402_mp_sync_payment($measured['mp_payment_id']);
$todayBrt = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$cohort = grid402_trend_pass_pix_funnel(GRID402_FILE_MP_ORDERS, time());
p1_assert(($loteApproved['status'] ?? '') === 'approved' && ($measureApproved['status'] ?? '') === 'approved'
    && !empty($measureReplay['idempotent'])
    && $cohort['days'][$todayBrt]['open'] === ['generated' => 1, 'qr_visible' => 0, 'approved' => 1],
    'Aprovação do Lote fica fora; Pix de /pass aprovado sem QR ou approved_at entra uma vez na coorte');

$originalOrders = file_get_contents(GRID402_FILE_MP_ORDERS);
file_put_contents($visibilityFile, '{broken');
p1_assert(grid402_mp_record_pix_visibility($reference) === 503
    && file_get_contents($visibilityFile) === '{broken'
    && file_get_contents(GRID402_FILE_MP_ORDERS) === $originalOrders,
    'Arquivo de telemetria ilegível não é sobrescrito e não altera pedidos');
unlink($visibilityFile);
$first = grid402_mp_record_pix_visibility($reference);
$observations = file_get_contents($visibilityFile);
$repeat = grid402_mp_record_pix_visibility($reference);
$events = json_decode($observations, true, 512, JSON_THROW_ON_ERROR);
$cohort = grid402_trend_pass_pix_funnel(GRID402_FILE_MP_ORDERS, time());
p1_assert($first === 204 && $repeat === 204 && count($events) === 1
    && is_int($events[hash('sha256', $reference)] ?? null)
    && file_get_contents($visibilityFile) === $observations
    && file_get_contents(GRID402_FILE_MP_ORDERS) === $originalOrders
    && $cohort['days'][$todayBrt]['open'] === ['generated' => 1, 'qr_visible' => 1, 'approved' => 1],
    'Reenvio preserva primeiro registro no arquivo de telemetria e não escreve em pedidos');

// Timestamps in UTC straddle midnight in Brasília; expiry only changes the window.
$boundary = (new DateTimeImmutable('2025-01-15T00:00:00-03:00'))->getTimestamp();
$boundaryFile = $tmpDir . '/pix_boundary.json';
$measuredOrder = ['method' => 'pix', 'source' => 'pass', 'sandbox' => false, 'status' => 'pending'];
file_put_contents($boundaryFile, json_encode([
    'pix_measurement_started_at' => $boundary - 90,
    'orders' => [
        ['pix_measurement_ref' => str_repeat('1', 32), 'created_at' => $boundary - 90,
            'expires_at' => gmdate('c', $boundary + 10)] + $measuredOrder,
        ['pix_measurement_ref' => str_repeat('2', 32), 'created_at' => $boundary + 1,
            'expires_at' => gmdate('c', $boundary + 60)] + $measuredOrder,
        ['pix_measurement_ref' => str_repeat('3', 32), 'created_at' => $boundary + 1,
            'expires_at' => gmdate('c', $boundary + 60), 'sandbox' => true] + $measuredOrder,
    ],
], JSON_THROW_ON_ERROR));
file_put_contents($visibilityFile, json_encode([hash('sha256', str_repeat('1', 32)) => $boundary - 30], JSON_THROW_ON_ERROR));
$beforeExpiry = grid402_trend_pass_pix_funnel($boundaryFile, $boundary + 5);
$afterExpiry = grid402_trend_pass_pix_funnel($boundaryFile, $boundary + 10);
p1_assert($beforeExpiry['days']['2025-01-13'] === null
    && $beforeExpiry['days']['2025-01-14']['open'] === ['generated' => 1, 'qr_visible' => 1, 'approved' => 0]
    && $afterExpiry['days']['2025-01-14']['closed'] === ['generated' => 1, 'qr_visible' => 1, 'approved' => 0]
    && $afterExpiry['days']['2025-01-15']['open'] === ['generated' => 1, 'qr_visible' => 0, 'approved' => 0],
    'Coorte usa meia-noite BRT, vencimento só move a janela e sandbox não entra');

// Limpeza
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

echo "\nResultado: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
