<?php
/**
 * Grid402 // Enriquecimento e Dossiê KYB em Lote CSV (/lote-cnpj)
 *
 * Processamento 100% no navegador (Zero-PII no servidor, sem timeout PHP):
 * - Upload .csv/.txt ou lista colada (até 500 CNPJs válidos únicos)
 * - Validação matemática e deduplicação local
 * - Prévia gratuita real dos 3 primeiros CNPJs (via desafio HTTP 402)
 * - Modos: Cadastral (/api/v1/cnpj, 2 cr) ou Dossiê 360º KYB (/api/v1/dossier, 10 cr)
 * - Pix inline dimensionado automaticamente (emissão ou top-up no token ativo)
 * - Exportação CSV UTF-8 BOM (anti-CSV-injection OWASP), impressão A4 e PDF individual
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/services/mercadopago.php';
require_once __DIR__ . '/metrics.php';

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/lote-cnpj', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$isSandboxMp = grid402_mp_is_sandbox();
$mpConfigured = $isSandboxMp || (grid402_mp_access_token() !== '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consulta e Dossiê KYB de CNPJ em Lote CSV (até 500 CNPJs via Pix) | Grid402</title>
    <meta name="description" content="Suba um CSV ou cole até 500 CNPJs para consultar situação na Receita Federal, Simples Nacional, Sanções CGU (CEIS/CNEP) e Veredito KYB em lote. Zero-PII, sem mensalidade, pague via Pix e baixe Excel/CSV e PDF.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/lote-cnpj', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Consulta e Dossiê KYB de CNPJ em Lote CSV (até 500 CNPJs via Pix) | Grid402',
    'description' => 'Suba um CSV ou cole até 500 CNPJs para consultar Receita Federal, Simples/MEI e Sanções CGU (CEIS/CNEP) com exportação Excel/CSV e PDF via Pix.',
    'path' => '/lote-cnpj',
    'card' => 'dossie-kyb',
    'locale' => 'pt_BR',
]); ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600;700&family=Space+Grotesk:wght@600;700;800&display=swap" rel="stylesheet">
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Enriquecimento de CNPJ e Dossiê KYB em Lote CSV",
      "url": "https://grid402.online/lote-cnpj",
      "applicationCategory": "BusinessApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Processamento em lote de até 500 CNPJs via CSV no navegador (Zero-PII) com Receita Federal, Simples Nacional, Sanções CGU e exportação CSV/PDF."
    }
    </script>
    <style>
        :root {
            --bg: #060B19;
            --surface: #0B132B;
            --surface-2: #111C38;
            --border: #1E2C4F;
            --text: #F8FAFC;
            --muted: #94A3B8;
            --cyan: #00F0FF;
            --blue: #0052FF;
            --green: #10B981;
            --amber: #F59E0B;
            --red: #EF4444;
        }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.6; }
        .wrap { max-width:1100px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .badge-top {
            display:inline-flex; align-items:center; gap:.45rem;
            background:rgba(16,185,129,.12); color:#34D399; border:1px solid rgba(16,185,129,.35);
            border-radius:999px; padding:.28rem .8rem; font-size:.8rem; font-weight:700; margin-bottom:.9rem;
        }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:clamp(1.7rem,4vw,2.4rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .7rem; }
        .lead { color:var(--muted); font-size:1.02rem; max-width:820px; margin:0 0 1.4rem; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:1.35rem; margin-bottom:1.25rem; }
        .card-highlight { border-color:rgba(0,240,255,.45); box-shadow:0 10px 30px rgba(0,82,255,.15); }
        label { display:block; font-size:.86rem; font-weight:600; color:#CBD5E1; margin-bottom:.35rem; }
        .input, textarea, select {
            width:100%; padding:.78rem .95rem; border-radius:9px; border:1px solid var(--border);
            background:#050914; color:#fff; font-size:.94rem; font-family:'JetBrains Mono',monospace;
        }
        .input:focus, textarea:focus, button:focus-visible, a:focus-visible { outline:2px solid var(--cyan); outline-offset:2px; }
        .btn {
            display:inline-flex; align-items:center; justify-content:center; gap:.45rem;
            padding:.75rem 1.15rem; border-radius:9px; border:0; cursor:pointer;
            font-weight:700; font-size:.92rem; text-decoration:none; transition:opacity .15s ease;
        }
        .btn:disabled { opacity:.55; cursor:not-allowed; }
        .btn-primary { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-outline { background:transparent; border:1px solid var(--border); color:var(--text); }
        .btn-outline:hover { border-color:var(--cyan); color:var(--cyan); }
        .grid-2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:1rem; }
        .mode-card {
            border:1px solid var(--border); background:var(--surface-2); border-radius:11px; padding:1rem; cursor:pointer;
            display:flex; gap:.7rem; align-items:flex-start;
        }
        .mode-card.is-selected { border-color:var(--cyan); background:rgba(0,240,255,.08); }
        .stats-bar { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:.75rem; margin:1rem 0; }
        .stat-box { background:#070E20; border:1px solid var(--border); border-radius:10px; padding:.75rem .9rem; }
        .stat-val { font-size:1.35rem; font-weight:800; font-family:'Space Grotesk',sans-serif; color:#fff; }
        .stat-lbl { font-size:.78rem; color:var(--muted); }
        .progress-track { width:100%; height:12px; background:#050914; border-radius:999px; overflow:hidden; border:1px solid var(--border); margin:.65rem 0; }
        .progress-fill { height:100%; width:0%; background:linear-gradient(90deg,var(--blue),var(--cyan)); transition:width .2s ease; }
        .alert { border-radius:10px; padding:.85rem 1rem; margin:1rem 0; font-size:.9rem; display:none; }
        .alert.show { display:block; }
        .alert-warn { background:rgba(245,158,11,.12); border:1px solid rgba(245,158,11,.45); color:#FDE68A; }
        .alert-err { background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.45); color:#FCA5A5; }
        .alert-ok { background:rgba(16,185,129,.12); border:1px solid rgba(16,185,129,.45); color:#A7F3D0; }
        .table-wrap { overflow-x:auto; border:1px solid var(--border); border-radius:10px; background:#070E20; margin-top:.85rem; }
        table { width:100%; border-collapse:collapse; font-size:.85rem; }
        th, td { text-align:left; padding:.6rem .75rem; border-bottom:1px solid var(--border); vertical-align:middle; }
        th { color:var(--muted); background:#091127; font-weight:600; white-space:nowrap; }
        .pill { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.74rem; font-weight:700; }
        .pill-ok { background:rgba(16,185,129,.15); color:#34D399; border:1px solid rgba(16,185,129,.35); }
        .pill-warn { background:rgba(245,158,11,.15); color:#FBBF24; border:1px solid rgba(245,158,11,.35); }
        .pill-err { background:rgba(239,68,68,.15); color:#F87171; border:1px solid rgba(239,68,68,.35); }
        .pix-box { display:none; margin-top:1rem; background:#070E20; border:1px solid var(--green); border-radius:12px; padding:1rem; }
        .pix-box.show { display:flex; gap:1.25rem; flex-wrap:wrap; align-items:center; }
        .qr-frame { background:#fff; padding:.5rem; border-radius:8px; width:190px; height:190px; display:flex; align-items:center; justify-content:center; }
        .qr-frame img { max-width:100%; max-height:100%; }
        .dropzone { border:1.5px dashed rgba(0,240,255,.35); border-radius:10px; padding:1rem; background:#060D1E; text-align:center; margin-bottom:.85rem; }
        @media print {
            body { background:#fff !important; color:#000 !important; }
            .no-print, header.g402-nav-header { display:none !important; }
            .card { border:1px solid #CBD5E1 !important; background:#fff !important; color:#000 !important; box-shadow:none !important; }
            th, td { border-color:#CBD5E1 !important; color:#000 !important; background:#fff !important; }
            .stat-box { border:1px solid #CBD5E1 !important; background:#F8FAFC !important; }
            .stat-val { color:#000 !important; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '/lote-cnpj', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <div class="badge-top">🔒 Zero-PII · Processamento 100% no Navegador · Até 500 CNPJs por Lote</div>
    <h1>Enriquecimento e Dossiê KYB de CNPJ em Lote CSV</h1>
    <p class="lead">
        Suba sua planilha <code>.csv</code> ou cole uma lista de até <strong>500 CNPJs</strong>. Validamos dígitos verificadores na hora, mostramos uma <strong>prévia grátis dos 3 primeiros</strong> e enriquecemos tudo com Receita Federal, Simples/MEI e Sanções CGU (CEIS/CNEP) — sem mensalidade e sem salvar sua lista no servidor.
    </p>

    <div id="lote-alert" class="alert" role="alert"></div>

    <!-- Passo 1: Entrada de CNPJs e Modo -->
    <section class="card card-highlight no-print" aria-labelledby="step1-title">
        <h2 id="step1-title" style="margin-top:0;font-size:1.15rem;">1. Envie seu CSV ou cole a lista de CNPJs</h2>
        <div class="dropzone" id="csv-dropzone">
            <label for="csv-file-input" style="margin-bottom:.45rem;">Selecionar arquivo <code>.csv</code> ou <code>.txt</code> (máx. 500 CNPJs válidos)</label>
            <input type="file" id="csv-file-input" accept=".csv,.txt,text/csv,text/plain" style="max-width:360px;margin:0 auto;" />
        </div>
        <div style="margin-bottom:1rem;">
            <label for="cnpj-list-input">Ou cole seus CNPJs abaixo (separados por vírgula, ponto e vírgula, tab ou quebra de linha):</label>
            <textarea id="cnpj-list-input" rows="5" placeholder="00.000.000/0001-91&#10;33.000.167/0001-01&#10;60.701.190/0001-04"></textarea>
        </div>
        <div style="display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:1rem;">
            <button type="button" class="btn btn-outline" id="btn-load-sample">Carregar 3 CNPJs de exemplo</button>
            <button type="button" class="btn btn-outline" id="btn-clear-list">Limpar lista</button>
        </div>

        <fieldset style="border:0;padding:0;margin:0;">
            <legend style="font-size:.9rem;font-weight:700;color:#CBD5E1;margin-bottom:.5rem;">2. Escolha o nível de consulta por CNPJ:</legend>
            <div class="grid-2">
                <label class="mode-card is-selected" for="mode-cnpj" id="card-mode-cnpj">
                    <input type="radio" name="batch_mode" id="mode-cnpj" value="cnpj" checked style="margin-top:.25rem;" />
                    <div>
                        <strong style="color:#fff;">Cadastral Receita Federal (<code>2 créditos/CNPJ</code>)</strong>
                        <div style="font-size:.84rem;color:var(--muted);">Razão social, nome fantasia, situação cadastral, CNAE, porte, capital social, endereço e prova ECDSA.</div>
                    </div>
                </label>
                <label class="mode-card" for="mode-dossier" id="card-mode-dossier">
                    <input type="radio" name="batch_mode" id="mode-dossier" value="dossier" style="margin-top:.25rem;" />
                    <div>
                        <strong style="color:var(--cyan);">Dossiê 360º KYB + Sanções CGU (<code>10 créditos/CNPJ</code>)</strong>
                        <div style="font-size:.84rem;color:var(--muted);">Receita Federal + Simples Nacional/MEI + CGU CEIS/CNEP + Score e Veredito (APPROVED/FLAGGED/REJECTED) + PDF individual.</div>
                    </div>
                </label>
            </div>
        </fieldset>

        <div class="stats-bar" aria-live="polite">
            <div class="stat-box"><div class="stat-val" id="stat-valid">0</div><div class="stat-lbl">CNPJs válidos únicos</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-dups">0</div><div class="stat-lbl">Duplicados removidos</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-invalid">0</div><div class="stat-lbl">Inválidos descartados</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-cost" style="color:var(--cyan);">0 cr</div><div class="stat-lbl">Custo total do lote</div></div>
        </div>

        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
            <button type="button" class="btn btn-outline" id="btn-free-preview" disabled>🔍 Gerar Prévia Grátis (3 primeiros)</button>
            <button type="button" class="btn btn-primary" id="btn-start-batch" disabled>▶ Iniciar Enriquecimento</button>
            <button type="button" class="btn btn-outline" id="btn-pause-batch" style="display:none;">⏸ Pausar</button>
            <button type="button" class="btn btn-outline" id="btn-retry-failed" style="display:none;">↻ Reprocessar falhas (<span id="failed-count-lbl">0</span>)</button>
        </div>
    </section>

    <!-- Prévia Gratuita (3 primeiros) -->
    <section class="card no-print" id="preview-section" style="display:none;" aria-live="polite">
        <h2 style="margin-top:0;font-size:1.1rem;color:var(--cyan);">Prévia Gratuita Real (até 3 primeiros CNPJs — sem custo)</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>CNPJ</th>
                        <th>Razão Social / Prévia</th>
                        <th>Status / Dados Abertos</th>
                    </tr>
                </thead>
                <tbody id="preview-tbody"></tbody>
            </table>
        </div>
    </section>

    <!-- Saldo Session Pass & Pix Inline -->
    <section class="card no-print" aria-labelledby="pass-section-title">
        <h2 id="pass-section-title" style="margin-top:0;font-size:1.1rem;">3. Session Pass e Pagamento via Pix (Automático)</h2>
        <div class="grid-2" style="align-items:end;">
            <div>
                <label for="lote-pass-token">Seu Session Pass (<code>pass_g402_...</code>) — opcional se ainda vai comprar:</label>
                <input type="text" id="lote-pass-token" class="input" placeholder="pass_g402_..." />
            </div>
            <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" id="btn-check-pass">Verificar Saldo</button>
                <span id="lote-pass-balance-msg" style="font-size:.86rem;color:var(--muted);align-self:center;"></span>
            </div>
        </div>

        <div id="deficit-box" style="display:none;margin-top:1rem;padding:1rem;border-radius:10px;background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.4);">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
                <div>
                    <strong style="color:#34D399;" id="deficit-title">Faltam créditos para rodar este lote</strong>
                    <div style="font-size:.86rem;color:#E2E8F0;" id="deficit-desc"></div>
                </div>
                <div style="display:flex;gap:.55rem;align-items:center;flex-wrap:wrap;">
                    <label for="pix-tier-select" style="margin:0;font-size:.82rem;">Pacote:</label>
                    <select id="pix-tier-select" style="width:auto;min-width:210px;">
                        <option value="micro">Micro (R$ 4,90 · 50 cr)</option>
                        <option value="starter" selected>Starter (R$ 12,00 · 400 cr)</option>
                        <option value="pro">Pro (R$ 29,00 · 1.200 cr)</option>
                        <option value="fleet">Fleet (R$ 115,00 · 6.000 cr)</option>
                    </select>
                    <button type="button" class="btn btn-pix" id="btn-lote-pix" <?php echo !$mpConfigured ? 'disabled' : ''; ?>>⚡ Pagar via Pix agora</button>
                </div>
            </div>
            <?php if (!$mpConfigured): ?>
            <p style="font-size:.82rem;color:#FCA5A5;margin:.5rem 0 0;">Checkout Pix indisponível neste servidor. Use um Session Pass USDC ou <a href="/pass#multichain-web3" style="color:var(--cyan);">Web3 Top-Up</a>.</p>
            <?php endif; ?>

            <div class="pix-box" id="lote-pix-box">
                <div class="qr-frame"><img id="lote-pix-qr" src="" alt="QR Code Pix para lote Grid402" /></div>
                <div style="flex:1;min-width:240px;">
                    <div style="font-size:.85rem;color:var(--muted);">Pix Copia e Cola (<strong id="lote-pix-status">Aguardando pagamento...</strong>):</div>
                    <div style="display:flex;gap:.5rem;margin:.5rem 0;">
                        <input type="text" id="lote-pix-code" class="input" readonly aria-label="Código Pix Copia e Cola" />
                        <button type="button" class="btn btn-pix" id="btn-copy-lote-pix">Copiar</button>
                    </div>
                    <div style="font-size:.8rem;color:var(--muted);">Assim que confirmar, os créditos são adicionados automaticamente e você já pode executar o lote.</div>
                    <?php if ($isSandboxMp): ?>
                    <button type="button" class="btn btn-primary" id="btn-lote-sandbox-approve" style="margin-top:.6rem;">Simular Aprovação Pix (Sandbox)</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Resultados, Progresso e Exportação -->
    <section class="card" id="results-section" style="display:none;" aria-live="polite">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
            <h2 style="margin:0;font-size:1.15rem;">4. Resultados do Lote (<span id="progress-label">0 / 0</span>)</h2>
            <div class="no-print" style="display:flex;gap:.6rem;flex-wrap:wrap;">
                <button type="button" class="btn btn-pix" id="btn-export-csv" disabled>⬇ Baixar CSV / Excel (UTF-8)</button>
                <button type="button" class="btn btn-outline" id="btn-print-summary" disabled>🖨 Imprimir Resumo (A4)</button>
            </div>
        </div>
        <div class="progress-track no-print"><div class="progress-fill" id="batch-progress-fill"></div></div>
        <div class="stats-bar">
            <div class="stat-box"><div class="stat-val" id="res-ok-count" style="color:var(--green);">0</div><div class="stat-lbl">Concluídos (HTTP 200)</div></div>
            <div class="stat-box"><div class="stat-val" id="res-err-count" style="color:var(--red);">0</div><div class="stat-lbl">Falhas (0 cr cobrado)</div></div>
            <div class="stat-box"><div class="stat-val" id="res-credits-used">0 cr</div><div class="stat-lbl">Créditos debitados</div></div>
            <div class="stat-box"><div class="stat-val" id="res-credits-left">—</div><div class="stat-lbl">Saldo restante</div></div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>CNPJ</th>
                        <th>Razão Social</th>
                        <th>Situação</th>
                        <th>Simples / MEI</th>
                        <th>Sanções CGU</th>
                        <th>Veredito / Score</th>
                        <th class="no-print">Ação PDF</th>
                    </tr>
                </thead>
                <tbody id="results-tbody"></tbody>
            </table>
        </div>
    </section>
</main>

<script src="/assets/js/pass_storage.js?v=3.5.0"></script>
<script>
(function () {
    const MAX_VALID_CNPJS = 500;
    const CONCURRENCY = 3;
    const PACKAGES = [
        { tier: 'micro', credits: 50, price: 4.90, label: 'Micro (R$ 4,90 · 50 cr)' },
        { tier: 'starter', credits: 400, price: 12.00, label: 'Starter (R$ 12,00 · 400 cr)' },
        { tier: 'pro', credits: 1200, price: 29.00, label: 'Pro (R$ 29,00 · 1.200 cr)' },
        { tier: 'fleet', credits: 6000, price: 115.00, label: 'Fleet (R$ 115,00 · 6.000 cr)' }
    ];

    const $ = (id) => document.getElementById(id);

    let validCnpjs = [];
    let currentMode = 'cnpj';
    let currentBalance = null;
    let batchId = 'b_' + Date.now().toString(36);
    let resultsMap = new Map();
    let isRunning = false;
    let isPaused = false;
    let totalCreditsUsed = 0;
    let activeOrderId = '';
    let pixPollTimer = null;

    function trackUmami(ev, data) {
        try {
            if (window.umami && typeof window.umami.track === 'function') {
                window.umami.track(ev, data || {});
            }
        } catch (_) {}
    }

    function showAlert(msg, type = 'warn') {
        const el = $('lote-alert');
        if (!msg) {
            el.className = 'alert';
            el.textContent = '';
            return;
        }
        el.className = 'alert show alert-' + (type === 'err' ? 'err' : (type === 'ok' ? 'ok' : 'warn'));
        el.textContent = msg;
    }

    function validateCnpjDigits(digits) {
        if (!/^\d{14}$/.test(digits)) return false;
        if (/^(\d)\1{13}$/.test(digits)) return false;
        const calc = (base, weights) => {
            let sum = 0;
            for (let i = 0; i < weights.length; i++) {
                sum += parseInt(base[i], 10) * weights[i];
            }
            const mod = sum % 11;
            return mod < 2 ? 0 : 11 - mod;
        };
        const d1 = calc(digits, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        const d2 = calc(digits, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        return d1 === parseInt(digits[12], 10) && d2 === parseInt(digits[13], 10);
    }

    function formatCnpj(d) {
        return d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
    }

    function csvSafeCell(value) {
        const str = String(value == null ? '' : value);
        if (str !== '' && ['=', '+', '-', '@', '\t', '\r'].includes(str[0])) {
            return "'" + str;
        }
        return str;
    }

    function csvEscape(val) {
        const safe = csvSafeCell(val);
        return '"' + safe.replace(/"/g, '""') + '"';
    }

    function parseInputText(raw) {
        const tokens = String(raw || '').split(/[\r\n,;\t ]+/).filter(Boolean);
        const matches = String(raw || '').match(/(?:\d[\.\-\/]?){14}/g) || [];
        const candidates = [...new Set([...tokens, ...matches])];

        const seen = new Set();
        const valid = [];
        let dups = 0;
        let invalid = 0;

        for (const item of candidates) {
            const digits = item.replace(/\D/g, '');
            if (digits.length === 0) continue;
            if (digits.length !== 14 || !validateCnpjDigits(digits)) {
                invalid++;
                continue;
            }
            if (seen.has(digits)) {
                dups++;
                continue;
            }
            seen.add(digits);
            valid.push(digits);
        }

        validCnpjs = valid;
        $('stat-valid').textContent = String(valid.length);
        $('stat-dups').textContent = String(dups);
        $('stat-invalid').textContent = String(invalid);

        if (valid.length > MAX_VALID_CNPJS) {
            showAlert('Você informou ' + valid.length + ' CNPJs válidos. O limite máximo por envio é de ' + MAX_VALID_CNPJS + ' CNPJs válidos. Divida sua lista em partes.', 'err');
        } else if (String(raw || '').trim() !== '' && valid.length === 0) {
            showAlert('Nenhum CNPJ válido encontrado na lista informada.', 'err');
        } else {
            showAlert('');
        }

        updateCostAndButtons();
    }

    function ratePerCnpj() {
        return currentMode === 'dossier' ? 10 : 2;
    }

    function updateCostAndButtons() {
        const count = validCnpjs.length;
        const needed = count * ratePerCnpj();
        $('stat-cost').textContent = needed + ' cr';

        const withinCap = count > 0 && count <= MAX_VALID_CNPJS;
        $('btn-free-preview').disabled = !withinCap;

        const hasSufficientBalance = (currentBalance !== null && currentBalance >= needed && needed > 0);
        $('btn-start-batch').disabled = !(withinCap && (hasSufficientBalance || currentBalance === null && getToken() !== ''));

        if (withinCap && needed > 0 && (currentBalance === null || currentBalance < needed)) {
            const deficit = currentBalance === null ? needed : Math.max(0, needed - currentBalance);
            if (deficit > 0) {
                $('deficit-box').style.display = 'block';
                const suggested = PACKAGES.find((p) => p.credits >= deficit) || PACKAGES[PACKAGES.length - 1];
                $('pix-tier-select').value = suggested.tier;
                $('deficit-title').textContent = currentBalance === null
                    ? ('Este lote precisa de ' + needed + ' créditos')
                    : ('Saldo atual (' + currentBalance + ' cr) insuficiente: faltam ' + deficit + ' créditos');
                $('deficit-desc').textContent = 'Sugerimos o pacote ' + suggested.label + (getToken() ? ' (será creditado no mesmo token).' : '.');
            } else {
                $('deficit-box').style.display = 'none';
            }
        } else if (withinCap && hasSufficientBalance) {
            $('deficit-box').style.display = 'none';
        } else if (!withinCap) {
            $('deficit-box').style.display = 'none';
        }
    }

    function getToken() {
        const val = ($('lote-pass-token').value || '').trim();
        if (val) return val;
        return window.Grid402PassStorage ? (window.Grid402PassStorage.load() || '') : '';
    }

    function saveToken(tok) {
        if (!tok) return;
        $('lote-pass-token').value = tok;
        if (window.Grid402PassStorage && window.Grid402PassStorage.isValidToken(tok)) {
            window.Grid402PassStorage.save(tok);
        }
    }

    async function refreshBalance() {
        const tok = getToken();
        if (!tok) {
            currentBalance = null;
            $('lote-pass-balance-msg').textContent = 'Sem token informado.';
            updateCostAndButtons();
            return;
        }
        try {
            const r = await fetch('/api/v1/pass/balance?token=' + encodeURIComponent(tok));
            const d = await r.json();
            if (r.ok && d.ok) {
                saveToken(tok);
                currentBalance = Number(d.credits_remaining ?? 0);
                $('lote-pass-balance-msg').textContent = '✓ Saldo: ' + currentBalance + ' créditos';
                $('res-credits-left').textContent = currentBalance + ' cr';
            } else {
                currentBalance = null;
                $('lote-pass-balance-msg').textContent = 'Token inválido ou expirado.';
            }
        } catch (_) {
            $('lote-pass-balance-msg').textContent = 'Erro ao consultar saldo.';
        }
        updateCostAndButtons();
    }

    async function runFreePreview() {
        if (validCnpjs.length === 0 || validCnpjs.length > MAX_VALID_CNPJS) return;
        const sample = validCnpjs.slice(0, 3);
        const ep = currentMode === 'dossier' ? '/api/v1/dossier' : '/api/v1/cnpj';
        $('preview-section').style.display = 'block';
        $('preview-tbody').innerHTML = '<tr><td colspan="3">Carregando prévia gratuita...</td></tr>';

        const rows = [];
        for (const cnpj of sample) {
            try {
                const r = await fetch(ep + '?cnpj=' + encodeURIComponent(cnpj), { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                const prev = d.preview || d.data || d;
                const razao = prev.razao_social || prev.nome || d.message || 'Prévia recebida (HTTP ' + r.status + ')';
                const sit = prev.situacao_cadastral || prev.uf || 'Bloqueado no 402 até desbloqueio';
                rows.push('<tr><td><code>' + formatCnpj(cnpj) + '</code></td><td>' + escapeHtml(razao) + '</td><td>' + escapeHtml(String(sit)) + '</td></tr>');
            } catch (_) {
                rows.push('<tr><td><code>' + formatCnpj(cnpj) + '</code></td><td colspan="2">Falha de rede na prévia.</td></tr>');
            }
        }
        $('preview-tbody').innerHTML = rows.join('');
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function generatePixForLote() {
        const tier = $('pix-tier-select').value || 'starter';
        const existingTok = getToken();
        const body = { tier: tier };
        if (existingTok && window.Grid402PassStorage && window.Grid402PassStorage.isValidToken(existingTok)) {
            body.topup_token = existingTok;
        }
        $('btn-lote-pix').disabled = true;
        try {
            const r = await fetch('/api/v1/pass/mp-pix', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            });
            const d = await r.json();
            if (!r.ok || !d.ok) {
                showAlert(d.message || 'Falha ao gerar Pix.', 'err');
                return;
            }
            activeOrderId = d.order_id;
            const mime = d.qr_mime || 'image/png';
            $('lote-pix-qr').src = 'data:' + mime + ';base64,' + (d.qr_code_base64 || '');
            $('lote-pix-code').value = d.qr_code || '';
            $('lote-pix-status').textContent = 'Aguardando pagamento...';
            $('lote-pix-box').classList.add('show');
            if (pixPollTimer) clearInterval(pixPollTimer);
            pixPollTimer = setInterval(pollPixOrder, 3500);
        } catch (_) {
            showAlert('Erro de rede ao gerar Pix.', 'err');
        } finally {
            $('btn-lote-pix').disabled = false;
        }
    }

    async function pollPixOrder() {
        if (!activeOrderId) return;
        try {
            const r = await fetch('/api/v1/pass/mp-status?order_id=' + encodeURIComponent(activeOrderId));
            const d = await r.json();
            if (r.ok && d.ok && d.status === 'approved' && d.pass_token) {
                clearInterval(pixPollTimer);
                pixPollTimer = null;
                $('lote-pix-status').textContent = 'Aprovado!';
                saveToken(d.pass_token);
                showAlert('Pix confirmado! Token ' + d.pass_token + ' carregado com saldo pronto.', 'ok');
                await refreshBalance();
            }
        } catch (_) {}
    }

    function renderResultsTable() {
        let okCount = 0;
        let errCount = 0;
        const rows = [];

        for (const cnpj of validCnpjs) {
            const item = resultsMap.get(cnpj);
            if (!item) continue;
            if (item.ok) {
                okCount++;
                const p = item.payload || {};
                const emp = p.company || p;
                const razao = emp.razao_social || '—';
                const sit = emp.situacao_cadastral || '—';
                const tax = p.tax_regime || {};
                const simples = tax.opcao_pelo_mei ? 'MEI' : (tax.opcao_pelo_simples ? 'Simples' : (currentMode === 'dossier' ? 'Não optante' : 'N/A'));
                const sanc = p.sanctions ? (p.sanctions.has_sanctions ? ('SIM (' + (p.sanctions.total_sanctions || 1) + ')') : 'Sem sanções') : 'N/A';
                const verd = p.verdict ? (p.verdict.status + ' (' + p.verdict.score + '/100)') : 'OK';
                const pillCls = (p.verdict && p.verdict.status === 'REJECTED') ? 'pill-err' : ((p.verdict && p.verdict.status === 'FLAGGED') ? 'pill-warn' : 'pill-ok');
                const pdfBtn = currentMode === 'dossier'
                    ? '<button type="button" class="btn btn-outline" style="padding:.32rem .65rem;font-size:.78rem;" data-pdf-cnpj="' + cnpj + '">📄 PDF</button>'
                    : '<a class="btn btn-outline" style="padding:.32rem .65rem;font-size:.78rem;" href="/dossie-kyb?cnpj=' + cnpj + '" target="_blank" rel="noopener">Abrir Dossiê</a>';

                rows.push(
                    '<tr>'
                    + '<td><code>' + formatCnpj(cnpj) + '</code></td>'
                    + '<td>' + escapeHtml(razao) + '</td>'
                    + '<td>' + escapeHtml(sit) + '</td>'
                    + '<td>' + escapeHtml(simples) + '</td>'
                    + '<td>' + escapeHtml(sanc) + '</td>'
                    + '<td><span class="pill ' + pillCls + '">' + escapeHtml(verd) + '</span></td>'
                    + '<td class="no-print">' + pdfBtn + '</td>'
                    + '</tr>'
                );
            } else {
                errCount++;
                rows.push(
                    '<tr>'
                    + '<td><code>' + formatCnpj(cnpj) + '</code></td>'
                    + '<td colspan="5" style="color:#FCA5A5;">Falha HTTP ' + escapeHtml(String(item.status || 0)) + ': ' + escapeHtml(item.error || 'Erro upstream (0 cr cobrado)') + '</td>'
                    + '<td class="no-print">—</td>'
                    + '</tr>'
                );
            }
        }

        const done = okCount + errCount;
        const total = validCnpjs.length;
        $('progress-label').textContent = done + ' / ' + total;
        $('batch-progress-fill').style.width = (total > 0 ? Math.round((done / total) * 100) : 0) + '%';
        $('res-ok-count').textContent = String(okCount);
        $('res-err-count').textContent = String(errCount);
        $('res-credits-used').textContent = totalCreditsUsed + ' cr';
        $('results-tbody').innerHTML = rows.join('');

        $('btn-export-csv').disabled = okCount === 0;
        $('btn-print-summary').disabled = okCount === 0;
        if (errCount > 0 && !isRunning) {
            $('btn-retry-failed').style.display = 'inline-flex';
            $('failed-count-lbl').textContent = String(errCount);
        } else {
            $('btn-retry-failed').style.display = 'none';
        }
    }

    async function processQueue(targetList) {
        const tok = getToken();
        if (!tok) {
            showAlert('Informe ou compre um Session Pass para processar o lote.', 'err');
            return;
        }
        isRunning = true;
        isPaused = false;
        $('results-section').style.display = 'block';
        $('btn-start-batch').disabled = true;
        $('btn-pause-batch').style.display = 'inline-flex';
        $('btn-pause-batch').textContent = '⏸ Pausar';
        trackUmami('batch_csv_start', { count: targetList.length, mode: currentMode });

        let idx = 0;
        const endpoint = currentMode === 'dossier' ? '/api/v1/dossier' : '/api/v1/cnpj';

        async function worker() {
            while (idx < targetList.length && !isPaused) {
                const cnpj = targetList[idx++];
                const idemKey = 'lote_' + batchId + '_' + currentMode + '_' + cnpj;
                try {
                    const r = await fetch(endpoint + '?cnpj=' + encodeURIComponent(cnpj), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Payment': tok,
                            'Idempotency-Key': idemKey
                        }
                    });
                    const remHdr = r.headers.get('X-Grid402-Credits-Remaining') || r.headers.get('X-Pass-Credits-Remaining');
                    if (remHdr !== null && remHdr !== '') {
                        currentBalance = parseInt(remHdr, 10);
                        $('res-credits-left').textContent = currentBalance + ' cr';
                        $('lote-pass-balance-msg').textContent = '✓ Saldo: ' + currentBalance + ' créditos';
                    }
                    const d = await r.json();
                    if (r.ok) {
                        const debitedHdr = parseInt(r.headers.get('X-Pass-Credits-Debited') || String(ratePerCnpj()), 10);
                        if (!r.headers.get('X-Idempotent-Replay')) {
                            totalCreditsUsed += isNaN(debitedHdr) ? ratePerCnpj() : debitedHdr;
                        }
                        resultsMap.set(cnpj, { ok: true, status: 200, payload: d });
                    } else {
                        resultsMap.set(cnpj, { ok: false, status: r.status, error: d.message || d.error || 'Erro HTTP ' + r.status });
                        if (r.status === 402 || r.status === 429) {
                            isPaused = true;
                            showAlert('Lote pausado (HTTP ' + r.status + '): ' + (d.message || 'saldo ou limite diário atingido. Recarregue via Pix acima e clique em Retomar.'), 'warn');
                        }
                    }
                } catch (_) {
                    resultsMap.set(cnpj, { ok: false, status: 0, error: 'Erro de conexão' });
                }
                renderResultsTable();
            }
        }

        const workers = [];
        for (let w = 0; w < Math.min(CONCURRENCY, targetList.length); w++) {
            workers.push(worker());
        }
        await Promise.all(workers);

        isRunning = false;
        $('btn-pause-batch').style.display = isPaused ? 'inline-flex' : 'none';
        if (isPaused) {
            $('btn-pause-batch').textContent = '▶ Retomar';
        } else {
            trackUmami('batch_csv_complete', { count: targetList.length, mode: currentMode });
        }
        renderResultsTable();
        updateCostAndButtons();
    }

    function exportCsv() {
        const header = ['CNPJ', 'Razao Social', 'Nome Fantasia', 'Situacao Cadastral', 'CNAE Principal', 'UF', 'Municipio', 'Simples Nacional', 'MEI', 'Sancoes CGU', 'Veredito KYB', 'Score KYB'];
        const lines = [header.map(csvEscape).join(';')];
        for (const cnpj of validCnpjs) {
            const item = resultsMap.get(cnpj);
            if (!item || !item.ok) continue;
            const p = item.payload || {};
            const emp = p.company || p;
            const tax = p.tax_regime || {};
            const sanc = p.sanctions || {};
            const verd = p.verdict || {};
            const row = [
                formatCnpj(cnpj),
                emp.razao_social || '',
                emp.nome_fantasia || '',
                emp.situacao_cadastral || '',
                emp.cnae_fiscal_descricao || emp.cnae_fiscal || '',
                emp.uf || '',
                emp.municipio || '',
                tax.opcao_pelo_simples === true ? 'Sim' : (tax.opcao_pelo_simples === false ? 'Nao' : ''),
                tax.opcao_pelo_mei === true ? 'Sim' : (tax.opcao_pelo_mei === false ? 'Nao' : ''),
                sanc.has_sanctions === true ? ('Ativa (' + (sanc.total_sanctions || 1) + ')') : (sanc.has_sanctions === false ? 'Nada Consta' : ''),
                verd.status || '',
                verd.score != null ? String(verd.score) : ''
            ];
            lines.push(row.map(csvEscape).join(';'));
        }
        const bom = '\uFEFF';
        const blob = new Blob([bom + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'grid402-lote-cnpj-' + currentMode + '.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
    }

    async function downloadRowPdf(cnpj) {
        const item = resultsMap.get(cnpj);
        if (!item || !item.ok || !item.payload) return;
        try {
            const r = await fetch('/api/v1/dossier/pdf', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf' },
                body: JSON.stringify({ dossier: item.payload })
            });
            if (!r.ok) {
                showAlert('Falha ao gerar PDF do CNPJ ' + formatCnpj(cnpj), 'err');
                return;
            }
            const blob = await r.blob();
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'dossie-kyb-' + cnpj + '.pdf';
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1500);
        } catch (_) {
            showAlert('Erro de rede ao baixar PDF.', 'err');
        }
    }

    // Bindings
    $('csv-file-input').addEventListener('change', (e) => {
        const f = e.target.files && e.target.files[0];
        if (!f) return;
        const reader = new FileReader();
        reader.onload = () => {
            $('cnpj-list-input').value = String(reader.result || '');
            parseInputText($('cnpj-list-input').value);
        };
        reader.readAsText(f, 'UTF-8');
    });

    $('cnpj-list-input').addEventListener('input', (e) => parseInputText(e.target.value));

    $('btn-load-sample').addEventListener('click', () => {
        $('cnpj-list-input').value = "00.000.000/0001-91\n33.000.167/0001-01\n60.701.190/0001-04";
        parseInputText($('cnpj-list-input').value);
    });
    $('btn-clear-list').addEventListener('click', () => {
        $('cnpj-list-input').value = '';
        $('csv-file-input').value = '';
        resultsMap.clear();
        totalCreditsUsed = 0;
        parseInputText('');
        $('results-section').style.display = 'none';
        $('preview-section').style.display = 'none';
    });

    document.querySelectorAll('input[name="batch_mode"]').forEach((rad) => {
        rad.addEventListener('change', () => {
            currentMode = rad.value === 'dossier' ? 'dossier' : 'cnpj';
            $('card-mode-cnpj').classList.toggle('is-selected', currentMode === 'cnpj');
            $('card-mode-dossier').classList.toggle('is-selected', currentMode === 'dossier');
            updateCostAndButtons();
        });
    });

    $('btn-free-preview').addEventListener('click', runFreePreview);
    $('btn-check-pass').addEventListener('click', refreshBalance);
    $('btn-lote-pix').addEventListener('click', generatePixForLote);
    $('btn-copy-lote-pix').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText($('lote-pix-code').value);
            $('btn-copy-lote-pix').textContent = '✓ Copiado';
            setTimeout(() => { $('btn-copy-lote-pix').textContent = 'Copiar'; }, 1800);
        } catch (_) {}
    });
    if ($('btn-lote-sandbox-approve')) {
        $('btn-lote-sandbox-approve').addEventListener('click', async () => {
            if (!activeOrderId) return;
            await fetch('/api/v1/pass/mp-sandbox-approve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: activeOrderId })
            });
            await pollPixOrder();
        });
    }

    $('btn-start-batch').addEventListener('click', () => {
        batchId = 'b_' + Date.now().toString(36);
        resultsMap.clear();
        totalCreditsUsed = 0;
        processQueue(validCnpjs);
    });

    $('btn-pause-batch').addEventListener('click', () => {
        if (isRunning) {
            isPaused = true;
        } else if (isPaused) {
            const pending = validCnpjs.filter((c) => !resultsMap.has(c) || !resultsMap.get(c).ok);
            processQueue(pending);
        }
    });

    $('btn-retry-failed').addEventListener('click', () => {
        const failed = validCnpjs.filter((c) => resultsMap.has(c) && !resultsMap.get(c).ok);
        if (failed.length > 0) processQueue(failed);
    });

    $('btn-export-csv').addEventListener('click', exportCsv);
    $('btn-print-summary').addEventListener('click', () => window.print());
    $('results-tbody').addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-pdf-cnpj]');
        if (btn) downloadRowPdf(btn.getAttribute('data-pdf-cnpj'));
    });

    // Inicializacao
    const savedTok = getToken();
    if (savedTok) {
        $('lote-pass-token').value = savedTok;
        refreshBalance();
    }
})();
</script>
</body>
</html>
