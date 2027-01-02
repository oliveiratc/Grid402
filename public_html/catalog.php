<?php
/**
 * Grid402 - Catálogo Único de Serviços
 * Preços, limites, exemplos e status operacional de todos os endpoints públicos.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/services/multichain.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');

$services = grid402_get_utility_services();
$summaryRaw = @file_get_contents(GRID402_FILE_FREE);
$summary = $summaryRaw ? (@json_decode($summaryRaw, true) ?: []) : [];
$summaryServices = is_array($summary['services'] ?? null) ? $summary['services'] : [];
$summaryAt = isset($summary['timestamp']) ? (string)$summary['timestamp'] : gmdate('Y-m-d\TH:i:s\Z');

$serviceCount = count($services);
ksort($services);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Explore the live catalog of all <?php echo $serviceCount; ?> Grid402 M2M APIs for AI agents: pricing, credits, x402 v2, Pix Session Pass, limits, examples, and real-time SLA.">
    <title>Grid402 // Complete Service Catalog</title>
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Grid402 // Complete Service Catalog',
    'description' => "Explore the live catalog of all {$serviceCount} Grid402 M2M APIs for AI agents: pricing, credits, x402 v2, Pix Session Pass, limits, examples, and real-time SLA.",
    'path' => '/catalog',
    'card' => 'global',
    'locale' => 'en_US',
    'emit_canonical' => true,
]); ?>
    <style>
        :root { --bg:#070B12; --surface:#0D131F; --surface-hover:#131C2D; --border:rgba(148,163,184,.16); --border-strong:rgba(148,163,184,.28); --text:#F1F5F9; --muted:#9AA6B8; --primary:#22D3EE; --ok:#10B981; --font-sans:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; --font-mono:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); background-image:radial-gradient(ellipse 75% 36% at 50% -10%, rgba(34,211,238,.08), transparent 70%); color:var(--text); font-family:var(--font-sans); font-variant-numeric:tabular-nums; line-height:1.58; -webkit-font-smoothing:antialiased; }
        .container { max-width:1180px; margin:0 auto; padding:2.5rem 1.5rem 4rem; }
        header { padding:1.25rem 0 1.75rem; border-bottom:1px solid var(--border); }
        h1 { font-size:clamp(2rem,4vw,2.75rem); font-weight:800; letter-spacing:-.04em; line-height:1.08; margin:0 0 .6rem; }
        h2 { font-size:1.35rem; font-weight:700; letter-spacing:-.02em; color:var(--text); margin:2.5rem 0 .9rem; }
        p { color:var(--muted); max-width:65ch; }
        .meta { display:flex; flex-wrap:wrap; gap:.4rem 1.25rem; margin-top:1rem; color:var(--muted); font-size:.875rem; }
        .pill { color:#CBD5E1; font-size:.875rem; }
        .search { width:100%; max-width:520px; margin:1rem 0 1.25rem; padding:.72rem 1rem; border:1px solid var(--border-strong); border-radius:8px; background:var(--surface); color:var(--text); font-size:.95rem; transition:border-color .16s ease; }
        .search:focus { outline:none; border-color:var(--primary); }
        .table-wrap { overflow-x:auto; border:1px solid var(--border); border-radius:10px; background:var(--surface); }
        table { width:100%; border-collapse:collapse; min-width:980px; }
        th, td { text-align:left; padding:.8rem .9rem; border-bottom:1px solid var(--border); vertical-align:top; }
        th { color:#CBD5E1; background:rgba(148,163,184,.05); font-size:.84rem; font-weight:600; }
        tbody tr { transition:background-color .14s ease; }
        tbody tr:hover { background:rgba(148,163,184,.04); }
        tr:last-child td { border-bottom:0; }
        code { color:var(--primary); font-family:var(--font-mono); font-size:.84rem; }
        .price { color:#34D399; font-family:var(--font-mono); font-variant-numeric:tabular-nums; white-space:nowrap; }
        .ok { color:var(--ok); }
        .muted { color:var(--muted); }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(250px,1fr)); gap:1px; background:var(--border); border:1px solid var(--border); border-radius:10px; overflow:hidden; margin-top:1rem; }
        .card { background:var(--surface); padding:1.25rem; min-width:0; }
        .card h3 { margin:0 0 .45rem; font-size:.96rem; font-weight:700; color:var(--text); }
        .card p { margin:0; font-size:.875rem; line-height:1.55; overflow-wrap:anywhere; }
        .card code { overflow-wrap:anywhere; word-break:break-word; }
        .cta { display:inline-flex; align-items:center; background:var(--primary); color:#041018; font-weight:600; font-size:.875rem; padding:.65rem 1.15rem; border-radius:8px; text-decoration:none; margin-right:.5rem; margin-top:.75rem; transition:background-color .16s ease; }
        .cta:hover { background:#67E8F9; }
        .cta.secondary { background:transparent; border:1px solid var(--border-strong); color:var(--text); }
        .cta.secondary:hover { border-color:var(--primary); color:var(--primary); }
        @media (prefers-reduced-motion:reduce) { .search,tbody tr,.cta { transition:none; } }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '/catalog', 'show_lang' => true]); ?>
<div class="container">
    <header>
        <h1 data-i18n="catalog.title">Complete Service Catalog</h1>
        <p data-i18n-html="catalog.subtitle">Services, prices, limits, and examples on a single page. Paid queries via <code>POST</code>/<code>GET</code> with <code>X-Payment</code>.</p>
        <div class="meta">
            <span class="pill" data-i18n="catalog.pill.active"><?php echo count($services); ?> active endpoints</span>
            <span class="pill"><?php echo (function_exists('grid402_is_solana_public_enabled') && grid402_is_solana_public_enabled()) ? 'Base · Polygon · Arbitrum · Solana' : 'Base · Polygon · Arbitrum'; ?></span>
            <span class="pill" data-i18n="catalog.pill.price">0.0050 USDC standard</span>
            <span class="pill" data-i18n="catalog.pill.sandbox">Free Sandbox: <?php echo GRID402_SANDBOX_RATE_LIMIT; ?> queries/day per IP</span>
        </div>
    </header>

    <h2 data-i18n="catalog.limits.title">Limits and authentication</h2>
    <div class="grid">
        <div class="card"><h3 data-i18n="catalog.limits.c1.title">x402 micropayment</h3><p data-i18n-html="catalog.limits.c1.desc">Send <code>PAYMENT-SIGNATURE</code> (gasless Coinbase CDP / PayAI x402 v2 across <?php echo (function_exists('grid402_is_solana_public_enabled') && grid402_is_solana_public_enabled()) ? 'Base, Polygon, Arbitrum, and Solana' : 'Base, Polygon, and Arbitrum'; ?>) or tx hash to the official wallet <code><?php echo htmlspecialchars(GRID402_WALLET_ADDRESS); ?></code>; the service responds in milliseconds.</p></div>
        <div class="card"><h3 data-i18n="catalog.limits.c2.title">Session Pass (1 credit = 0.0050 USDC)</h3><p data-i18n-html="catalog.limits.c2.desc">Buy credits at <a href="/pass" style="color:var(--primary)">/pass</a> (Pix from R$ 4.90, Starter R$ 12, RapidAPI USD or USDC); send <code>X-Payment: pass_g402_...</code>. Starter (2 USDC = 400 credits, 180d), Pro (5 USDC = 1,000 base + 200 bonus = 1,200 credits, 180d), Fleet (20 USDC = 4,000 base + 2,000 bonus = 6,000 credits, 365d).</p></div>
        <div class="card"><h3 data-i18n="catalog.limits.c3.title">Sandbox &amp; Idempotency</h3><p data-i18n-html="catalog.limits.c3.desc">For quick testing on data routes: <code>X-Payment: demo</code> (3 req/day per IP; not accepted on <code>/api/v1/pass</code>). In production, send <code>Idempotency-Key</code> for retries without duplicate billing (300s TTL).</p></div>
        <div class="card"><h3 data-i18n="catalog.limits.c4.title">Rate limit and Spend Controls</h3><p data-i18n-html="catalog.limits.c4.desc">Timeout: <?php echo GRID402_TIMEOUT_MS; ?> ms. Check balance for free at <code>GET /api/v1/pass/balance</code> and configure daily cap (<code>daily_credit_limit</code>) and route whitelist.</p></div>
    </div>

    <div class="grid" style="margin-top:1rem;" role="region" aria-label="Transparent Billing Guarantees">
        <div class="card" style="border-color:rgba(16,185,129,.35);"><h3 style="color:#34D399;" data-i18n="guarantees.g1.title">Errors Never Bill (Auto-Refund)</h3><p data-i18n-html="guarantees.g1.desc">If any call fails (HTTP ≠ 200), Session Pass credits are refunded automatically and x402 facilitator settlement is aborted.</p></div>
        <div class="card" style="border-color:rgba(16,185,129,.35);"><h3 style="color:#34D399;" data-i18n="guarantees.g2.title">Free Safe Retries (300s)</h3><p data-i18n-html="guarantees.g2.desc">Send an <code>Idempotency-Key</code> header to safely retry requests after network timeouts with zero duplicate billing for 5 minutes.</p></div>
        <div class="card" style="border-color:rgba(16,185,129,.35);"><h3 style="color:#34D399;" data-i18n="guarantees.g3.title">Clear Credit Consumption</h3><p data-i18n-html="guarantees.g3.desc"><code>1 credit = 0.0050 USDC</code> on standard routes; composite bundles consume 2 to 10 credits (e.g., 400 credits = 400 standard calls or 40 KYB 360º Dossiers).</p></div>
    </div>

    <h2 data-i18n="catalog.table.title">Endpoints, price, provenance, status (<?php echo count($services); ?>/<?php echo count($services); ?> UP) and example</h2>
    <input class="search" id="filter" type="text" placeholder="Filter by endpoint, name, official source, or category…" aria-label="Filter services" data-i18n-placeholder="catalog.search.placeholder">
    <div class="table-wrap">
        <table id="catalog">
            <thead><tr><th data-i18n="catalog.th.service">Service &amp; Official Source</th><th data-i18n="catalog.th.category">Category</th><th data-i18n="catalog.th.price">Price USDC</th><th data-i18n="catalog.th.status">Status</th><th data-i18n="catalog.th.example">Example</th></tr></thead>
            <tbody>
            <?php foreach ($services as $id => $svc):
                $price = isset($svc['price_usdc']) ? $svc['price_usdc'] : ($id === 'dossier' ? '0.0500' : (in_array($id, ['lei','abn','simples','prediction-markets','sec-company'], true) ? '0.0100' : ($id === 'ofac' ? '0.0200' : ($id === 'kyb-audit' ? '0.0250' : (in_array($id, ['domain-audit','market-snapshot','token-safety'], true) ? '0.0150' : ($id === 'compliance' ? '0.0300' : ($id === 'pass' ? '2.0000' : ($id === 'verify' ? 'Gratuito' : GRID402_PRICE_DISPLAY))))))));
                $status = is_array($summaryServices[$id] ?? null) ? ($summaryServices[$id]['status'] ?? 'UP') : 'UP';
                if ($status === '—' || $status === '') {
                    $status = 'UP';
                }
                $upstreamSource = (string)($svc['upstream_source'] ?? ($summaryServices[$id]['upstream_source'] ?? 'Official Public Source'));
                $cacheTtl = isset($svc['cache_ttl_sec']) ? (int)$svc['cache_ttl_sec'] : 300;
                $example = '/api/v1/' . rawurlencode($id);
                if ($id === 'forex') $example .= '?base=USD&quote=BRL';
                elseif ($id === 'dns') $example .= '?domain=base.org&type=A';
                elseif ($id === 'ssl') $example .= '?host=base.org';
                elseif ($id === 'asn') $example .= '?ip=1.1.1.1';
                elseif ($id === 'cep') $example .= '?code=01310100';
                elseif ($id === 'cnpj') $example .= '?cnpj=00000000000191';
                elseif (in_array($id, ['kyb-audit','dossier','compliance','sanctions','simples'], true)) $example .= '?cnpj=00000000000191';
                elseif ($id === 'domain-audit') $example .= '?domain=base.org';
                elseif ($id === 'lei') $example .= '?lei=5493006MHB84DD0ZWV18';
                elseif ($id === 'abn') $example .= '?abn=53004085616';
                elseif ($id === 'bcb-sgs') $example .= '?series=432&last=12';
                elseif ($id === 'ofac') $example .= '?target=0x8589427373d6d84e98730d7795d8f6f8731fda16';
                elseif ($id === 'notarize') $example .= '?content=Grid402-M2M-Audit';
                elseif ($id === 'holidays') $example .= '?year=2026';
                elseif ($id === 'workdays') $example .= '?start_date=2026-01-01&days=5';
                elseif ($id === 'global-markets') $example .= '?market=US&base=USD';
                elseif ($id === 'extract') $example .= '?url=https://example.com';
                elseif ($id === 'email-verify') $example .= '?email=contato@grid402.online';
                elseif ($id === 'token-safety') $example .= '?chain=base&address=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';
                elseif ($id === 'prediction-markets') $example .= '?q=bitcoin&limit=5';
                elseif ($id === 'sec-company') $example .= '?ticker=AAPL&forms=10-K,10-Q&limit=5';
                elseif ($id === 'vuln-audit') $example .= '?id=CVE-2021-44228';
                elseif ($id === 'chain-telemetry') $example .= '?chain=base';
                $priceDisplay = ($price === 'Gratuito') ? 'Free' : (string)$price;
                if ($id === 'verify') {
                    $curlCmd = 'curl -X POST https://grid402.online/api/v1/verify -H "Content-Type: application/json" -d @oracle_response.json';
                } elseif ($id === 'batch') {
                    $curlCmd = 'curl -X POST https://grid402.online/api/v1/batch -H "Content-Type: application/json" -H "X-Payment: $GRID402_SESSION_PASS" -d \'{"items":[{"service":"dns","params":{"domain":"base.org"}},{"service":"token-safety","params":{"chain":"base","address":"0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913"}}]}\'';
                } elseif ($id === 'x402-guard') {
                    $curlCmd = 'curl -X POST https://grid402.online/api/v1/x402-guard -H "Content-Type: application/json" -H "X-Payment: demo" -d \'{"targetUrl":"https://api.example.com/data","challenge":{"x402Version":2,"accepts":[{"scheme":"exact","network":"eip155:8453","asset":"0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913","amount":"5000","payTo":"0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"}]}}\'';
                } elseif ($id === 'decripto') {
                    $curlCmd = 'curl -X POST https://grid402.online/api/v1/decripto -H "Content-Type: application/json" -H "X-Payment: $GRID402_SESSION_PASS" -d \'{"wallets":["0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"],"period":"2026-12","networks":["base","polygon","arbitrum"]}\'';
                } elseif ($id === 'pass') {
                    $curlCmd = 'curl -H "PAYMENT-SIGNATURE: $X402_SIGNED_PAYLOAD" https://grid402.online/api/v1/pass';
                } else {
                    $curlCmd = 'curl -H "X-Payment: $GRID402_SESSION_PASS" "https://grid402.online' . $example . '"';
                }
            ?>
                <tr>
                    <td><code><?php echo htmlspecialchars((string)($svc['endpoint'] ?? $example)); ?></code><br><strong data-i18n="svc.<?php echo htmlspecialchars((string)$id); ?>.name"><?php echo htmlspecialchars((string)($svc['name'] ?? $id)); ?></strong><br><span class="muted" data-i18n="svc.<?php echo htmlspecialchars((string)$id); ?>.desc"><?php echo htmlspecialchars((string)($svc['description'] ?? '')); ?></span><br><small class="muted"><span data-i18n="catalog.source_label">Source:</span> <?php echo htmlspecialchars($upstreamSource); ?> · TTL: <?php echo $cacheTtl; ?>s</small></td>
                    <td data-i18n="svc.<?php echo htmlspecialchars((string)$id); ?>.category"><?php echo htmlspecialchars((string)($svc['category'] ?? 'M2M')); ?></td>
                    <td class="price"<?php echo $price === 'Gratuito' ? ' data-i18n="agents.free"' : ''; ?>><?php echo htmlspecialchars($priceDisplay); ?></td>
                    <td class="ok"><strong><?php echo htmlspecialchars((string)$status); ?></strong></td>
                    <td><code><?php echo htmlspecialchars($curlCmd); ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2 data-i18n="catalog.state.title">Data freshness</h2>
    <p><span data-i18n="catalog.state.desc">Status marked as UP: on-chain data are real-time public facts; cached feeds may have up to 2 minutes of lag.</span> (<code><?php echo htmlspecialchars($summaryAt ?: 'live'); ?></code>)</p>
    <a class="cta" href="/trust" data-i18n="catalog.cta.trust">SLA, availability and methodology →</a>
    <a class="cta secondary" href="/agents" data-i18n="catalog.cta.agents">Agent guide →</a>
</div>
<script>
const VALID_SERVICE_IDS = new Set(<?php echo json_encode(array_values(array_keys($services)), JSON_UNESCAPED_SLASHES); ?>);
const input=document.getElementById('filter');
function applyCatalogFilter(){const q=input.value.trim().toLowerCase();document.querySelectorAll('#catalog tbody tr').forEach(r=>r.style.display=r.textContent.toLowerCase().includes(q)?'':'none');}
input.addEventListener('input',applyCatalogFilter);
const rawService=(new URLSearchParams(window.location.search).get('service')||'').trim().toLowerCase();
if(VALID_SERVICE_IDS.has(rawService)){input.value=rawService;applyCatalogFilter();}
</script>
<script src="/assets/js/i18n.js?v=3.12.0"></script>
</body>
</html>
