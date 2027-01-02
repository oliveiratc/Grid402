<?php

declare(strict_types=1);

define('GRID402_EXEC', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/pass-reengagement-banner.php';
require_once __DIR__ . '/includes/pass-queue-helper.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/growth.php';
require_once __DIR__ . '/services/pass.php';
if (is_file(__DIR__ . '/services/mp_subscriptions.php')) {
    require_once __DIR__ . '/services/mp_subscriptions.php';
}
if (is_file(__DIR__ . '/services/stripe.php')) {
    require_once __DIR__ . '/services/stripe.php';
}

$rawSubmittedToken = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
$hasGetToken = isset($_GET['token']) && trim((string) $_GET['token']) !== '';
$hasPostToken = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' && array_key_exists('token', $_POST);
$filterEndpoint = trim((string) ($_POST['endpoint'] ?? $_GET['endpoint'] ?? ''));
$filterOutcome = trim((string) ($_POST['outcome'] ?? $_GET['outcome'] ?? ''));

$tokenRegex = '/^pass_g402_[a-z0-9_]{8,24}_[a-f0-9]{16}$/i';
$isHttpsReq = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

if ($hasGetToken || $hasPostToken) {
    if ($rawSubmittedToken !== '' && preg_match($tokenRegex, $rawSubmittedToken) === 1) {
        if (!headers_sent()) {
            setcookie('g402_pass_token', $rawSubmittedToken, [
                'expires' => time() + 2592000,
                'path' => '/',
                'secure' => $isHttpsReq,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['g402_pass_token'] = $rawSubmittedToken;
    } elseif ($hasPostToken && $rawSubmittedToken === '') {
        if (!headers_sent()) {
            setcookie('g402_pass_token', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $isHttpsReq,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE['g402_pass_token']);
    }

    if ($hasGetToken || $hasPostToken) {
        $cleanQuery = [];
        if ($filterEndpoint !== '') {
            $cleanQuery['endpoint'] = $filterEndpoint;
        }
        if ($filterOutcome !== '') {
            $cleanQuery['outcome'] = $filterOutcome;
        }
        $redirectTarget = '/payment-dashboard' . (!empty($cleanQuery) ? ('?' . http_build_query($cleanQuery)) : '');
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('Location: ' . $redirectTarget, true, 302);
        }
        if (empty($GLOBALS['grid402_test_no_exit'])) {
            exit;
        }
    }
}

$userIdleStats = grid402_get_user_idle_pass_stats();

$token = '';
if (!empty($_COOKIE['g402_pass_token'])) {
    $cookieTok = trim((string) $_COOKIE['g402_pass_token']);
    if (preg_match($tokenRegex, $cookieTok) === 1) {
        $token = $cookieTok;
    }
}

$pass = ($token !== '') ? grid402_get_session_pass_status($token) : null;
$statement = ($pass && !empty($pass['ok']))
    ? grid402_get_session_pass_statement($token, ['endpoint' => $filterEndpoint, 'outcome' => $filterOutcome])
    : null;

$metrics = grid402_get_metrics();
$passesStats = grid402_get_passes_stats();
$utilityServices = grid402_get_utility_services();

$baseQuery = [];
if ($filterEndpoint !== '') {
    $baseQuery['endpoint'] = $filterEndpoint;
}
if ($filterOutcome !== '') {
    $baseQuery['outcome'] = $filterOutcome;
}
$csvUrl = '/api/v1/pass/statement?' . http_build_query(array_merge($baseQuery, ['format' => 'csv']));
$jsonUrl = '/api/v1/pass/statement?' . http_build_query(array_merge($baseQuery, ['format' => 'json']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grid402 Payment Dashboard &amp; Session Pass Statement</title>
    <meta name="description" content="Track x402 Pay-per-Request volume and audit Session Pass balance, Spend Controls, and Zero-PII consumption statements in CSV or JSON.">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Grid402 Payment Dashboard & Session Pass Statement',
    'description' => 'Track x402 Pay-per-Request volume and audit Session Pass balance, Spend Controls, and Zero-PII consumption statements in CSV or JSON.',
    'path' => '/payment-dashboard',
    'card' => 'global',
    'locale' => 'en_US',
    'emit_canonical' => true,
]); ?>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --ok:#10B981; --warn:#F59E0B; --danger:#EF4444; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Segoe UI',system-ui,sans-serif; line-height:1.55; }
        main { max-width:1040px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        a { color:var(--cyan); }
        input, select { background:#111C38; border:1px solid var(--border); border-radius:6px; color:#fff; padding:.55rem .7rem; width:100%; font-size:.92rem; }
        label { display:block; font-size:.86rem; color:var(--muted); margin-bottom:.3rem; }
        button, .btn-link { display:inline-block; margin-top:.6rem; padding:.55rem 1rem; border:0; border-radius:7px; background:var(--ok); color:#04121A; font-weight:700; cursor:pointer; text-decoration:none; font-size:.9rem; }
        .btn-outline { background:transparent; border:1px solid var(--border); color:var(--text); }
        .btn-outline:hover { border-color:var(--cyan); color:var(--cyan); }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:1rem; margin-top:1rem; }
        .card { border:1px solid var(--border); background:var(--surface); border-radius:10px; padding:1.1rem; }
        .filters-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:.85rem; align-items:end; margin-top:1rem; }
        .actions-row { display:flex; gap:.6rem; flex-wrap:wrap; align-items:center; margin-top:.85rem; }
        .notice { background:rgba(0,240,255,.06); border:1px solid rgba(0,240,255,.25); border-radius:8px; padding:.8rem 1rem; margin:1rem 0; font-size:.88rem; color:#CBD5E1; }
        .table-wrap { overflow-x:auto; margin-top:1rem; border:1px solid var(--border); border-radius:10px; background:var(--surface); }
        table { width:100%; border-collapse:collapse; font-size:.86rem; }
        th, td { text-align:left; padding:.68rem .85rem; border-bottom:1px solid var(--border); white-space:nowrap; }
        th { color:var(--muted); font-weight:600; background:#091024; }
        tr:last-child td { border-bottom:none; }
        .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.76rem; font-weight:700; }
        .badge-ok { background:rgba(16,185,129,.15); color:#34D399; border:1px solid rgba(16,185,129,.35); }
        .badge-warn { background:rgba(245,158,11,.15); color:#FBBF24; border:1px solid rgba(245,158,11,.35); }
        .badge-info { background:rgba(0,240,255,.12); color:#67E8F9; border:1px solid rgba(0,240,255,.35); }
        code { color:var(--cyan); font-family:'JetBrains Mono',monospace; font-size:.84rem; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '', 'show_lang' => true]); ?>
<main>
    <?php echo grid402_pass_reengagement_banner([
        'idle_passes' => $userIdleStats['idle_passes'],
        'idle_usdc'   => $userIdleStats['idle_usdc'],
        'expires_in'  => $userIdleStats['expires_min_days'],
        'lang'        => 'en',
    ]); ?>

    <h1 data-i18n="paydash.title">Payment Dashboard</h1>
    <p data-i18n="paydash.subtitle">Tracking hub for individual x402 payments and Session Pass. Both products are distinct and displayed here with separate rules.</p>

    <div class="grid">
        <div class="card">
            <h2 data-i18n="paydash.ppr.title">Pay-per-Request</h2>
            <p data-i18n="paydash.ppr.desc">Each call is paid directly via x402/USDC. Ideal for low volume without preloading.</p>
            <p><a href="/catalog" data-i18n="paydash.ppr.link">View pricing →</a></p>
        </div>
        <div class="card">
            <h2 data-i18n="paydash.pass.title">Agent Pass</h2>
            <p data-i18n="paydash.pass.desc">Preloaded credits. Ideal for recurring consumption with &lt;15ms latency.</p>
            <p><a href="/pass" data-i18n="paydash.pass.link">Buy pass →</a></p>
        </div>
    </div>

    <h2 style="margin-top:2rem;" data-i18n="paydash.status.title">Pass Status and Usage Statement</h2>
    <form method="post" action="/payment-dashboard">
        <label for="token" data-i18n="paydash.status.label">Token pass_g402... (optional — stored in secure cookie, never in URL)</label>
        <input id="token" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>" placeholder="pass_g402_...">
        <button type="submit" data-i18n="paydash.status.btn">Check</button>
    </form>

    <?php if ($pass && !empty($pass['ok'])): ?>
        <?php
            $remaining = (int) ($pass['credits_remaining'] ?? 0);
            $totalCredits = max($remaining, (int) ($pass['credits_total'] ?? 0));
            $growthCfg = function_exists('grid402_growth_read') ? (grid402_growth_read()['config'] ?? []) : [];
            $legacyThreshold = (int) ($growthCfg['low_balance_threshold'] ?? 10);
            $lowBalanceThreshold = max($legacyThreshold, 20, (int) ceil($totalCredits * 0.15));
            $isLow = $remaining <= $lowBalanceThreshold;
            $topupUrl = '/pass?method=pix&mode=topup';
        ?>
        <?php if ($isLow): ?>
            <div class="card" style="margin-top:1rem;border-color:#F59E0B;background:#241A06;">
                <h3 style="color:#FCD34D;margin-top:0;" data-i18n="paydash.low.title">Low balance</h3>
                <p style="color:#FDE68A;"><strong><?php echo $remaining; ?> credit(s)</strong> remaining on your Session Pass (warning threshold: <?php echo $lowBalanceThreshold; ?>).</p>
                <p><a class="btn-link" href="<?php echo htmlspecialchars($topupUrl, ENT_QUOTES, 'UTF-8'); ?>" style="background:#F59E0B;color:#1F2937;" data-i18n="paydash.low.btn">Top up this Session Pass →</a></p>
            </div>
        <?php endif; ?>

        <div class="grid" style="margin-top:1rem;">
            <div class="card">
                <h3 style="margin-top:0;" data-i18n="paydash.active.title">Active Pass</h3>
                <p><strong data-i18n="paydash.active.remaining">Remaining credits:</strong> <?php echo (int) ($pass['credits_remaining'] ?? 0); ?> / <?php echo (int) ($pass['credits_total'] ?? 0); ?></p>
                <p><strong data-i18n="paydash.active.expires">Expires:</strong> <?php echo htmlspecialchars((string) ($pass['expires_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                <p><strong>Tier:</strong> <?php echo htmlspecialchars((string) ($pass['tier'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars((string) ($pass['status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)</p>
                <p style="margin-top:.75rem;"><a class="btn-link" href="<?php echo htmlspecialchars($topupUrl, ENT_QUOTES, 'UTF-8'); ?>">⚡ Top up same token (Pix / Card / USDC)</a></p>
            </div>
            <?php
                $linkedSub = ($token !== '' && function_exists('grid402_mp_sub_find_by_pass_token'))
                    ? grid402_mp_sub_find_by_pass_token($token)
                    : null;
                $linkedStripeSub = ($token !== '' && function_exists('grid402_stripe_sub_find_by_pass_token'))
                    ? grid402_stripe_sub_find_by_pass_token($token)
                    : null;
            ?>
            <?php if ($linkedSub): ?>
            <div class="card" id="linked-subscription-card">
                <h3 style="margin-top:0;">Monthly Subscription (BRL / Mercado Pago)</h3>
                <p><strong>Plan:</strong> <?php echo htmlspecialchars((string) ($linkedSub['label'] ?? $linkedSub['plan']), ENT_QUOTES, 'UTF-8'); ?> (R$ <?php echo number_format((float) ($linkedSub['amount_brl'] ?? 0), 2, ',', '.'); ?>/mo)</p>
                <p><strong>Status:</strong> <span id="sub-status-text"><?php echo htmlspecialchars((string) ($linkedSub['status'] ?? 'pending'), ENT_QUOTES, 'UTF-8'); ?></span> • <strong>Cycles paid:</strong> <?php echo (int) ($linkedSub['cycles_paid'] ?? 0); ?></p>
                <?php if (($linkedSub['status'] ?? '') !== 'cancelled'): ?>
                <button type="button" class="btn-outline" style="background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.45);color:#FCA5A5;" onclick="cancelLinkedSub('<?php echo htmlspecialchars((string) $linkedSub['subscription_id'], ENT_QUOTES, 'UTF-8'); ?>', this)">Cancel Subscription</button>
                <div id="sub-cancel-feedback" style="font-size:.82rem;margin-top:.45rem;color:var(--muted);"></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($linkedStripeSub): ?>
            <div class="card" id="linked-stripe-subscription-card">
                <h3 style="margin-top:0;">Monthly Subscription (USD / Stripe)</h3>
                <p><strong>Plan:</strong> <?php echo htmlspecialchars((string) ($linkedStripeSub['label'] ?? $linkedStripeSub['tier']), ENT_QUOTES, 'UTF-8'); ?> ($<?php echo number_format((float) ($linkedStripeSub['amount_usd'] ?? 0), 2, '.', ','); ?>/mo <?php echo htmlspecialchars((string) ($linkedStripeSub['currency'] ?? 'USD'), ENT_QUOTES, 'UTF-8'); ?>)</p>
                <p><strong>Status:</strong> <span><?php echo htmlspecialchars((string) ($linkedStripeSub['status'] ?? 'pending'), ENT_QUOTES, 'UTF-8'); ?></span> • <strong>Cycles paid:</strong> <?php echo (int) ($linkedStripeSub['cycles_paid'] ?? 0); ?> (<?php echo (int) ($linkedStripeSub['credits_per_cycle'] ?? 0); ?> cr/mo)</p>
                <?php if (!in_array((string) ($linkedStripeSub['status'] ?? ''), ['canceled', 'cancelled'], true)): ?>
                <p style="font-size:.84rem;color:var(--muted);margin-bottom:0;">To cancel or update your Stripe USD subscription, use your Stripe receipt link or email <a href="mailto:contato@grid402.online?subject=Cancel%20Stripe%20Subscription%20<?php echo rawurlencode((string) ($linkedStripeSub['subscription_id'] ?? '')); ?>">contato@grid402.online</a> with ref <code><?php echo htmlspecialchars((string) ($linkedStripeSub['subscription_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code>.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($statement && !empty($statement['ok'])): ?>
            <div class="card">
                <h3 style="margin-top:0;" data-i18n="paydash.stmt.summary_title">Filtered Statement Summary</h3>
                <p><strong data-i18n="paydash.stmt.sum_entries">Events shown:</strong> <?php echo (int) ($statement['summary']['returned_entries'] ?? 0); ?> / <?php echo (int) ($statement['retention']['stored_entries'] ?? 0); ?></p>
                <p><strong data-i18n="paydash.stmt.sum_credits">Credits debited:</strong> <?php echo (int) ($statement['summary']['total_credits_debited'] ?? 0); ?> (<?php echo htmlspecialchars((string) ($statement['summary']['total_usdc_equivalent'] ?? '0.0000'), ENT_QUOTES, 'UTF-8'); ?> USDC)</p>
                <p><strong data-i18n="paydash.stmt.sum_blocked">Blocked (403/429):</strong> <?php echo (int) ($statement['summary']['blocked_count'] ?? 0); ?> | <strong data-i18n="paydash.stmt.sum_replays">Replays:</strong> <?php echo (int) ($statement['summary']['replay_count'] ?? 0); ?></p>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($statement && !empty($statement['ok'])): ?>
            <section style="margin-top:1.75rem;" aria-labelledby="stmt-heading">
                <h2 id="stmt-heading" data-i18n="paydash.stmt.title">Session Pass Consumption Statement</h2>
                <div class="notice" data-i18n-html="paydash.stmt.retention_notice">
                    Retains up to <strong>200 most recent Zero-PII events</strong> per pass (query arguments and IP addresses are never stored). Need extended archival? Contact <a href="mailto:contato@grid402.online">contato@grid402.online</a>.
                </div>

                <form method="get" action="/payment-dashboard" class="filters-row">
                    <div>
                        <label for="stmt-endpoint" data-i18n="paydash.stmt.filter_endpoint">Endpoint filter</label>
                        <select id="stmt-endpoint" name="endpoint">
                            <option value="" data-i18n="paydash.stmt.filter_all">All</option>
                            <?php foreach (array_keys($utilityServices) as $svcKey): ?>
                                <option value="<?php echo htmlspecialchars($svcKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filterEndpoint === $svcKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($svcKey, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="stmt-outcome" data-i18n="paydash.stmt.filter_outcome">Outcome filter</label>
                        <select id="stmt-outcome" name="outcome">
                            <option value="" data-i18n="paydash.stmt.filter_all">All</option>
                            <option value="consumed" <?php echo $filterOutcome === 'consumed' ? 'selected' : ''; ?>>consumed (200)</option>
                            <option value="refunded" <?php echo $filterOutcome === 'refunded' ? 'selected' : ''; ?>>refunded (auto-refund)</option>
                            <option value="endpoint_restricted" <?php echo $filterOutcome === 'endpoint_restricted' ? 'selected' : ''; ?>>endpoint_restricted (403)</option>
                            <option value="daily_limit_exceeded" <?php echo $filterOutcome === 'daily_limit_exceeded' ? 'selected' : ''; ?>>daily_limit_exceeded (429)</option>
                            <option value="idempotent_replay" <?php echo $filterOutcome === 'idempotent_replay' ? 'selected' : ''; ?>>idempotent_replay (200)</option>
                            <option value="topup" <?php echo $filterOutcome === 'topup' ? 'selected' : ''; ?>>topup (recharge)</option>
                            <option value="subscription_renewal" <?php echo $filterOutcome === 'subscription_renewal' ? 'selected' : ''; ?>>subscription_renewal (monthly)</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" style="width:100%;" data-i18n="paydash.stmt.filter_btn">Apply Filters</button>
                    </div>
                </form>

                <div class="actions-row">
                    <a class="btn-link" href="<?php echo htmlspecialchars($csvUrl, ENT_QUOTES, 'UTF-8'); ?>" data-i18n="paydash.stmt.export_csv">Export CSV</a>
                    <a class="btn-link btn-outline" href="<?php echo htmlspecialchars($jsonUrl, ENT_QUOTES, 'UTF-8'); ?>" data-i18n="paydash.stmt.export_json">Export JSON</a>
                </div>

                <?php $entries = $statement['entries'] ?? []; ?>
                <?php if (empty($entries)): ?>
                    <div class="card" style="margin-top:1rem;">
                        <p style="margin:0;color:var(--muted);" data-i18n="paydash.stmt.empty">No statement events match the selected filters yet.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col" data-i18n="paydash.stmt.col_ts">Timestamp (UTC)</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_endpoint">Endpoint</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_outcome">Outcome</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_status">HTTP</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_credits">Credits</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_after">Balance After</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_usdc">USDC Eq.</th>
                                    <th scope="col" data-i18n="paydash.stmt.col_reqid">Request ID</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($entries as $row): ?>
                                    <?php
                                        $outcomeVal = (string) ($row['outcome'] ?? 'consumed');
                                        $badgeClass = $outcomeVal === 'consumed'
                                            ? 'badge-ok'
                                            : (($outcomeVal === 'idempotent_replay' || $outcomeVal === 'refunded') ? 'badge-info' : 'badge-warn');
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) ($row['ts'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><code>/api/v1/<?php echo htmlspecialchars((string) ($row['endpoint'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
                                        <td><span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($outcomeVal, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td><?php echo (int) ($row['http_status'] ?? 200); ?></td>
                                        <td><?php echo (int) ($row['credits_debited'] ?? 0); ?></td>
                                        <td><?php echo (int) ($row['credits_after'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($row['usdc_equivalent'] ?? '0.0000'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><code><?php echo htmlspecialchars((string) ($row['request_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php elseif ($token !== ''): ?>
        <p style="color:#F59E0B;margin-top:1rem;" data-i18n="paydash.invalid">Invalid token or pass not found.</p>
    <?php endif; ?>

    <?php
        $paidApiCalls = (int) ($metrics['total_paid_requests'] ?? 0);
        $sandboxApiCalls = (int) ($metrics['total_sandbox_requests'] ?? 0);
        $totalPageViews = (int) ($metrics['total_page_views'] ?? 0);
        $serviceCountsSum = is_array($metrics['service_counts'] ?? null)
            ? array_sum(array_map('intval', $metrics['service_counts']))
            : 0;
        $apiCallsRecorded = $serviceCountsSum > 0 ? $serviceCountsSum : (int) ($metrics['total_requests'] ?? 0);
        $paidPassesCount = isset($passesStats['paid_passes'])
            ? (int) $passesStats['paid_passes']
            : (int) ($passesStats['total_issued'] ?? 0);
        $activePaidPasses = isset($passesStats['active_paid_passes'])
            ? (int) $passesStats['active_paid_passes']
            : (int) ($passesStats['active_passes'] ?? 0);
    ?>
    <h2 style="margin-top:2.25rem;" data-i18n="paydash.summary.title">Hub summary</h2>
    <p><strong data-i18n="paydash.summary.calls">API calls recorded (excl. HTML page views):</strong> <?php echo $apiCallsRecorded; ?> (<strong><?php echo $paidApiCalls; ?></strong> paid • <?php echo $sandboxApiCalls; ?> sandbox)</p>
    <p><strong data-i18n="paydash.summary.page_views">HTML page views:</strong> <?php echo $totalPageViews; ?></p>
    <p><strong>Revenue:</strong> <?php echo number_format((float) ($metrics['total_revenue_usdc'] ?? 0), 4); ?> USDC</p>
    <p><strong data-i18n="paydash.summary.passes">Paid Session Passes issued:</strong> <?php echo $paidPassesCount; ?> (<?php echo $activePaidPasses; ?> active)</p>
</main>
<script src="/assets/js/pass_storage.js?v=3.5.0"></script>
<script>
async function cancelLinkedSub(subId, btn) {
    var tok = (document.getElementById('token') && document.getElementById('token').value.trim()) || (window.Grid402PassStorage ? window.Grid402PassStorage.load() : '');
    var fb = document.getElementById('sub-cancel-feedback');
    if (!tok) { if (fb) fb.textContent = 'Token pass_g402_... required.'; return; }
    if (btn) { btn.disabled = true; btn.textContent = 'Cancelling...'; }
    try {
        var r = await fetch('/api/v1/pass/mp-subscription-cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ subscription_id: subId, pass_token: tok })
        });
        var d = await r.json();
        if (r.ok && d.ok) {
            var st = document.getElementById('sub-status-text');
            if (st) st.textContent = 'cancelled';
            if (fb) fb.textContent = d.message || 'Subscription cancelled.';
            if (btn) btn.style.display = 'none';
        } else {
            if (fb) fb.textContent = d.message || 'Error cancelling subscription.';
            if (btn) { btn.disabled = false; btn.textContent = 'Cancel Subscription'; }
        }
    } catch (e) {
        if (fb) fb.textContent = 'Network error.';
        if (btn) { btn.disabled = false; btn.textContent = 'Cancel Subscription'; }
    }
}
(function () {
    if (!window.Grid402PassStorage) return;
    var hasServerCookieToken = <?php echo $token !== '' ? 'true' : 'false'; ?>;
    if (!hasServerCookieToken) {
        var stored = window.Grid402PassStorage.load();
        if (stored) {
            window.Grid402PassStorage.save(stored);
            if (!sessionStorage.getItem('g402_dash_cookie_synced')) {
                sessionStorage.setItem('g402_dash_cookie_synced', '1');
                window.location.reload();
            }
        }
    }
})();
</script>
<script src="/assets/js/i18n.js?v=3.12.0"></script>
</body>
</html>
