<?php
/**
 * Grid402 - Trust Center
 * SLA, disponibilidade histórica, metodologia e política de incidentes.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/services/sanctions_index.php';

if (!headers_sent()) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
}

$catalogServices = grid402_get_utility_services();
$summaryRaw = @file_get_contents(GRID402_FILE_FREE);
$summary = $summaryRaw ? (@json_decode($summaryRaw, true) ?: []) : [];
$services = is_array($summary['services'] ?? null) ? $summary['services'] : [];
$servicesTotal = count($catalogServices);
$servicesUp = 0;
foreach ($catalogServices as $svcId => $def) {
    $st = is_array($services[$svcId] ?? null) ? ($services[$svcId]['status'] ?? 'UP') : 'UP';
    if ($st === 'UP') {
        $servicesUp++;
    }
}

$uptime30d = grid402_get_uptime_history_30d();
$uptimePct30d = (float)($uptime30d['overall_uptime_pct'] ?? 100.0);
$uptimeDays = is_array($uptime30d['days'] ?? null) ? $uptime30d['days'] : [];

$metrics = grid402_get_metrics();
$trustAnalytics = grid402_compute_admin_analytics($metrics);
$latencyP95Ms = (float) ($trustAnalytics['latency_p95_ms'] ?? 0.0);
$latencySamplesCount = (int) ($trustAnalytics['latency_samples_count'] ?? 0);
$statusCounts = is_array($metrics['status_counts'] ?? null) ? $metrics['status_counts'] : [];
$total = (int)($metrics['total_requests'] ?? 0);
$ok = (int)($statusCounts['200'] ?? 0);
$error5xx = (int)($statusCounts['500'] ?? 0) + (int)($statusCounts['502'] ?? 0) + (int)($statusCounts['503'] ?? 0);
$availabilityHttp = $total > 0 ? round((($total - $error5xx) / $total) * 100, 2) : 100.0;
$error4xx = (int)($statusCounts['402'] ?? 0) + (int)($statusCounts['403'] ?? 0);
$checkedAt = $summary['timestamp'] ?? gmdate('Y-m-d\TH:i:s\Z');
$sanctionsSummary = function_exists('grid402_sanctions_index_summary') ? grid402_sanctions_index_summary() : ['available' => false, 'freshness_status' => 'MISSING'];
$rawVerifyParam = trim((string) ($_GET['verify'] ?? ''));
$verifyHash = (preg_match('/^[a-fA-F0-9]{8,64}$/', $rawVerifyParam) === 1) ? strtolower($rawVerifyParam) : '';
$oracleWallet = defined('GRID402_ORACLE_WALLET')
    ? strtolower((string) GRID402_ORACLE_WALLET)
    : (defined('GRID402_WALLET_ADDRESS') ? strtolower((string) GRID402_WALLET_ADDRESS) : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Grid402 Trust Center: Institutional identity, technical SLA, 30-day availability history, public source provenance, and M2M governance.">
    <title>Grid402 // Trust Center, Governance &amp; Provenance</title>
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Grid402 // Trust Center, Governance & Provenance',
    'description' => 'Grid402 Trust Center: Institutional identity, technical SLA, 30-day availability history, public source provenance, and M2M governance.',
    'path' => '/trust',
    'card' => 'global',
    'locale' => 'en_US',
    'emit_canonical' => true,
]); ?>
    <style>
        :root { --bg:#070B12; --surface:#0D131F; --border:rgba(148,163,184,.16); --text:#F1F5F9; --muted:#9AA6B8; --ok:#10B981; --primary:#22D3EE; --warn:#F59E0B; --font-sans:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; --font-mono:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); background-image:radial-gradient(ellipse 75% 36% at 50% -10%, rgba(34,211,238,.08), transparent 70%); color:var(--text); font-family:var(--font-sans); font-variant-numeric:tabular-nums; line-height:1.6; -webkit-font-smoothing:antialiased; }
        .container { max-width:1080px; margin:0 auto; padding:2.5rem 1.5rem 4rem; }
        h1 { font-size:clamp(2rem,4vw,2.65rem); font-weight:800; letter-spacing:-.04em; line-height:1.08; margin:0 0 .55rem; }
        h2 { color:var(--text); font-size:1.3rem; font-weight:700; letter-spacing:-.02em; margin-top:2.4rem; }
        p { color:var(--muted); max-width:65ch; }
        .cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1px; background:var(--border); border:1px solid var(--border); border-radius:10px; overflow:hidden; margin:1.75rem 0; }
        .card { background:var(--surface); padding:1.2rem; }
        .value { font-size:1.6rem; font-weight:700; color:var(--text); font-variant-numeric:tabular-nums; }
        .ok { color:var(--ok); }
        code { color:var(--primary); font-family:var(--font-mono); font-size:.86rem; }
        a { color:var(--primary); }
        li { color:#CBD5E1; margin:.3rem 0; }
        .table-wrap { overflow-x:auto; border:1px solid var(--border); border-radius:10px; background:var(--surface); margin:1rem 0; }
        table { width:100%; border-collapse:collapse; min-width:720px; }
        th, td { text-align:left; padding:.75rem .9rem; border-bottom:1px solid var(--border); vertical-align:top; font-size:.9rem; }
        th { color:#CBD5E1; background:rgba(148,163,184,.05); font-size:.84rem; font-weight:600; }
        tr:last-child td { border-bottom:0; }
        .uptime-strip { display:grid; grid-template-columns:repeat(30,1fr); gap:4px; margin:.75rem 0; }
        .uptime-bar { height:28px; border-radius:4px; background:var(--ok); opacity:.92; }
        .uptime-bar.degraded { background:var(--warn); }
        .uptime-bar.no-data { background:#334155; opacity:.55; }
        .notice-box { background:rgba(34,211,238,.06); border:1px solid rgba(34,211,238,.26); border-radius:10px; padding:1.1rem 1.25rem; margin:1.25rem 0; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '/trust', 'show_lang' => true]); ?>
<div class="container">
    <h1 data-i18n="trust.title">Trust Center, Governance &amp; Provenance</h1>
    <p data-i18n-html="trust.subtitle">Institutional transparency, verifiable historical availability (30 days), matrix of official public sources, scope boundaries, and security policy of the <strong>Grid402</strong> M2M oracle (<code>grid402.online</code>).</p>

    <?php if ($verifyHash !== ''): ?>
    <section id="trust-verify-banner" class="notice-box" role="region" aria-label="PDF QR Code Verification / Verificação de QR Code" style="border-color:rgba(16,185,129,.55);background:linear-gradient(135deg,rgba(16,185,129,.12),rgba(0,240,255,.08));margin:1.35rem 0;">
        <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.07em;color:#34D399;font-weight:700;margin-bottom:.25rem;">
            PDF QR Code Verification · Verificação Criptográfica Zero-DB
        </div>
        <h2 style="margin:0 0 .5rem;font-size:1.18rem;color:#F8FAFC;">
            Rastreio do Dossiê KYB / Dossier Proof Prefix: <code>0x<?php echo htmlspecialchars($verifyHash, ENT_QUOTES, 'UTF-8'); ?>...</code>
        </h2>
        <p style="margin:0 0 .65rem;color:#E2E8F0;font-size:.92rem;">
            <strong>Política Zero-DB / Zero-PII (LGPD):</strong> O Grid402 nunca armazena PDFs, JSONs de dossiês ou hashes de clientes em servidores.
            A autenticidade matemática é auditada em tempo real via assinatura <strong>ECDSA secp256k1</strong> da carteira oficial
            <code><?php echo htmlspecialchars($oracleWallet, ENT_QUOTES, 'UTF-8'); ?></code> utilizando o arquivo <code>.json</code> assinado entregue com o PDF.
        </p>
        <p style="margin:0 0 .9rem;color:#CBD5E1;font-size:.86rem;">
            <strong>Zero-DB Policy (EN):</strong> Grid402 never stores third-party dossier PDFs or JSON files on its servers. Validate the signed <code>.json</code> payload against ECDSA <code>secp256k1</code> and confirm its <code>data_hash</code> matches <code>0x<?php echo htmlspecialchars($verifyHash, ENT_QUOTES, 'UTF-8'); ?>...</code>.
        </p>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;">
            <a href="/verificar?hash=<?php echo htmlspecialchars($verifyHash, ENT_QUOTES, 'UTF-8'); ?>"
               style="display:inline-flex;align-items:center;padding:.68rem 1.15rem;border-radius:9px;background:linear-gradient(135deg,#0052FF,#00F0FF);color:#041024;font-weight:800;font-size:.9rem;text-decoration:none;">
                🔐 Validar Arquivo .JSON / Verify Proof →
            </a>
            <a href="/dossie-kyb"
               style="display:inline-flex;align-items:center;padding:.65rem 1.05rem;border-radius:9px;border:1px solid rgba(16,185,129,.55);background:rgba(16,185,129,.12);color:#6EE7B7;font-weight:700;font-size:.88rem;text-decoration:none;">
                📄 Emitir Novo Dossiê KYB (Pix R$ 4,90)
            </a>
        </div>
    </section>
    <?php endif; ?>

    <div class="cards">
        <div class="card"><div class="value ok"><?php echo number_format($uptimePct30d, 2); ?>%</div><div data-i18n="trust.kpi1">Historical Uptime (30 days) · Best-Effort Target: 99.5%</div></div>
        <div class="card"><div class="value ok"><?php echo $servicesUp; ?>/<?php echo $servicesTotal; ?></div><div data-i18n="trust.kpi2">Operational Services (UP) in Current Snapshot</div></div>
        <div class="card"><div class="value ok"><?php echo number_format($availabilityHttp, 2); ?>%</div><div><span data-i18n="trust.kpi3">Success Rate Without 5xx Errors</span> (<?php echo $ok; ?> HTTP 200) · <span data-i18n="trust.kpi3_p95">p95 Latency:</span> <strong><?php echo number_format($latencyP95Ms, 1); ?> ms</strong></div></div>
        <div class="card"><div class="value"><?php echo $error4xx; ?></div><div data-i18n="trust.kpi4">HTTP 402 Challenges Issued + Replays Blocked</div></div>
    </div>

    <div class="notice-box" data-i18n-html="trust.notice">
        <strong>Brand Disambiguation Notice (<code>grid402.online</code>):</strong><br>
        <strong>Grid402</strong> (operated exclusively at the canonical domain <code>https://grid402.online</code>) is an independent <strong>Public Data Oracle and M2M Network Utility infrastructure settled via HTTP 402 on the Base blockchain (Chain ID 8453)</strong>. It has no corporate, technical, or operational affiliation with homonymous electrical power distribution projects (<em>smart-grid / physical power grid</em>) or third-party academic initiatives.
    </div>

    <h2 data-i18n="trust.s1.title">1. Institutional Identity and Operator Governance</h2>
    <?php $legalId = grid402_legal_identity(); ?>
    <div class="card">
        <ul data-i18n-html="trust.s1.list">
            <li><strong>Controller / Operator:</strong> <?php echo htmlspecialchars((string) $legalId['legal_name'], ENT_QUOTES, 'UTF-8'); ?> · <strong>Document:</strong> <?php echo htmlspecialchars((string) $legalId['legal_doc'], ENT_QUOTES, 'UTF-8'); ?> · <strong>Address:</strong> <?php echo htmlspecialchars((string) $legalId['legal_address'], ENT_QUOTES, 'UTF-8'); ?>.</li>
            <li><strong>Official Oracle and Recipient Wallet (Base Mainnet - Chain ID 8453):</strong> <code>0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</code> (<a href="https://basescan.org/address/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90" target="_blank" rel="noopener noreferrer">Audit on BaseScan</a>).</li>
            <li><strong>Availability Policy (SLA):</strong> Operated on a <em>Best-Effort</em> basis with a technical availability target of <strong>99.5%</strong> across oracle routes and resilient local caching to protect against upstream government source fluctuations.</li>
            <li><strong>Official Repository and Open-Source SDKs/MCP:</strong> <a href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer">github.com/oliveiratc/Grid402</a> · Official packages: <a href="https://www.npmjs.com/package/grid402" target="_blank" rel="noopener noreferrer">npm: grid402</a>, <a href="https://www.npmjs.com/package/grid402-mcp" target="_blank" rel="noopener noreferrer">npm: grid402-mcp</a>, <a href="https://pypi.org/project/grid402/" target="_blank" rel="noopener noreferrer">PyPI: grid402</a>.</li>
            <li><strong>Support, DPO (LGPD/GDPR) &amp; Legal Instruments:</strong> Support <a href="mailto:<?php echo htmlspecialchars((string) $legalId['support_email'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) $legalId['support_email'], ENT_QUOTES, 'UTF-8'); ?></a> · DPO (<?php echo htmlspecialchars((string) $legalId['dpo_name'], ENT_QUOTES, 'UTF-8'); ?>): <a href="mailto:<?php echo htmlspecialchars((string) $legalId['dpo_email'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) $legalId['dpo_email'], ENT_QUOTES, 'UTF-8'); ?></a> · <a href="/terms">/terms</a> · <a href="/privacy">/privacy</a> · <a href="/cookies">/cookies</a> · <a href="/dpa">/dpa</a> · <a href="/.well-known/security.txt">/.well-known/security.txt</a>.</li>
        </ul>
    </div>

    <h2 data-i18n="trust.s2.title">2. Availability History (Last 30 Days)</h2>
    <p><span data-i18n="trust.s2.desc">Continuous monitoring of all <?php echo $servicesTotal; ?> microservices.</span> (<code><?php echo htmlspecialchars((string)$checkedAt); ?></code> · <a href="/status">/status</a>)</p>
    <div class="uptime-strip" role="img" aria-label="30-day availability history">
        <?php foreach ($uptimeDays as $day):
            $dayStatus = (string)($day['status'] ?? 'UP');
            $dayDate = (string)($day['date'] ?? '');
            $isNoData = ($dayStatus === 'NO_DATA' || !array_key_exists('uptime_pct', $day) || $day['uptime_pct'] === null);
            $dayClass = $isNoData ? 'no-data' : ($dayStatus !== 'UP' ? 'degraded' : '');
            if ($isNoData) {
                $dayTitle = "{$dayDate}: No data (0 probes)";
            } else {
                $dayPct = number_format((float)$day['uptime_pct'], 1);
                $dayUp = (int)($day['services_up'] ?? $servicesTotal);
                $dayTot = (int)($day['services_total'] ?? $servicesTotal);
                $dayTitle = "{$dayDate}: {$dayPct}% ({$dayUp}/{$dayTot} UP)";
            }
        ?>
            <div class="uptime-bar <?php echo $dayClass; ?>" title="<?php echo htmlspecialchars($dayTitle); ?>"></div>
        <?php endforeach; ?>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:.82rem;color:var(--muted);">
        <span><span data-i18n="trust.s2.ago">30 days ago</span> (<?php echo htmlspecialchars((string)($uptimeDays[0]['date'] ?? '')); ?>)</span>
        <span><span data-i18n="trust.s2.avg">30d Average:</span> <strong class="ok"><?php echo number_format($uptimePct30d, 2); ?>%</strong></span>
        <span><span data-i18n="trust.s2.today">Today</span> (<?php echo htmlspecialchars((string)($uptimeDays[count($uptimeDays)-1]['date'] ?? gmdate('Y-m-d'))); ?>)</span>
    </div>

    <h2 data-i18n="trust.s3.title">3. Transparent Scope: Official Public Data vs. Private Credit Bureaus</h2>
    <p data-i18n="trust.s3.desc">Grid402 maintains absolute transparency regarding what it delivers and what is outside its scope:</p>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th data-i18n="trust.s3.th1">Dimension</th>
                    <th data-i18n="trust.s3.th2">What Grid402 Delivers (Public M2M Oracle)</th>
                    <th data-i18n="trust.s3.th3">What Requires a Private Credit Bureau (Out of Scope)</th>
                </tr>
            </thead>
            <tbody data-i18n-html="trust.s3.tbody">
                <tr>
                    <td><strong>Data Sources</strong></td>
                    <td>Open government registries (Receita Federal CNPJ/Simples, CGU CEIS/CNEP/CEPIM/Leniency, MTE Lista Suja, BCB PTAX/SGS, IBGE, GLEIF LEI CC0, US Treasury OFAC SDN, ECB, DNS/TLS/BGP).</td>
                    <td>Private commercial default databases, private notary protests, bounced checks, and closed banking history (e.g., Serasa, SPC, Boa Vista, Quod).</td>
                </tr>
                <tr>
                    <td><strong>Guarantee and Proof</strong></td>
                    <td>Deterministic JSON normalization + <code>_meta</code> provenance block + offline-auditable <strong>ECDSA secp256k1</strong> cryptographic signature (<code>_oracle_proof</code>).</td>
                    <td>Closed proprietary credit score without public cryptographic oracle signature.</td>
                </tr>
                <tr>
                    <td><strong>Privacy (LGPD/GDPR)</strong></td>
                    <td>Corporate-only focus + Privacy-by-Design minimization: MEI (<code>213-5</code>) CPF scrubbing &amp; city/UF masking; PJ+Crypto-only sanctions index; checkout email stored as <code>SHA-256</code> only; 180-day log purge; Zero-PII Telegram/GitHub backups; <a href="/privacy">Privacy</a>, <a href="/cookies">Cookies</a>, <a href="/dpa">DPA</a>.</td>
                    <td>Queries on natural person tax IDs (CPF), presumed individual income, and personal consumer history.</td>
                </tr>
                <tr>
                    <td><strong>Commercial Model</strong></td>
                    <td>Zero sign-up, zero monthly fee. Per-request settlement via HTTP 402 (<code>0.0050 to 0.0500 USDC</code> across 5 EVM chains) or prepaid Session Pass (<code>1 credit = 0.0050 USDC</code>).</td>
                    <td>Annual contracts with minimum monthly commitment, manual onboarding approval, and postpaid billing.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h2 data-i18n="trust.s4.title">4. Provenance and Freshness (TTL) Matrix of All <?php echo $servicesTotal; ?> Services</h2>
    <p data-i18n-html="trust.s4.desc">Every paid or sandbox HTTP 200 response includes the <code>_meta</code> object signed alongside <code>_oracle_proof</code>, attesting the exact upstream source and cache policy:</p>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th data-i18n="trust.s4.th1">Endpoint</th>
                    <th data-i18n="trust.s4.th2">Service</th>
                    <th data-i18n="trust.s4.th3">Upstream Source</th>
                    <th>Category</th>
                    <th data-i18n="trust.s4.th4">Cache TTL</th>
                    <th data-i18n="trust.s4.th5">Fee (USDC / Pass)</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($catalogServices as $svcId => $svc):
                $price = (string)($svc['price_usdc'] ?? GRID402_PRICE_DISPLAY);
                $priceLabel = ($price === 'Gratuito') ? 'Free' : $price;
                $credits = ($price === 'Gratuito') ? '0 credits' : (($svcId === 'pass') ? '400 to 6,000 credits' : ((int)ceil(((float)$price * 1000000) / 5000) . ' credit(s)'));
                $srcCat = (string)($svc['source_category'] ?? 'third_party_api');
            ?>
                <tr>
                    <td><code><?php echo htmlspecialchars((string)$svc['endpoint']); ?></code></td>
                    <td><strong data-i18n="svc.<?php echo htmlspecialchars((string)$svcId); ?>.name"><?php echo htmlspecialchars((string)$svc['name']); ?></strong></td>
                    <td><?php echo htmlspecialchars((string)($svc['upstream_source'] ?? 'Official Public Source')); ?></td>
                    <td><code><?php echo htmlspecialchars($srcCat, ENT_QUOTES, 'UTF-8'); ?></code></td>
                    <td><code><?php echo (int)($svc['cache_ttl_sec'] ?? 0); ?>s</code></td>
                    <td><code<?php echo $price === 'Gratuito' ? ' data-i18n="agents.free"' : ''; ?>><?php echo htmlspecialchars($priceLabel); ?></code> <span style="color:var(--muted);font-size:.82rem;">(<?php echo htmlspecialchars($credits); ?>)</span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2 data-i18n="trust.s5.title">5. Version and Pricing History (Public Changelog)</h2>
    <div class="card">
        <ul data-i18n-html="trust.s5.list">
            <li><strong>v3.12.0 (2027-01):</strong> Horizon 1 Competitive Pack — 43 total services &amp; 45 MCP tools (<code>grid402-mcp@2.4.0</code>): 6 new Zero-PII Brazilian public data APIs (<code>/api/v1/tcu-inidoneos</code>, <code>/api/v1/cvm-participants</code>, <code>/api/v1/bcb-proibidos</code> Entity-Only with daily automated OData sync, <code>/api/v1/cnj-extract</code> Mod-97-10 RAM-only, <code>/api/v1/monetary-correction</code> via BCB SGS, and <code>/api/v1/ddd-anatel</code>), enriched KYB 360 &amp; Compliance <code>cadastros_status</code>, 50% first-topup bonus with Zero-PII HMAC anti-abuse (<code>BEMVINDO50</code>), and dedicated <code>/apis-para-lovable</code> landing page.</li>
            <li><strong>v3.9.0 (2026-12):</strong> Privacy by Design, Fail-Closed HTTP 503 and M2M Governance — Zero synthetic fallbacks with zero USDC or Session Pass billing on upstream 503 outages; <code>POST /api/v1/email-verify</code> RAM-only (no PII logged, legacy <code>GET</code> deprecated); explicit <code>official_open_data</code> vs <code>third_party_api</code> provenance (MEI <code>213-5</code> preserved, PJ + crypto sanctions, <code>DomainOptOut</code>); daily rotating salted IP hashing; strict necessary-only cookies; machine-readable <a href="/.well-known/trust.json"><code>/.well-known/trust.json</code></a> manifesto and <code>?format=json</code> legal feeds (<a href="/terms?format=json">/terms</a>, <a href="/privacy?format=json">/privacy</a>, <a href="/cookies?format=json">/cookies</a>, <a href="/dpa?format=json">/dpa</a>).</li>
            <li><strong>v3.8.0 (2026-11):</strong> Phase 3A Launch — 31 services total &amp; 33 MCP tools (<code>grid402-mcp@2.2.0</code>): US SEC EDGAR Company &amp; Filings Lookup (<code>/api/v1/sec-company</code>, 0.0100 USDC, optional bounded XBRL facts), Deterministic Package &amp; CVE Vulnerability Audit (<code>/api/v1/vuln-audit</code>, 0.0050 USDC, OSV.dev + CISA KEV), and Multi-Chain Live Telemetry (<code>/api/v1/chain-telemetry</code>, 0.0050 USDC, Public RPC + DeFiLlama across Base/ETH/Polygon/Arbitrum/Solana).</li>
            <li><strong>v3.7.0 (2026-11):</strong> Phase 2 Launch — 28 services total &amp; 30 MCP tools (<code>grid402-mcp@2.1.0</code>): Multi-Chain Token Security Audit (<code>/api/v1/token-safety</code>, 0.0150 USDC, GoPlus + DexScreener across Base/ETH/Polygon/Arbitrum/Solana), Normalized Prediction Markets (<code>/api/v1/prediction-markets</code>, 0.0100 USDC, Polymarket + Kalshi probabilities), and Multi-Service Batch Execution (<code>POST /api/v1/batch</code>, 1-5 items summed dynamically with automatic Session Pass partial refund).</li>
            <li><strong>v3.4.0 (2026-11):</strong> Revenue Engine v4 — Gasless x402 v2 Multi-Chain PayAI settlement across 4 networks (Base, Polygon, Arbitrum, Solana), launch of global high-volume utilities <code>/api/v1/extract</code> (SSRF-hardened URL-to-Markdown) and <code>/api/v1/email-verify</code> (Zero-PII RFC/MX/SPF/DMARC audit), 27 MCP tools (<code>grid402-mcp@2.0.0</code>), self-service PT-BR KYB Dossier generator (<code>/dossie-kyb</code>), and Sandbox rate-limit tightened to <code>3 req/day</code> per IP.</li>
            <li><strong>v3.3.0 (2026-11):</strong> Launch of premium <code>/api/v1/dossier</code> (<code>0.0500 USDC</code> / 10 credits, AI Verdict <code>APPROVED</code>/<code>FLAGGED</code>/<code>REJECTED</code>), 25th MCP tool (<code>grid402_get_dossier_360</code>), Multi-Chain USDC payments across 6 networks (Base, Arbitrum, Polygon, Optimism, Ethereum, Solana SPL USDC), and Fleet Pass bonus math clarification (<code>4,000 base + 2,000 bonus = 6,000 credits</code>).</li>
            <li><strong>v3.2.0 (2026-11):</strong> Structured JSONL Zero-PII observability (<code>requests.jsonl</code> + <code>X-Request-Id</code>), live <code>p95</code> latency tracking, MCP handshake <code>instructions</code>, explicit Dual-License (MIT SDKs + Proprietary Gateway), and parallel concurrency load test suite.</li>
            <li><strong>v3.1.0 (2026-11):</strong> Unified official Session Pass math (<code>1 credit = 0.0050 USDC</code>: Starter 2 USDC = 400 credits, Pro 5 USDC = 1,000 credits, Fleet 20 USDC = 6,000 credits), <code>Idempotency-Key</code> support (300s TTL), per-pass Spend Controls (<code>daily_credit_limit</code>, <code>allowed_endpoints</code>, and <code>GET /api/v1/pass/balance</code>), signed <code>_meta</code> block injection, and 30-day uptime history.</li>
            <li><strong>v3.0.0 (2026-11):</strong> Expansion to 22 services with composite endpoints (<code>/api/v1/domain-audit</code>, <code>/api/v1/kyb-audit</code>, <code>/api/v1/market-snapshot</code>), native x402 v2 facilitator integration (EIP-3009), and hybrid Pix/Card + USDC checkout.</li>
            <li><strong>v2.4.0 (2026-10):</strong> Launch of global GLEIF LEI (CC0), OFAC SDN + Web3 AML on Base, ECDSA secp256k1 Notarization, and ECB Global Exchange Calendar endpoints.</li>
        </ul>
    </div>

    <h2 data-i18n="trust.s6.title">6. Incident Policy, Key Security and Liability</h2>
    <ul data-i18n-html="trust.s6.list">
        <li><strong>S0 (Critical Outage):</strong> immediate response and automatic fallback to signed cached snapshot with explicit timestamp in <code>_meta.fetched_at</code>.</li>
        <li><strong>S1 (External Government Source Degradation):</strong> <em>fail-closed</em> behavior with structured error, zero synthetic data generation, and zero credit deduction on 5xx failures.</li>
        <li><strong>Non-Custodial M2M Key Management &amp; Spend Controls:</strong> Grid402 never stores or requests client private keys or seed phrases. Autonomous agents using <code>GRID402_PRIVATE_KEY</code> should use dedicated low-balance operational wallets or Session Passes (<code>pass_g402_...</code>) constrained by <code>daily_credit_limit</code> and <code>allowed_endpoints</code>; request logs (<code>requests.jsonl</code> + <code>X-Request-Id</code>) never record full payment tokens or raw IPs.</li>
        <li><strong>Credit Decision Disclaimer:</strong> Grid402 provides verifiable public technical data and does not grant credit, provide legal advice, or approve onboarding.</li>
    </ul>

    <h2>7. Global Sanctions Index Integrity &amp; Transient Web Extraction Policy</h2>
    <div class="card">
        <ul>
            <li><strong>4-Block Official Sanctions Index (<code>/api/v1/ofac</code> &amp; <code>/api/v1/kyb-audit</code> — PJ + Crypto Scope):</strong> US Treasury OFAC SDN (<code>sdn_advanced.xml</code>, 17 U.S.C. § 105), UN Security Council Consolidated, European Union FSFi, and UK HM Treasury OFSI (OGL v3.0). Natural person names are filtered at ingestion.</li>
            <li><strong>Live Index Telemetry:</strong> Status <code><?php echo htmlspecialchars((string) ($sanctionsSummary['freshness_status'] ?? 'MISSING')); ?></code> · Last Sync: <code><?php echo htmlspecialchars((string) ($sanctionsSummary['last_synced_at'] ?? 'not-synced')); ?></code> · Entities: <code><?php echo (int) ($sanctionsSummary['total_entities'] ?? 0); ?></code> · Crypto Addresses: <code><?php echo (int) ($sanctionsSummary['total_addresses'] ?? 0); ?></code><?php if (!empty($sanctionsSummary['dataset_sha256'])): ?> · SHA-256: <code><?php echo htmlspecialchars(substr((string) $sanctionsSummary['dataset_sha256'], 0, 16)); ?>...</code><?php endif; ?>. Paid calls operate strictly <em>fail-closed</em> (HTTP 503 before debit) if the official index is missing.</li>
            <li><strong>Transient Web-to-Markdown Policy (<code>/api/v1/extract</code>):</strong> 100% transient execution (zero third-party text or Markdown cached on disk), enforcing SSRF protection, domain opt-out blocklist (<code>HTTP 403 DomainOptOut</code>), <code>robots.txt</code> (RFC 9309), <code>X-Robots-Tag</code>, <code>Content-Signal</code>, HTML anti-AI meta directives, and HTTP 401/403/paywall blocking.</li>
            <li><strong>Third-Party Licenses &amp; Non-Affiliation:</strong> OSV.dev vulnerability telemetry is attributed under <code>CC-BY 4.0</code>; ECB FX rates carry no official ECB endorsement; references to ANBIMA, FEBRABAN, B3, NYSE, and LSE are descriptive only with no affiliation or endorsement.</li>
            <li><strong>Machine-Readable Governance &amp; Legal JSON Feeds:</strong> Automated pipelines and AI agents can verify SLA, Fail-Closed guarantees, and upstream provenance via <a href="/.well-known/trust.json"><code>/.well-known/trust.json</code></a> (RFC 8288 <code>Link: rel="describedby"</code>) and structured legal endpoints <a href="/terms?format=json">/terms?format=json</a>, <a href="/privacy?format=json">/privacy?format=json</a>, <a href="/cookies?format=json">/cookies?format=json</a>, and <a href="/dpa?format=json">/dpa?format=json</a>.</li>
        </ul>
    </div>

    <h2>8. Independent x402 Protocol Conformance</h2>
    <div class="card">
        <ul>
            <li><strong>External-Verified Run (Optitransfer · <code>x402-conformance v1.7.2</code>, commit <code>a243103</code> · 18 Dec 2026):</strong> Independent unpaid HTTP 402 evaluation across all <strong>34 paid routes</strong> listed in <code>/.well-known/x402</code> (33 <code>GET</code> routes + <code>POST /api/v1/batch</code>).</li>
            <li><strong>Result:</strong> <strong>272 / 272 verdicts passed</strong> (<code>0</code> failures, <code>0</code> warnings) across checks <code>P1</code>–<code>P7</code> and <code>P9</code> (HTTP 402 status, valid v2 <code>PAYMENT-REQUIRED</code> header within <code>2,820–4,024 bytes</code>, schema-valid <code>accepts[]</code> across Base, Polygon, Arbitrum, Solana, and Incentiv <code>eip155:24101</code>, plus Bazaar discovery schema validation).</li>
            <li><strong>Reproducibility &amp; Scope Notice:</strong> Matching results were also reproduced offline against the public gateway repository. Per suite version pinning (<a href="https://github.com/atsp-protocol/x402-conformance" target="_blank" rel="noopener noreferrer"><code>atsp-protocol/x402-conformance</code></a>), this result reflects only the unpaid offer checks graded at <code>v1.7.2</code> and does not certify that the software is free of all issues.</li>
        </ul>
    </div>
</div>
<script src="/assets/js/i18n.js?v=3.12.0"></script>
</body>
</html>
