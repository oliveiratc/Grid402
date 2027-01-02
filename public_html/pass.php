<?php
// pass.php - Pagina dedicada de compra de Session Pass (Grid402)
// Suporta pagamento em BRL via Mercado Pago (Pix transparente + Checkout Pro) e Web3 (USDC na Base).
if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/pass-reengagement-banner.php';
require_once __DIR__ . '/includes/pass-queue-helper.php';
require_once __DIR__ . '/services/mercadopago.php';
require_once __DIR__ . '/services/mp_subscriptions.php';
require_once __DIR__ . '/includes/legal_footer.php';
require_once __DIR__ . '/services/multichain.php';
require_once __DIR__ . '/services/promo_pass.php';
require_once __DIR__ . '/metrics.php';

$userIdleStats = grid402_get_user_idle_pass_stats();

grid402_record_page_visit('/pass');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$packages = grid402_mp_packages();
$subPlans = grid402_mp_subscription_plans();
$requestedTopup = strtolower(trim((string) ($_GET['topup'] ?? '')));
$isSandbox = grid402_mp_is_sandbox();
$mpConfigured = $isSandbox || (grid402_mp_access_token() !== '');
$solanaEnabled = function_exists('grid402_is_solana_public_enabled') && grid402_is_solana_public_enabled();
$supportedNets = function_exists('grid402_public_networks') ? grid402_public_networks() : grid402_supported_networks();
$rapidApiAllUrl = 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities';
$requestedPromo = strtoupper(trim((string) ($_GET['promo'] ?? $_GET['code'] ?? '')));
$promoStatus = $requestedPromo !== '' ? grid402_promo_get_status($requestedPromo) : null;
$promoCampaign = (is_array($promoStatus) && !empty($promoStatus['ok'])) ? $promoStatus['campaign'] : null;
$reqTierParam = strtolower(trim((string) ($_GET['tier'] ?? '')));
$reqMethodParam = strtolower(trim((string) ($_GET['method'] ?? '')));
$reqLangParam = strtolower(trim((string) ($_GET['lang'] ?? '')));
$reqModeParam = strtolower(trim((string) ($_GET['mode'] ?? '')));
$isTopupMode = ($requestedTopup !== '' || $reqModeParam === 'topup');
$isUsdExplicit = ($reqLangParam === 'en' || in_array($reqTierParam, ['starter_usd', 'pro_monthly_usd', 'fleet_monthly_usd'], true));
$preferBrlFirst = !$isUsdExplicit && (
    in_array($reqMethodParam, ['pix', 'card'], true)
    || in_array($reqTierParam, ['micro', 'starter', 'pro', 'fleet', 'finance_pack'], true)
    || $reqLangParam === 'pt'
);
$initialHtmlLang = (
    $reqLangParam === 'pt'
    || $reqLangParam === 'pt-br'
    || $preferBrlFirst
) ? 'pt-BR' : 'en';
$passTitle = $initialHtmlLang === 'pt-BR'
    ? 'Grid402 // Comprar Session Pass (Pix, Cartão ou USDC)'
    : 'Grid402 // Buy Session Pass (Pix, Card or USDC)';
$passDesc = $initialHtmlLang === 'pt-BR'
    ? 'Compre um Session Pass pré-pago Grid402 via Pix (a partir de R$ 4,90), Cartão ou USDC (Base, Polygon, Arbitrum, Optimism e Ethereum) para chamadas M2M em menos de 15 ms.'
    : 'Buy a prepaid Grid402 Session Pass via Pix (from R$ 4.90), Card, or USDC across Base, Polygon, Arbitrum, Optimism & Ethereum for sub-15ms gasless M2M API calls.';
$passLocale = $initialHtmlLang === 'pt-BR' ? 'pt_BR' : 'en_US';
?>
<!DOCTYPE html>
<html lang="<?php echo $initialHtmlLang; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($passTitle, ENT_QUOTES, 'UTF-8'); ?></title>
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => $passTitle,
    'description' => $passDesc,
    'path' => '/pass',
    'card' => 'horizonte1-global',
    'locale' => $passLocale,
    'emit_canonical' => true,
    'emit_description' => true,
]); ?>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; --warn:#F59E0B; }
        * { box-sizing:border-box; }
        body { margin:0; font-family:'Inter','Segoe UI',system-ui,sans-serif; background:var(--bg); color:var(--text); line-height:1.6; }
        .wrap { max-width:980px; margin:0 auto; padding:2rem 1.25rem 3rem; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:1.5rem; flex-wrap:wrap; }
        .brand { font-weight:800; font-size:1.15rem; color:#fff; text-decoration:none; }
        .brand span { color:var(--cyan); }
        h1 { font-size:1.95rem; letter-spacing:-0.5px; margin:0 0 .5rem; }
        h2 { font-size:1.25rem; margin:2rem 0 .75rem; color:var(--cyan); }
        p { color:var(--muted); }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(270px,1fr)); gap:1.25rem; margin:1.5rem 0; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:1.5rem; display:flex; flex-direction:column; justify-content:space-between; }
        .card.featured { border-color:var(--blue); box-shadow:0 8px 30px rgba(0,82,255,.25); }
        .tag { font-size:.78rem; text-transform:uppercase; font-weight:700; color:var(--muted); letter-spacing:1px; margin-bottom:.4rem; }
        .price { font-size:1.75rem; font-weight:800; color:#fff; margin:.35rem 0 0; }
        .price-sub { font-size:.85rem; color:var(--muted); margin-bottom:.5rem; }
        .credits { color:var(--cyan); font-weight:700; margin-bottom:.5rem; }
        .desc { font-size:.9rem; color:var(--muted); margin-bottom:1rem; }
        .actions { display:flex; flex-direction:column; gap:.55rem; margin-top:.75rem; }
        .btn { display:inline-block; width:100%; text-align:center; padding:.7rem 1rem; border-radius:8px; font-weight:700; text-decoration:none; border:none; cursor:pointer; font-size:.92rem; }
        .btn:disabled { opacity:.6; cursor:not-allowed; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-card { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-outline { border:1px solid var(--border); color:var(--text); background:transparent; }
        .btn-outline:hover { border-color:var(--cyan); color:var(--cyan); }
        code { background:rgba(0,240,255,.08); color:var(--cyan); padding:2px 6px; border-radius:4px; font-family:'JetBrains Mono',monospace; font-size:.88rem; }
        pre { background:var(--surface); border:1px solid var(--border); border-radius:8px; padding:1rem; overflow-x:auto; color:#cbd5e1; font-size:.85rem; }
        .note { background:rgba(0,82,255,.08); border:1px solid rgba(0,82,255,.35); border-radius:8px; padding:1rem; margin:1.25rem 0; font-size:.9rem; }
        .email-row { display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin:1rem 0 0; }
        .input { flex:1; min-width:240px; padding:.68rem .9rem; border-radius:8px; border:1px solid var(--border); background:#070D1F; color:#fff; font-size:.92rem; }
        .panel { background:var(--surface); border:1px solid var(--cyan); border-radius:12px; padding:1.5rem; margin:1.5rem 0; display:none; }
        .panel.active { display:block; }
        .pix-layout { display:flex; gap:1.5rem; align-items:center; flex-wrap:wrap; margin-top:1rem; }
        .qr-box { background:#fff; padding:.6rem; border-radius:10px; width:220px; height:220px; display:flex; align-items:center; justify-content:center; }
        .qr-box img { max-width:100%; max-height:100%; display:block; }
        .pix-info { flex:1; min-width:260px; }
        .copy-row { display:flex; gap:.5rem; margin:.65rem 0; }
        #mp-pix-area .copy-row { flex-wrap:wrap; }
        #mp-pix-area .input { min-width:0; flex-basis:220px; }
        .status-pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.8rem; font-weight:700; background:rgba(245,158,11,.15); color:var(--warn); border:1px solid rgba(245,158,11,.35); }
        .status-pill.ok { background:rgba(16,185,129,.15); color:var(--green); border-color:rgba(16,185,129,.35); }
        .token-box { background:#050914; border:1px solid var(--green); border-radius:10px; padding:1rem; margin-top:.75rem; word-break:break-all; font-family:'JetBrains Mono',monospace; font-size:1rem; color:var(--cyan); }
        .g402-clickwrap-box { background:rgba(11,19,43,.95) !important; scroll-margin-top:calc(var(--g402-nav-h, 72px) + 16px); transition:border-color .2s ease, box-shadow .2s ease, background .2s ease; }
        .g402-clickwrap-box.clickwrap-ok { border-color:rgba(16,185,129,.7) !important; background:rgba(6,78,59,.92) !important; }
        .g402-clickwrap-box.clickwrap-warn { border-color:#F59E0B !important; box-shadow:0 0 0 3px rgba(245,158,11,.28); background:rgba(120,53,15,.94) !important; }
        .g402-clickwrap-alert { display:none; margin-top:.5rem; padding:.45rem .65rem; border-radius:7px; background:rgba(245,158,11,.18); border:1px solid rgba(245,158,11,.55); color:#FDE68A; font-size:.82rem; font-weight:600; line-height:1.4; }
        .g402-clickwrap-box.clickwrap-warn .g402-clickwrap-alert { display:block; }
        .pix-meta-bar { display:flex; align-items:center; justify-content:space-between; gap:.65rem; flex-wrap:wrap; padding:.5rem .75rem; border-radius:8px; background:rgba(6,11,25,.75); border:1px solid var(--border); margin-bottom:.75rem; font-size:.82rem; }
        .pix-live-status { display:inline-flex; align-items:center; gap:.45rem; color:#CBD5E1; }
        .pix-live-dot { width:8px; height:8px; border-radius:999px; background:#10B981; box-shadow:0 0 0 0 rgba(16,185,129,.7); animation:g402Pulse 1.6s infinite; flex-shrink:0; }
        @keyframes g402Pulse { 0% { box-shadow:0 0 0 0 rgba(16,185,129,.65); } 70% { box-shadow:0 0 0 7px rgba(16,185,129,0); } 100% { box-shadow:0 0 0 0 rgba(16,185,129,0); } }
        .pix-countdown { font-family:'JetBrains Mono',monospace; font-weight:700; color:#6EE7B7; background:rgba(16,185,129,.12); border:1px solid rgba(16,185,129,.35); padding:.18rem .55rem; border-radius:999px; }
        .pix-countdown.warn { color:#FCD34D; background:rgba(245,158,11,.14); border-color:rgba(245,158,11,.45); }
        .pix-actions-row { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; margin:.55rem 0 .65rem; }
        .pix-steps { display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.65rem; font-size:.78rem; color:#94A3B8; }
        .pix-steps span { background:rgba(15,23,42,.7); border:1px solid rgba(148,163,184,.2); border-radius:999px; padding:.22rem .6rem; }
        .stripe-poll-progress-wrap { display:none; margin-top:.7rem; }
        .stripe-poll-progress-wrap.active { display:block; }
        .stripe-poll-progress-track { width:100%; height:6px; border-radius:999px; background:rgba(148,163,184,.2); overflow:hidden; }
        .stripe-poll-progress-bar { width:12%; height:100%; border-radius:999px; background:linear-gradient(90deg,var(--blue),var(--cyan)); transition:width .35s ease; }
        .stripe-poll-progress-text { margin-top:.35rem; font-size:.8rem; color:#CBD5E1; }
        .g402-cw-modal-backdrop { position:fixed; inset:0; background:rgba(2,6,23,.76); display:flex; align-items:center; justify-content:center; padding:1rem; z-index:9999; }
        .g402-cw-modal-backdrop[hidden] { display:none; }
        .g402-cw-modal-dialog { width:100%; max-width:520px; background:var(--surface); border:1px solid rgba(0,240,255,.45); border-radius:14px; padding:1.25rem; box-shadow:0 20px 60px rgba(0,0,0,.55); color:var(--text); }
        .g402-cw-modal-header { display:flex; justify-content:space-between; align-items:flex-start; gap:.75rem; margin-bottom:.6rem; }
        .g402-cw-modal-title { margin:0; font-size:1.1rem; font-weight:800; color:#fff; }
        .g402-cw-modal-close { min-width:44px; min-height:44px; border:1px solid var(--border); border-radius:10px; background:rgba(15,23,42,.85); color:#E2E8F0; font-size:1.25rem; line-height:1; cursor:pointer; }
        .g402-cw-modal-close:hover { border-color:var(--cyan); color:var(--cyan); }
        .g402-cw-modal-summary { margin:0 0 .85rem; padding:.6rem .75rem; border-radius:8px; background:rgba(6,11,25,.8); border:1px solid var(--border); font-size:.88rem; color:#E2E8F0; font-weight:600; }
        .g402-cw-modal-check { display:flex; align-items:flex-start; gap:.65rem; padding:.75rem; border-radius:10px; background:rgba(15,23,42,.82); border:1px solid rgba(56,189,248,.35); font-size:.82rem; line-height:1.45; color:#CBD5E1; cursor:pointer; }
        .g402-cw-modal-check input { width:18px; height:18px; margin-top:.15rem; accent-color:#10B981; flex-shrink:0; }
        .g402-cw-modal-alert { display:none; margin-top:.6rem; padding:.5rem .7rem; border-radius:8px; background:rgba(245,158,11,.18); border:1px solid rgba(245,158,11,.55); color:#FDE68A; font-size:.82rem; font-weight:600; }
        .g402-cw-modal-alert.visible { display:block; }
        .g402-cw-modal-actions { display:flex; gap:.65rem; margin-top:1rem; justify-content:flex-end; flex-wrap:wrap; }
        .g402-cw-modal-actions .btn { min-height:44px; width:auto; padding:.65rem 1.15rem; }
        @media (max-width: 639px) {
            .g402-cw-modal-backdrop { align-items:flex-end; padding:0; }
            .g402-cw-modal-dialog { max-width:none; border-radius:16px 16px 0 0; padding:1.15rem 1rem calc(1.15rem + env(safe-area-inset-bottom, 0px)); border-bottom:none; }
            .g402-cw-modal-actions { flex-direction:column-reverse; }
            .g402-cw-modal-actions .btn { width:100%; }
        }
        @media (prefers-reduced-motion: reduce) {
            .pix-live-dot { animation:none !important; }
            .stripe-poll-progress-bar, .g402-clickwrap-box { transition:none !important; }
        }
        a { color:var(--cyan); }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '/pass', 'domain' => $domain, 'show_lang' => true]); ?>
<div class="wrap">
    <?php if (($userIdleStats['idle_passes'] ?? 0) > 0): ?>
    <?php echo grid402_pass_reengagement_banner([
        'idle_passes' => $userIdleStats['idle_passes'],
        'idle_usdc'   => $userIdleStats['idle_usdc'],
        'expires_in'  => $userIdleStats['expires_min_days'],
        'lang'        => ($initialHtmlLang === 'pt-BR' || $preferBrlFirst) ? 'pt' : 'en',
    ]); ?>
    <?php endif; ?>

    <h1 data-i18n-html="pass.title"><?php echo $initialHtmlLang === 'pt-BR' ? 'Comprar Session Pass <code>pass_g402_...</code>' : 'Buy Session Pass <code>pass_g402_...</code>'; ?></h1>
    <p data-i18n-html="pass.subtitle">Pay once with <strong>International Card / Apple Pay (USD via Stripe)</strong> or <strong>Multi-Chain USDC (Base, Arbitrum, Polygon, Optimism, or Ethereum)</strong> and instantly receive a token loaded with requests (&lt;15ms), without signing a transaction on every call. Ideal for n8n, Make, Zapier, Python, Node, and MCP.</p>

    <?php if ($promoCampaign && !empty($promoCampaign['active'])): ?>
    <!-- Promo Code Claim Box (exibida apenas quando uma campanha promocional ativa for solicitada) -->
    <section id="promo-claim-section" aria-label="Promo Code Redemption" style="margin:1.25rem 0; background:linear-gradient(135deg, rgba(0,82,255,.16), rgba(0,240,255,.10)); border:1px solid var(--cyan); border-radius:12px; padding:1.25rem; box-shadow:0 8px 28px rgba(0,240,255,.16);">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem; margin-bottom:.45rem;">
            <strong style="font-size:1.08rem; color:#fff;">⚡ <?php echo htmlspecialchars((string) $promoCampaign['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
            <span id="promo-remaining-badge" class="status-pill ok">
                <?php echo (int) $promoCampaign['remaining_claims'] . ' / ' . (int) $promoCampaign['max_claims'] . ' remaining'; ?>
            </span>
        </div>
        <p style="margin:.25rem 0 .85rem; color:#E2E8F0; font-size:.93rem;">
            <?php echo htmlspecialchars((string) $promoCampaign['description'], ENT_QUOTES, 'UTF-8'); ?>
            <br><span style="color:var(--muted); font-size:.84rem;">Code: <code><?php echo htmlspecialchars((string) $promoCampaign['code'], ENT_QUOTES, 'UTF-8'); ?></code> • Valid <?php echo (int) $promoCampaign['validity_days']; ?> days • Daily cap: <?php echo (int) $promoCampaign['daily_credit_limit']; ?> credits/day • Limit: 1 pass per IP (Zero-PII).</span>
        </p>
        <div style="display:flex; gap:.65rem; flex-wrap:wrap; align-items:center;">
            <input type="hidden" id="promo-code-input" value="<?php echo htmlspecialchars((string) $promoCampaign['code'], ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" id="btn-promo-claim" class="btn btn-card" style="width:auto; padding:.72rem 1.35rem;" onclick="claimPromoPass(this)">
                ⚡ Claim <?php echo (int) $promoCampaign['credits']; ?> Free Credits Now (No Wallet Needed)
            </button>
            <span id="promo-feedback" style="font-size:.86rem; color:var(--muted);"></span>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($isSandbox): ?>
    <div class="note" style="border-color:rgba(245,158,11,.5);background:rgba(245,158,11,.08);" data-i18n-html="pass.sandbox_note">
        <strong>Mercado Pago Sandbox Mode active:</strong> payments generated here are simulated for testing and do not perform real charges.
    </div>
    <?php elseif (!$mpConfigured): ?>
    <div id="mp-unavailable-banner" class="note" style="border-color:rgba(239,68,68,.55);background:rgba(239,68,68,.10);color:#FCA5A5;" data-i18n-html="pass.mp_unavailable">
        <strong>Checkout BRL (Mercado Pago / Pix) temporariamente indisponível neste servidor.</strong> Utilize pagamento imediato via <a href="#stripe-usd-section" style="color:#00F0FF;">Cartão Internacional (USD)</a>, <a href="#multichain-web3" style="color:#00F0FF;">USDC Web3 (5 redes EVM)</a> ou <a href="<?php echo htmlspecialchars($rapidApiAllUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color:#00F0FF;">RapidAPI Hub</a>.
    </div>
    <?php endif; ?>

    <!-- Seletor: Novo Session Pass vs Recarregar mesmo token (Top-Up) -->
    <section id="pass-mode-selector" aria-label="Session Pass purchase or top-up mode" style="margin:1.1rem 0;background:var(--surface);border:1px solid <?php echo $isTopupMode ? 'var(--cyan)' : 'var(--border)'; ?>;border-radius:12px;padding:1rem 1.25rem;">
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between;">
            <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:center;">
                <label style="display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.92rem;font-weight:700;color:#fff;">
                    <input type="radio" name="pass_order_mode" id="mode-new-pass" value="new" <?php echo !$isTopupMode ? 'checked' : ''; ?> onchange="toggleTopupMode()" />
                    <span data-i18n="pass.mode.new">Create new Session Pass</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.92rem;font-weight:700;color:var(--cyan);">
                    <input type="radio" name="pass_order_mode" id="mode-topup-pass" value="topup" <?php echo $isTopupMode ? 'checked' : ''; ?> onchange="toggleTopupMode()" />
                    <span data-i18n="pass.mode.topup">⚡ Top up existing token (keep same key)</span>
                </label>
            </div>
            <span id="topup-balance-badge" style="font-size:.82rem;color:var(--muted);"></span>
        </div>
        <div id="topup-token-row" style="display:<?php echo $isTopupMode ? 'flex' : 'none'; ?>;gap:.6rem;flex-wrap:wrap;align-items:center;margin-top:.85rem;">
            <label for="pass-topup-input" style="font-size:.84rem;color:var(--muted);" data-i18n="pass.mode.target_label">Target token:</label>
            <input type="text" id="pass-topup-input" class="input" style="min-width:260px;" placeholder="pass_g402_..." data-i18n-placeholder="pass.mode.target_placeholder" value="<?php echo htmlspecialchars($requestedTopup, ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="btn btn-outline" style="width:auto;padding:.62rem .95rem;" onclick="checkTopupTokenBalance()" data-i18n="pass.mode.check_btn">Check Balance</button>
        </div>
        <div id="first-topup-coupon-row" style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:center;margin-top:.85rem;">
            <label for="pass-coupon-input" style="font-size:.84rem;color:var(--muted);" data-i18n="pass.coupon.label"><?php echo $initialHtmlLang === 'pt-BR' ? 'Cupom de 1ª compra (+50%):' : 'First-purchase coupon (+50%):'; ?></label>
            <input type="text" id="pass-coupon-input" class="input" style="max-width:210px;text-transform:uppercase;" placeholder="<?php echo $initialHtmlLang === 'pt-BR' ? 'EX: BEMVINDO50' : 'E.G.: BEMVINDO50'; ?>" data-i18n-placeholder="pass.coupon.placeholder" value="<?php echo htmlspecialchars(strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['cupom'] ?? $_GET['coupon'] ?? $_GET['ref'] ?? '')) ?? ''), ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="btn btn-outline" style="width:auto;padding:.58rem .9rem;" onclick="checkCouponPreview()" data-i18n="pass.coupon.apply_btn"><?php echo $initialHtmlLang === 'pt-BR' ? 'Aplicar' : 'Apply'; ?></button>
            <span id="pass-coupon-feedback" style="font-size:.82rem;color:var(--muted);"></span>
        </div>
    </section>

    <!-- Painel Pix / Stripe / Checkout Status -->
    <div id="mp-status-panel" class="panel" role="region" aria-live="polite">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;">
            <strong id="mp-panel-title" style="font-size:1.1rem;" data-i18n="pass.panel.title">Payment Status</strong>
            <span id="mp-status-pill" class="status-pill" data-i18n="pass.panel.waiting">Awaiting payment...</span>
        </div>
        <p id="mp-panel-msg" style="margin:.5rem 0 0;font-size:.9rem;"></p>
        <div id="stripe-poll-progress-wrap" class="stripe-poll-progress-wrap" role="status" aria-live="polite">
            <div class="stripe-poll-progress-track"><div id="stripe-poll-progress-bar" class="stripe-poll-progress-bar"></div></div>
            <div id="stripe-poll-progress-text" class="stripe-poll-progress-text"></div>
        </div>
        <div id="stripe-pending-actions" style="display:none;margin-top:.75rem;">
            <button type="button" id="btn-stripe-retry-status" class="btn btn-card" style="width:auto;padding:.58rem 1rem;" onclick="retryStripeSessionCheck(this)" data-i18n="pass.stripe.retry_btn">Refresh Payment Status</button>
        </div>

        <div id="mp-pix-area" class="pix-layout" style="display:none;">
            <div class="qr-box"><img id="mp-qr-img" src="" alt="Pix QR Code for Grid402 Session Pass payment" /></div>
            <div class="pix-info">
                <div id="mp-pix-meta-bar" class="pix-meta-bar">
                    <span class="pix-live-status"><span class="pix-live-dot" aria-hidden="true"></span><span id="mp-pix-live-text" data-i18n="pass.pix.live_text"><?php echo $initialHtmlLang === 'pt-BR' ? 'Verificando pagamento automaticamente a cada 2s' : 'Auto-checking payment every 2s'; ?></span></span>
                    <span id="mp-pix-countdown" class="pix-countdown" data-i18n="pass.pix.countdown_initial"><?php echo $initialHtmlLang === 'pt-BR' ? 'Expira em 30:00' : 'Expires in 30:00'; ?></span>
                </div>
                <div style="font-size:.88rem;color:var(--muted);" data-i18n="pass.pix.code_label">Pix Copy and Paste Code:</div>
                <div class="copy-row">
                    <input type="text" id="mp-pix-code" class="input" readonly aria-label="Pix Copy and Paste Code" />
                    <button type="button" id="btn-mp-copy-pix" class="btn btn-pix" style="width:auto;min-width:155px;padding:.72rem 1.15rem;" onclick="copyText('mp-pix-code', this)" data-i18n="pass.pix.copy_btn">Copy Pix</button>
                </div>
                <div class="pix-actions-row">
                    <button type="button" id="btn-mp-verify-now" class="btn btn-outline" style="width:auto;padding:.55rem .95rem;font-size:.84rem;" onclick="verifyMpPixNow(this)" data-i18n="pass.pix.verify_now_btn"><?php echo $initialHtmlLang === 'pt-BR' ? '🔄 Já paguei — Verificar agora' : '🔄 I already paid — Check now'; ?></button>
                    <span id="mp-verify-feedback" style="font-size:.82rem;color:var(--muted);"></span>
                </div>
                <div style="font-size:.82rem;color:var(--muted);" data-i18n-html="pass.pix.instructions">After paying in your bank app, your <code>pass_g402_...</code> token will appear here automatically in a few seconds. Do not close this tab.</div>
                <div class="pix-steps" aria-label="Pix payment steps">
                    <span data-i18n="pass.pix.step1"><?php echo $initialHtmlLang === 'pt-BR' ? '1. Copie ou escaneie o QR' : '1. Copy or scan the QR'; ?></span>
                    <span data-i18n="pass.pix.step2"><?php echo $initialHtmlLang === 'pt-BR' ? '2. Pague no app do banco' : '2. Pay in your bank app'; ?></span>
                    <span data-i18n="pass.pix.step3"><?php echo $initialHtmlLang === 'pt-BR' ? '3. Token liberado aqui na hora' : '3. Token unlocked right here'; ?></span>
                </div>
                <div id="mp-sandbox-actions" style="display:none;margin-top:.85rem;">
                    <button type="button" id="btn-mp-sandbox-approve" class="btn btn-card" style="width:auto;" onclick="approveSandboxOrder()" data-i18n="pass.pix.sandbox_approve">Simulate Pix Approval (Sandbox)</button>
                </div>
            </div>
        </div>

        <div id="mp-success-area" style="display:none;margin-top:1rem;">
            <div style="font-size:.9rem;color:var(--green);font-weight:700;" data-i18n="pass.success.title">Session Pass issued successfully!</div>
            <div id="mp-token-value" class="token-box"></div>
            <div style="display:flex;gap:.65rem;margin-top:.75rem;flex-wrap:wrap;align-items:center;">
                <button type="button" class="btn btn-pix" style="width:auto;" onclick="copyToken(this)" data-i18n="pass.success.copy_btn">Copy Token</button>
                <button type="button" class="btn btn-outline" style="width:auto;padding:.68rem 1rem;" onclick="copyElementText('mp-token-snippet', this)" data-i18n="pass.success.copy_snippet">Copy cURL + MCP</button>
                <button type="button" id="btn-test-issued-pass" class="btn btn-card" style="width:auto;padding:.68rem 1.05rem;" onclick="testIssuedPassNow(this)" data-i18n="pass.success.test_btn">⚡ Test Pass Now (1 credit)</button>
                <span id="mp-token-meta" style="font-size:.88rem;color:var(--muted);"></span>
            </div>
            <div id="mp-test-result" role="status" aria-live="polite" style="display:none;margin-top:.85rem;background:#050914;border:1px solid var(--border);border-radius:10px;padding:.85rem 1rem;"></div>
            <pre id="mp-token-snippet" style="margin-top:1rem;"></pre>
            <div style="display:flex;gap:.75rem;margin-top:.9rem;flex-wrap:wrap;align-items:center;">
                <a class="btn btn-outline" style="width:auto;padding:.55rem 1rem;" href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer" data-i18n="pass.success.github">⭐ Star Grid402 on GitHub (MCP &amp; n8n recipes)</a>
                <a class="btn btn-outline" style="width:auto;padding:.55rem 1rem;" href="/catalog" data-i18n="pass.success.catalog">Browse all 43 APIs</a>
                <a class="btn btn-outline" style="width:auto;padding:.55rem 1rem;" href="/payment-dashboard" data-i18n="pass.success.statement">Open Usage Statement</a>
            </div>
        </div>
    </div>

    <?php echo grid402_render_clickwrap_consent('pass-clickwrap-consent'); ?>

    <div id="g402-clickwrap-modal" class="g402-cw-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="g402-cw-modal-title" hidden>
        <div class="g402-cw-modal-dialog" role="document">
            <div class="g402-cw-modal-header">
                <h2 id="g402-cw-modal-title" class="g402-cw-modal-title" data-i18n="pass.cw_modal.title"><?php echo $initialHtmlLang === 'pt-BR' ? 'Confirme os termos para continuar' : 'Confirm terms to continue'; ?></h2>
                <button type="button" id="btn-cw-modal-close" class="g402-cw-modal-close" aria-label="<?php echo $initialHtmlLang === 'pt-BR' ? 'Fechar' : 'Close'; ?>">×</button>
            </div>
            <p id="g402-cw-modal-summary" class="g402-cw-modal-summary"></p>
            <label for="pass-clickwrap-modal-consent" class="g402-cw-modal-check">
                <input type="checkbox" id="pass-clickwrap-modal-consent" name="legal_consent_modal" value="1" />
                <span data-i18n-html="legal.clickwrap.label"><?php if ($initialHtmlLang === 'pt-BR'): ?>Li e concordo com os <a href="/terms" target="_blank" rel="noopener" style="color:#00F0FF;">Termos de Uso</a>, <a href="/privacy" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Privacidade</a> e <a href="/cookies" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Cookies</a>. Para consumidores no Brasil, aplica-se o direito de arrependimento em 7 dias corridos (CDC Art. 49) para saldo não utilizado; para consumidores na União Europeia, solicito e consinto com a execução digital imediata ciente da perda do direito de desistência após o consumo dos créditos (Diretiva 2011/83/UE Art. 16(m)).<?php else: ?>I have read and agree to the <a href="/terms" target="_blank" rel="noopener" style="color:#00F0FF;">Terms of Service</a>, <a href="/privacy" target="_blank" rel="noopener" style="color:#00F0FF;">Privacy Policy</a>, and <a href="/cookies" target="_blank" rel="noopener" style="color:#00F0FF;">Cookies Policy</a>. For consumers in Brazil, a 7-day cooling-off right applies (CDC Art. 49) to unused credits; for consumers in the European Union, I request and consent to immediate digital execution and acknowledge the loss of withdrawal rights for consumed credits (Directive 2011/83/EU Art. 16(m)).<?php endif; ?></span>
            </label>
            <div id="g402-cw-modal-alert" class="g402-cw-modal-alert" role="alert"></div>
            <div class="g402-cw-modal-actions">
                <button type="button" id="btn-cw-modal-cancel" class="btn btn-outline" data-i18n="pass.cw_modal.cancel"><?php echo $initialHtmlLang === 'pt-BR' ? 'Cancelar' : 'Cancel'; ?></button>
                <button type="button" id="btn-cw-modal-continue" class="btn btn-pix" data-i18n="pass.cw_modal.continue"><?php echo $initialHtmlLang === 'pt-BR' ? 'Concordar e continuar' : 'Agree and continue'; ?></button>
            </div>
        </div>
    </div>

    <div id="payment-sections-flow" style="display:flex;flex-direction:column;gap:1.5rem;">
    <!-- Checkout Cartão Internacional / Apple Pay (USD via Stripe) -->
    <section id="stripe-usd-section" aria-label="International Card / Apple Pay (USD)" style="margin:0;background:var(--surface);border:1px solid var(--blue);border-radius:14px;padding:1.45rem;box-shadow:0 8px 28px rgba(0,82,255,.16);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.65rem;margin-bottom:.5rem;">
            <h2 style="margin:0;color:var(--cyan);" data-i18n="pass.stripe.title">💳 International Card / Apple Pay (USD)</h2>
            <span class="status-pill ok" data-i18n="pass.stripe.badge">Card · Apple Pay · Google Pay</span>
        </div>
        <p style="margin:0 0 .9rem;font-size:.92rem;color:var(--muted);" data-i18n-html="pass.stripe.desc">
            Pay directly in USD via Stripe Checkout (Visa, Mastercard, Amex, Apple Pay, Google Pay) and receive your <code>pass_g402_...</code> immediately — no crypto wallet or external marketplace required.
        </p>
        <div class="email-row" style="margin:0 0 1rem;">
            <label for="stripe-usd-email" style="font-size:.88rem;color:#CBD5E1;" data-i18n="pass.stripe.email_label">Email for receipt and token delivery (optional):</label>
            <input type="email" id="stripe-usd-email" class="input" placeholder="dev@yourcompany.com" data-i18n-placeholder="pass.email.placeholder" autocomplete="email" />
        </div>
        <div class="grid" style="margin:.75rem 0 .35rem;">
            <div class="card" style="background:#070E20;" data-stripe-tier="starter_usd">
                <div>
                    <div class="tag" data-i18n="pass.stripe.starter.tag">Starter · One-Time</div>
                    <div class="price">$5<span style="font-size:.9rem;font-weight:500;color:var(--muted);" data-i18n="pass.stripe.starter.unit"> USD</span></div>
                    <div class="price-sub" data-i18n="pass.stripe.starter.sub">One-time Card / Apple Pay • 180 days</div>
                    <div class="credits" data-i18n="pass.stripe.starter.credits">1,000 credits (100 KYB dossiers or 1,000 std calls)</div>
                    <p class="desc" data-i18n="pass.stripe.starter.desc">Issues a new Session Pass instantly or tops up an existing token below. No recurring charge.</p>
                </div>
                <div>
                    <label for="stripe-starter-topup" style="font-size:.78rem;color:var(--muted);display:block;margin-bottom:.25rem;" data-i18n="pass.stripe.starter.topup_label">Top up existing token (optional):</label>
                    <input type="text" id="stripe-starter-topup" class="input" style="min-width:0;width:100%;margin-bottom:.65rem;font-size:.84rem;padding:.52rem .75rem;" placeholder="pass_g402_... (optional)" data-i18n-placeholder="pass.stripe.starter.topup_placeholder" value="<?php echo htmlspecialchars($requestedTopup, ENT_QUOTES, 'UTF-8'); ?>" />
                    <button type="button" class="btn btn-card" onclick="startStripeUsdCheckout('starter_usd', this)" data-i18n="pass.stripe.starter.btn">Pay $5 with Card / Apple Pay</button>
                </div>
            </div>
            <div class="card featured" style="background:#070E20;" data-stripe-tier="pro_monthly_usd">
                <div>
                    <div class="tag" data-i18n="pass.stripe.pro.tag">Pro Monthly · Most Popular</div>
                    <div class="price">$15<span style="font-size:.9rem;font-weight:500;color:var(--muted);" data-i18n="pass.stripe.per_month">/mo</span></div>
                    <div class="price-sub" data-i18n="pass.stripe.pro.sub">Monthly subscription • +45 days per cycle</div>
                    <div class="credits" data-i18n="pass.stripe.pro.credits">3,500 credits/mo (cumulative)</div>
                    <p class="desc" data-i18n-html="pass.stripe.pro.desc">Cumulative credits every month on the same <code>pass_g402_...</code> token without key rotation. Cancel anytime.</p>
                </div>
                <button type="button" class="btn btn-card" onclick="startStripeUsdCheckout('pro_monthly_usd', this)" data-i18n="pass.stripe.pro.btn">Subscribe Pro ($15/mo)</button>
            </div>
            <div class="card" style="background:#070E20;" data-stripe-tier="fleet_monthly_usd">
                <div>
                    <div class="tag" data-i18n="pass.stripe.fleet.tag">Fleet Monthly · High Volume</div>
                    <div class="price">$49<span style="font-size:.9rem;font-weight:500;color:var(--muted);" data-i18n="pass.stripe.per_month">/mo</span></div>
                    <div class="price-sub" data-i18n="pass.stripe.fleet.sub">Agent fleets &amp; production • +45 days per cycle</div>
                    <div class="credits" data-i18n="pass.stripe.fleet.credits">15,000 credits/mo (cumulative)</div>
                    <p class="desc" data-i18n="pass.stripe.fleet.desc">Best unit rate ($0.0033/credit) with cumulative monthly balance on the same token. Cancel anytime.</p>
                </div>
                <button type="button" class="btn btn-card" onclick="startStripeUsdCheckout('fleet_monthly_usd', this)" data-i18n="pass.stripe.fleet.btn">Subscribe Fleet ($49/mo)</button>
            </div>
        </div>
        <div id="stripe-usd-feedback" role="status" aria-live="polite" style="font-size:.88rem;color:var(--muted);margin-top:.55rem;"></div>
    </section>

    <div id="brl-secondary-toggle-bar" style="display:none;background:rgba(15,23,42,.55);border:1px solid var(--border);border-radius:10px;padding:.75rem 1rem;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.65rem;">
        <span style="font-size:.86rem;color:var(--muted);" data-i18n="pass.brl_toggle.label">🇧🇷 Paying in Brazilian Reais (Pix / Mercado Pago BRL)?</span>
        <button type="button" id="btn-toggle-brl-options" class="btn btn-outline" style="width:auto;padding:.42rem .85rem;font-size:.82rem;" onclick="toggleBrlVisibility()" data-i18n="pass.brl_toggle.show">Show Pix &amp; BRL Options</button>
    </div>

    <section id="brl-packages-section" aria-label="BRL Packages (Mercado Pago Pix and Card)"<?php echo $preferBrlFirst ? ' style="order:-1;"' : ''; ?>>
        <h2 style="margin-top:0;" data-i18n="pass.packages.title">Packages</h2>
        <div class="email-row" style="margin:0 0 1rem;">
            <label for="mp-email" style="font-size:.9rem;color:var(--muted);" data-i18n="pass.email.label">Email for receipt and token delivery (optional):</label>
            <input type="email" id="mp-email" class="input" placeholder="dev@yourcompany.com" data-i18n-placeholder="pass.email.placeholder" autocomplete="email" />
        </div>
        <div class="note" style="border-color:rgba(16,185,129,.45);background:rgba(16,185,129,.08);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
            <div>
                <strong style="color:#10B981;" data-i18n="pass.pix_banner.title">⚡ Instant Activation via Pix BRL (No Signup / Zero-PII):</strong>
                <span style="color:var(--text);" data-i18n-html="pass.pix_banner.desc"> Start from <strong>R$ 4,90 (50 credits / 5 KYB dossiers)</strong> or pick <strong>Starter R$ 12 (400 credits = R$ 0,30/dossier, best value)</strong>. Click <em>Pay with Pix</em> — no signup or email required.</span>
            </div>
            <button type="button" id="pix-banner-cta-btn" class="btn btn-pix" style="width:auto;padding:.55rem 1rem;" onclick="startMpPix('starter', this)" <?php echo !$mpConfigured ? 'disabled' : ''; ?> data-i18n="pass.pix_banner.cta">⚡ Generate R$ 12 Pix QR Now (400 credits)</button>
        </div>
        <div class="grid" style="margin-bottom:0;">
            <?php foreach ($packages as $tier => $pkg):
                $isMicro = ($tier === 'micro');
                $usdcInt = (int) ($pkg['raw_usdc_units'] / 1000000);
                $dossiersCount = intdiv((int) $pkg['credits'], 10);
            ?>
            <div class="card <?php echo $tier === 'starter' ? 'featured' : ''; ?>" data-tier-card="<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>">
                <div>
                    <div class="tag"><span data-i18n="pass.pkg.<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>.label"><?php echo htmlspecialchars($pkg['label'], ENT_QUOTES, 'UTF-8'); ?></span><?php if ($tier === 'starter'): ?><span data-i18n="pass.pkg.best_value"> · MELHOR CUSTO-BENEFÍCIO</span><?php endif; ?></div>
                    <div class="price">R$ <?php echo number_format((float) $pkg['amount_brl'], 2, ',', '.'); ?></div>
                    <div class="price-sub" data-i18n="pass.pkg.<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>.sub">
                        <?php if ($isMicro): ?>
                            Pix / Card BRL • 5 KYB Dossiers (90d trial tier)
                        <?php elseif ($tier === 'finance_pack'): ?>
                            Exclusivo Forex, Workdays, Feriados &amp; Indicadores • 365 dias
                        <?php else: ?>
                            or <?php echo $usdcInt; ?> USDC (<?php echo count($supportedNets); ?> EVM chains) • R$ <?php echo number_format(((float) $pkg['amount_brl']) / max(1, $dossiersCount), 2, ',', '.'); ?>/dossier
                        <?php endif; ?>
                    </div>
                    <div class="credits" data-i18n="pass.pkg.<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>.credits">
                        <?php if ($tier === 'finance_pack'): ?>
                            10,000 chamadas financeiras (R$ 0,003/req)
                        <?php else: ?>
                            <?php echo number_format((int) $pkg['credits'], 0, '.', ','); ?> credits (<?php echo $dossiersCount; ?> KYB dossiers or <?php echo number_format((int) $pkg['credits'], 0, '.', ','); ?> std calls)
                        <?php endif; ?>
                    </div>
                    <p class="desc" data-i18n="pass.pkg.<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>.desc">
                        <?php if ($isMicro): ?>
                            Low-friction Pix entry pack to validate up to 5 KYB 360º Dossiers or 50 standard API calls. Valid for 90 days.
                        <?php elseif ($tier === 'starter'): ?>
                            Best entry value: 8x more credits than Micro for only R$ 12 (R$ 0,30 per KYB Dossier; 1 credit = 0.0050 USDC). Valid for 180 days.
                        <?php elseif ($tier === 'pro'): ?>
                            For autonomous AI agents and continuous automation pipelines (1,000 base + 200 bonus = 1,200 credits; 16.7% off). Valid for 180 days.
                        <?php elseif ($tier === 'finance_pack'): ?>
                            Dedicated volume pack for financial automations: 10,000 calls for Forex, Workdays, Holidays &amp; Economic Indicators. Valid for 365 days.
                        <?php else: ?>
                            Agent fleets, corporate ERP systems, and high demand (4,000 base + 2,000 bonus = 6,000 credits; 33.3% off). Valid for 365 days.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="actions">
                    <button type="button" class="btn btn-pix" onclick="startMpPix('<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>', this)" <?php echo !$mpConfigured ? 'disabled' : ''; ?> data-i18n="pass.pkg.<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>.btn_pix">Pay with Pix (R$ <?php echo number_format((float) $pkg['amount_brl'], 2, ',', '.'); ?>)</button>
                    <button type="button" class="btn btn-card" onclick="startMpCheckoutPro('<?php echo htmlspecialchars($tier, ENT_QUOTES, 'UTF-8'); ?>', this)" <?php echo !$mpConfigured ? 'disabled' : ''; ?> data-i18n="pass.btn.card">Pay with Card (Mercado Pago)</button>
                    <?php if (!$isMicro): ?>
                    <a class="btn btn-outline" href="#multichain-web3" data-i18n="pass.btn.usdc">Pay with USDC (Web3)</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Assinatura Mensal Recorrente BRL (Mercado Pago Preapproval) -->
    <section id="monthly-subscriptions" aria-label="Assinatura Mensal Recorrente BRL" style="margin:0;background:var(--surface);border:1px solid rgba(16,185,129,.4);border-radius:14px;padding:1.4rem;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.65rem;margin-bottom:.6rem;">
            <h2 style="margin:0;color:#34D399;" data-i18n="pass.subs.title">Assinatura Mensal Recorrente (BRL — Créditos Cumulativos)</h2>
            <span class="status-pill ok" data-i18n="pass.subs.badge">Sem troca de token</span>
        </div>
        <p style="margin:0 0 1rem;font-size:.92rem;color:var(--muted);" data-i18n-html="pass.subs.desc">
            Receba créditos cumulativos automaticamente todos os meses no mesmo <code>pass_g402_...</code> via Mercado Pago. Se você já tem um token em modo Top-Up acima, os créditos mensais serão somados diretamente nele.
        </p>
        <div class="email-row" style="margin:0 0 1rem;">
            <label for="mp-sub-email" style="font-size:.88rem;color:#CBD5E1;" data-i18n="pass.subs.email_label">E-mail do pagador (obrigatório para assinatura Mercado Pago):</label>
            <input type="email" id="mp-sub-email" class="input" placeholder="financeiro@suaempresa.com.br" data-i18n-placeholder="pass.subs.email_placeholder" autocomplete="email" />
        </div>
        <div class="grid" style="margin:.75rem 0;">
            <?php foreach ($subPlans as $planKey => $sp): ?>
            <div class="card" style="background:#070E20;" data-sub-plan="<?php echo htmlspecialchars($planKey, ENT_QUOTES, 'UTF-8'); ?>">
                <div>
                    <div class="tag" data-i18n="pass.subs.<?php echo htmlspecialchars($planKey, ENT_QUOTES, 'UTF-8'); ?>.label"><?php echo htmlspecialchars((string) $sp['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="price">R$ <?php echo number_format((float) $sp['amount_brl'], 2, ',', '.'); ?><span style="font-size:.9rem;font-weight:500;color:var(--muted);" data-i18n="pass.subs.per_month">/mês</span></div>
                    <div class="credits" data-i18n="pass.subs.<?php echo htmlspecialchars($planKey, ENT_QUOTES, 'UTF-8'); ?>.credits"><?php echo number_format((int) $sp['credits_per_cycle'], 0, '', '.'); ?> créditos/mês (cumulativos)</div>
                    <p class="desc" data-i18n="pass.subs.card_desc">Créditos não expiram no fim do mês enquanto ativa (+45 dias de validade por ciclo pago). Cancele quando quiser em /payment-dashboard.</p>
                </div>
                <button type="button" class="btn btn-pix" onclick="startMpSubscription('<?php echo htmlspecialchars($planKey, ENT_QUOTES, 'UTF-8'); ?>', this)" <?php echo !$mpConfigured ? 'disabled' : ''; ?> data-i18n="pass.subs.<?php echo htmlspecialchars($planKey, ENT_QUOTES, 'UTF-8'); ?>.btn">
                    Assinar <?php echo htmlspecialchars((string) $sp['label'], ENT_QUOTES, 'UTF-8'); ?> (R$ <?php echo number_format((float) $sp['amount_brl'], 2, ',', '.'); ?>/mês)
                </button>
            </div>
            <?php endforeach; ?>
        </div>
        <div id="mp-sub-feedback" style="font-size:.88rem;color:var(--muted);margin-top:.5rem;"></div>
        <?php if ($isSandbox): ?>
        <div id="mp-sub-sandbox-box" style="display:none;margin-top:.75rem;">
            <button type="button" class="btn btn-card" style="width:auto;" onclick="approveSandboxSubscription()" data-i18n="pass.subs.sandbox_approve">Simular Pagamento de Assinatura (Sandbox)</button>
        </div>
        <?php endif; ?>

        <details style="margin-top:1.1rem;padding:.85rem 1rem;border-radius:10px;background:#070E20;border:1px solid var(--border);">
            <summary style="cursor:pointer;font-size:.88rem;font-weight:700;color:#FCA5A5;" data-i18n="pass.subs.cancel.summary">Cancelar Assinatura Existente (com Token ou E-mail do Pagador)</summary>
            <div style="margin-top:.75rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.65rem;align-items:end;">
                <div>
                    <label for="cancel-sub-id" style="font-size:.8rem;color:var(--muted);display:block;margin-bottom:.25rem;" data-i18n="pass.subs.cancel.id_label">ID da Assinatura (subscription_id)</label>
                    <input type="text" id="cancel-sub-id" class="input" placeholder="sub_..." data-i18n-placeholder="pass.subs.cancel.id_placeholder" />
                </div>
                <div>
                    <label for="cancel-sub-token" style="font-size:.8rem;color:var(--muted);display:block;margin-bottom:.25rem;" data-i18n="pass.subs.cancel.token_label">Token Session Pass (opcional se informar e-mail)</label>
                    <input type="text" id="cancel-sub-token" class="input" placeholder="pass_g402_..." data-i18n-placeholder="pass.subs.cancel.token_placeholder" />
                </div>
                <div>
                    <label for="cancel-sub-email" style="font-size:.8rem;color:var(--muted);display:block;margin-bottom:.25rem;" data-i18n="pass.subs.cancel.email_label">E-mail da Assinatura (alternativo ao token)</label>
                    <input type="email" id="cancel-sub-email" class="input" placeholder="financeiro@suaempresa.com.br" data-i18n-placeholder="pass.subs.cancel.email_placeholder" />
                </div>
                <div>
                    <button type="button" class="btn btn-outline" style="border-color:rgba(239,68,68,.55);color:#FCA5A5;" onclick="cancelMpSubAlt(this)" data-i18n="pass.subs.cancel.btn">Cancelar Assinatura</button>
                </div>
            </div>
            <div id="cancel-sub-alt-feedback" style="margin-top:.55rem;font-size:.84rem;color:var(--muted);"></div>
        </details>
    </section>

    <section id="guarantees-section" aria-label="Transparent Billing Guarantees" style="margin:0; background:rgba(16,185,129,.06); border:1px solid rgba(16,185,129,.3); border-radius:12px; padding:1.15rem 1.25rem;">
        <h2 style="margin:0 0 .85rem; font-size:1.05rem; color:#34D399;" data-i18n="guarantees.title">Transparent Billing Guarantees</h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:.9rem;">
            <div>
                <strong style="display:block; font-size:.9rem; color:#F8FAFC; margin-bottom:.25rem;" data-i18n="guarantees.g1.title">Errors Never Bill (Auto-Refund)</strong>
                <span style="font-size:.83rem; color:var(--muted);" data-i18n-html="guarantees.g1.desc">If any call fails (HTTP ≠ 200), Session Pass credits are refunded automatically and x402 facilitator settlement is aborted.</span>
            </div>
            <div>
                <strong style="display:block; font-size:.9rem; color:#F8FAFC; margin-bottom:.25rem;" data-i18n="guarantees.g2.title">Free Safe Retries (300s)</strong>
                <span style="font-size:.83rem; color:var(--muted);" data-i18n-html="guarantees.g2.desc">Send an <code>Idempotency-Key</code> header to safely retry requests after network timeouts with zero duplicate billing for 5 minutes.</span>
            </div>
            <div>
                <strong style="display:block; font-size:.9rem; color:#F8FAFC; margin-bottom:.25rem;" data-i18n="guarantees.g3.title">Clear Credit Consumption</strong>
                <span style="font-size:.83rem; color:var(--muted);" data-i18n-html="guarantees.g3.desc"><code>1 credit = 0.0050 USDC</code> on standard routes; composite bundles consume 2 to 10 credits (e.g., 400 credits = 400 standard calls or 40 KYB 360º Dossiers).</span>
            </div>
        </div>
    </section>

    <section id="multichain-web3" style="margin:0; background:var(--surface); border:1px solid rgba(0,240,255,.35); border-radius:14px; padding:1.5rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem; margin-bottom:.75rem;">
            <h2 style="margin:0; font-size:1.25rem;" data-i18n="pass.web3.title">⚡ Multi-Chain Web3 Payment (USDC)</h2>
            <span style="font-size:.78rem; padding:.2rem .65rem; border-radius:999px; background:rgba(0,240,255,.12); color:var(--cyan); border:1px solid rgba(0,240,255,.3);"><?php echo count($supportedNets); ?> <span data-i18n="pass.web3.badge">Supported Chains</span></span>
        </div>
        <p style="margin-top:0; color:var(--muted); font-size:.92rem;" data-i18n-html="pass.web3.subtitle">
            Choose your preferred blockchain to issue a Session Pass (<strong>2 USDC</strong> Starter • <strong>5 USDC</strong> Pro • <strong>20 USDC</strong> Fleet) with zero bridge fees:
        </p>

        <div id="pass-network-selector" role="radiogroup" aria-label="Select Web3 network" style="display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:1.1rem;">
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="base" onclick="selectPassNetwork('base')" style="width:auto; padding:.45rem .85rem; border-color:var(--cyan); background:rgba(0,240,255,.15); color:#fff;">🔵 Base</button>
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="arbitrum" onclick="selectPassNetwork('arbitrum')" style="width:auto; padding:.45rem .85rem;">🔷 Arbitrum</button>
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="polygon" onclick="selectPassNetwork('polygon')" style="width:auto; padding:.45rem .85rem;">🟣 Polygon</button>
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="optimism" onclick="selectPassNetwork('optimism')" style="width:auto; padding:.45rem .85rem;">🔴 Optimism</button>
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="ethereum" onclick="selectPassNetwork('ethereum')" style="width:auto; padding:.45rem .85rem;">⟠ Ethereum</button>
            <?php if ($solanaEnabled && isset($supportedNets['solana'])): ?>
            <button type="button" class="btn btn-outline pass-net-btn" data-chain="solana" onclick="selectPassNetwork('solana')" style="width:auto; padding:.45rem .85rem;">◎ Solana (SPL)</button>
            <?php endif; ?>
        </div>

        <!-- 1-Click EIP-1193 Wallet Checkout (MetaMask, Coinbase Wallet, Rabby) -->
        <div id="pass-web3-wallet-box" style="background:rgba(0,82,255,.10); border:1px solid rgba(0,82,255,.4); border-radius:10px; padding:1rem; margin-bottom:1rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.65rem; margin-bottom:.75rem;">
                <strong style="font-size:.94rem; color:#F8FAFC;" data-i18n="pass.web3.wallet_title">1-Click Wallet Checkout (MetaMask / EIP-1193)</strong>
                <div id="pass-web3-tier-selector" role="radiogroup" aria-label="Select USDC package" style="display:flex; gap:.4rem; flex-wrap:wrap;">
                    <button type="button" class="btn btn-outline pass-tier-btn" data-tier="starter" data-usdc="2" onclick="selectWeb3Tier('starter', 2)" style="width:auto; padding:.38rem .72rem; font-size:.82rem; border-color:var(--cyan); background:rgba(0,240,255,.15); color:#fff;">Starter — 2 USDC (400 cr)</button>
                    <button type="button" class="btn btn-outline pass-tier-btn" data-tier="pro" data-usdc="5" onclick="selectWeb3Tier('pro', 5)" style="width:auto; padding:.38rem .72rem; font-size:.82rem;">Pro — 5 USDC (1,200 cr)</button>
                    <button type="button" class="btn btn-outline pass-tier-btn" data-tier="fleet" data-usdc="20" onclick="selectWeb3Tier('fleet', 20)" style="width:auto; padding:.38rem .72rem; font-size:.82rem;">Fleet — 20 USDC (6,000 cr)</button>
                </div>
            </div>
            <div style="display:flex; gap:.65rem; flex-wrap:wrap; align-items:center;">
                <button type="button" id="btn-pass-wallet-pay" class="btn btn-card" style="width:auto; padding:.7rem 1.25rem;" onclick="connectAndPayWeb3Pass(this)" data-i18n="pass.web3.wallet_btn">🦊 Connect Wallet &amp; Pay (MetaMask / EIP-1193)</button>
                <span id="pass-wallet-status" style="font-size:.84rem; color:#CBD5E1;" data-i18n="pass.web3.wallet_status">Sends official USDC transfer on the selected EVM chain and auto-issues your pass.</span>
            </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:.85rem; margin-bottom:1rem;">
            <div style="background:#060B19; border:1px solid var(--border); border-radius:10px; padding:.85rem 1rem;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; margin-bottom:.35rem;">
                    <span style="font-size:.78rem; color:var(--muted);" data-i18n="pass.web3.evm_label">EVM Wallet (Base, Arbitrum, Polygon, Optimism, Ethereum):</span>
                    <button type="button" class="btn btn-outline" style="width:auto; padding:.22rem .55rem; font-size:.75rem;" onclick="copyElementText('pass-evm-addr', this)" aria-label="Copy EVM wallet address" data-i18n="pass.web3.copy_evm">Copy EVM</button>
                </div>
                <code id="pass-evm-addr" style="color:var(--cyan); font-size:.82rem; word-break:break-all;"><?php echo htmlspecialchars((string) $supportedNets['base']['recipient'], ENT_QUOTES, 'UTF-8'); ?></code>
            </div>
            <?php if ($solanaEnabled && isset($supportedNets['solana'])): ?>
            <div style="background:#060B19; border:1px solid var(--border); border-radius:10px; padding:.85rem 1rem;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; margin-bottom:.35rem;">
                    <span style="font-size:.78rem; color:var(--muted);" data-i18n="pass.web3.sol_label">Solana Wallet (SPL USDC):</span>
                    <button type="button" class="btn btn-outline" style="width:auto; padding:.22rem .55rem; font-size:.75rem;" onclick="copyElementText('pass-sol-addr', this)" aria-label="Copy Solana wallet address" data-i18n="pass.web3.copy_sol">Copy Solana</button>
                </div>
                <code id="pass-sol-addr" style="color:#10B981; font-size:.82rem; word-break:break-all;"><?php echo htmlspecialchars((string) $supportedNets['solana']['recipient'], ENT_QUOTES, 'UTF-8'); ?></code>
            </div>
            <?php endif; ?>
        </div>

        <div id="pass-selected-net-info" style="font-size:.85rem; color:#CBD5E1; margin-bottom:.85rem; overflow-wrap:anywhere; word-break:break-word;">
            <span data-i18n="pass.web3.active_chain_label"><?php echo $initialHtmlLang === 'pt-BR' ? 'Rede ativa:' : 'Active chain:'; ?></span> <strong style="color:var(--cyan);">Base Mainnet</strong> • <span data-i18n="pass.web3.usdc_contract_label"><?php echo $initialHtmlLang === 'pt-BR' ? 'Contrato USDC:' : 'USDC Contract:'; ?></span> <code style="overflow-wrap:anywhere; word-break:break-all;"><?php echo htmlspecialchars((string) $supportedNets['base']['usdc_contract'], ENT_QUOTES, 'UTF-8'); ?></code>
        </div>

        <div style="display:flex; gap:.6rem; flex-wrap:wrap; align-items:center;">
            <input type="text" id="pass-mc-tx-input" placeholder="<?php echo $initialHtmlLang === 'pt-BR' ? ($solanaEnabled ? 'Cole seu tx_hash USDC (0x...) ou assinatura Base58 Solana' : 'Cole seu tx_hash USDC EVM (0x...)') : ($solanaEnabled ? 'Paste your USDC tx_hash (0x...) or Solana Base58 signature' : 'Paste your EVM USDC tx_hash (0x...)'); ?>" data-i18n-placeholder="pass.web3.tx_placeholder" aria-label="USDC transaction hash" style="flex:1; min-width:240px; padding:.65rem .85rem; border-radius:8px; border:1px solid var(--border); background:#060B19; color:#fff; font-family:monospace; font-size:.86rem;">
            <button type="button" class="btn btn-pix" style="width:auto;" onclick="validateMultiChainPass(this)" data-i18n="pass.web3.validate_btn">⚡ Validate Transaction &amp; Issue Pass</button>
        </div>
        <div id="pass-mc-feedback" style="margin-top:.65rem; font-size:.86rem; color:var(--muted);"></div>
    </section>

    <!-- Link secundário discreto para RapidAPI (alternativa de marketplace) -->
    <section id="rapidapi-usd-section" aria-label="Marketplace Alternative (RapidAPI)" style="margin:0; background:rgba(15,23,42,.45); border:1px solid var(--border); border-radius:10px; padding:.7rem 1rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.6rem;">
        <div style="flex:1; min-width:220px; font-size:.82rem; color:var(--muted);">
            <span data-i18n="pass.usd.desc">Marketplace alternative: prefer paying through RapidAPI Hub instead of direct Stripe Checkout?</span>
        </div>
        <a id="btn-pass-rapidapi-usd" style="font-size:.82rem; color:var(--muted); text-decoration:underline; white-space:nowrap;" href="<?php echo htmlspecialchars($rapidApiAllUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" data-i18n="pass.usd.cta">Pay via RapidAPI Hub (secondary alternative) →</a>
    </section>
    </div>

    <h2 data-i18n="pass.howto.title">How to use the token</h2>
    <pre>curl -s -H "X-Payment: pass_g402_YOUR_TOKEN_HERE" \
  "https://grid402.online/api/v1/cnpj?cnpj=00000000000191"</pre>
    <p data-i18n-html="pass.howto.desc">Or connect via Remote MCP (<code>https://grid402.online/mcp</code> with header <code>Authorization: Bearer pass_g402_...</code>) or set <code>GRID402_SESSION_PASS=pass_g402_...</code> in <code>grid402-mcp</code> or n8n.</p>
    <p><a class="btn btn-outline" style="width:auto;" href="/payment-dashboard" data-i18n="paydash.stmt.title">Session Pass Consumption Statement</a></p>
    <?php echo grid402_render_legal_footer(); ?>
</div>

<script>
const PASS_MULTICHAIN = <?php echo json_encode($supportedNets, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
let selectedPassChain = 'base';
let selectedWeb3Tier = 'starter';
let selectedWeb3Usdc = 2;
let mpCurrentOrderId = null;
let mpCurrentSubId = null;
let mpPollTimer = null;
let mpPixCountdownTimer = null;
let pendingPix = null;
let stopWatchingQr = null;
let lastIssuedPassToken = '';
const MP_PENDING_PIX_KEY = 'g402_pending_mp_pix';
const MP_APPROVED_PIX_KEY = 'g402_approved_mp_order';
function saveCheckoutClaim(id, secret) {
    if (!id || !secret) return;
    try { sessionStorage.setItem('g402_checkout_claim_' + id, secret); } catch (_) {}
}
function checkoutClaimHeaders(id) {
    let secret = '';
    try { secret = sessionStorage.getItem('g402_checkout_claim_' + id) || ''; } catch (_) {}
    return secret ? { 'X-Grid402-Claim': secret } : {};
}
function clearApprovedMpOrder() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(MP_APPROVED_PIX_KEY) || 'null');
        if (saved?.tabName && window.name === saved.tabName) window.name = '';
        sessionStorage.removeItem(MP_APPROVED_PIX_KEY);
    } catch (_) { try { sessionStorage.removeItem(MP_APPROVED_PIX_KEY); } catch (_) {} }
}
function generatePixUuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }
    if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }
    return '';
}

function getPixEntryKey(createIfMissing = false) {
    const navKey = window.navigation?.currentEntry?.key;
    if (navKey) return String(navKey);
    try {
        const stateObj = (window.history && window.history.state && typeof window.history.state === 'object')
            ? window.history.state
            : null;
        if (stateObj && typeof stateObj.g402PixEntryKey === 'string' && stateObj.g402PixEntryKey.startsWith('hs:')) {
            return stateObj.g402PixEntryKey;
        }
        if (createIfMissing && window.history && typeof window.history.replaceState === 'function') {
            const uuid = generatePixUuid();
            if (!uuid) return '';
            const hsKey = 'hs:' + uuid;
            const nextState = Object.assign({}, stateObj || {}, { g402PixEntryKey: hsKey });
            window.history.replaceState(nextState, '', window.location.href);
            return hsKey;
        }
    } catch (_) {}
    return '';
}

function getPixTabName(createIfMissing = false, existingTabName = '') {
    if (existingTabName) return existingTabName;
    if (createIfMissing && !window.name) {
        const uuid = generatePixUuid();
        if (!uuid) return '';
        const name = 'g402-pix-' + uuid;
        window.name = name;
        return name;
    }
    return '';
}

function rememberApprovedMpOrder(orderId) {
    try {
        const entryKey = getPixEntryKey(false);
        if (!pendingPix || pendingPix.order_id !== orderId || !entryKey ||
            pendingPix.entryKey !== entryKey || !pendingPix.tabName ||
            pendingPix.tabName !== window.name) return '';
        sessionStorage.setItem(MP_APPROVED_PIX_KEY, JSON.stringify({
            order_id: orderId, tabName: pendingPix.tabName, entryKey
        }));
        return pendingPix.tabName;
    } catch (_) { return ''; }
}

function isPtPassUi() {
    return (typeof currentLanguage !== 'undefined' && currentLanguage === 'pt') || !!window.__g402PreferBrlFirst;
}

function stopMpPixCountdown() {
    if (mpPixCountdownTimer) {
        clearInterval(mpPixCountdownTimer);
        mpPixCountdownTimer = null;
    }
}

function clearPendingMpPix() {
    if (pendingPix?.tabName && window.name === pendingPix.tabName) window.name = '';
    pendingPix = null;
    stopWatchingQr?.();
    mpCurrentOrderId = null;
    document.getElementById('mp-pix-area').style.display = 'none';
    document.getElementById('mp-qr-img').removeAttribute('src');
    document.getElementById('mp-pix-code').value = '';
    document.getElementById('mp-sandbox-actions').style.display = 'none';
    try { sessionStorage.removeItem(MP_PENDING_PIX_KEY); } catch (_) {}
}

function finishMpOrder(status) {
    clearInterval(mpPollTimer);
    mpPollTimer = null;
    stopMpPixCountdown();
    clearPendingMpPix();
    const pt = isPtPassUi();
    const expired = status === 'expired';
    const title = expired ? (pt ? 'QR Code Pix expirado' : 'Pix QR Code expired')
        : (pt ? 'Pagamento não concluído' : 'Payment not completed');
    showPanel(title, pt ? 'Escolha o pacote novamente para gerar um novo código.' : 'Select your package again to generate a new code.');
    document.getElementById('mp-status-pill').textContent = title;
}

function resolvePixExpiryMs(expiresAtIso, isFresh = false) {
    const nowMs = Date.now();
    const parsedMs = Date.parse(expiresAtIso);
    if (!Number.isFinite(parsedMs)) {
        return nowMs + 30 * 60 * 1000;
    }
    if (isFresh && parsedMs <= nowMs + 30 * 1000) {
        return nowMs + 30 * 60 * 1000;
    }
    return parsedMs;
}

function isPixExpiredIso(expiresAtIso) {
    const parsedMs = Date.parse(expiresAtIso);
    return Number.isFinite(parsedMs) && parsedMs <= Date.now();
}

function startMpPixCountdown(expiresAtIso, isFresh = false) {
    stopMpPixCountdown();
    const el = document.getElementById('mp-pix-countdown');
    const liveEl = document.getElementById('mp-pix-live-text');
    if (!el) return;
    const expMs = resolvePixExpiryMs(expiresAtIso, isFresh);
    const tick = () => {
        const remSec = Math.max(0, Math.ceil((expMs - Date.now()) / 1000));
        const mm = String(Math.floor(remSec / 60)).padStart(2, '0');
        const ss = String(remSec % 60).padStart(2, '0');
        const isPt = isPtPassUi();
        if (!(remSec > 0)) {
            finishMpOrder('expired');
            return;
        }
        el.classList.toggle('warn', remSec <= 300);
        el.textContent = (isPt ? 'Expira em ' : 'Expires in ') + mm + ':' + ss;
        if (liveEl) {
            liveEl.textContent = isPt
                ? 'Verificando pagamento automaticamente a cada 2s'
                : 'Auto-checking payment every 2s';
        }
    };
    mpPixCountdownTimer = setInterval(tick, 1000);
    tick();
}

function getSelectedTopupToken() {
    const rad = document.getElementById('mode-topup-pass');
    const inp = document.getElementById('pass-topup-input');
    if (rad && rad.checked && inp) {
        return inp.value.trim();
    }
    return '';
}

function toggleTopupMode() {
    const rad = document.getElementById('mode-topup-pass');
    const row = document.getElementById('topup-token-row');
    const inp = document.getElementById('pass-topup-input');
    const isTopup = !!(rad && rad.checked);
    if (row) row.style.display = isTopup ? 'flex' : 'none';
    const couponRow = document.getElementById('first-topup-coupon-row');
    if (couponRow) couponRow.style.opacity = isTopup ? '0.5' : '1';
    if (isTopup && inp && !inp.value.trim() && window.Grid402PassStorage) {
        const stored = window.Grid402PassStorage.load();
        if (stored) inp.value = stored;
    }
    if (isTopup && inp && inp.value.trim()) {
        const stripeTopup = document.getElementById('stripe-starter-topup');
        if (stripeTopup && !stripeTopup.value.trim()) {
            stripeTopup.value = inp.value.trim();
        }
        checkTopupTokenBalance();
    }
    if (typeof checkCouponPreview === 'function') checkCouponPreview();
}

async function checkTopupTokenBalance() {
    const inp = document.getElementById('pass-topup-input');
    const badge = document.getElementById('topup-balance-badge');
    const tok = inp ? inp.value.trim() : '';
    if (!tok) {
        if (badge) badge.textContent = 'Enter a pass_g402_... token.';
        return;
    }
    try {
        const r = await fetch('/api/v1/pass/balance?token=' + encodeURIComponent(tok));
        const d = await r.json();
        if (r.ok && d.ok) {
            if (badge) {
                badge.style.color = '#34D399';
                badge.textContent = '✓ Current balance: ' + d.credits_remaining + ' credits (' + (d.tier || 'standard') + ')';
            }
        } else {
            if (badge) {
                badge.style.color = '#F59E0B';
                badge.textContent = d.message || 'Token not found or expired.';
            }
        }
    } catch (_) {
        if (badge) badge.textContent = 'Error checking balance.';
    }
}

function selectWeb3Tier(tier, usdc) {
    selectedWeb3Tier = tier;
    selectedWeb3Usdc = Number(usdc) || 2;
    document.querySelectorAll('.pass-tier-btn').forEach(btn => {
        const active = btn.getAttribute('data-tier') === tier;
        btn.style.borderColor = active ? 'var(--cyan)' : 'var(--border)';
        btn.style.background = active ? 'rgba(0,240,255,.15)' : 'transparent';
        btn.style.color = active ? '#fff' : 'var(--text)';
    });
}

function selectPassNetwork(slug) {
    if (!PASS_MULTICHAIN[slug]) return;
    selectedPassChain = slug;
    const cfg = PASS_MULTICHAIN[slug];
    document.querySelectorAll('.pass-net-btn').forEach(btn => {
        const active = btn.getAttribute('data-chain') === slug;
        btn.style.borderColor = active ? 'var(--cyan)' : 'var(--border)';
        btn.style.background = active ? 'rgba(0,240,255,.15)' : 'transparent';
        btn.style.color = active ? '#fff' : 'var(--text)';
    });
    const info = document.getElementById('pass-selected-net-info');
    const isPt = isPtPassUi();
    if (info) {
        info.textContent = '';
        info.style.overflowWrap = 'anywhere';
        info.style.wordBreak = 'break-word';
        info.appendChild(document.createTextNode(trPass('pass.web3.active_chain_label', isPt ? 'Rede ativa:' : 'Active chain:') + ' '));
        const netStrong = document.createElement('strong');
        netStrong.style.color = 'var(--cyan)';
        netStrong.textContent = String(cfg.display_name || '');
        info.appendChild(netStrong);
        info.appendChild(document.createTextNode(' • ' + trPass('pass.web3.contract_mint_label', isPt ? 'Contrato/Mint USDC:' : 'USDC Contract/Mint:') + ' '));
        const contractCode = document.createElement('code');
        contractCode.style.overflowWrap = 'anywhere';
        contractCode.style.wordBreak = 'break-all';
        contractCode.textContent = String(cfg.usdc_contract || '');
        info.appendChild(contractCode);
    }
    const inp = document.getElementById('pass-mc-tx-input');
    if (inp) {
        inp.placeholder = cfg.type === 'solana'
            ? trPass('pass.web3.tx_placeholder_sol', isPt ? 'Cole a assinatura Base58 da transferência Solana SPL USDC' : 'Paste the Base58 signature of your Solana SPL USDC transfer')
            : trPass('pass.web3.tx_placeholder_evm_tpl', isPt ? 'Cole o tx_hash (0x...) da transferência USDC na {chain}' : 'Paste the tx_hash (0x...) of your USDC transfer on {chain}').replace('{chain}', String(cfg.display_name || ''));
    }
}

function loadSolanaWeb3Script() {
    if (window.solanaWeb3 && typeof window.solanaWeb3.Transaction === 'function') {
        return Promise.resolve(window.solanaWeb3);
    }
    const SOLANA_WEB3_SRI = 'sha384-ujeTtvHxhu2g5lnu14Roii2ajvVKJ74KQ6eo6GGfAi0IrKZ1YkF8N68Iw5VmIJO0';
    return new Promise((resolve, reject) => {
        const existing = document.querySelector('script[data-g402-solana-web3="1"]');
        if (existing) {
            existing.addEventListener('load', () => resolve(window.solanaWeb3));
            existing.addEventListener('error', () => reject(new Error('Failed to load @solana/web3.js')));
            return;
        }
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/@solana/web3.js@1.95.8/lib/index.iife.min.js';
        s.integrity = SOLANA_WEB3_SRI;
        s.crossOrigin = 'anonymous';
        s.referrerPolicy = 'no-referrer';
        s.async = true;
        s.setAttribute('data-g402-solana-web3', '1');
        s.onload = () => {
            if (window.solanaWeb3 && typeof window.solanaWeb3.Transaction === 'function') {
                resolve(window.solanaWeb3);
            } else {
                s.remove();
                reject(new Error('Solana Web3 SDK loaded without global solanaWeb3'));
            }
        };
        s.onerror = () => {
            s.remove();
            reject(new Error('Unable to load @solana/web3.js from CDN (network or integrity check failed).'));
        };
        document.head.appendChild(s);
    });
}

async function paySolanaPass1Click(cfg, amountRaw, btn, origText, statusEl, fb, inp) {
    const solProvider = (window.phantom && window.phantom.solana && window.phantom.solana.isPhantom)
        ? window.phantom.solana
        : ((window.solflare && window.solflare.isSolflare) ? window.solflare : (window.solana || null));

    if (!solProvider || typeof solProvider.connect !== 'function') {
        if (statusEl) {
            statusEl.style.color = '#F59E0B';
            statusEl.textContent = 'No Solana wallet detected (Phantom or Solflare). Copy the Solana address below, transfer ' + selectedWeb3Usdc + ' USDC (SPL), then paste the Base58 signature.';
        }
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Connecting Solana wallet...';
    if (statusEl) { statusEl.style.color = '#CBD5E1'; statusEl.textContent = '1/4 Loading Solana SDK and connecting wallet...'; }

    try {
        const [solanaWeb3, connResp] = await Promise.all([
            loadSolanaWeb3Script(),
            solProvider.connect(),
        ]);
        const pubkeyObj = (connResp && connResp.publicKey) ? connResp.publicKey : solProvider.publicKey;
        const ownerPubkey = pubkeyObj ? pubkeyObj.toString() : '';
        if (!ownerPubkey) {
            throw new Error('No Solana account was connected.');
        }

        if (statusEl) statusEl.textContent = '2/4 Fetching Solana blockhash and USDC token accounts...';
        const ctxRes = await fetch('/api/v1/pass/solana-context?owner=' + encodeURIComponent(ownerPubkey));
        const ctx = await ctxRes.json();
        if (!ctxRes.ok || !ctx || !ctx.ok) {
            throw new Error((ctx && ctx.message) || 'Unable to prepare Solana transaction context.');
        }
        if (Number(ctx.sender_usdc_raw || 0) < amountRaw) {
            throw new Error('Insufficient SPL USDC balance in connected Solana wallet.');
        }

        const ixData = new Uint8Array(9);
        ixData[0] = 3; // SPL Token Transfer instruction
        const view = new DataView(ixData.buffer);
        view.setBigUint64(1, BigInt(amountRaw), true);

        const tokenProgramId = new solanaWeb3.PublicKey('TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA');
        const ix = new solanaWeb3.TransactionInstruction({
            programId: tokenProgramId,
            keys: [
                { pubkey: new solanaWeb3.PublicKey(ctx.sender_ata), isSigner: false, isWritable: true },
                { pubkey: new solanaWeb3.PublicKey(ctx.recipient_ata), isSigner: false, isWritable: true },
                { pubkey: new solanaWeb3.PublicKey(ownerPubkey), isSigner: true, isWritable: false },
            ],
            data: ixData,
        });

        const tx = new solanaWeb3.Transaction({
            recentBlockhash: ctx.blockhash,
            feePayer: new solanaWeb3.PublicKey(ownerPubkey),
        }).add(ix);

        btn.textContent = 'Approve ' + selectedWeb3Usdc + ' USDC in wallet...';
        if (statusEl) statusEl.textContent = '3/4 Approve the ' + selectedWeb3Usdc + ' USDC (SPL) transfer in your Solana wallet.';

        if (typeof solProvider.signAndSendTransaction !== 'function') {
            throw new Error('Connected Solana wallet does not support signAndSendTransaction.');
        }
        const sent = await solProvider.signAndSendTransaction(tx);
        const txSig = typeof sent === 'string' ? sent : (sent && sent.signature ? String(sent.signature) : '');
        if (!txSig) {
            throw new Error('Wallet did not return a Solana transaction signature.');
        }

        if (inp) inp.value = txSig;
        btn.textContent = 'Confirming on Solana...';

        let issued = null;
        let lastErr = 'Waiting for Solana confirmation...';
        const maxAttempts = 12;
        for (let attempt = 1; attempt <= maxAttempts; attempt++) {
            if (statusEl) {
                statusEl.style.color = '#00F0FF';
                statusEl.textContent = 'Solana tx sent (' + txSig.slice(0, 12) + '...). Waiting for confirmation (' + attempt + '/' + maxAttempts + ')...';
            }
            await new Promise(r => setTimeout(r, attempt === 1 ? 3500 : 3000));
            const res = await fetch('/api/v1/pass-emitir', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ txHash: txSig, chain: 'solana', topup_token: getSelectedTopupToken() }),
            });
            const data = await res.json();
            if (data && data.ok && data.pass_token) {
                issued = data;
                break;
            }
            lastErr = (data && (data.message || data.error)) ? (data.message || data.error) : lastErr;
            if (res.status !== 404) {
                break;
            }
        }

        if (issued) {
            if (statusEl) { statusEl.style.color = '#10B981'; statusEl.textContent = '✓ Payment confirmed on Solana! Your Session Pass is ready above.'; }
            if (fb) fb.textContent = '';
            showIssuedPass({
                pass_token: issued.pass_token,
                credits: issued.credits_total,
                ttl_days: issued.ttl_days || (issued.tier === 'fleet' ? 365 : 180),
                sandbox: false,
            });
            const panel = document.getElementById('mp-status-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            if (statusEl) {
                statusEl.style.color = '#F59E0B';
                statusEl.textContent = 'Solana tx sent (' + txSig.slice(0, 12) + '...) and prefilled below. Wait a few seconds and click Validate Transaction.';
            }
            if (fb) fb.textContent = lastErr;
        }
    } catch (err) {
        if (statusEl) {
            statusEl.style.color = '#F59E0B';
            statusEl.textContent = 'Solana checkout cancelled or failed: ' + (err && err.message ? err.message : String(err));
        }
    } finally {
        btn.disabled = false;
        btn.textContent = origText;
    }
}

async function tryEvmGaslessX402(provider, fromAddr, cfg, amountRaw, btn, statusEl) {
    const gaslessChains = ['base', 'polygon', 'arbitrum'];
    if (!gaslessChains.includes(selectedPassChain) || !cfg.chain_id || !cfg.caip2) {
        return { ok: false, cancelled: false };
    }

    const nonceBytes = new Uint8Array(32);
    window.crypto.getRandomValues(nonceBytes);
    const nonceHex = '0x' + Array.from(nonceBytes, b => b.toString(16).padStart(2, '0')).join('');
    const nowSec = Math.floor(Date.now() / 1000);
    const validAfter = String(nowSec - 60);
    const validBefore = String(nowSec + 900);

    const authMessage = {
        from: fromAddr,
        to: cfg.recipient,
        value: String(amountRaw),
        validAfter,
        validBefore,
        nonce: nonceHex,
    };

    const typedData = {
        types: {
            EIP712Domain: [
                { name: 'name', type: 'string' },
                { name: 'version', type: 'string' },
                { name: 'chainId', type: 'uint256' },
                { name: 'verifyingContract', type: 'address' },
            ],
            TransferWithAuthorization: [
                { name: 'from', type: 'address' },
                { name: 'to', type: 'address' },
                { name: 'value', type: 'uint256' },
                { name: 'validAfter', type: 'uint256' },
                { name: 'validBefore', type: 'uint256' },
                { name: 'nonce', type: 'bytes32' },
            ],
        },
        primaryType: 'TransferWithAuthorization',
        domain: {
            name: 'USD Coin',
            version: '2',
            chainId: Number(cfg.chain_id),
            verifyingContract: cfg.usdc_contract,
        },
        message: authMessage,
    };

    btn.textContent = 'Sign gasless ' + selectedWeb3Usdc + ' USDC...';
    if (statusEl) {
        statusEl.style.color = '#00F0FF';
        statusEl.textContent = '3/3 Sign the gasless x402 authorization (0 ETH/POL gas) for ' + selectedWeb3Usdc + ' USDC on ' + cfg.display_name + '.';
    }

    let signature = '';
    try {
        signature = await provider.request({
            method: 'eth_signTypedData_v4',
            params: [fromAddr, JSON.stringify(typedData)],
        });
    } catch (signErr) {
        const msg = String((signErr && signErr.message) || '');
        if ((signErr && signErr.code === 4001) || /user rejected|user denied|cancelled/i.test(msg)) {
            return { ok: false, cancelled: true, error: signErr };
        }
        return { ok: false, cancelled: false, error: signErr };
    }

    const x402Payload = {
        x402Version: 2,
        accepted: {
            scheme: 'exact',
            network: cfg.caip2,
            asset: cfg.usdc_contract,
            payTo: cfg.recipient,
            amount: String(amountRaw),
            maxTimeoutSeconds: 900,
            extra: { name: 'USD Coin', version: '2' },
        },
        payload: {
            signature,
            authorization: authMessage,
        },
    };
    const b64 = btoa(unescape(encodeURIComponent(JSON.stringify(x402Payload))));

    btn.textContent = 'Settling gasless x402...';
    if (statusEl) {
        statusEl.style.color = '#00F0FF';
        statusEl.textContent = 'Settling gasless x402 payment via facilitator...';
    }

    const topupToken = getSelectedTopupToken();
    const gaslessTier = encodeURIComponent(selectedWeb3Tier || 'starter');
    const res = await fetch('/api/v1/pass?tier=' + gaslessTier, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'PAYMENT-SIGNATURE': b64,
        },
        body: JSON.stringify(topupToken ? { topup_token: topupToken } : {}),
    });
    const data = await res.json();
    if (res.ok && data && data.pass_token) {
        return { ok: true, data };
    }
    return {
        ok: false,
        cancelled: false,
        error: new Error((data && (data.message || data.error)) || 'Gasless facilitator settlement unavailable.'),
    };
}

async function connectAndPayWeb3Pass(btn) {
    const statusEl = document.getElementById('pass-wallet-status');
    const fb = document.getElementById('pass-mc-feedback');
    if (!ensurePassClickwrapAccepted(fb, () => connectAndPayWeb3Pass(btn), buildClickwrapContext('web3', selectedWeb3Tier, btn), btn)) return;
    const inp = document.getElementById('pass-mc-tx-input');
    const cfg = PASS_MULTICHAIN[selectedPassChain] || PASS_MULTICHAIN.base;
    const amountRaw = Math.round(selectedWeb3Usdc * 1e6);

    if (cfg.type === 'solana') {
        await paySolanaPass1Click(cfg, amountRaw, btn, btn.textContent, statusEl, fb, inp);
        return;
    }

    const provider = window.ethereum;
    if (!provider || typeof provider.request !== 'function') {
        if (statusEl) {
            statusEl.style.color = '#F59E0B';
            statusEl.textContent = 'No EIP-1193 wallet detected (MetaMask, Coinbase Wallet, Rabby). Copy the EVM address below to transfer USDC manually and paste the tx_hash.';
        }
        return;
    }

    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Connecting wallet...';
    if (statusEl) { statusEl.style.color = '#CBD5E1'; statusEl.textContent = '1/3 Requesting account access...'; }

    try {
        const accounts = await provider.request({ method: 'eth_requestAccounts', params: [] });
        if (!accounts || accounts.length === 0) {
            throw new Error('No wallet account was connected.');
        }
        const fromAddr = accounts[0];
        try {
            const wcClean = String(fromAddr || '').trim().toLowerCase();
            if (/^0x[a-f0-9]{40}$/.test(wcClean) && (!window.sessionStorage || window.sessionStorage.getItem('g402_wc_' + wcClean) !== '1')) {
                if (window.sessionStorage) window.sessionStorage.setItem('g402_wc_' + wcClean, '1');
                fetch('/api/v1/growth/wallet-connect', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ address: wcClean }) }).catch(() => {});
            }
        } catch (wcErr) {}

        if (statusEl) statusEl.textContent = '2/3 Switching network to ' + cfg.display_name + '...';
        try {
            await provider.request({
                method: 'wallet_switchEthereumChain',
                params: [{ chainId: cfg.chain_id_hex }],
            });
        } catch (switchErr) {
            if (switchErr && switchErr.code === 4902) {
                const explorerBase = String(cfg.explorer_tx_url || '').replace(/\/tx\/$/, '');
                await provider.request({
                    method: 'wallet_addEthereumChain',
                    params: [{
                        chainId: cfg.chain_id_hex,
                        chainName: cfg.display_name,
                        nativeCurrency: cfg.native_currency || { name: 'Ether', symbol: 'ETH', decimals: 18 },
                        rpcUrls: Array.isArray(cfg.rpcs) && cfg.rpcs.length ? [cfg.rpcs[0]] : [],
                        blockExplorerUrls: explorerBase ? [explorerBase] : [],
                    }],
                });
            } else {
                throw switchErr;
            }
        }

        const gaslessAttempt = await tryEvmGaslessX402(provider, fromAddr, cfg, amountRaw, btn, statusEl);
        if (gaslessAttempt.ok && gaslessAttempt.data) {
            if (statusEl) { statusEl.style.color = '#10B981'; statusEl.textContent = '✓ Gasless x402 payment settled on ' + cfg.display_name + '! Your Session Pass is ready above.'; }
            if (fb) fb.textContent = '';
            showIssuedPass({
                pass_token: gaslessAttempt.data.pass_token,
                credits: gaslessAttempt.data.credits_total,
                ttl_days: gaslessAttempt.data.ttl_days || (gaslessAttempt.data.tier === 'fleet' ? 365 : 180),
                sandbox: false,
            });
            const panel = document.getElementById('mp-status-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (gaslessAttempt.cancelled) {
            throw gaslessAttempt.error || new Error('Signature cancelled by user.');
        }

        const recipientHex = String(cfg.recipient || '').toLowerCase().replace(/^0x/, '').padStart(64, '0');
        const amountHex = amountRaw.toString(16).padStart(64, '0');
        const callData = '0xa9059cbb' + recipientHex + amountHex;

        btn.textContent = 'Confirm ' + selectedWeb3Usdc + ' USDC in wallet...';
        if (statusEl) statusEl.textContent = '3/3 Approve the ' + selectedWeb3Usdc + ' USDC transfer on ' + cfg.display_name + ' in your wallet.';

        const txHash = await provider.request({
            method: 'eth_sendTransaction',
            params: [{
                from: fromAddr,
                to: cfg.usdc_contract,
                data: callData,
            }],
        });

        if (inp) inp.value = txHash;
        btn.textContent = 'Confirming on-chain...';
        if (statusEl) {
            statusEl.style.color = '#00F0FF';
            statusEl.textContent = 'Transaction broadcast (' + txHash.slice(0, 12) + '...). Waiting for RPC confirmation to issue your Session Pass...';
        }

        let issued = null;
        let lastErr = 'Waiting for block confirmation...';
        const maxAttempts = selectedPassChain === 'ethereum' ? 15 : 10;
        for (let attempt = 1; attempt <= maxAttempts; attempt++) {
            if (statusEl) {
                statusEl.style.color = '#00F0FF';
                statusEl.textContent = 'Transaction broadcast (' + txHash.slice(0, 12) + '...). Waiting for RPC confirmation (' + attempt + '/' + maxAttempts + ')...';
            }
            await new Promise(r => setTimeout(r, attempt === 1 ? 3500 : 3000));
            const res = await fetch('/api/v1/pass-emitir', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ txHash, chain: selectedPassChain, topup_token: getSelectedTopupToken() }),
            });
            const data = await res.json();
            if (data && data.ok && data.pass_token) {
                issued = data;
                break;
            }
            lastErr = (data && (data.message || data.error)) ? (data.message || data.error) : lastErr;
            if (res.status !== 404) {
                break;
            }
        }

        if (issued) {
            if (statusEl) { statusEl.style.color = '#10B981'; statusEl.textContent = '✓ Payment confirmed on ' + cfg.display_name + '! Your Session Pass is ready above.'; }
            if (fb) fb.textContent = '';
            showIssuedPass({
                pass_token: issued.pass_token,
                credits: issued.credits_total,
                ttl_days: issued.ttl_days || (issued.tier === 'fleet' ? 365 : 180),
                sandbox: false,
            });
            const panel = document.getElementById('mp-status-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            if (statusEl) {
                statusEl.style.color = '#F59E0B';
                statusEl.textContent = 'Tx sent (' + txHash.slice(0, 12) + '...) and prefilled below. Wait a few seconds for block propagation and click Validate Transaction.';
            }
            if (fb) fb.textContent = lastErr;
        }
    } catch (err) {
        if (statusEl) {
            statusEl.style.color = '#F59E0B';
            statusEl.textContent = 'Wallet checkout cancelled or failed: ' + (err && err.message ? err.message : String(err));
        }
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function validateMultiChainPass(btn) {
    const inp = document.getElementById('pass-mc-tx-input');
    const fb = document.getElementById('pass-mc-feedback');
    const txHash = inp ? inp.value.trim() : '';
    if (!txHash) {
        if (fb) fb.textContent = 'Please enter the USDC transaction hash or Solana signature.';
        return;
    }
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Validating on-chain...';
    if (fb) fb.textContent = 'Auditing transaction on ' + (PASS_MULTICHAIN[selectedPassChain]?.display_name || selectedPassChain) + '...';
    try {
        const res = await fetch('/api/v1/pass-emitir', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ txHash, chain: selectedPassChain, topup_token: getSelectedTopupToken() }),
        });
        const data = await res.json();
        if (data && data.ok && data.pass_token) {
            if (fb) fb.textContent = data.idempotent ? '✓ Existing Session Pass recovered idempotently.' : '';
            showIssuedPass({
                pass_token: data.pass_token,
                credits: data.credits_total,
                ttl_days: data.ttl_days || (data.tier === 'fleet' ? 365 : 180),
                sandbox: false,
            });
            const panel = document.getElementById('mp-status-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            if (fb) fb.textContent = 'Error: ' + (data.message || data.error || 'Transaction not confirmed yet.');
        }
    } catch (e) {
        if (fb) fb.textContent = 'Network error while querying /api/v1/pass-emitir.';
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

let lastIssuedPassState = null;

function formatIssuedPassCopy(data, restored, isPt) {
    const extraCap = data.daily_credit_limit
        ? (isPt ? ` • Limite diário ${data.daily_credit_limit} cr/dia` : ` • Daily cap ${data.daily_credit_limit} cr/day`)
        : '';
    const creditsDisplay = restored && data.sandbox
        ? (isPt ? 'Passe demo Sandbox' : 'Sandbox demo pass')
        : data.topup_applied
            ? (isPt
                ? `+${data.credits_added || data.credits} adicionados (Saldo: ${data.credits_remaining ?? data.credits} cr)`
                : `+${data.credits_added || data.credits} added (Balance: ${data.credits_remaining ?? data.credits} cr)`)
            : (isPt ? `${data.credits} créditos` : `${data.credits} credits`);
    const meta = (isPt
        ? `${creditsDisplay} • Válido por ${data.ttl_days || 180} dias${extraCap}`
        : `${creditsDisplay} • Valid ${data.ttl_days || 180} days${extraCap}`) + (data.sandbox ? ' • SANDBOX' : '');
    const title = data.topup_applied
        ? (isPt ? 'Token recarregado!' : 'Token Topped Up!')
        : (data.promo_code
            ? (isPt ? `Cupom ${data.promo_code} ativado!` : `Promo ${data.promo_code} Activated!`)
            : (isPt ? 'Pagamento confirmado!' : 'Payment Confirmed!'));
    const msg = data.topup_applied
        ? (isPt
            ? 'Créditos adicionados diretamente ao seu Session Pass existente, sem trocar a chave.'
            : 'Credits added directly to your existing Session Pass with zero key changes.')
        : (data.promo_code
            ? (isPt
                ? 'Seu Session Pass promocional está ativo e pronto para uso nas 43 APIs e 45 ferramentas MCP.'
                : 'Your free promotional Session Pass is active and ready to use across all 43 APIs and 45 MCP tools.')
            : (isPt
                ? 'Seu Session Pass está ativo e pronto para uso.'
                : 'Your Session Pass is active and ready to use.'));
    return { meta, title, msg };
}

function showPanel(title, msg, isOk = false) {
    const panel = document.getElementById('mp-status-panel');
    const pill = document.getElementById('mp-status-pill');
    const isPt = getCouponUiIsPt();
    panel.classList.add('active');
    document.getElementById('mp-panel-title').textContent = title;
    document.getElementById('mp-panel-msg').textContent = msg;
    pill.textContent = isOk
        ? trPass('pass.panel.active', isPt ? 'Ativo' : 'Active')
        : trPass('pass.panel.waiting', isPt ? 'Aguardando pagamento...' : 'Awaiting payment...');
    pill.className = 'status-pill' + (isOk ? ' ok' : '');
}
function showAssistedPassRecovery(orderId = '') {
    const reference = orderId ? ' Informe a referência ' + orderId + '.' : '';
    showPanel('Pagamento confirmado — entrega pendente',
        'O pagamento foi confirmado, mas não conseguimos confirmar a entrega do Session Pass neste navegador ou por e-mail.' +
        ' Não pague novamente. Contate contato@grid402.online para atendimento assistido.' + reference +
        ' A referência do pedido ou um e-mail informado agora, isoladamente, não comprovam titularidade.');
}

function showIssuedPass(data, restored = false) {
    if (!restored) try {
        if (window.grid402TrackPurchase) {
            window.grid402TrackPurchase({
                page: 'pass',
                tier: data.tier || null,
                credits: data.credits || null,
                value: data.amount_brl || data.amount_usd || null,
                currency: data.currency || (data.amount_usd ? 'USD' : 'BRL'),
                payment_method: data.payment_method || (data.amount_usd ? 'stripe_usd' : 'pix'),
                transaction_id: pendingPix ? '' : (data.order_id || data.session_id || '')
            });
        } else if (window.umami) {
            window.umami.track('purchase_completed', {
                tier: data.tier || null,
                credits: data.credits || null
            });
        }
    } catch (_) {}
    if (mpPollTimer) { clearInterval(mpPollTimer); mpPollTimer = null; }
    stopMpPixCountdown();
    const approvedTabName = !restored && data.order_id ? rememberApprovedMpOrder(data.order_id) : '';
    clearPendingMpPix();
    if (approvedTabName) window.name = approvedTabName;
    lastIssuedPassToken = data.pass_token || '';
    const stripePendingEl = document.getElementById('stripe-pending-actions');
    if (stripePendingEl) stripePendingEl.style.display = 'none';
    const testResultEl = document.getElementById('mp-test-result');
    if (testResultEl) {
        testResultEl.style.display = 'none';
        testResultEl.textContent = '';
    }
    document.getElementById('mp-pix-area').style.display = 'none';
    document.getElementById('mp-success-area').style.display = 'block';
    document.getElementById('mp-token-value').textContent = data.pass_token;
    const isPt = getCouponUiIsPt();
    lastIssuedPassState = { data, restored };
    const copy = formatIssuedPassCopy(data, restored, isPt);
    document.getElementById('mp-token-meta').textContent = copy.meta;
    const curlLine = data.curl_snippet || `curl -s -H "X-Payment: ${data.pass_token}" "${window.location.origin}/api/v1/forex"`;
    const mcpLine = data.mcp_snippet || `GRID402_SESSION_PASS=${data.pass_token} npx -y grid402-mcp`;
    const remoteMcpJson = JSON.stringify({ mcpServers: { grid402: { url: `${window.location.origin}/mcp`, headers: { Authorization: `Bearer ${data.pass_token}` } } } }, null, 2);
    document.getElementById('mp-token-snippet').textContent = `# Remote MCP (Zero Install - Claude / Cursor / Windsurf):\n${remoteMcpJson}\n\n# cURL (sub-15ms):\n${curlLine}\n\n# MCP Server stdio (npx):\n${mcpLine}\n\n# HTTP Header (n8n / Python / Node):\nX-Payment: ${data.pass_token}`;
    showPanel(copy.title, copy.msg, true);
    // Persiste o token na chave unificada (localStorage + cookie) para reconhecimento em todas as paginas
    if (restored) return;
    if (window.Grid402PassStorage && typeof window.Grid402PassStorage.save === 'function') {
        window.Grid402PassStorage.save(data.pass_token);
    } else {
        try {
            localStorage.setItem('grid402_active_pass_token', data.pass_token);
            document.cookie = 'g402_pass_token=' + encodeURIComponent(data.pass_token) + '; path=/; max-age=2592000; SameSite=Lax';
            if (location.protocol === 'https:') {
                document.cookie = 'g402_pass_token=' + encodeURIComponent(data.pass_token) + '; path=/; max-age=2592000; Secure; SameSite=Lax';
            }
        } catch (_) {}
    }
}

async function testIssuedPassNow(btn) {
    const token = (lastIssuedPassToken || (document.getElementById('mp-token-value')?.textContent || '')).trim();
    const out = document.getElementById('mp-test-result');
    if (!token || !out) return;
    const orig = btn.textContent;
    const isPt = getCouponUiIsPt();
    btn.disabled = true;
    btn.textContent = isPt ? 'Testando /api/v1/forex...' : 'Testing /api/v1/forex...';
    out.style.display = 'block';
    out.style.borderColor = 'var(--border)';
    out.textContent = '';
    const loadingSpan = document.createElement('span');
    loadingSpan.style.color = 'var(--muted)';
    loadingSpan.style.fontSize = '.86rem';
    loadingSpan.appendChild(document.createTextNode(isPt ? 'Chamando ' : 'Calling '));
    const apiCode = document.createElement('code');
    apiCode.textContent = '/api/v1/forex';
    loadingSpan.appendChild(apiCode);
    loadingSpan.appendChild(document.createTextNode(isPt ? ' com ' : ' with '));
    const hdrCode = document.createElement('code');
    hdrCode.textContent = 'X-Payment';
    loadingSpan.appendChild(hdrCode);
    loadingSpan.appendChild(document.createTextNode('...'));
    out.appendChild(loadingSpan);
    try {
        const t0 = performance.now();
        const res = await fetch('/api/v1/forex', {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Payment': token,
            },
        });
        const elapsedMs = Math.round(performance.now() - t0);
        const remaining = res.headers.get('X-Pass-Credits-Remaining');
        const rawText = await res.text();
        let parsed = null;
        try { parsed = rawText ? JSON.parse(rawText) : null; } catch (_) {}

        out.textContent = '';
        if (res.ok && parsed) {
            out.style.borderColor = 'var(--green)';
            const headerDiv = document.createElement('div');
            headerDiv.style.cssText = 'font-size:.85rem;color:var(--green);font-weight:700;margin-bottom:.45rem;';
            headerDiv.appendChild(document.createTextNode(
                isPt
                    ? `✓ Chamada real concluída (HTTP ${res.status} em ${elapsedMs}ms`
                    : `✓ Live call succeeded (HTTP ${res.status} in ${elapsedMs}ms`
            ));
            if (remaining !== null) {
                headerDiv.appendChild(document.createTextNode(isPt ? ' • Créditos restantes: ' : ' • Credits remaining: '));
                const remStrong = document.createElement('strong');
                remStrong.textContent = String(remaining);
                headerDiv.appendChild(remStrong);
            }
            headerDiv.appendChild(document.createTextNode(')'));
            const pre = document.createElement('pre');
            pre.style.cssText = 'margin:0;max-height:220px;overflow:auto;';
            pre.textContent = JSON.stringify(parsed, null, 2).split('\n').slice(0, 14).join('\n');
            out.appendChild(headerDiv);
            out.appendChild(pre);
        } else {
            out.style.borderColor = 'var(--warn)';
            const errMsg = (parsed && (parsed.message || parsed.error)) ? (parsed.message || parsed.error) : (`HTTP ${res.status}`);
            const warnDiv = document.createElement('div');
            warnDiv.style.cssText = 'font-size:.85rem;color:var(--warn);font-weight:700;';
            warnDiv.textContent = isPt
                ? `O teste retornou HTTP ${res.status}: ${String(errMsg)}`
                : `Test returned HTTP ${res.status}: ${String(errMsg)}`;
            out.appendChild(warnDiv);
        }
    } catch (err) {
        out.style.borderColor = '#EF4444';
        out.textContent = '';
        const errDiv = document.createElement('div');
        errDiv.style.cssText = 'font-size:.85rem;color:#EF4444;font-weight:700;';
        errDiv.textContent = (isPt ? 'Erro de rede ao testar o pass: ' : 'Network error while testing pass: ') + String(err && err.message ? err.message : err);
        out.appendChild(errDiv);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function claimPromoPass(btn) {
    const inp = document.getElementById('promo-code-input');
    const fb = document.getElementById('promo-feedback');
    const badge = document.getElementById('promo-remaining-badge');
    const code = (inp ? inp.value : '').trim().toUpperCase();
    if (!code) {
        if (fb) { fb.style.color = '#F59E0B'; fb.textContent = 'Enter a valid promo code first.'; }
        return;
    }
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Issuing Session Pass...';
    if (fb) { fb.style.color = 'var(--muted)'; fb.textContent = 'Validating promo code...'; }
    try {
        const res = await fetch('/api/v1/pass/promo-claim', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ code })
        });
        const data = await res.json();
        if (res.ok && data.ok && data.pass_token) {
            if (fb) { fb.style.color = '#10B981'; fb.textContent = '✓ ' + data.credits + ' free credits issued! Copy your token below.'; }
            if (badge && typeof data.remaining_claims === 'number' && typeof data.max_claims === 'number') {
                badge.textContent = data.remaining_claims + ' / ' + data.max_claims + ' remaining';
            }
            showIssuedPass(data);
            const panel = document.getElementById('mp-status-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            if (fb) { fb.style.color = '#F59E0B'; fb.textContent = data.message || data.error || 'Unable to redeem promo code.'; }
        }
    } catch (e) {
        if (fb) { fb.style.color = '#EF4444'; fb.textContent = 'Network error while claiming promo code. Please try again.'; }
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function pollOrderStatus(orderId, paymentId = null, restored = false) {
    let url = '/api/v1/pass/mp-status?order_id=' + encodeURIComponent(orderId);
    if (paymentId) url += '&payment_id=' + encodeURIComponent(paymentId);
    try {
        const res = await fetch(url, {cache: 'no-store', headers: checkoutClaimHeaders(orderId)});
        const data = await res.json();
        if (mpCurrentOrderId !== orderId) return true;
        if (data.status === 'approved' && data.pass_token) {
            showIssuedPass(data, restored);
            return true;
        } else if (data.status === 'approved') {
            if (restored) clearApprovedMpOrder();
            clearInterval(mpPollTimer);
            mpPollTimer = null;
            stopMpPixCountdown();
            clearPendingMpPix();
            if (restored) {
                showPanel('Recuperação não confirmada',
                    'O pagamento está confirmado, mas este navegador não comprovou acesso ao passe. Não pague novamente. Procure o atendimento assistido.');
            } else {
                showAssistedPassRecovery(orderId);
            }
            return true;
        } else if (data.status === 'rejected' || data.status === 'cancelled' || data.status === 'expired') {
            finishMpOrder(data.status);
            return true;
        } else if (pendingPix && !mpPixCountdownTimer && data.status === 'pending' && res.ok && data.ok) {
            if (isPixExpiredIso(pendingPix.expires_at)) {
                finishMpOrder('expired');
                return true;
            }
            if (pendingPix.qr_code) displayMpPix(pendingPix, true);
        }
    } catch (_) {}
    return false;
}

async function verifyMpPixNow(btn) {
    if (!mpCurrentOrderId) return;
    const fb = document.getElementById('mp-verify-feedback');
    const isPt = isPtPassUi();
    const orig = btn ? btn.textContent : '';
    if (btn) {
        btn.disabled = true;
        btn.textContent = isPt ? 'Verificando...' : 'Checking...';
    }
    if (fb) fb.textContent = '';
    try {
        const done = await pollOrderStatus(mpCurrentOrderId);
        if (!done && fb) {
            fb.style.color = '#FCD34D';
            fb.textContent = isPt
                ? 'Ainda aguardando confirmação do banco (normal levar 2–5s).'
                : 'Still waiting for bank confirmation (usually takes 2–5s).';
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = orig;
        }
    }
}

function startPolling(orderId) {
    if (mpPollTimer) clearInterval(mpPollTimer);
    // Polling rápido a cada 2000ms para ativação instantânea do Pix
    mpPollTimer = setInterval(() => pollOrderStatus(orderId), 2000);
}

function updateClickwrapStickyOffset() {
    const navEl = document.querySelector('.g402-nav-header');
    const navH = navEl ? Math.ceil(navEl.getBoundingClientRect().height) : 64;
    const offset = Math.max(60, navH + 8);
    document.documentElement.style.setProperty('--g402-nav-h', offset + 'px');
    return navH;
}

function getClickwrapAlertEl(box) {
    if (!box) return null;
    let alertEl = document.getElementById('pass-clickwrap-inline-alert');
    if (!alertEl) {
        alertEl = document.createElement('div');
        alertEl.id = 'pass-clickwrap-inline-alert';
        alertEl.className = 'g402-clickwrap-alert';
        alertEl.setAttribute('role', 'alert');
        box.appendChild(alertEl);
    }
    return alertEl;
}

function syncPassClickwrapUi(warn = false, warnMsg = '') {
    const cb = document.getElementById('pass-clickwrap-consent');
    const box = cb ? cb.closest('.g402-clickwrap-box') : null;
    if (!box || !cb) return;
    const showWarn = !cb.checked && warn;
    box.classList.toggle('clickwrap-ok', !!cb.checked);
    box.classList.toggle('clickwrap-warn', showWarn);
    const alertEl = getClickwrapAlertEl(box);
    if (alertEl) {
        alertEl.textContent = showWarn ? warnMsg : '';
    }
}

let pendingClickwrapAction = null;
let clickwrapTriggerEl = null;
let clickwrapActionRunning = false;

function buildClickwrapContext(channel, tierOrPlan, btn) {
    const label = btn ? (btn.textContent || '').trim().replace(/\s+/g, ' ') : '';
    const isPt = isPtPassUi();
    const map = {
        stripe: isPt ? 'Cartão Internacional (USD / Stripe)' : 'International Card (USD / Stripe)',
        pix: 'Pix BRL (Mercado Pago)',
        card_mp: isPt ? 'Cartão / Checkout Pro (BRL)' : 'Card / Checkout Pro (BRL)',
        sub_mp: isPt ? 'Assinatura Mensal BRL (Mercado Pago)' : 'Monthly Subscription BRL (Mercado Pago)',
        web3: isPt ? 'Carteira Web3 (USDC)' : 'Web3 Wallet (USDC)',
    };
    const channelLabel = map[channel] || '';
    const detail = label || String(tierOrPlan || '');
    return [channelLabel, detail].filter(Boolean).join(' — ');
}

function getClickwrapModalFocusable() {
    const modal = document.getElementById('g402-clickwrap-modal');
    if (!modal || modal.hidden) return [];
    return Array.from(modal.querySelectorAll('a[href], button:not(:disabled), input:not(:disabled), [tabindex]:not([tabindex="-1"])'))
        .filter(el => el.offsetParent !== null);
}

function closeClickwrapModal(restoreFocus = true) {
    const modal = document.getElementById('g402-clickwrap-modal');
    const alertEl = document.getElementById('g402-cw-modal-alert');
    if (alertEl) {
        alertEl.textContent = '';
        alertEl.classList.remove('visible');
    }
    if (modal) modal.hidden = true;
    const prevTrigger = clickwrapTriggerEl;
    clickwrapTriggerEl = null;
    pendingClickwrapAction = null;
    if (restoreFocus && prevTrigger && typeof prevTrigger.focus === 'function') {
        try { prevTrigger.focus({ preventScroll: true }); } catch (_) { prevTrigger.focus(); }
    }
}

function openClickwrapModal(onContinue, contextLabel, triggerEl) {
    const modal = document.getElementById('g402-clickwrap-modal');
    const modalCb = document.getElementById('pass-clickwrap-modal-consent');
    const summaryEl = document.getElementById('g402-cw-modal-summary');
    const alertEl = document.getElementById('g402-cw-modal-alert');
    const isPt = isPtPassUi();
    if (!modal || !modalCb) {
        return false;
    }
    pendingClickwrapAction = typeof onContinue === 'function' ? onContinue : null;
    clickwrapTriggerEl = triggerEl || document.activeElement || null;
    modalCb.checked = false;
    if (summaryEl) {
        const prefix = trPass('pass.cw_modal.summary_prefix', isPt ? 'Ação selecionada: ' : 'Selected action: ');
        summaryEl.textContent = contextLabel ? (prefix + contextLabel) : (isPt ? 'Confirme os termos antes de gerar a cobrança.' : 'Confirm the terms before creating your payment.');
    }
    if (alertEl) {
        alertEl.textContent = '';
        alertEl.classList.remove('visible');
    }
    modal.hidden = false;
    try { modalCb.focus({ preventScroll: true }); } catch (_) { modalCb.focus(); }
    return true;
}

function confirmClickwrapModal() {
    const modalCb = document.getElementById('pass-clickwrap-modal-consent');
    const inlineCb = document.getElementById('pass-clickwrap-consent');
    const alertEl = document.getElementById('g402-cw-modal-alert');
    const isPt = isPtPassUi();
    if (!modalCb || !modalCb.checked) {
        if (alertEl) {
            alertEl.textContent = trPass(
                'pass.cw_modal.required_alert',
                isPt
                    ? 'Marque a caixa de aceite acima para concordar e continuar.'
                    : 'Check the consent box above to agree and continue.'
            );
            alertEl.classList.add('visible');
        }
        if (modalCb) {
            try { modalCb.focus({ preventScroll: true }); } catch (_) { modalCb.focus(); }
        }
        return;
    }
    if (clickwrapActionRunning) return;
    clickwrapActionRunning = true;
    if (inlineCb) inlineCb.checked = true;
    syncPassClickwrapUi(false);
    const action = pendingClickwrapAction;
    pendingClickwrapAction = null;
    const modal = document.getElementById('g402-clickwrap-modal');
    if (modal) modal.hidden = true;
    clickwrapTriggerEl = null;
    try {
        if (typeof action === 'function') action();
    } finally {
        clickwrapActionRunning = false;
    }
}

function initClickwrapModalEvents() {
    const modal = document.getElementById('g402-clickwrap-modal');
    const closeBtn = document.getElementById('btn-cw-modal-close');
    const cancelBtn = document.getElementById('btn-cw-modal-cancel');
    const continueBtn = document.getElementById('btn-cw-modal-continue');
    const modalCb = document.getElementById('pass-clickwrap-modal-consent');
    const alertEl = document.getElementById('g402-cw-modal-alert');
    if (!modal) return;
    if (closeBtn) closeBtn.addEventListener('click', () => closeClickwrapModal(true));
    if (cancelBtn) cancelBtn.addEventListener('click', () => closeClickwrapModal(true));
    if (continueBtn) continueBtn.addEventListener('click', confirmClickwrapModal);
    if (modalCb) {
        modalCb.addEventListener('change', () => {
            if (modalCb.checked && alertEl) {
                alertEl.textContent = '';
                alertEl.classList.remove('visible');
            }
        });
    }
    modal.addEventListener('click', (ev) => {
        if (ev.target === modal) closeClickwrapModal(true);
    });
    document.addEventListener('keydown', (ev) => {
        if (modal.hidden) return;
        if (ev.key === 'Escape') {
            ev.preventDefault();
            closeClickwrapModal(true);
            return;
        }
        if (ev.key === 'Tab') {
            const focusables = getClickwrapModalFocusable();
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (ev.shiftKey && document.activeElement === first) {
                ev.preventDefault();
                last.focus();
            } else if (!ev.shiftKey && document.activeElement === last) {
                ev.preventDefault();
                first.focus();
            }
        }
    });
}

function ensurePassClickwrapAccepted(feedbackEl, onContinue = null, contextLabel = '', triggerEl = null) {
    const cb = document.getElementById('pass-clickwrap-consent');
    if (cb && !cb.checked) {
        if (typeof onContinue === 'function' && openClickwrapModal(onContinue, contextLabel, triggerEl)) {
            return false;
        }
        const isPt = isPtPassUi();
        const title = isPt ? 'Confirmação obrigatória' : 'Confirmation required';
        const msg = isPt
            ? 'Marque a caixa de aceite dos Termos, Privacidade e CDC Art. 49 / UE Art. 16(m) acima para liberar o checkout.'
            : 'Please check the Terms, Privacy, and digital execution consent box (CDC Art. 49 / EU Art. 16(m)) above before continuing.';
        const navH = updateClickwrapStickyOffset();
        const box = cb.closest('.g402-clickwrap-box');
        syncPassClickwrapUi(true, '⚠ ' + msg);
        showPanel(title, msg);
        if (feedbackEl) {
            feedbackEl.style.color = '#F59E0B';
            feedbackEl.textContent = msg;
        }
        try {
            cb.focus({ preventScroll: true });
        } catch (_) {
            cb.focus();
        }
        const targetEl = box || cb;
        const rect = targetEl.getBoundingClientRect();
        if (rect.top < (navH + 6) || rect.bottom > window.innerHeight) {
            targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return false;
    }
    syncPassClickwrapUi(false);
    return true;
}

let stripeCurrentSessionId = '';

function trPass(key, fallback) {
    if (typeof t === 'function') {
        const val = t(key);
        if (val && val !== key) return val;
    }
    return fallback;
}

async function startStripeUsdCheckout(tier, btn) {
    const fb = document.getElementById('stripe-usd-feedback');
    if (fb) {
        fb.style.color = 'var(--muted)';
        fb.textContent = '';
    }
    if (!ensurePassClickwrapAccepted(fb, () => startStripeUsdCheckout(tier, btn), buildClickwrapContext('stripe', tier, btn), btn)) return;

    const starterTopupEl = document.getElementById('stripe-starter-topup');
    const explicitStarterTopup = (tier === 'starter_usd' && starterTopupEl) ? starterTopupEl.value.trim() : '';
    const topupPassToken = explicitStarterTopup || getSelectedTopupToken();
    const stripeEmailEl = document.getElementById('stripe-usd-email');
    const mpEmailEl = document.getElementById('mp-email');
    const customerEmail = ((stripeEmailEl && stripeEmailEl.value) || (mpEmailEl && mpEmailEl.value) || '').trim();

    if (window.umami) {
        window.umami.track('checkout_stripe_usd_start', { tier, topup: topupPassToken !== '' });
        if (topupPassToken !== '') {
            window.umami.track('pass_topup_start', { tier, method: 'stripe_usd' });
        }
    }

    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = trPass('pass.stripe.btn_loading', 'Opening Stripe Checkout...');

    try {
        const res = await fetch('/api/v1/pass/stripe-checkout', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                tier,
                topup_pass_token: topupPassToken,
                customer_email: customerEmail,
                coupon_code: getSelectedCouponCode(),
            }),
        });
        let data = {};
        try {
            data = await res.json();
        } catch (_) {
            data = {};
        }

        if (res.status === 503) {
            const msg503 = data.message || trPass('pass.stripe.err_503', 'USD card checkout (Stripe) is temporarily unavailable on this server. Use Multi-Chain USDC below or RapidAPI Hub.');
            if (fb) { fb.style.color = '#F59E0B'; fb.textContent = msg503; }
            showPanel(trPass('pass.stripe.unavailable_title', 'Stripe USD temporarily unavailable'), msg503);
            return;
        }
        if (res.status === 400) {
            const msg400 = data.message || data.error || trPass('pass.stripe.err_400', 'Invalid request or incompatible top-up token (e.g. restricted Finance Pack).');
            if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = msg400; }
            showPanel(trPass('pass.stripe.err_400_title', 'Unable to start USD checkout'), msg400);
            return;
        }
        if (!res.ok || !data.ok || !data.checkout_url) {
            throw new Error(data.message || data.error || trPass('pass.stripe.err_generic', 'Unable to create Stripe Checkout session.'));
        }

        saveCheckoutClaim(data.session_id, data.claim_secret);
        window.location.href = data.checkout_url;
    } catch (e) {
        const errMsg = (e && e.message) ? e.message : trPass('pass.stripe.err_generic', 'Network error while creating Stripe Checkout session.');
        if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = errMsg; }
        showPanel(trPass('pass.stripe.err_400_title', 'Unable to start USD checkout'), errMsg);
        btn.disabled = false;
        btn.textContent = orig;
    } finally {
        if (btn && btn.disabled && !document.hidden) {
            btn.disabled = false;
            btn.textContent = orig;
        }
    }
}

async function pollStripeSessionStatus(sessionId) {
    stripeCurrentSessionId = sessionId;
    const res = await fetch('/api/v1/pass/stripe-session-status?session_id=' + encodeURIComponent(sessionId), { headers: checkoutClaimHeaders(sessionId), cache: 'no-store' });
    let sd = {};
    try {
        sd = await res.json();
    } catch (_) {
        sd = {};
    }
    const token = sd.pass_token || sd.token || '';
    if (res.ok && sd.ok && token) {
        const spAct = document.getElementById('stripe-pending-actions');
        if (spAct) spAct.style.display = 'none';
        const creditsVal = sd.credits_remaining ?? sd.credits_total ?? sd.credits_added ?? sd.credits ?? 1000;
        const isMonthly = String(sd.tier || sd.plan || '').includes('monthly') || sd.mode === 'subscription';
        showIssuedPass({
            pass_token: token,
            tier: sd.tier || sd.plan || '',
            credits: creditsVal,
            credits_added: sd.credits_added ?? creditsVal,
            credits_remaining: sd.credits_remaining ?? creditsVal,
            topup_applied: !!sd.topup_applied || !!sd.is_topup,
            ttl_days: sd.ttl_days || (isMonthly ? 45 : 180),
            sandbox: !!sd.sandbox,
        });
        return 'issued';
    }
    if (res.ok && sd.ok && (sd.status === 'approved' || sd.status === 'active')) {
        showAssistedPassRecovery(sessionId);
        return 'terminal';
    }
    if (sd.status === 'canceled' || sd.status === 'expired' || sd.status === 'failed') {
        const spAct = document.getElementById('stripe-pending-actions');
        if (spAct) spAct.style.display = 'none';
        showPanel(
            trPass('pass.stripe.not_completed_title', 'Stripe payment not completed'),
            trPass('pass.stripe.not_completed_msg', 'Status: ') + sd.status
        );
        return 'terminal';
    }
    return 'pending';
}

const STRIPE_POLL_DELAYS_MS = [2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000];

function setStripePollProgress(visible, attempt = 0, total = 0) {
    const wrap = document.getElementById('stripe-poll-progress-wrap');
    const bar = document.getElementById('stripe-poll-progress-bar');
    const text = document.getElementById('stripe-poll-progress-text');
    if (!wrap) return;
    wrap.classList.toggle('active', !!visible);
    if (!visible) {
        if (text) text.textContent = '';
        if (bar) bar.style.width = '12%';
        return;
    }
    const safeTotal = Math.max(1, total);
    const pct = Math.min(100, Math.max(12, Math.round((attempt / safeTotal) * 100)));
    if (bar) bar.style.width = pct + '%';
    if (text) {
        const isPt = isPtPassUi();
        const tpl = trPass(
            'pass.stripe.attempt_progress',
            isPt
                ? 'Tentativa {attempt}/{total} — aguardando confirmação da Stripe...'
                : 'Attempt {attempt}/{total} — waiting for Stripe confirmation...'
        );
        text.textContent = tpl.replace('{attempt}', String(attempt)).replace('{total}', String(safeTotal));
    }
}

async function checkStripeSessionWithPolling(sessionId) {
    stripeCurrentSessionId = sessionId;
    const spActInit = document.getElementById('stripe-pending-actions');
    if (spActInit) spActInit.style.display = 'none';
    showPanel(
        trPass('pass.stripe.checking_title', 'Confirming USD Card Payment...'),
        trPass('pass.stripe.checking_msg', 'Checking Stripe session status and issuing your Session Pass...')
    );
    const panel = document.getElementById('mp-status-panel');
    if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });

    const totalAttempts = STRIPE_POLL_DELAYS_MS.length + 1;
    for (let attempt = 1; attempt <= totalAttempts; attempt++) {
        setStripePollProgress(true, attempt, totalAttempts);
        try {
            const state = await pollStripeSessionStatus(sessionId);
            if (state === 'issued' || state === 'terminal') {
                setStripePollProgress(false);
                return;
            }
        } catch (_) {}
        if (attempt < totalAttempts) {
            await new Promise(r => setTimeout(r, STRIPE_POLL_DELAYS_MS[attempt - 1]));
        }
    }

    setStripePollProgress(false);
    const spAct = document.getElementById('stripe-pending-actions');
    if (spAct) spAct.style.display = 'block';
    showPanel(
        trPass('pass.stripe.pending_title', 'Payment confirmation still processing'),
        trPass('pass.stripe.pending_msg', 'Your Stripe payment is still finalizing via webhook. Click Refresh Payment Status below or check your email in a few seconds.')
    );
}

async function retryStripeSessionCheck(btn) {
    if (!stripeCurrentSessionId) return;
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = trPass('pass.stripe.checking_title', 'Checking...');
    try {
        await checkStripeSessionWithPolling(stripeCurrentSessionId);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function cancelMpSubAlt(btn) {
    const subId = (document.getElementById('cancel-sub-id')?.value || '').trim();
    const tok = (document.getElementById('cancel-sub-token')?.value || '').trim();
    const email = (document.getElementById('cancel-sub-email')?.value || '').trim();
    const fb = document.getElementById('cancel-sub-alt-feedback');
    if (!subId || (!tok && !email)) {
        if (fb) { fb.style.color = '#F59E0B'; fb.textContent = 'Informe o ID da assinatura e o token Session Pass ou o e-mail do pagador.'; }
        return;
    }
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Cancelando...';
    try {
        const r = await fetch('/api/v1/pass/mp-subscription-cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ subscription_id: subId, pass_token: tok, email: email })
        });
        const d = await r.json();
        if (r.ok && d.ok) {
            if (fb) { fb.style.color = '#34D399'; fb.textContent = d.message || 'Assinatura cancelada com sucesso.'; }
        } else {
            if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = d.message || 'Não foi possível cancelar a assinatura.'; }
        }
    } catch (e) {
        if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = 'Erro de rede ao solicitar cancelamento.'; }
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

function savePendingPix(pix) {
    try {
        // A new window can inherit sessionStorage. Bind to both this window and
        // this history entry (Navigation API primary, history.state fallback for
        // Safari/iOS, Firefox and in-app browsers). Never put payment info in window.name.
        const entryKey = getPixEntryKey(true);
        if (!entryKey) {
            sessionStorage.removeItem(MP_PENDING_PIX_KEY);
            return;
        }
        pix.tabName = getPixTabName(true, pix.tabName || '');
        if (pix.tabName && pix.tabName === window.name) {
            pix.entryKey = entryKey;
            sessionStorage.setItem(MP_PENDING_PIX_KEY, JSON.stringify(pix));
        } else {
            sessionStorage.removeItem(MP_PENDING_PIX_KEY);
        }
    }
    catch (_) { try { sessionStorage.removeItem(MP_PENDING_PIX_KEY); } catch (_) {} }
}

const pixVisibilitySending = new WeakSet();

async function sendPixVisibility(pix, retries = 3) {
    if (!pix.visible || pix.measurementSent || !/^[0-9a-f]{32}$/.test(pix.measurementRef) || pixVisibilitySending.has(pix)) return;
    pixVisibilitySending.add(pix);
    try {
        const response = await fetch('/api/v1/pass/pix-measurement', {
            method: 'POST',
            credentials: 'omit',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ event: 'pix_qr_visible', measurement_ref: pix.measurementRef })
        });
        if (response.status === 204) {
            pix.measurementSent = true;
            if (pendingPix === pix) savePendingPix(pix);
            return;
        }
        if (response.status < 500) return;
    } catch (_) {
        // Delivery failures must not interrupt checkout or consume the observation.
    } finally {
        pixVisibilitySending.delete(pix);
    }
    if (retries > 0) {
        setTimeout(() => sendPixVisibility(pix, retries - 1), (4 - retries) * 2000);
    }
}

function watchPixQr(img, pix, resumed) {
    stopWatchingQr?.();
    if (pix.visible || !window.IntersectionObserver) return;
    let inView = false;
    const record = () => {
        if (!inView || document.visibilityState !== 'visible' || !img.complete || !img.naturalWidth
            || pendingPix !== pix || pix.visible || isPixExpiredIso(pix.expires_at)) return;
        pix.visible = true;
        savePendingPix(pix);
        stopWatchingQr();
        sendPixVisibility(pix);
        const fields = {page: 'pass', display: resumed ? 'resume' : 'initial'};
        if (window.grid402Track) window.grid402Track('pix_qr_visible', fields);
        else window.umami?.track('pix_qr_visible', fields);
    };
    const observer = new IntersectionObserver(([entry]) => {
        inView = entry.intersectionRatio >= 0.95;
        record();
    }, {threshold: 0.95});
    stopWatchingQr = () => {
        observer.disconnect();
        img.removeEventListener('load', record);
        document.removeEventListener('visibilitychange', record);
        stopWatchingQr = null;
    };
    img.addEventListener('load', record);
    document.addEventListener('visibilitychange', record);
    observer.observe(img);
}

function displayMpPix(pix, resumed) {
    showPanel(pix.title, isPtPassUi() ? 'Escaneie o QR Code ou copie o código Pix Copia e Cola abaixo.'
        : 'Scan the QR Code or copy the Pix code below.');
    document.getElementById('mp-pix-area').style.display = 'flex';
    const img = document.getElementById('mp-qr-img');
    img.src = pix.qr_code_base64 ? `data:${pix.qr_mime};base64,${pix.qr_code_base64}` : '';
    document.getElementById('mp-pix-code').value = pix.qr_code;
    document.getElementById('mp-sandbox-actions').style.display = pix.sandbox ? 'block' : 'none';
    startMpPixCountdown(pix.expires_at, !resumed);
    if (!pendingPix) return;
    watchPixQr(img, pix, resumed);
    sendPixVisibility(pix);
    document.getElementById('mp-status-panel').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function getSelectedCouponCode() {
    const el = document.getElementById('pass-coupon-input');
    return el ? el.value.trim().toUpperCase() : '';
}

const COUPON_ELIGIBLE_BASE = {
    micro: { base: 50, labelPt: 'Micro', labelEn: 'Micro', target: '[data-tier-card="micro"] .credits' },
    starter: { base: 400, labelPt: 'Starter', labelEn: 'Starter', target: '[data-tier-card="starter"] .credits' },
    pro: { base: 1200, labelPt: 'Pro', labelEn: 'Pro', target: '[data-tier-card="pro"] .credits' },
    fleet: { base: 6000, labelPt: 'Fleet', labelEn: 'Fleet', target: '[data-tier-card="fleet"] .credits' },
    starter_usd: { base: 1000, labelPt: 'Stripe $5', labelEn: 'Stripe $5', target: '[data-stripe-tier="starter_usd"] .credits' },
};

let lastCouponPreviewData = null;
let lastCouponPreviewTier = 'starter';

function getCouponUiIsPt() {
    if (typeof currentLanguage !== 'undefined') return currentLanguage === 'pt';
    return (typeof isPtPassUi === 'function') ? isPtPassUi() : true;
}

function getCouponTopupWarningText(isPt) {
    return isPt
        ? 'Bônus de 50% vale apenas na 1ª compra de um novo Session Pass (não se aplica a recarga de token existente).'
        : 'The 50% bonus applies only to a new first-time Session Pass (not top-ups).';
}

function clearCouponUiPreview() {
    document.querySelectorAll('.coupon-bonus-pill').forEach((el) => el.remove());
    const bannerBtn = document.getElementById('pix-banner-cta-btn');
    if (bannerBtn) {
        const isPt = getCouponUiIsPt();
        bannerBtn.textContent = trPass(
            'pass.pix_banner.cta',
            isPt ? '⚡ Gerar Pix R$ 12 Agora (400 créditos)' : '⚡ Generate R$ 12 Pix QR Now (400 credits)'
        );
    }
}

function applyCouponUiPreview(data, isPtOverride) {
    clearCouponUiPreview();
    if (!data || !data.eligible) return;
    const isPt = (typeof isPtOverride === 'boolean') ? isPtOverride : getCouponUiIsPt();
    const code = String(data.coupon_code || '').toUpperCase();
    const pct = Number(data.bonus_pct || 50);
    const fmt = (n) => Number(n).toLocaleString(isPt ? 'pt-BR' : 'en-US');
    const bannerBtn = document.getElementById('pix-banner-cta-btn');
    if (bannerBtn) {
        const starterTotal = COUPON_ELIGIBLE_BASE.starter.base + Math.floor((COUPON_ELIGIBLE_BASE.starter.base * pct) / 100);
        bannerBtn.textContent = isPt
            ? `⚡ Gerar Pix R$ 12 Agora (${fmt(starterTotal)} créditos • +${pct}%)`
            : `⚡ Generate R$ 12 Pix QR Now (${fmt(starterTotal)} credits • +${pct}%)`;
    }
    Object.keys(COUPON_ELIGIBLE_BASE).forEach((tierKey) => {
        const meta = COUPON_ELIGIBLE_BASE[tierKey];
        const anchor = document.querySelector(meta.target);
        if (!anchor || !anchor.parentNode) return;
        const bonus = Math.floor((meta.base * pct) / 100);
        const total = meta.base + bonus;
        const pill = document.createElement('div');
        pill.className = 'coupon-bonus-pill';
        pill.style.cssText = 'display:inline-flex;align-items:center;gap:.35rem;margin:.3rem 0 .45rem;padding:.24rem .6rem;border-radius:999px;font-size:.76rem;font-weight:700;background:rgba(16,185,129,.16);border:1px solid rgba(16,185,129,.45);color:#34D399;';
        pill.textContent = isPt
            ? `🎁 +${pct}% com ${code}: ${fmt(total)} créditos (+${fmt(bonus)} bônus)`
            : `🎁 +${pct}% with ${code}: ${fmt(total)} credits (+${fmt(bonus)} bonus)`;
        anchor.parentNode.insertBefore(pill, anchor.nextSibling);
    });
}

function renderCouponPreviewState(data, previewTier, isPt) {
    const fb = document.getElementById('pass-coupon-feedback');
    if (!fb || !data || !data.eligible) return;
    const meta = COUPON_ELIGIBLE_BASE[previewTier] || COUPON_ELIGIBLE_BASE.starter;
    const tierLabel = isPt ? meta.labelPt : meta.labelEn;
    const fmt = (n) => Number(n).toLocaleString(isPt ? 'pt-BR' : 'en-US');
    const pct = Number(data.bonus_pct || 50);
    fb.style.color = '#34D399';
    fb.textContent = isPt
        ? `Cupom ${data.coupon_code} válido: +${pct}% na 1ª compra avulsa (${tierLabel}: ${fmt(data.base_credits)} → ${fmt(data.total_credits)} créditos).`
        : `Coupon ${data.coupon_code} valid: +${pct}% on first one-time pass (${tierLabel}: ${fmt(data.base_credits)} → ${fmt(data.total_credits)} credits).`;
    applyCouponUiPreview(data, isPt);
}

async function checkCouponPreview() {
    const fb = document.getElementById('pass-coupon-feedback');
    const code = getSelectedCouponCode();
    if (!fb) return;
    if (!code) {
        lastCouponPreviewData = null;
        fb.textContent = '';
        clearCouponUiPreview();
        return;
    }
    const topup = (typeof getSelectedTopupToken === 'function') ? getSelectedTopupToken() : '';
    const isTopupRadio = !!document.getElementById('mode-topup-pass')?.checked;
    const isPt = getCouponUiIsPt();
    if (isTopupRadio) {
        lastCouponPreviewData = null;
        fb.style.color = '#FBBF24';
        fb.textContent = getCouponTopupWarningText(isPt);
        clearCouponUiPreview();
        return;
    }
    const urlTier = (new URLSearchParams(window.location.search).get('tier') || 'starter').toLowerCase();
    const previewTier = Object.prototype.hasOwnProperty.call(COUPON_ELIGIBLE_BASE, urlTier) ? urlTier : 'starter';
    lastCouponPreviewTier = previewTier;
    try {
        const res = await fetch('/api/v1/pass/promo-preview?tier=' + encodeURIComponent(previewTier) + '&coupon=' + encodeURIComponent(code) + '&topup_token=' + encodeURIComponent(topup));
        const d = await res.json();
        if (d.eligible) {
            lastCouponPreviewData = d;
            renderCouponPreviewState(d, previewTier, isPt);
        } else {
            lastCouponPreviewData = null;
            fb.style.color = '#FBBF24';
            fb.textContent = d.message || (isPt ? 'Cupom não elegível.' : 'Coupon not eligible.');
            clearCouponUiPreview();
        }
    } catch (_) {
        lastCouponPreviewData = null;
        fb.style.color = '#FBBF24';
        fb.textContent = isPt ? 'Não foi possível validar o cupom agora.' : 'Unable to validate coupon right now.';
        clearCouponUiPreview();
    }
}

async function startMpPix(tier, btn) {
    if (!ensurePassClickwrapAccepted(null, () => startMpPix(tier, btn), buildClickwrapContext('pix', tier, btn), btn)) return;
    setStripePollProgress(false);
    clearApprovedMpOrder();
    mpCurrentOrderId = null;
    const topupToken = getSelectedTopupToken();
    if (window.grid402Track) {
        window.grid402Track('pix_checkout_started', {
            page: 'pass',
            tier,
            currency: 'BRL',
            payment_method: 'pix',
            topup: topupToken !== ''
        });
        if (topupToken !== '') window.grid402Track('pass_topup_start', { page: 'pass', tier, method: 'pix' });
    } else if (window.umami) {
        window.umami.track('checkout_pix_start', { tier, topup: topupToken !== '' });
        if (topupToken !== '') window.umami.track('pass_topup_start', { tier, method: 'pix' });
    }
    const emailInput = document.getElementById('mp-email');
    const email = emailInput ? emailInput.value.trim() : '';
    const orig = btn.textContent;
    const isPt = isPtPassUi();
    btn.disabled = true;
    btn.textContent = isPt ? 'Gerando Pix...' : 'Generating Pix...';
    document.getElementById('mp-success-area').style.display = 'none';
    const vFb = document.getElementById('mp-verify-feedback');
    if (vFb) vFb.textContent = '';
    try {
        const res = await fetch('/api/v1/pass/mp-pix', {
            method: 'POST',
            referrerPolicy: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier, email, topup_token: topupToken, source: 'pass', coupon_code: getSelectedCouponCode() })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.message || (isPt ? 'Não foi possível gerar a cobrança Pix.' : 'Unable to generate Pix charge.'));
        }
        mpCurrentOrderId = data.order_id;
        saveCheckoutClaim(data.order_id, data.claim_secret);
        pendingPix = {
            tabName: pendingPix?.tabName,
            order_id: data.order_id, expires_at: data.expires_at, ts: Date.now(),
            title: `Pix ${data.label} — R$ ${Number(data.amount_brl).toFixed(2).replace('.', ',')}`,
            qr_code: data.qr_code, qr_code_base64: data.qr_code_base64,
            qr_mime: data.qr_mime || 'image/png', sandbox: !!data.sandbox,
            measurementRef: data.measurement_ref,
            measurementSent: pendingPix?.measurementRef === data.measurement_ref && pendingPix?.measurementSent,
            visible: pendingPix?.order_id === data.order_id && pendingPix.visible
        };
        savePendingPix(pendingPix);
        startPolling(data.order_id);
        displayMpPix(pendingPix, false);
    } catch (e) {
        showPanel(isPt ? 'Não foi possível gerar o Pix' : 'Unable to generate Pix', e.message || String(e));
        document.getElementById('mp-pix-area').style.display = 'none';
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function startMpCheckoutPro(tier, btn) {
    if (!ensurePassClickwrapAccepted(null, () => startMpCheckoutPro(tier, btn), buildClickwrapContext('card_mp', tier, btn), btn)) return;
    const topupToken = getSelectedTopupToken();
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Opening Mercado Pago...';
    if (window.umami) {
        window.umami.track('checkout_card_start', { tier, topup: topupToken !== '' });
        if (topupToken !== '') window.umami.track('pass_topup_start', { tier, method: 'card' });
    }
    try {
        const email = document.getElementById('mp-email').value.trim();
        const res = await fetch('/api/v1/pass/mp-checkout', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier, email, topup_token: topupToken, coupon_code: getSelectedCouponCode() })
        });
        const data = await res.json();
        if (!res.ok || !data.ok || !data.checkout_url) {
            throw new Error(data.message || 'Unable to start Checkout Pro.');
        }
        saveCheckoutClaim(data.order_id, data.claim_secret);
        window.location.href = data.checkout_url;
    } catch (e) {
        showPanel('Unable to open Checkout Pro', e.message || String(e));
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function approveSandboxOrder() {
    if (!mpCurrentOrderId) return;
    const res = await fetch('/api/v1/pass/mp-sandbox-approve', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...checkoutClaimHeaders(mpCurrentOrderId) },
        body: JSON.stringify({ order_id: mpCurrentOrderId })
    });
    const data = await res.json();
    if (data.ok && data.pass_token) {
        showIssuedPass(data);
    }
}

async function startMpSubscription(plan, btn) {
    const fb = document.getElementById('mp-sub-feedback');
    if (!ensurePassClickwrapAccepted(fb, () => startMpSubscription(plan, btn), buildClickwrapContext('sub_mp', plan, btn), btn)) return;
    const emailEl = document.getElementById('mp-sub-email') || document.getElementById('mp-email');
    const email = emailEl ? emailEl.value.trim() : '';
    const topupToken = getSelectedTopupToken();
    if (!email) {
        if (fb) { fb.style.color = '#F59E0B'; fb.textContent = 'Informe seu e-mail no campo acima para iniciar a assinatura recorrente.'; }
        if (emailEl) emailEl.focus();
        return;
    }
    if (window.umami) {
        window.umami.track('mp_subscribe_start', { plan, topup: topupToken !== '' });
    }
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Criando assinatura...';
    try {
        const res = await fetch('/api/v1/pass/mp-subscribe', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ plan, email, topup_token: topupToken })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = data.message || 'Erro ao criar assinatura.'; }
            return;
        }
        mpCurrentSubId = data.subscription_id;
        saveCheckoutClaim(data.subscription_id, data.claim_secret);
        if (data.sandbox) {
            if (fb) { fb.style.color = '#34D399'; fb.textContent = 'Assinatura Sandbox criada (' + data.subscription_id + '). Clique abaixo para simular aprovação do ciclo.'; }
            const sbBox = document.getElementById('mp-sub-sandbox-box');
            if (sbBox) sbBox.style.display = 'block';
        } else if (data.init_point) {
            window.location.href = data.init_point;
        }
    } catch (_) {
        if (fb) { fb.style.color = '#FCA5A5'; fb.textContent = 'Erro de rede ao iniciar assinatura.'; }
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
}

async function approveSandboxSubscription() {
    if (!mpCurrentSubId) return;
    const res = await fetch('/api/v1/pass/mp-subscription-sandbox-approve', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...checkoutClaimHeaders(mpCurrentSubId) },
        body: JSON.stringify({ subscription_id: mpCurrentSubId })
    });
    const data = await res.json();
    if (data.ok && data.pass_token) {
        showIssuedPass({
            pass_token: data.pass_token,
            credits: data.credits_added,
            credits_added: data.credits_added,
            credits_remaining: data.credits_remaining,
            topup_applied: true,
            ttl_days: 45,
            sandbox: true,
        });
    }
}

function copyText(inputId, btn) {
    const el = document.getElementById(inputId);
    if (!el || !el.value) return;
    const isPt = isPtPassUi();
    const markCopied = () => {
        if (inputId === 'mp-pix-code') {
            document.getElementById('mp-verify-feedback').textContent = '';
            try {
                if (window.grid402Track) {
                    window.grid402Track('pix_code_copied', { page: 'pass' });
                } else if (window.umami) {
                    window.umami.track('pix_code_copied', { page: 'pass' });
                }
            } catch (_) {}
        }
        const old = btn.textContent;
        btn.textContent = inputId === 'mp-pix-code'
            ? (isPt ? '✓ Copiado! Cole no app do banco' : '✓ Copied! Open bank app')
            : (isPt ? '✓ Copiado!' : 'Copied!');
        setTimeout(() => { btn.textContent = old; }, 2200);
    };
    const fallbackCopy = () => {
        try {
            el.focus();
            el.select();
            el.setSelectionRange(0, el.value.length);
            if (document.execCommand('copy')) {
                markCopied();
                return;
            }
        } catch (_) {}
        if (inputId === 'mp-pix-code') {
            document.getElementById('mp-verify-feedback').textContent = isPt
                ? 'Selecione o código Pix, copie manualmente e cole no app do banco.'
                : 'Select the Pix code, copy it manually and paste it into your banking app.';
        }
    };
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(el.value).then(markCopied).catch(fallbackCopy);
    } else {
        fallbackCopy();
    }
}

function copyElementText(elementId, btn) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const text = (el.textContent || '').trim();
    if (!text) return;
    navigator.clipboard.writeText(text).then(() => {
        const old = btn.textContent;
        btn.textContent = '✓ Copied!';
        setTimeout(() => btn.textContent = old, 1800);
    });
}

function copyToken(btn) {
    const val = document.getElementById('mp-token-value').textContent;
    navigator.clipboard.writeText(val).then(() => {
        const old = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => btn.textContent = old, 1800);
    });
}

async function initFromQuery() {
    const params = new URLSearchParams(window.location.search);
    const topupParam = (params.get('topup') || '').trim();
    const modeParam = (params.get('mode') || '').trim().toLowerCase();
    if (topupParam || modeParam === 'topup') {
        const radTopup = document.getElementById('mode-topup-pass');
        const inpTopup = document.getElementById('pass-topup-input');
        const stripeTopup = document.getElementById('stripe-starter-topup');
        if (radTopup) radTopup.checked = true;
        if (topupParam) {
            if (inpTopup) inpTopup.value = topupParam;
            if (stripeTopup) stripeTopup.value = topupParam;
        }
        toggleTopupMode();
    }

    const stripeSessionId = (params.get('stripe_session_id') || '').trim();
    if (stripeSessionId) {
        await checkStripeSessionWithPolling(stripeSessionId);
        return;
    }

    if (params.get('stripe_canceled') === '1' || params.get('canceled') === '1') {
        showPanel(
            trPass('pass.stripe.canceled_title', 'Stripe checkout canceled'),
            trPass('pass.stripe.canceled_msg', 'No charge was made. Select any USD card package, USDC chain, or BRL option below whenever you are ready.')
        );
    }

    const mpSub = params.get('mp_sub');
    if (mpSub) {
        window.__g402ShowBrlInEn = true;
        if (typeof applyLang === 'function') applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : 'en');
        mpCurrentSubId = mpSub;
        showPanel('Checking subscription...', 'Querying Mercado Pago status for ' + mpSub + '...');
        for (let subAttempt = 1; subAttempt <= 4; subAttempt++) {
            try {
                const sr = await fetch('/api/v1/pass/mp-subscription-status?subscription_id=' + encodeURIComponent(mpSub), { headers: checkoutClaimHeaders(mpSub), cache: 'no-store' });
                const sd = await sr.json();
                if (sr.ok && sd.ok && sd.pass_token) {
                    showIssuedPass({
                        pass_token: sd.pass_token,
                        credits: sd.credits_remaining ?? sd.credits_per_cycle,
                        credits_added: sd.credits_per_cycle,
                        credits_remaining: sd.credits_remaining ?? sd.credits_per_cycle,
                        topup_applied: true,
                        ttl_days: 45,
                        sandbox: !!sd.sandbox,
                    });
                    return;
                }
                if (sr.ok && sd.ok && sd.status === 'active' && Number(sd.cycles_paid || 0) > 0) {
                    showAssistedPassRecovery(mpSub);
                    return;
                }
                if (sr.ok && sd.ok && (sd.status === 'cancelled' || sd.status === 'paused')) {
                    showPanel(isPtPassUi() ? 'Assinatura não ativa' : 'Subscription not active', 'Status: ' + sd.status);
                    return;
                }
            } catch (_) {}
            if (subAttempt < 4) {
                await new Promise(r => setTimeout(r, 2500));
            }
        }
        showPanel(
            isPtPassUi() ? 'Assinatura autorizada — processando 1º ciclo' : 'Subscription authorized — processing first cycle',
            isPtPassUi()
                ? 'O Mercado Pago está finalizando a cobrança do primeiro ciclo. Recarregue esta página em alguns instantes ou confira seu e-mail.'
                : 'Mercado Pago is still finalizing your first billing cycle. Refresh this page in a few moments or check your email.'
        );
        return;
    }

    const mpOrder = params.get('mp_order');
    const paymentId = params.get('payment_id') || params.get('collection_id');
    const sandboxApprove = params.get('sandbox_approve');
    if (mpOrder) {
        window.__g402ShowBrlInEn = true;
        if (typeof applyLang === 'function') applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : 'en');
        mpCurrentOrderId = mpOrder;
        showPanel('Checking payment...', 'Querying confirmation for order ' + mpOrder + '...');
        if (sandboxApprove === '1') {
            await approveSandboxOrder();
            return;
        }
        const isTerminal = await pollOrderStatus(mpOrder, paymentId);
        if (!isTerminal) {
            startPolling(mpOrder);
        }
        return;
    }

    // Destaque visual do plano solicitado na URL sem disparar cobranca Pix automaticamente antes do clique explicito
    const reqTier = (params.get('tier') || '').toLowerCase();
    const reqMethod = (params.get('method') || '').toLowerCase();
    const autoPix = params.get('autopix') === '1' || params.get('autopix') === 'true' || params.get('ref') === 'http402' || params.get('ref') === 'sandbox429';
    if (['starter_usd', 'pro_monthly_usd', 'fleet_monthly_usd'].includes(reqTier)) {
        window.__g402PreferBrlFirst = false;
        window.__g402ForceUsdFirst = true;
        if (typeof applyLang === 'function') applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : 'en');
        const stripeCard = document.querySelector(`.card[data-stripe-tier="${reqTier}"]`);
        if (stripeCard) {
            stripeCard.classList.add('featured');
            stripeCard.style.outline = '2px solid var(--cyan)';
            stripeCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    } else if (['micro', 'starter', 'pro', 'fleet', 'finance_pack'].includes(reqTier) || ['pix', 'card'].includes(reqMethod)) {
        window.__g402ShowBrlInEn = true;
        window.__g402PreferBrlFirst = true;
        if (typeof applyLang === 'function') applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : 'en');
        const targetCard = reqTier ? document.querySelector(`.card[data-tier-card="${reqTier}"]`) : null;
        if (targetCard) {
            targetCard.classList.add('featured');
            targetCard.style.outline = '2px solid var(--green)';
            if (reqMethod === 'pix' || autoPix) {
                targetCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                const pixBtn = targetCard.querySelector('.btn-pix');
                if (pixBtn && !pixBtn.disabled) {
                    pixBtn.style.outline = '2px solid var(--cyan)';
                    pixBtn.focus();
                }
            }
        }
    }
}
</script>
<script src="/assets/js/pass_storage.js?v=3.5.0"></script>
<script src="/assets/js/i18n.js?v=3.12.0"></script>
<script>
const PASS_I18N_EXTRA = {
    pt: {
        'nav.batch_csv': 'Lote CSV',
        'pass.subtitle': 'Pague uma vez em <strong>BRL (Pix, Cartão ou Assinatura via Mercado Pago)</strong>, <strong>Cartão Internacional USD (Stripe)</strong> ou em <strong>USDC Multi-Chain (Base, Arbitrum, Polygon, Optimism ou Ethereum)</strong> e receba na hora um token com saldo de requisições (&lt;15ms), sem precisar assinar transação a cada chamada. Ideal para n8n, Make, Zapier, Python, Node e MCP.',
        'pass.email.label': 'E-mail para recibo e envio do token (opcional):',
        'pass.email.placeholder': 'dev@suaempresa.com.br',
        'pass.usd.desc': 'Alternativa via marketplace: prefere pagar em USD pelo RapidAPI Hub?',
        'pass.usd.cta': 'Pagar via RapidAPI Hub (alternativa) →',
        'pass.mp_unavailable': '<strong>Checkout BRL (Mercado Pago / Pix) temporariamente indisponível neste servidor.</strong> Utilize pagamento imediato via <a href="#stripe-usd-section" style="color:#00F0FF;">Cartão Internacional (USD)</a>, <a href="#multichain-web3" style="color:#00F0FF;">USDC Web3 (5 redes EVM)</a> ou <a href="<?php echo htmlspecialchars($rapidApiAllUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color:#00F0FF;">RapidAPI Hub</a>.',
        'pass.promo.title': '🎁 Tem um cupom promocional?',
        'pass.promo.desc': 'Insira seu código promocional para resgatar créditos iniciais.',
        'pass.promo.placeholder': 'Código promocional',
        'pass.promo.btn': 'Resgatar Cupom',
        'pass.mode.new': 'Criar novo Session Pass',
        'pass.mode.topup': '⚡ Recarregar token existente (mesma chave)',
        'pass.mode.target_label': 'Token de destino:',
        'pass.mode.target_placeholder': 'pass_g402_...',
        'pass.mode.check_btn': 'Consultar Saldo',
        'pass.coupon.label': 'Cupom de 1ª compra (+50%):',
        'pass.coupon.placeholder': 'EX: BEMVINDO50',
        'pass.coupon.apply_btn': 'Aplicar',
        'pass.panel.title': 'Status do Pagamento',
        'pass.panel.active': 'Ativo',
        'pass.pix.live_text': 'Verificando pagamento automaticamente a cada 2s',
        'pass.pix.countdown_initial': 'Expira em 30:00',
        'pass.pix.verify_now_btn': '🔄 Já paguei — Verificar agora',
        'pass.pix.step1': '1. Copie ou escaneie o QR',
        'pass.pix.step2': '2. Pague no app do banco',
        'pass.pix.step3': '3. Token liberado aqui na hora',
        'pass.cw_modal.title': 'Confirme os termos para continuar',
        'pass.cw_modal.summary_prefix': 'Ação selecionada: ',
        'pass.cw_modal.cancel': 'Cancelar',
        'pass.cw_modal.continue': 'Concordar e continuar',
        'pass.cw_modal.required_alert': 'Marque a caixa de aceite acima para concordar e continuar.',
        'pass.stripe.attempt_progress': 'Tentativa {attempt}/{total} — aguardando confirmação da Stripe...',
        'pass.success.copy_snippet': 'Copiar cURL + MCP',
        'pass.success.test_btn': '⚡ Testar Pass Agora (1 crédito)',
        'pass.success.github': '⭐ Favoritar Grid402 no GitHub (receitas MCP e n8n)',
        'pass.success.catalog': 'Explorar todas as 43 APIs',
        'pass.success.statement': 'Abrir Extrato de Consumo',
        'pass.pix_banner.title': '⚡ Ativação Instantânea via Pix BRL (Sem Cadastro / Zero-PII):',
        'pass.pix_banner.desc': ' Comece a partir de <strong>R$ 4,90 (50 créditos / 5 dossiês KYB)</strong> ou escolha <strong>Starter R$ 12 (400 créditos = R$ 0,30/dossiê, melhor custo-benefício)</strong>. Clique em <em>Pagar com Pix</em> — sem cadastro nem e-mail obrigatório.',
        'pass.pix_banner.cta': '⚡ Gerar Pix R$ 12 Agora (400 créditos)',
        'pass.pkg.best_value': ' · MELHOR CUSTO-BENEFÍCIO',
        'pass.pkg.micro.label': 'Micro Pass (5 Dossiês)',
        'pass.pkg.micro.sub': 'Pix / Cartão BRL • 5 Dossiês KYB (teste 90d)',
        'pass.pkg.micro.credits': '50 créditos (5 dossiês KYB ou 50 chamadas padrão)',
        'pass.pkg.micro.desc': 'Pacote de entrada via Pix para validar até 5 Dossiês KYB 360º ou 50 chamadas padrão da API. Válido por 90 dias.',
        'pass.pkg.micro.btn_pix': 'Pagar com Pix (R$ 4,90)',
        'pass.pkg.starter.label': 'Starter Pass',
        'pass.pkg.starter.sub': 'ou 2 USDC (5 redes EVM) • R$ 0,30/dossiê',
        'pass.pkg.starter.credits': '400 créditos (40 dossiês KYB ou 400 chamadas padrão)',
        'pass.pkg.starter.desc': 'Melhor entrada: 8x mais créditos que o Micro por apenas R$ 12 (R$ 0,30 por Dossiê KYB; 1 crédito = 0.0050 USDC). Válido por 180 dias.',
        'pass.pkg.starter.btn_pix': 'Pagar com Pix (R$ 12,00)',
        'pass.pkg.pro.label': 'Pro / Agent Pass',
        'pass.pkg.pro.sub': 'ou 5 USDC (5 redes EVM) • R$ 0,24/dossiê',
        'pass.pkg.pro.credits': '1.200 créditos (120 dossiês KYB ou 1.200 chamadas padrão)',
        'pass.pkg.pro.desc': 'Para agentes autônomos de IA e esteiras contínuas (1.000 base + 200 bônus = 1.200 créditos; 16,7% desc.). Válido por 180 dias.',
        'pass.pkg.pro.btn_pix': 'Pagar com Pix (R$ 29,00)',
        'pass.pkg.fleet.label': 'Fleet / Enterprise Pass',
        'pass.pkg.fleet.sub': 'ou 20 USDC (5 redes EVM) • R$ 0,19/dossiê',
        'pass.pkg.fleet.credits': '6.000 créditos (600 dossiês KYB ou 6.000 chamadas padrão)',
        'pass.pkg.fleet.desc': 'Frotas de agentes, ERPs corporativos e alto volume (4.000 base + 2.000 bônus = 6.000 créditos; 33,3% desc.). Válido por 365 dias.',
        'pass.pkg.fleet.btn_pix': 'Pagar com Pix (R$ 115,00)',
        'pass.pkg.finance_pack.label': 'Passe Financeiro & Automação',
        'pass.pkg.finance_pack.sub': 'Exclusivo Forex, Workdays, Feriados e Indicadores • 365 dias',
        'pass.pkg.finance_pack.credits': '10.000 chamadas financeiras (R$ 0,003/req)',
        'pass.pkg.finance_pack.desc': 'Pacote dedicado para automações financeiras: 10.000 chamadas para Forex, Dias Úteis ANBIMA, Feriados e Indicadores Econômicos. Válido por 365 dias.',
        'pass.pkg.finance_pack.btn_pix': 'Pagar com Pix (R$ 29,90)',
        'pass.subs.title': 'Assinatura Mensal Recorrente (BRL — Créditos Cumulativos)',
        'pass.subs.badge': 'Sem troca de token',
        'pass.subs.desc': 'Receba créditos cumulativos automaticamente todos os meses no mesmo <code>pass_g402_...</code> via Mercado Pago. Se você já tem um token em modo Top-Up acima, os créditos mensais serão somados diretamente nele.',
        'pass.subs.email_label': 'E-mail do pagador (obrigatório para assinatura Mercado Pago):',
        'pass.subs.email_placeholder': 'financeiro@suaempresa.com.br',
        'pass.subs.per_month': '/mês',
        'pass.subs.card_desc': 'Créditos não expiram no fim do mês enquanto ativa (+45 dias de validade por ciclo pago). Cancele quando quiser em /payment-dashboard.',
        'pass.subs.pro_monthly.label': 'Pro Mensal (Recorrente)',
        'pass.subs.pro_monthly.credits': '1.500 créditos/mês (cumulativos)',
        'pass.subs.pro_monthly.btn': 'Assinar Pro Mensal (R$ 29,00/mês)',
        'pass.subs.fleet_monthly.label': 'Fleet Mensal (Recorrente)',
        'pass.subs.fleet_monthly.credits': '6.000 créditos/mês (cumulativos)',
        'pass.subs.fleet_monthly.btn': 'Assinar Fleet Mensal (R$ 99,00/mês)',
        'pass.subs.sandbox_approve': 'Simular Pagamento de Assinatura (Sandbox)',
        'pass.subs.cancel.summary': 'Cancelar Assinatura Existente (com Token ou E-mail do Pagador)',
        'pass.subs.cancel.id_label': 'ID da Assinatura (subscription_id)',
        'pass.subs.cancel.id_placeholder': 'sub_...',
        'pass.subs.cancel.token_label': 'Token Session Pass (opcional se informar e-mail)',
        'pass.subs.cancel.token_placeholder': 'pass_g402_...',
        'pass.subs.cancel.email_label': 'E-mail da Assinatura (alternativo ao token)',
        'pass.subs.cancel.email_placeholder': 'financeiro@suaempresa.com.br',
        'pass.subs.cancel.btn': 'Cancelar Assinatura',
        'pass.stripe.title': '💳 Cartão Internacional / Apple Pay (USD)',
        'pass.stripe.badge': 'Cartão · Apple Pay · Google Pay',
        'pass.stripe.desc': 'Pague diretamente em dólar (USD) via Stripe Checkout (Visa, Mastercard, Amex, Apple Pay e Google Pay) e receba seu <code>pass_g402_...</code> na hora — sem carteira cripto nem marketplace externo.',
        'pass.stripe.email_label': 'E-mail para recibo e entrega do token (opcional):',
        'pass.stripe.starter.tag': 'Starter · Compra Única',
        'pass.stripe.starter.unit': ' USD',
        'pass.stripe.starter.sub': 'Cartão ou Apple Pay • Validade 180 dias',
        'pass.stripe.starter.credits': '1.000 créditos (100 dossiês KYB ou 1.000 chamadas)',
        'pass.stripe.starter.desc': 'Emite um novo Session Pass na hora ou recarrega um token existente abaixo. Sem recorrência.',
        'pass.stripe.starter.topup_label': 'Recarregar token existente (opcional):',
        'pass.stripe.starter.topup_placeholder': 'pass_g402_... (opcional)',
        'pass.stripe.starter.btn': 'Pagar $5 com Cartão / Apple Pay',
        'pass.stripe.per_month': '/mês',
        'pass.stripe.pro.tag': 'Pro Monthly · Mais Popular',
        'pass.stripe.pro.sub': 'Assinatura mensal • +45 dias por ciclo',
        'pass.stripe.pro.credits': '3.500 créditos/mês (cumulativos)',
        'pass.stripe.pro.desc': 'Créditos cumulativos todo mês no mesmo <code>pass_g402_...</code> sem trocar sua chave. Cancele quando quiser.',
        'pass.stripe.pro.btn': 'Assinar Pro ($15/mês)',
        'pass.stripe.fleet.tag': 'Fleet Monthly · Alto Volume',
        'pass.stripe.fleet.sub': 'Frotas de agentes e produção • +45 dias por ciclo',
        'pass.stripe.fleet.credits': '15.000 créditos/mês (cumulativos)',
        'pass.stripe.fleet.desc': 'Menor custo unitário ($0.0033/crédito) com saldo mensal cumulativo no mesmo token. Cancele quando quiser.',
        'pass.stripe.fleet.btn': 'Assinar Fleet ($49/mês)',
        'pass.stripe.btn_loading': 'Abrindo Stripe Checkout...',
        'pass.stripe.unavailable_title': 'Checkout Cartão USD temporariamente indisponível',
        'pass.stripe.err_503': 'O checkout em cartão USD (Stripe) ainda não está ativo neste servidor. Utilize Pix BRL, USDC Multi-Chain ou RapidAPI Hub.',
        'pass.stripe.err_400_title': 'Não foi possível iniciar o checkout USD',
        'pass.stripe.err_400': 'Requisição inválida ou token incompatível para recarga (ex.: Finance Pack com restrição de rotas).',
        'pass.stripe.err_generic': 'Não foi possível criar a sessão no Stripe Checkout.',
        'pass.stripe.checking_title': 'Confirmando pagamento no cartão USD...',
        'pass.stripe.checking_msg': 'Consultando status da sessão Stripe e emitindo seu Session Pass...',
        'pass.stripe.pending_title': 'Confirmação do pagamento ainda em processamento',
        'pass.stripe.pending_msg': 'O webhook da Stripe ainda está finalizando seu pedido. Clique em Atualizar Status abaixo ou verifique seu e-mail em instantes.',
        'pass.stripe.retry_btn': 'Atualizar Status do Pagamento',
        'pass.stripe.not_completed_title': 'Pagamento Stripe não concluído',
        'pass.stripe.not_completed_msg': 'Status: ',
        'pass.stripe.canceled_title': 'Checkout Stripe cancelado',
        'pass.stripe.canceled_msg': 'Nenhuma cobrança foi realizada. Escolha qualquer opção abaixo quando desejar continuar.',
        'pass.brl_toggle.label': '🇧🇷 Pagando em Reais (Pix / Mercado Pago BRL)?',
        'pass.brl_toggle.show': 'Mostrar opções Pix e BRL',
        'pass.brl_toggle.hide': 'Ocultar opções Pix e BRL',
        'pass.web3.title': '⚡ Pagamento Web3 Multi-Chain (USDC)',
        'pass.web3.badge': 'Redes Suportadas',
        'pass.web3.subtitle': 'Escolha sua blockchain preferida para emitir um Session Pass (<strong>2 USDC</strong> Starter • <strong>5 USDC</strong> Pro • <strong>20 USDC</strong> Fleet) sem taxas de bridge:',
        'pass.web3.wallet_title': 'Checkout em 1 Clique com Carteira (MetaMask / EIP-1193)',
        'pass.web3.wallet_btn': '🦊 Conectar Carteira e Pagar (MetaMask / EIP-1193)',
        'pass.web3.wallet_status': 'Envia transferência oficial de USDC na rede EVM selecionada e emite seu passe na hora.',
        'pass.web3.evm_label': 'Carteira EVM (Base, Arbitrum, Polygon, Optimism, Ethereum):',
        'pass.web3.copy_evm': 'Copiar EVM',
        'pass.web3.sol_label': 'Carteira Solana (SPL USDC):',
        'pass.web3.copy_sol': 'Copiar Solana',
        'pass.web3.active_chain_label': 'Rede ativa:',
        'pass.web3.usdc_contract_label': 'Contrato USDC:',
        'pass.web3.contract_mint_label': 'Contrato/Mint USDC:',
        'pass.web3.tx_placeholder': '<?php echo $solanaEnabled ? 'Cole seu tx_hash USDC (0x...) ou assinatura Base58 Solana' : 'Cole seu tx_hash USDC EVM (0x...)'; ?>',
        'pass.web3.tx_placeholder_sol': 'Cole a assinatura Base58 da transferência Solana SPL USDC',
        'pass.web3.tx_placeholder_evm_tpl': 'Cole o tx_hash (0x...) da transferência USDC na {chain}',
        'pass.web3.validate_btn': '⚡ Validar Transação e Emitir Passe'
    },
    en: {
        'nav.batch_csv': 'Batch CSV',
        'pass.subtitle': 'Pay once with <strong>International Card / Apple Pay (USD via Stripe)</strong> or <strong>Multi-Chain USDC (Base, Arbitrum, Polygon, Optimism, or Ethereum)</strong> and instantly receive a token loaded with requests (&lt;15ms), without signing a transaction on every call. Ideal for n8n, Make, Zapier, Python, Node, and MCP.',
        'pass.email.label': 'Email for receipt and token delivery (optional):',
        'pass.email.placeholder': 'dev@yourcompany.com',
        'pass.usd.desc': 'Marketplace alternative: prefer paying through RapidAPI Hub instead of direct Stripe Checkout?',
        'pass.usd.cta': 'Pay via RapidAPI Hub (secondary alternative) →',
        'pass.mp_unavailable': '<strong>BRL Checkout (Mercado Pago / Pix) is temporarily unavailable on this server.</strong> Use instant payment via <a href="#stripe-usd-section" style="color:#00F0FF;">International Card / Apple Pay (USD)</a>, <a href="#multichain-web3" style="color:#00F0FF;">USDC Web3 (5 EVM chains)</a>, or <a href="<?php echo htmlspecialchars($rapidApiAllUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color:#00F0FF;">RapidAPI Hub</a>.',
        'pass.promo.title': '🎁 Have a promo code?',
        'pass.promo.desc': 'Enter your promo code to redeem starter credits.',
        'pass.promo.placeholder': 'Promo code',
        'pass.promo.btn': 'Redeem Code',
        'pass.mode.new': 'Create new Session Pass',
        'pass.mode.topup': '⚡ Top up existing token (keep same key)',
        'pass.mode.target_label': 'Target token:',
        'pass.mode.target_placeholder': 'pass_g402_...',
        'pass.mode.check_btn': 'Check Balance',
        'pass.coupon.label': 'First-purchase coupon (+50%):',
        'pass.coupon.placeholder': 'E.G.: BEMVINDO50',
        'pass.coupon.apply_btn': 'Apply',
        'pass.panel.title': 'Payment Status',
        'pass.panel.active': 'Active',
        'pass.pix.live_text': 'Auto-checking payment every 2s',
        'pass.pix.countdown_initial': 'Expires in 30:00',
        'pass.pix.verify_now_btn': '🔄 I already paid — Check now',
        'pass.pix.step1': '1. Copy or scan the QR',
        'pass.pix.step2': '2. Pay in your bank app',
        'pass.pix.step3': '3. Token unlocked right here',
        'pass.cw_modal.title': 'Confirm terms to continue',
        'pass.cw_modal.summary_prefix': 'Selected action: ',
        'pass.cw_modal.cancel': 'Cancel',
        'pass.cw_modal.continue': 'Agree and continue',
        'pass.cw_modal.required_alert': 'Check the consent box above to agree and continue.',
        'pass.stripe.attempt_progress': 'Attempt {attempt}/{total} — waiting for Stripe confirmation...',
        'pass.success.copy_snippet': 'Copy cURL + MCP',
        'pass.success.test_btn': '⚡ Test Pass Now (1 credit)',
        'pass.success.github': '⭐ Star Grid402 on GitHub (MCP & n8n recipes)',
        'pass.success.catalog': 'Browse all 43 APIs',
        'pass.success.statement': 'Open Usage Statement',
        'pass.pix_banner.title': '⚡ Instant Activation via Pix BRL (No Signup / Zero-PII):',
        'pass.pix_banner.desc': ' Start from <strong>R$ 4.90 (50 credits / 5 KYB dossiers)</strong> or pick <strong>Starter R$ 12 (400 credits = R$ 0.30/dossier, best value)</strong>. Click <em>Pay with Pix</em> — no signup or email required.',
        'pass.pix_banner.cta': '⚡ Generate R$ 12 Pix QR Now (400 credits)',
        'pass.pkg.best_value': ' · BEST VALUE',
        'pass.pkg.micro.label': 'Micro Pass (5 Dossiers)',
        'pass.pkg.micro.sub': 'Pix / Card BRL • 5 KYB Dossiers (90d trial tier)',
        'pass.pkg.micro.credits': '50 credits (5 KYB dossiers or 50 std calls)',
        'pass.pkg.micro.desc': 'Low-friction Pix entry pack to validate up to 5 KYB 360º Dossiers or 50 standard API calls. Valid for 90 days.',
        'pass.pkg.micro.btn_pix': 'Pay with Pix (R$ 4.90)',
        'pass.pkg.starter.label': 'Starter Pass',
        'pass.pkg.starter.sub': 'or 2 USDC (5 EVM chains) • R$ 0.30/dossier',
        'pass.pkg.starter.credits': '400 credits (40 KYB dossiers or 400 std calls)',
        'pass.pkg.starter.desc': 'Best entry value: 8x more credits than Micro for only R$ 12 (R$ 0.30 per KYB Dossier; 1 credit = 0.0050 USDC). Valid for 180 days.',
        'pass.pkg.starter.btn_pix': 'Pay with Pix (R$ 12.00)',
        'pass.pkg.pro.label': 'Pro / Agent Pass',
        'pass.pkg.pro.sub': 'or 5 USDC (5 EVM chains) • R$ 0.24/dossier',
        'pass.pkg.pro.credits': '1,200 credits (120 KYB dossiers or 1,200 std calls)',
        'pass.pkg.pro.desc': 'For autonomous AI agents and continuous automation pipelines (1,000 base + 200 bonus = 1,200 credits; 16.7% off). Valid for 180 days.',
        'pass.pkg.pro.btn_pix': 'Pay with Pix (R$ 29.00)',
        'pass.pkg.fleet.label': 'Fleet / Enterprise Pass',
        'pass.pkg.fleet.sub': 'or 20 USDC (5 EVM chains) • R$ 0.19/dossier',
        'pass.pkg.fleet.credits': '6,000 credits (600 KYB dossiers or 6,000 std calls)',
        'pass.pkg.fleet.desc': 'Agent fleets, corporate ERP systems, and high demand (4,000 base + 2,000 bonus = 6,000 credits; 33.3% off). Valid for 365 days.',
        'pass.pkg.fleet.btn_pix': 'Pay with Pix (R$ 115.00)',
        'pass.pkg.finance_pack.label': 'Finance & Automation Pack',
        'pass.pkg.finance_pack.sub': 'Forex, ANBIMA Workdays, Holidays & Indicators only • 365 days',
        'pass.pkg.finance_pack.credits': '10,000 financial calls (R$ 0.003/req)',
        'pass.pkg.finance_pack.desc': 'Dedicated volume pack for financial automations: 10,000 calls for Forex, Workdays, Holidays & Economic Indicators. Valid for 365 days.',
        'pass.pkg.finance_pack.btn_pix': 'Pay with Pix (R$ 29.90)',
        'pass.subs.title': 'Monthly Recurring Subscription (BRL — Cumulative Credits)',
        'pass.subs.badge': 'Same token every month',
        'pass.subs.desc': 'Receive cumulative credits automatically every month on the same <code>pass_g402_...</code> via Mercado Pago. If you selected Top-Up mode above, monthly credits are added directly to your existing token.',
        'pass.subs.email_label': 'Payer email (required for Mercado Pago subscription):',
        'pass.subs.email_placeholder': 'billing@yourcompany.com',
        'pass.subs.per_month': '/mo',
        'pass.subs.card_desc': 'Unused credits roll over while active (+45 days validity per paid cycle). Cancel anytime at /payment-dashboard.',
        'pass.subs.pro_monthly.label': 'Pro Monthly (Recurring)',
        'pass.subs.pro_monthly.credits': '1,500 credits/mo (cumulative)',
        'pass.subs.pro_monthly.btn': 'Subscribe Pro Monthly (R$ 29.00/mo)',
        'pass.subs.fleet_monthly.label': 'Fleet Monthly (Recurring)',
        'pass.subs.fleet_monthly.credits': '6,000 credits/mo (cumulative)',
        'pass.subs.fleet_monthly.btn': 'Subscribe Fleet Monthly (R$ 99.00/mo)',
        'pass.subs.sandbox_approve': 'Simulate Subscription Payment (Sandbox)',
        'pass.subs.cancel.summary': 'Cancel Existing Subscription (with Token or Payer Email)',
        'pass.subs.cancel.id_label': 'Subscription ID (subscription_id)',
        'pass.subs.cancel.id_placeholder': 'sub_...',
        'pass.subs.cancel.token_label': 'Session Pass Token (optional if email provided)',
        'pass.subs.cancel.token_placeholder': 'pass_g402_...',
        'pass.subs.cancel.email_label': 'Subscription Email (alternative to token)',
        'pass.subs.cancel.email_placeholder': 'billing@yourcompany.com',
        'pass.subs.cancel.btn': 'Cancel Subscription',
        'pass.stripe.title': '💳 International Card / Apple Pay (USD)',
        'pass.stripe.badge': 'Card · Apple Pay · Google Pay',
        'pass.stripe.desc': 'Pay directly in USD via Stripe Checkout (Visa, Mastercard, Amex, Apple Pay, Google Pay) and get your <code>pass_g402_...</code> immediately — no crypto wallet or external marketplace required.',
        'pass.stripe.email_label': 'Email for receipt and token delivery (optional):',
        'pass.stripe.starter.tag': 'Starter · One-Time',
        'pass.stripe.starter.unit': ' USD',
        'pass.stripe.starter.sub': 'One-time Card / Apple Pay • 180 days',
        'pass.stripe.starter.credits': '1,000 credits (100 KYB dossiers or 1,000 std calls)',
        'pass.stripe.starter.desc': 'Issues a new Session Pass instantly or tops up an existing token below. No recurring charge.',
        'pass.stripe.starter.topup_label': 'Top up existing token (optional):',
        'pass.stripe.starter.topup_placeholder': 'pass_g402_... (optional)',
        'pass.stripe.starter.btn': 'Pay $5 with Card / Apple Pay',
        'pass.stripe.per_month': '/mo',
        'pass.stripe.pro.tag': 'Pro Monthly · Most Popular',
        'pass.stripe.pro.sub': 'Monthly subscription • +45 days per cycle',
        'pass.stripe.pro.credits': '3,500 credits/mo (cumulative)',
        'pass.stripe.pro.desc': 'Cumulative credits every month on the same <code>pass_g402_...</code> token without key rotation. Cancel anytime.',
        'pass.stripe.pro.btn': 'Subscribe Pro ($15/mo)',
        'pass.stripe.fleet.tag': 'Fleet Monthly · High Volume',
        'pass.stripe.fleet.sub': 'Agent fleets & production • +45 days per cycle',
        'pass.stripe.fleet.credits': '15,000 credits/mo (cumulative)',
        'pass.stripe.fleet.desc': 'Best unit rate ($0.0033/credit) with cumulative monthly balance on the same token. Cancel anytime.',
        'pass.stripe.fleet.btn': 'Subscribe Fleet ($49/mo)',
        'pass.stripe.btn_loading': 'Opening Stripe Checkout...',
        'pass.stripe.unavailable_title': 'Stripe USD temporarily unavailable',
        'pass.stripe.err_503': 'USD card checkout (Stripe) is temporarily unavailable on this server. Use Multi-Chain USDC below or RapidAPI Hub.',
        'pass.stripe.err_400_title': 'Unable to start USD checkout',
        'pass.stripe.err_400': 'Invalid request or incompatible top-up token (e.g. restricted Finance Pack).',
        'pass.stripe.err_generic': 'Unable to create Stripe Checkout session.',
        'pass.stripe.checking_title': 'Confirming USD Card Payment...',
        'pass.stripe.checking_msg': 'Checking Stripe session status and issuing your Session Pass...',
        'pass.stripe.pending_title': 'Payment confirmation still processing',
        'pass.stripe.pending_msg': 'Your Stripe payment is still finalizing via webhook. Click Refresh Payment Status below or check your email in a few seconds.',
        'pass.stripe.retry_btn': 'Refresh Payment Status',
        'pass.stripe.not_completed_title': 'Stripe payment not completed',
        'pass.stripe.not_completed_msg': 'Status: ',
        'pass.stripe.canceled_title': 'Stripe checkout canceled',
        'pass.stripe.canceled_msg': 'No charge was made. Select any USD card package, USDC chain, or BRL option below whenever you are ready.',
        'pass.brl_toggle.label': '🇧🇷 Paying in Brazilian Reais (Pix / Mercado Pago BRL)?',
        'pass.brl_toggle.show': 'Show Pix & BRL Options',
        'pass.brl_toggle.hide': 'Hide Pix & BRL Options',
        'pass.web3.title': '⚡ Multi-Chain Web3 Payment (USDC)',
        'pass.web3.badge': 'Supported Chains',
        'pass.web3.subtitle': 'Choose your preferred blockchain to issue a Session Pass (<strong>2 USDC</strong> Starter • <strong>5 USDC</strong> Pro • <strong>20 USDC</strong> Fleet) with zero bridge fees:',
        'pass.web3.wallet_title': '1-Click Wallet Checkout (MetaMask / EIP-1193)',
        'pass.web3.wallet_btn': '🦊 Connect Wallet & Pay (MetaMask / EIP-1193)',
        'pass.web3.wallet_status': 'Sends official USDC transfer on the selected EVM chain and auto-issues your pass.',
        'pass.web3.evm_label': 'EVM Wallet (Base, Arbitrum, Polygon, Optimism, Ethereum):',
        'pass.web3.copy_evm': 'Copy EVM',
        'pass.web3.sol_label': 'Solana Wallet (SPL USDC):',
        'pass.web3.copy_sol': 'Copy Solana',
        'pass.web3.active_chain_label': 'Active chain:',
        'pass.web3.usdc_contract_label': 'USDC Contract:',
        'pass.web3.contract_mint_label': 'USDC Contract/Mint:',
        'pass.web3.tx_placeholder': '<?php echo $solanaEnabled ? 'Paste your USDC tx_hash (0x...) or Solana Base58 signature' : 'Paste your EVM USDC tx_hash (0x...)'; ?>',
        'pass.web3.tx_placeholder_sol': 'Paste the Base58 signature of your Solana SPL USDC transfer',
        'pass.web3.tx_placeholder_evm_tpl': 'Paste the tx_hash (0x...) of your USDC transfer on {chain}',
        'pass.web3.validate_btn': '⚡ Validate Transaction & Issue Pass'
    }
};

if (typeof GRID402_I18N !== 'undefined') {
    Object.assign(GRID402_I18N.pt, PASS_I18N_EXTRA.pt);
    Object.assign(GRID402_I18N.en, PASS_I18N_EXTRA.en);
}

function toggleBrlVisibility() {
    window.__g402ShowBrlInEn = !window.__g402ShowBrlInEn;
    applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : 'en');
}

function updatePixDynamicTexts(norm) {
    const isPt = norm === 'pt';
    const liveEl = document.getElementById('mp-pix-live-text');
    if (liveEl) {
        liveEl.textContent = isPt
            ? 'Verificando pagamento automaticamente a cada 2s'
            : 'Auto-checking payment every 2s';
    }
    const cdEl = document.getElementById('mp-pix-countdown');
    if (cdEl) {
        const match = (cdEl.textContent || '').match(/(\d{2}:\d{2})/);
        if (match) {
            cdEl.textContent = (isPt ? 'Expira em ' : 'Expires in ') + match[1];
        }
    }
    const closeBtn = document.getElementById('btn-cw-modal-close');
    if (closeBtn) {
        closeBtn.setAttribute('aria-label', isPt ? 'Fechar' : 'Close');
    }
}

function applyLang(lang) {
    const norm = (lang === 'pt' || lang === 'pt-BR') ? 'pt' : 'en';
    if (typeof currentLanguage !== 'undefined' && currentLanguage !== norm && typeof window.__g402OrigSetLanguage === 'function' && !window.__g402InApplyLang) {
        window.__g402InApplyLang = true;
        try {
            window.__g402OrigSetLanguage(norm);
        } finally {
            window.__g402InApplyLang = false;
        }
    }
    updatePixDynamicTexts(norm);
    if (typeof selectPassChain === 'function' && typeof selectedPassChain !== 'undefined' && PASS_MULTICHAIN && PASS_MULTICHAIN[selectedPassChain]) {
        selectPassChain(selectedPassChain);
    }
    if (typeof lastCouponPreviewData !== 'undefined' && lastCouponPreviewData && lastCouponPreviewData.eligible) {
        renderCouponPreviewState(lastCouponPreviewData, lastCouponPreviewTier, norm === 'pt');
    } else if (document.getElementById('mode-topup-pass')?.checked && typeof getSelectedCouponCode === 'function' && getSelectedCouponCode()) {
        const fbTopup = document.getElementById('pass-coupon-feedback');
        if (fbTopup) {
            fbTopup.style.color = '#FBBF24';
            fbTopup.textContent = getCouponTopupWarningText(norm === 'pt');
        }
    }
    if (typeof lastIssuedPassState !== 'undefined' && lastIssuedPassState && document.getElementById('mp-success-area')?.style.display === 'block') {
        const issuedCopy = formatIssuedPassCopy(lastIssuedPassState.data, lastIssuedPassState.restored, norm === 'pt');
        const metaEl = document.getElementById('mp-token-meta');
        if (metaEl) metaEl.textContent = issuedCopy.meta;
        showPanel(issuedCopy.title, issuedCopy.msg, true);
    }

    const flow = document.getElementById('payment-sections-flow');
    const stripeSec = document.getElementById('stripe-usd-section');
    const web3Sec = document.getElementById('multichain-web3');
    const guaranteesSec = document.getElementById('guarantees-section');
    const brlToggleBar = document.getElementById('brl-secondary-toggle-bar');
    const brlSec = document.getElementById('brl-packages-section');
    const subsSec = document.getElementById('monthly-subscriptions');
    const rapidSec = document.getElementById('rapidapi-usd-section');
    const toggleBtn = document.getElementById('btn-toggle-brl-options');

    if (!flow) return;

    const hashTarget = (window.location.hash || '').toLowerCase();
    const forceShowBrl = !!window.__g402ShowBrlInEn || hashTarget === '#monthly-subscriptions' || hashTarget === '#brl-packages-section';

    if (norm === 'pt' || (window.__g402PreferBrlFirst && !window.__g402ForceUsdFirst)) {
        if (brlSec) brlSec.style.order = '';
        [brlSec, subsSec, web3Sec, stripeSec, guaranteesSec, rapidSec, brlToggleBar].forEach(el => {
            if (el) flow.appendChild(el);
        });
        if (brlToggleBar) brlToggleBar.style.display = 'none';
        if (brlSec) brlSec.style.display = '';
        if (subsSec) subsSec.style.display = '';
        if (stripeSec) {
            stripeSec.style.borderColor = 'var(--border)';
            stripeSec.style.boxShadow = 'none';
        }
    } else {
        if (brlSec) brlSec.style.order = '';
        [stripeSec, web3Sec, brlSec, subsSec, guaranteesSec, rapidSec, brlToggleBar].forEach(el => {
            if (el) flow.appendChild(el);
        });
        if (stripeSec) {
            stripeSec.style.borderColor = 'var(--blue)';
            stripeSec.style.boxShadow = '0 8px 28px rgba(0,82,255,.16)';
        }
        // Mantem Pix/BRL e assinaturas sempre visiveis abaixo de Stripe USD e Web3
        // para nao ocultar o funil brasileiro de devs com navegador em ingles
        if (brlToggleBar) brlToggleBar.style.display = 'none';
        if (brlSec) brlSec.style.display = '';
        if (subsSec) subsSec.style.display = '';
    }
}

if (typeof window.setLanguage === 'function' && !window.__g402OrigSetLanguage) {
    window.__g402OrigSetLanguage = window.setLanguage;
    window.setLanguage = function(lang) {
        window.__g402OrigSetLanguage(lang);
        applyLang(typeof currentLanguage !== 'undefined' ? currentLanguage : lang);
    };
}

document.addEventListener('DOMContentLoaded', () => {
    const qParams = new URLSearchParams(window.location.search);
    const qTier = (qParams.get('tier') || '').toLowerCase();
    const qMethod = (qParams.get('method') || '').toLowerCase();
    const qLang = (qParams.get('lang') || '').toLowerCase();
    const isUsdReq = qLang === 'en' || ['starter_usd', 'pro_monthly_usd', 'fleet_monthly_usd'].includes(qTier);
    if (!isUsdReq && (['pix', 'card'].includes(qMethod) || ['micro', 'starter', 'pro', 'fleet', 'finance_pack'].includes(qTier) || qLang === 'pt')) {
        window.__g402PreferBrlFirst = true;
    } else if (isUsdReq) {
        window.__g402ForceUsdFirst = true;
    }
    const cw = document.getElementById('pass-clickwrap-consent');
    if (cw) {
        cw.addEventListener('change', () => syncPassClickwrapUi(false));
        syncPassClickwrapUi(false);
    }
    initClickwrapModalEvents();
    updateClickwrapStickyOffset();
    window.addEventListener('resize', updateClickwrapStickyOffset);
    const resolvedInitialLang = (qLang === 'pt' || qLang === 'pt-br')
        ? 'pt'
        : ((qLang === 'en' || qLang === 'en-us')
            ? 'en'
            : (window.__g402PreferBrlFirst
                ? 'pt'
                : (window.__g402ForceUsdFirst
                    ? 'en'
                    : (typeof currentLanguage !== 'undefined' ? currentLanguage : 'en'))));
    applyLang(resolvedInitialLang);
    initFromQuery();
    if (!['order_id', 'mp_order', 'stripe_session_id', 'mp_sub'].some(key => qParams.get(key)) && getSelectedCouponCode()) {
        checkCouponPreview();
    }
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && mpCurrentOrderId && mpPollTimer) {
            pollOrderStatus(mpCurrentOrderId);
        }
    });
    if (!['order_id', 'mp_order', 'stripe_session_id', 'mp_sub'].some(key => qParams.get(key))) {
        try {
            const currentEntryKey = getPixEntryKey(false);
            const rawPending = sessionStorage.getItem(MP_PENDING_PIX_KEY);
            if (rawPending) {
                const saved = JSON.parse(rawPending);
                const sameEntry = Boolean(currentEntryKey && saved?.entryKey && saved.entryKey === currentEntryKey);
                if (sameEntry && saved.tabName && saved.tabName === window.name &&
                    saved.order_id && (Date.now() - Number(saved.ts || 0)) < 35 * 60 * 1000) {
                    mpCurrentOrderId = saved.order_id;
                    pendingPix = saved;
                    sendPixVisibility(saved);
                    if (saved.qr_code && !isPixExpiredIso(saved.expires_at)) startPolling(saved.order_id);
                    pollOrderStatus(saved.order_id);
                } else {
                    clearPendingMpPix();
                }
            } else {
                const approved = JSON.parse(sessionStorage.getItem(MP_APPROVED_PIX_KEY) || 'null');
                const sameEntry = Boolean(currentEntryKey && approved?.entryKey && approved.entryKey === currentEntryKey);
                if (sameEntry && approved.tabName && approved.tabName === window.name && approved.order_id) {
                    mpCurrentOrderId = approved.order_id;
                    pollOrderStatus(approved.order_id, null, true);
                } else if (approved) {
                    clearApprovedMpOrder();
                }
            }
        } catch (_) {}
    }
});
</script>
</body>
</html>
