<?php
/**
 * Grid402 // Enriquecimento e Dossiê KYB em Lote CSV (/lote-cnpj)
 *
 * Processamento 100% no navegador (Zero-PII no servidor, sem timeout PHP):
 * - Upload .csv/.txt ou lista colada (até 500 CNPJs válidos únicos)
 * - Validação matemática e deduplicação local
 * - Prévia cadastral gratuita dos 3 primeiros CNPJs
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
require_once __DIR__ . '/includes/legal_footer.php';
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
    <title>Consulta e KYB de CNPJ em Lote CSV via Pix | Grid402</title>
    <meta name="description" content="Envie CSV ou cole até 500 CNPJs no navegador (Zero-PII) para consultar Receita, Simples e CGU. Prévia grátis de 3 CNPJs e exportação Excel/PDF.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/lote-cnpj', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Consulta e KYB de CNPJ em Lote CSV via Pix | Grid402',
    'description' => 'Envie CSV ou cole até 500 CNPJs no navegador (Zero-PII) para consultar Receita, Simples e CGU. Prévia grátis de 3 CNPJs e exportação Excel/PDF.',
    'path' => '/lote-cnpj',
    'card' => 'dossie-kyb',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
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
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "BreadcrumbList",
      "itemListElement": [
        { "@type": "ListItem", "position": 1, "name": "Início", "item": "https://grid402.online/" },
        { "@type": "ListItem", "position": 2, "name": "Catálogo", "item": "https://grid402.online/catalog" },
        { "@type": "ListItem", "position": 3, "name": "CNPJ em Lote CSV", "item": "https://grid402.online/lote-cnpj" }
      ]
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
        .steps-strip { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:.75rem; margin:0 0 1.25rem; }
        .step-card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:.9rem 1rem; display:flex; flex-direction:column; gap:.3rem; }
        .step-num { display:inline-flex; align-items:center; gap:.4rem; font-size:.84rem; font-weight:700; color:var(--cyan); }
        .step-desc { font-size:.83rem; color:var(--muted); line-height:1.45; margin:0; }
        .faq-item { border:1px solid var(--border); background:#070E20; border-radius:10px; padding:.75rem 1rem; margin-bottom:.65rem; }
        .faq-item:last-child { margin-bottom:0; }
        .faq-item summary { cursor:pointer; font-weight:600; font-size:.94rem; color:#F8FAFC; list-style:none; display:flex; justify-content:space-between; align-items:center; gap:.75rem; }
        .faq-item summary::-webkit-details-marker { display:none; }
        .faq-item summary::after { content:'+'; color:var(--cyan); font-weight:800; font-size:1.1rem; }
        .faq-item[open] summary::after { content:'−'; }
        .faq-item summary:focus-visible { outline:2px solid var(--cyan); outline-offset:4px; border-radius:6px; }
        .faq-answer { margin:.6rem 0 0; font-size:.87rem; color:var(--muted); line-height:1.55; }
        .sub-cta-card {
            background:linear-gradient(135deg,rgba(0,82,255,.14),rgba(0,240,255,.07));
            border:1px solid rgba(0,240,255,.38);
            border-radius:14px;
            padding:1.3rem 1.45rem;
            margin-bottom:1.25rem;
            display:flex;
            justify-content:space-between;
            align-items:center;
            flex-wrap:wrap;
            gap:1.1rem;
        }
        .sub-cta-plans { display:flex; flex-wrap:wrap; gap:.65rem; margin-top:.75rem; }
        .sub-plan-pill {
            display:inline-flex;
            align-items:center;
            gap:.4rem;
            background:rgba(6,11,25,.72);
            border:1px solid rgba(0,240,255,.28);
            border-radius:9px;
            padding:.45rem .8rem;
            font-size:.84rem;
            color:#E2E8F0;
        }
        .sub-plan-pill strong { color:var(--cyan); font-family:'Space Grotesk',system-ui,sans-serif; }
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
    <div class="badge-top">🔒 Privacidade garantida · Roda 100% no seu navegador · Até 500 CNPJs por lote</div>
    <h1>Enriquecimento e Dossiê KYB de CNPJ em Lote CSV</h1>
    <p class="lead">
        Copie sua lista direto do Excel ou suba uma planilha <code>.csv</code> com até <strong>500 CNPJs</strong>. Limpamos repetidos e inválidos na hora, mostramos os <strong>3 primeiros grátis</strong> e liberamos todos os dados da Receita Federal, Simples/MEI e Sanções CGU via Pix — sem cadastro nem mensalidade.
    </p>

    <section class="steps-strip no-print" aria-label="Como funciona em 4 passos">
        <div class="step-card">
            <span class="step-num">1. Cole do Excel ou suba o CSV</span>
            <p class="step-desc">Copie a coluna de CNPJs direto do Excel ou envie um arquivo <code>.csv</code>/<code>.txt</code> (até 500 por vez).</p>
        </div>
        <div class="step-card">
            <span class="step-num">2. Escolha o nível de detalhe</span>
            <p class="step-desc">Cadastral simples da Receita ou Dossiê 360º com Simples/MEI, sanções CGU e PDF.</p>
        </div>
        <div class="step-card">
            <span class="step-num">3. Teste os 3 primeiros grátis</span>
            <p class="step-desc">Veja uma prévia real antes de gastar qualquer valor. Inválidos e repetidos saem fora na hora.</p>
        </div>
        <div class="step-card">
            <span class="step-num">4. Pague no Pix e baixe no Excel</span>
            <p class="step-desc">Sem conta nem mensalidade. Erros de consulta não descontam do seu saldo.</p>
        </div>
    </section>

    <div id="lote-alert" class="alert" role="alert"></div>

    <!-- Passo 1: Entrada de CNPJs e Modo -->
    <section class="card card-highlight no-print" aria-labelledby="step1-title">
        <h2 id="step1-title" style="margin-top:0;font-size:1.15rem;">1. Envie sua planilha (.csv) ou cole direto do Excel</h2>
        <div class="dropzone" id="csv-dropzone">
            <label for="csv-file-input" style="margin-bottom:.45rem;">Selecionar arquivo <code>.csv</code> ou <code>.txt</code> — ou pule esta etapa e cole a coluna do Excel abaixo (máx. 500 CNPJs válidos)</label>
            <input type="file" id="csv-file-input" accept=".csv,.txt,text/csv,text/plain" style="max-width:360px;margin:0 auto;" />
        </div>
        <div style="margin-bottom:1rem;">
            <label for="cnpj-list-input">Cole aqui seus CNPJs (Ctrl+C / Ctrl+V direto do Excel, ou separados por vírgula, ponto e vírgula ou quebra de linha):</label>
            <textarea id="cnpj-list-input" rows="5" placeholder="00.000.000/0001-91&#10;33.000.167/0001-01&#10;60.701.190/0001-04"></textarea>
        </div>
        <div style="display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:1rem;">
            <button type="button" class="btn btn-outline" id="btn-load-sample">Carregar 3 CNPJs de exemplo</button>
            <button type="button" class="btn btn-outline" id="btn-download-template">⬇ Baixar planilha modelo (.csv)</button>
            <button type="button" class="btn btn-outline" id="btn-clear-list">Limpar lista</button>
        </div>

        <fieldset style="border:0;padding:0;margin:0;">
            <legend style="font-size:.9rem;font-weight:700;color:#CBD5E1;margin-bottom:.5rem;">2. Escolha o nível de consulta por CNPJ:</legend>
            <div class="grid-2">
                <label class="mode-card is-selected" for="mode-cnpj" id="card-mode-cnpj">
                    <input type="radio" name="batch_mode" id="mode-cnpj" value="cnpj" checked style="margin-top:.25rem;" />
                    <div>
                        <strong style="color:#fff;">Cadastral Receita Federal (<code>1 crédito/CNPJ cached · 2 créditos ?fresh=1</code>)</strong>
                        <div style="font-size:.84rem;color:var(--muted);">Razão social, nome fantasia, situação cadastral, CNAE, porte, capital social, endereço e selo digital de autenticidade.</div>
                    </div>
                </label>
                <label class="mode-card" for="mode-dossier" id="card-mode-dossier">
                    <input type="radio" name="batch_mode" id="mode-dossier" value="dossier" style="margin-top:.25rem;" />
                    <div>
                        <strong style="color:var(--cyan);">Dossiê 360º KYB + Sanções CGU (<code>10 créditos/CNPJ · ~R$ 0,19 a R$ 0,30 no Pix</code>)</strong>
                        <div style="font-size:.84rem;color:var(--muted);">Receita Federal + Simples Nacional/MEI + 5 listas de sanções (CGU + MTE Lista Suja) + Nota de risco, veredito e PDF individual.</div>
                    </div>
                </label>
            </div>
        </fieldset>

        <div class="stats-bar" aria-live="polite">
            <div class="stat-box"><div class="stat-val" id="stat-valid">0</div><div class="stat-lbl">CNPJs válidos únicos</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-dups">0</div><div class="stat-lbl">Duplicados removidos</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-invalid">0</div><div class="stat-lbl">Inválidos descartados</div></div>
            <div class="stat-box"><div class="stat-val" id="stat-cost" style="color:var(--cyan);">0 cr</div><div class="stat-lbl" id="stat-cost-brl">Custo estimado do lote</div></div>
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
        <h2 id="pass-section-title" style="margin-top:0;font-size:1.1rem;">3. Pagamento via Pix ou Código de Saldo (Session Pass)</h2>
        <p style="font-size:.88rem;color:var(--muted);margin:0 0 .9rem;">
            Não precisa ter cadastro nem saldo antes: ao pagar o Pix abaixo, seu código de saldo (<code>Session Pass</code>) é criado e preenchido automaticamente neste navegador.
        </p>
        <div class="grid-2" style="align-items:end;">
            <div>
                <label for="lote-pass-token">Já tem um código de saldo (<code>pass_g402_...</code>)? Cole aqui — opcional se for pagar agora:</label>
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
                    <input type="email" id="lote-pix-email" class="input" style="width:auto;min-width:210px;" placeholder="E-mail p/ recibo (opcional)" autocomplete="email" aria-label="E-mail para envio opcional do Session Pass" />
                    <button type="button" class="btn btn-pix" id="btn-lote-pix" <?php echo !$mpConfigured ? 'disabled' : ''; ?>>⚡ Pagar via Pix agora</button>
                </div>
            </div>
            <?php if (!$mpConfigured): ?>
            <p style="font-size:.82rem;color:#FCA5A5;margin:.5rem 0 0;">Checkout Pix indisponível neste servidor. Use um Session Pass USDC ou <a href="/pass#multichain-web3" style="color:var(--cyan);">Web3 Top-Up</a>.</p>
            <?php endif; ?>
            <?php echo grid402_render_clickwrap_consent('lote-clickwrap-consent', 'margin-top:.85rem;margin-bottom:0;'); ?>

            <div class="pix-box" id="lote-pix-box">
                <div class="qr-frame"><img id="lote-pix-qr" src="" alt="QR Code Pix para lote Grid402" /></div>
                <div style="flex:1;min-width:240px;">
                    <div style="font-size:.85rem;color:var(--muted);">Pix Copia e Cola (<strong id="lote-pix-status">Aguardando pagamento...</strong>):</div>
                    <div id="lote-pix-expiry" style="font-size:.8rem;color:var(--muted);"></div>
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

    <!-- CTA Contextual de Assinatura Mensal B2B -->
    <section id="monthly-subscriptions-cta" class="sub-cta-card no-print" aria-labelledby="lote-sub-cta-title">
        <div style="flex:1;min-width:260px;">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.07em;color:var(--cyan);font-weight:700;">Processa lotes de CNPJ toda semana ou todo mês?</div>
            <h2 id="lote-sub-cta-title" style="margin:.2rem 0 .35rem;font-size:1.15rem;font-family:'Space Grotesk',system-ui,sans-serif;">Assinatura Mensal para Equipes de Compras, Crédito e Compliance</h2>
            <p style="margin:0;font-size:.88rem;color:var(--muted);max-width:670px;">
                Garanta créditos mensais recorrentes com menor custo por CNPJ e renovação automática via Mercado Pago, sem precisar gerar um novo Pix a cada planilha:
            </p>
            <div class="sub-cta-plans">
                <span class="sub-plan-pill"><strong>Pro Mensal</strong> R$ 29/mês · 1.500 cr (até 750 CNPJs ou 150 dossiês)</span>
                <span class="sub-plan-pill"><strong>Fleet Mensal</strong> R$ 99/mês · 6.000 cr (até 3.000 CNPJs ou 600 dossiês)</span>
            </div>
            <div id="lote-sub-dynamic-hint" style="margin-top:.75rem;padding:.65rem .85rem;border-radius:9px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.35);color:#A7F3D0;font-size:.85rem;display:none;"></div>
        </div>
        <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
            <button type="button" id="btn-export-n8n-monitor" class="btn btn-outline" disabled>⚙ Exportar JSON Monitoramento (n8n/cron)</button>
            <a href="/pass#monthly-subscriptions" class="btn btn-primary" aria-label="Ver planos de assinatura mensal Pro e Fleet em /pass">Assinar Plano Mensal →</a>
        </div>
    </section>

    <!-- Resultados, Progresso e Exportação -->
    <section class="card" id="results-section" style="display:none;" aria-live="polite">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
            <h2 style="margin:0;font-size:1.15rem;">4. Resultados do Lote (<span id="progress-label">0 / 0</span>)</h2>
            <div class="no-print" style="display:flex;gap:.6rem;flex-wrap:wrap;">
                <button type="button" class="btn btn-pix" id="btn-export-csv" disabled>⬇ Baixar planilha pronta para Excel (.csv)</button>
                <button type="button" class="btn btn-outline" id="btn-print-summary" disabled>🖨 Imprimir Resumo (A4)</button>
            </div>
        </div>
        <div class="progress-track no-print"><div class="progress-fill" id="batch-progress-fill"></div></div>
        <div class="stats-bar">
            <div class="stat-box"><div class="stat-val" id="res-ok-count" style="color:var(--green);">0</div><div class="stat-lbl">Consultados com sucesso</div></div>
            <div class="stat-box"><div class="stat-val" id="res-err-count" style="color:var(--red);">0</div><div class="stat-lbl">Com erro (não cobrados)</div></div>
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

    <!-- Dúvidas Frequentes -->
    <section class="card no-print" aria-labelledby="faq-title">
        <h2 id="faq-title" style="margin-top:0;font-size:1.1rem;">Dúvidas rápidas antes de começar</h2>
        <details class="faq-item">
            <summary>Preciso converter minha planilha do Excel para CSV?</summary>
            <p class="faq-answer">Não é obrigatório. Você pode simplesmente selecionar a coluna de CNPJs no Excel (<code>Ctrl+C</code>) e colar direto na caixa de texto acima (<code>Ctrl+V</code>), ou se preferir usar arquivo, baixe nossa planilha modelo em <code>.csv</code> e preencha no Excel.</p>
        </details>
        <details class="faq-item">
            <summary>Pago por CNPJs inválidos, repetidos ou que derem erro na consulta?</summary>
            <p class="faq-answer">Não. CNPJs inválidos e duplicados são removidos gratuitamente no seu navegador antes de começar. Durante o processamento, você só paga pelas consultas concluídas com sucesso — qualquer falha desconta <strong>0 créditos</strong>.</p>
        </details>
        <details class="faq-item">
            <summary>Como funciona o pagamento e o que acontece se meu saldo acabar no meio?</summary>
            <p class="faq-answer">Você compra apenas um pacote de créditos via Pix (a partir de R$ 4,90), sem cadastro nem assinatura. Se o saldo terminar no meio de um lote, a fila pausa preservando tudo o que já foi baixado; basta fazer uma recarga no mesmo QR Code Pix e clicar em <strong>Retomar</strong>. Créditos que sobrarem continuam válidos para os próximos lotes.</p>
        </details>
        <details class="faq-item">
            <summary>A minha lista de fornecedores fica salva no servidor?</summary>
            <p class="faq-answer">Não. A leitura da planilha, validação de dígitos, montagem do CSV enriquecido e exibição da tabela acontecem 100% no seu navegador. O servidor processa apenas cada consulta individual sem armazenar sua lista ou histórico de CNPJs.</p>
        </details>
    </section>
    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_lote_cnpj',
        'links' => [
            ['href' => '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil', 'label' => 'Guia: KYB de Fornecedores em Lote', 'type' => 'guide'],
            ['href' => '/api-lote-cnpj', 'label' => 'Landing Page API Lote CNPJ', 'type' => 'guide'],
            ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Comparativo: API CNPJ sem Mensalidade', 'type' => 'comparison'],
        ],
    ]); ?>
    <?php echo grid402_render_legal_footer(); ?>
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
    let batchId = '';
    let batchToken = '';
    let balanceRequest = 0;
    let previewRunning = false;
    const previewRows = new Map();
    let resultsMap = new Map();
    let isRunning = false;
    let isPaused = false;
    const confirmedDebits = new Map();
    let activeOrderId = '';
    let pixPollTimer = null;
    const LOTE_PENDING_PIX_KEY = 'g402_pending_lote_pix';
    function loteClaimHeaders() {
        let secret = '';
        try { secret = sessionStorage.getItem('g402_checkout_claim_' + activeOrderId) || ''; } catch (_) {}
        return secret ? { 'X-Grid402-Claim': secret } : {};
    }
    function showPendingLotePix(pending) {
        activeOrderId = pending.order_id;
        $('deficit-box').style.display = 'block';
        $('lote-pix-qr').src = pending.qr_code_base64 ? 'data:' + (pending.qr_mime || 'image/png') + ';base64,' + pending.qr_code_base64 : '';
        $('lote-pix-code').value = pending.qr_code || '';
        $('lote-pix-status').textContent = 'Aguardando pagamento...';
        $('lote-pix-expiry').textContent = pending.expires_at ? 'Vencimento: ' + new Date(pending.expires_at).toLocaleString('pt-BR') : '';
        $('lote-pix-box').classList.add('show');
        if (pixPollTimer) clearInterval(pixPollTimer);
        pixPollTimer = setInterval(pollPixOrder, 3500);
    }

    let lastTrackedBatchCount = 0;
    function batchBucket(n) {
        if (n <= 10) return '1-10';
        if (n <= 50) return '11-50';
        if (n <= 200) return '51-200';
        return '201-500';
    }

    function trackUmami(ev, data) {
        try {
            if (window.grid402Track) {
                window.grid402Track(ev, data || {});
            } else if (window.umami && typeof window.umami.track === 'function') {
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
        if (str !== '' && /^(?:\s*[=+\-@]|[\t\r\n])/.test(str)) {
            return "'" + str;
        }
        return str;
    }

    function csvEscape(val) {
        const safe = csvSafeCell(val);
        return '"' + safe.replace(/"/g, '""') + '"';
    }

    function parseInputText(raw) {
        if (isRunning) return;
        const candidates = String(raw || '').split(/[\r\n,;\t "\uFEFF]+/).filter(Boolean);

        const seen = new Set();
        const valid = [];
        let dups = 0;
        let invalid = 0;

        for (const item of candidates) {
            const digits = item.replace(/\D/g, '');
            if (digits.length === 0) continue;
            if (!/^(?:\d{14}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})$/.test(item) || !validateCnpjDigits(digits)) {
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

        if (valid.join(',') !== validCnpjs.join(',')) {
            resetBatch();
            $('preview-section').style.display = 'none';
        }
        validCnpjs = valid;
        if (valid.length > 0 && valid.length !== lastTrackedBatchCount) {
            lastTrackedBatchCount = valid.length;
            trackUmami('lote_csv_loaded', { page: 'lote_cnpj', mode: currentMode, batch_bucket: batchBucket(valid.length) });
        } else if (valid.length === 0) {
            lastTrackedBatchCount = 0;
        }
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
        const estimated = count * ratePerCnpj();
        const needed = (batchId ? validCnpjs.filter((cnpj) => !resultsMap.get(cnpj)?.ok).length : count) * ratePerCnpj();
        $('stat-cost').textContent = estimated + ' cr';

        const withinCap = count > 0 && count <= MAX_VALID_CNPJS;
        const suggestedForCost = PACKAGES.find((p) => p.credits >= estimated) || PACKAGES[PACKAGES.length - 1];
        if (withinCap && needed > 0 && suggestedForCost) {
            const estBrl = (estimated * (suggestedForCost.price / suggestedForCost.credits))
                .toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            $('stat-cost-brl').textContent = 'Custo estimado (~' + estBrl + ' no pacote ' + suggestedForCost.tier.charAt(0).toUpperCase() + suggestedForCost.tier.slice(1) + ')';
        } else {
            $('stat-cost-brl').textContent = 'Custo estimado do lote';
        }

        $('btn-free-preview').disabled = !withinCap || previewRunning;
        $('btn-free-preview').textContent = validCnpjs.slice(0, 3).some((cnpj) => previewRows.get(cnpj)?.retry)
            ? 'Tentar prévia novamente' : '🔍 Gerar Prévia Grátis (3 primeiros)';

        const n8nBtn = $('btn-export-n8n-monitor');
        if (n8nBtn) n8nBtn.disabled = !withinCap;

        const subHint = $('lote-sub-dynamic-hint');
        if (subHint && subHint.style) {
            if (withinCap && estimated > 0) {
                const useFleet = estimated > 1500;
                const planName = useFleet ? 'Fleet Mensal (R$ 99/mês · 6.000 cr)' : 'Pro Mensal (R$ 29/mês · 1.500 cr)';
                const planCredits = useFleet ? 6000 : 1500;
                const planPrice = useFleet ? 99 : 29;
                const runsPerMonth = Math.max(1, Math.floor(planCredits / estimated));
                const monthlyCost = (estimated * (planPrice / planCredits)).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                const starterCost = (estimated * 0.03).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                const extraNote = useFleet
                    ? 'Economia direta de R$ 16,00 por ciclo frente ao pacote Fleet avulso (R$ 115) e ~45% menor que o Starter.'
                    : '+300 créditos extras por mês (+25%) frente ao Pro avulso pelo mesmo valor de R$ 29.';
                subHint.textContent = 'Para sua carteira de ' + count + ' CNPJ(s) (' + estimated + ' cr/execução), recomendamos o '
                    + planName + ': cobre até ' + runsPerMonth + ' execução(ões)/mês (custo equivalente de ' + monthlyCost
                    + ' por lote vs ' + starterCost + ' no Starter). ' + extraNote;
                subHint.style.display = 'block';
            } else {
                subHint.style.display = 'none';
                subHint.textContent = '';
            }
        }

        const hasSufficientBalance = currentBalance !== null && currentBalance >= needed;
        const hasFailures = Array.from(resultsMap.values()).some((item) => !item.ok);
        $('btn-start-batch').disabled = isRunning || isPaused || hasFailures || !withinCap ||
            (currentBalance === null ? getToken() === '' : currentBalance < estimated);

        if (withinCap && needed > 0 && (currentBalance === null || currentBalance < needed)) {
            const deficit = currentBalance === null ? needed : Math.max(0, needed - currentBalance);
            if (deficit > 0) {
                $('deficit-box').style.display = 'block';
                const suggested = PACKAGES.find((p) => p.credits >= deficit) || PACKAGES[PACKAGES.length - 1];
                $('pix-tier-select').value = suggested.tier;
                $('deficit-title').textContent = currentBalance === null
                    ? ('Este lote precisa de ' + needed + ' créditos')
                    : ('Saldo atual (' + currentBalance + ' cr) insuficiente: faltam ' + deficit + ' créditos');
                $('deficit-desc').textContent = 'Sugerimos o pacote ' + suggested.label + (getToken() ? ' (será creditado no mesmo código de saldo).' : ' (gera seu código automaticamente).');
            } else {
                $('deficit-box').style.display = 'none';
            }
        } else if (withinCap && hasSufficientBalance) {
            $('deficit-box').style.display = 'none';
        } else if (!withinCap) {
            $('deficit-box').style.display = 'none';
        }
        try {
            const pending = JSON.parse(sessionStorage.getItem(LOTE_PENDING_PIX_KEY) || 'null');
            if (pending && pending.order_id === activeOrderId && Date.parse(pending.expires_at) > Date.now()) {
                $('deficit-box').style.display = 'block';
            }
        } catch (_) {}
    }

    function getToken() {
        const val = ($('lote-pass-token').value || '').trim();
        if (val) return val;
        return window.Grid402PassStorage ? (window.Grid402PassStorage.load() || '') : '';
    }

    function saveToken(tok) {
        if (!tok) return;
        if (batchToken && tok !== batchToken && $('lote-pass-token').disabled) return;
        $('lote-pass-token').value = tok;
        if (window.Grid402PassStorage && window.Grid402PassStorage.isValidToken(tok)) {
            window.Grid402PassStorage.save(tok);
        }
    }

    async function refreshBalance(tok = getToken()) {
        const request = ++balanceRequest;
        let balance = null;
        let message = 'Sem token informado.';
        if (tok) {
            try {
                const r = await fetch('/api/v1/pass/balance', {
                    headers: { 'Accept': 'application/json', 'X-Payment': tok },
                    cache: 'no-store',
                    signal: AbortSignal.timeout(8000)
                });
                const d = await r.json();
                if (r.ok && d.ok && Number.isSafeInteger(d.credits_remaining) && d.credits_remaining >= 0) {
                    balance = d.credits_remaining;
                    message = '✓ Saldo: ' + balance + ' créditos';
                } else {
                    message = r.status === 403 || r.status === 404 ? 'Código de saldo inválido ou expirado.' : 'Saldo indisponível.';
                }
            } catch (_) {
                message = 'Saldo indisponível. Tente verificar novamente.';
            }
        }
        if (request !== balanceRequest || tok !== getToken()) return;
        if (balance !== null) saveToken(tok);
        currentBalance = balance;
        $('lote-pass-balance-msg').textContent = message;
        $('res-credits-left').textContent = balance === null ? '—' : balance + ' cr';
        updateCostAndButtons();
    }

    async function runFreePreview() {
        if (previewRunning || validCnpjs.length === 0 || validCnpjs.length > MAX_VALID_CNPJS) return;
        const sample = validCnpjs.slice(0, 3);
        previewRunning = true;
        updateCostAndButtons();
        $('preview-section').style.display = 'block';

        function renderPreview() {
            if (sample.join(',') !== validCnpjs.slice(0, 3).join(',')) return;
            $('preview-tbody').innerHTML = sample.map((cnpj) => {
                const row = previewRows.get(cnpj);
                const company = '<tr><td><code>' + formatCnpj(cnpj) + '</code></td>';
                if (row?.data) {
                    return company + '<td>' + escapeHtml(row.data.razao_social || 'Não informada') +
                        '</td><td>' + escapeHtml(row.data.situacao_cadastral || 'Não informada') + '</td></tr>';
                }
                return company + '<td colspan="2">' + (row?.message || 'Consultando…') + '</td></tr>';
            }).join('');
        }

        const pending = sample.filter((cnpj) => !previewRows.has(cnpj) || previewRows.get(cnpj).retry);
        for (const cnpj of pending) previewRows.delete(cnpj);
        renderPreview();
        await Promise.all(pending.map(async (cnpj) => {
            let row = { retry: true, message: 'Consulta temporariamente indisponível. Tente novamente.' };
            try {
                const r = await fetch('/api/v1/tools/cnpj-preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ cnpj }),
                    credentials: 'omit',
                    cache: 'no-store',
                    signal: AbortSignal.timeout(18000)
                });
                if (r.ok) {
                    const data = await r.json();
                    if (data.cnpj === formatCnpj(cnpj)) row = { data };
                } else if (r.status === 404) {
                    row = { message: 'CNPJ não encontrado na fonte cadastral.' };
                } else if (r.status === 429) {
                    row = { retry: true, message: 'Limite da prévia atingido. Tente novamente após a renovação da cota.' };
                }
            } catch (_) {}
            previewRows.set(cnpj, row);
            renderPreview();
        }));
        previewRunning = false;
        updateCostAndButtons();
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
        const currentTopup = (existingTok && window.Grid402PassStorage && window.Grid402PassStorage.isValidToken(existingTok))
            ? existingTok
            : '';
        const email = ($('lote-pix-email') ? $('lote-pix-email').value : '').trim();
        try {
            const pending = JSON.parse(sessionStorage.getItem(LOTE_PENDING_PIX_KEY) || 'null');
            if (pending
                && pending.order_id
                && pending.tier === tier
                && (pending.topup_token || '') === currentTopup
                && Date.parse(pending.expires_at) > Date.now()
            ) {
                showPendingLotePix(pending);
                await pollPixOrder();
                return;
            }
        } catch (_) {}
        const consentCb = $('lote-clickwrap-consent');
        if (consentCb && !consentCb.checked) {
            showAlert('Marque a caixa de aceite dos Termos, Privacidade e ciência CDC Art. 49 / Diretiva UE Art. 16(m) antes de gerar o Pix.', 'err');
            consentCb.focus();
            return;
        }
        const body = { tier: tier, source: 'lote_cnpj' };
        if (email) {
            body.email = email;
        }
        if (currentTopup) {
            body.topup_token = currentTopup;
        }
        trackUmami('pix_checkout_started', { page: 'lote_cnpj', tier: tier, currency: 'BRL', payment_method: 'pix' });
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
            try {
                if (d.claim_secret) sessionStorage.setItem('g402_checkout_claim_' + d.order_id, d.claim_secret);
                sessionStorage.setItem(LOTE_PENDING_PIX_KEY, JSON.stringify({
                    order_id: d.order_id, qr_code: d.qr_code || '', qr_code_base64: d.qr_code_base64 || '',
                    qr_mime: d.qr_mime || 'image/png', expires_at: d.expires_at || '',
                    tier: tier, topup_token: currentTopup
                }));
            } catch (_) {}
            showPendingLotePix(d);
        } catch (_) {
            showAlert('Erro de rede ao gerar Pix.', 'err');
        } finally {
            $('btn-lote-pix').disabled = false;
        }
    }

    async function pollPixOrder() {
        if (!activeOrderId) return;
        try {
            const r = await fetch('/api/v1/pass/mp-status?order_id=' + encodeURIComponent(activeOrderId), { headers: loteClaimHeaders(), cache: 'no-store' });
            const d = await r.json();
            if (r.ok && d.ok && d.status === 'approved' && d.pass_token) {
                clearInterval(pixPollTimer);
                pixPollTimer = null;
                try { sessionStorage.removeItem(LOTE_PENDING_PIX_KEY); } catch (_) {}
                try {
                    if (window.grid402TrackPurchase) {
                        window.grid402TrackPurchase({
                            page: 'lote_cnpj',
                            tier: d.tier || ($('pix-tier-select') ? $('pix-tier-select').value : 'starter'),
                            credits: d.credits || null,
                            value: d.amount_brl || null,
                            currency: 'BRL',
                            payment_method: 'pix',
                            transaction_id: d.order_id || activeOrderId || ''
                        });
                    }
                } catch (_) {}
                $('lote-pix-status').textContent = 'Aprovado!';
                saveToken(d.pass_token);
                showAlert('Pix confirmado! O saldo está disponível no seu Session Pass.', 'ok');
                await refreshBalance();
            } else if (r.ok && d.ok && d.status === 'approved') {
                if (pixPollTimer) { clearInterval(pixPollTimer); pixPollTimer = null; }
                $('lote-pix-status').textContent = 'Pagamento confirmado — entrega pendente';
                showAlert('Não pague novamente. Contate contato@grid402.online com a referência ' + activeOrderId + ' para atendimento assistido. A referência sozinha não comprova titularidade.', 'err');
            } else if (r.ok && d.ok && ['expired', 'rejected', 'cancelled'].includes(d.status)) {
                if (pixPollTimer) { clearInterval(pixPollTimer); pixPollTimer = null; }
                try { sessionStorage.removeItem(LOTE_PENDING_PIX_KEY); } catch (_) {}
                $('lote-pix-status').textContent = 'Pix ' + d.status;
            }
        } catch (_) {}
    }

    function dossierTaxLabel(tax) {
        const verification = tax.verificacao ?? {};
        const label = (status, value) => {
            if (status === 'indisponivel') return 'Indisponível';
            if (status !== 'informado' || typeof value !== 'boolean') return 'Não informado';
            return value ? 'Sim' : 'Não';
        };
        const mei = label(verification.mei, tax.opcao_pelo_mei ?? tax.optante_mei);
        const simples = label(verification.simples, tax.opcao_pelo_simples ?? tax.optante_simples);
        return 'MEI: ' + mei + ' · Simples: ' + simples;
    }

    function dossierSanctionsLabel(sanctions) {
        if (sanctions.success === false || sanctions.error === 'UpstreamUnavailable'
            || sanctions.reason === 'cgu_api_key_missing' || sanctions.failed_registry) {
            return 'Indisponível';
        }
        const records = sanctions.records ?? sanctions.sanctions;
        const reportedTotal = Number.isInteger(sanctions.total_sanctions) ? sanctions.total_sanctions : null;
        const total = Math.max(reportedTotal ?? 0, Array.isArray(records) ? records.length : 0);
        if (sanctions.has_sanctions === true || total > 0) {
            return 'Possível ocorrência' + (total > 0 ? ' (' + total + ')' : '');
        }
        const sources = sanctions.cadastros_consultados;
        if (sanctions.has_sanctions === false && reportedTotal === 0
            && Array.isArray(sources) && sources.includes('CEIS') && sources.includes('CNEP')) {
            return 'Nada consta nas fontes consultadas';
        }
        return 'Não verificado';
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
                const isDossier = currentMode === 'dossier';
                const emp = isDossier ? (p.company ?? p.cnpj_data ?? {}) : (p.company || p);
                const razao = emp.razao_social || '—';
                const sit = (emp.situacao_cadastral ?? (isDossier ? emp.status : null)) || '—';
                const tax = (isDossier ? (p.tax_regime ?? p.simples) : p.tax_regime) || {};
                const simples = isDossier ? dossierTaxLabel(tax) : (tax.opcao_pelo_mei ? 'MEI' : (tax.opcao_pelo_simples ? 'Simples' : 'N/A'));
                const sanc = isDossier
                    ? dossierSanctionsLabel(p.sanctions ?? p.cgu_sanctions ?? {})
                    : (p.sanctions ? (p.sanctions.has_sanctions ? ('SIM (' + (p.sanctions.total_sanctions || 1) + ')') : 'Sem sanções') : 'N/A');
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
                    + '<td colspan="5" style="color:#FCA5A5;">' + escapeHtml(item.error || 'Consulta temporariamente indisponível.') + '</td>'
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
        const debited = Array.from(confirmedDebits.values()).reduce((sum, debit) => sum + debit, 0);
        $('res-credits-used').textContent = debited + ' cr' +
            (Array.from(resultsMap.values()).some((item) => item.billingUnconfirmed) ? ' (confirmados)' : '');
        $('results-tbody').innerHTML = rows.join('');

        $('btn-export-csv').disabled = okCount === 0;
        $('btn-print-summary').disabled = okCount === 0;
        if (errCount > 0 && !isRunning && !isPaused) {
            $('btn-retry-failed').style.display = 'inline-flex';
            $('failed-count-lbl').textContent = String(errCount);
        } else {
            $('btn-retry-failed').style.display = 'none';
        }
    }

    function setBatchInputsDisabled(disabled) {
        for (const id of ['csv-file-input', 'cnpj-list-input', 'btn-load-sample', 'btn-clear-list']) {
            $(id).disabled = disabled;
        }
        $('lote-pass-token').disabled = disabled || isPaused ||
            Array.from(resultsMap.values()).some((item) => !item.ok);
        document.querySelectorAll('input[name="batch_mode"]').forEach((input) => { input.disabled = disabled; });
    }

    function resetBatch() {
        batchId = '';
        batchToken = '';
        isPaused = false;
        resultsMap.clear();
        confirmedDebits.clear();
        $('results-section').style.display = 'none';
        $('btn-pause-batch').style.display = 'none';
        $('btn-retry-failed').style.display = 'none';
        setBatchInputsDisabled(false);
    }

    async function processQueue(targetList) {
        if (isRunning || targetList.length === 0) return;
        const tok = batchToken || getToken();
        if (!tok) {
            showAlert('Informe ou compre um Session Pass para processar o lote.', 'err');
            return;
        }
        if (!batchId) {
            batchId = 'lote-v2-' + Math.floor(Date.now() / 1000) + '-' + crypto.randomUUID();
            batchToken = tok;
        }
        isRunning = true;
        isPaused = false;
        ++balanceRequest;
        setBatchInputsDisabled(true);
        $('btn-check-pass').disabled = true;
        $('res-credits-left').textContent = 'Atualizando…';
        $('lote-pass-balance-msg').textContent = 'Saldo em atualização.';
        $('results-section').style.display = 'block';
        $('btn-start-batch').disabled = true;
        $('btn-pause-batch').style.display = 'inline-flex';
        $('btn-pause-batch').textContent = '⏸ Pausar';
        renderResultsTable();
        trackUmami('batch_csv_start', { count: targetList.length, mode: currentMode });

        let idx = 0;
        let renderScheduled = false;
        function scheduleRender() {
            if (renderScheduled) return;
            renderScheduled = true;
            requestAnimationFrame(() => {
                renderScheduled = false;
                if (isRunning) renderResultsTable();
            });
        }
        const endpoint = currentMode === 'dossier' ? '/api/v1/dossier' : '/api/v1/cnpj';

        async function worker() {
            while (idx < targetList.length && !isPaused) {
                const cnpj = targetList[idx++];
                try {
                    const r = await fetch(endpoint + '?cnpj=' + encodeURIComponent(cnpj), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Payment': tok,
                            'Idempotency-Key': batchId
                        },
                        cache: 'no-store',
                        signal: AbortSignal.timeout(45000)
                    });
                    const header = r.headers.get('X-Pass-Credits-Debited');
                    const shouldPause = r.status === 402 || r.status === 429;
                    if (shouldPause) isPaused = true;

                    if (r.ok) {
                        const replay = r.headers.get('X-Idempotent-Replay') === 'true';
                        // O header do replay é zero. O corpo assinado mantém o débito original.
                        if (!replay && header !== null && /^\d+$/.test(header) && Number.isSafeInteger(Number(header))) {
                            confirmedDebits.set(cnpj, Number(header));
                        }
                        const d = await r.json();
                        const originalDebit = d._billing?.payment_source === 'pass' ? d._billing.credits_debited : null;
                        if (Number.isSafeInteger(originalDebit) && originalDebit >= 0) {
                            confirmedDebits.set(cnpj, originalDebit);
                        }
                        resultsMap.set(cnpj, {
                            ok: true, status: 200, payload: d,
                            billingUnconfirmed: !confirmedDebits.has(cnpj)
                        });
                    } else {
                        const d = await r.json().catch(() => null);
                        let error = 'Consulta temporariamente indisponível. Tente reprocessar.';
                        if (r.status === 404) error = 'CNPJ não encontrado na fonte cadastral.';
                        if (r.status === 403) error = 'O código de saldo não autoriza esta consulta.';
                        if (r.status === 409) error = d?.error === 'BatchRetryWindowExpired'
                            ? 'A janela de retomada deste lote terminou.'
                            : 'Resposta anterior indisponível. Nenhum novo débito foi feito nesta tentativa.';
                        if (shouldPause) {
                            error = r.status === 402 ? 'Saldo insuficiente ou código expirado.' : 'Limite de consultas atingido.';
                            showAlert('Lote pausado. ' + error + ' Verifique o saldo ou o limite do passe antes de retomar.', 'warn');
                        }
                        if (header === '0') confirmedDebits.delete(cnpj);
                        const billingUnconfirmed = header !== '0' &&
                            (r.status === 409 || r.status >= 500 || resultsMap.get(cnpj)?.billingUnconfirmed);
                        resultsMap.set(cnpj, { ok: false, status: r.status, error, billingUnconfirmed });
                    }
                } catch (_) {
                    resultsMap.set(cnpj, {
                        ok: false, status: 0,
                        error: 'A consulta não respondeu a tempo. Tente reprocessar.',
                        billingUnconfirmed: !confirmedDebits.has(cnpj)
                    });
                }
                scheduleRender();
            }
        }

        const workers = [];
        for (let w = 0; w < Math.min(CONCURRENCY, targetList.length); w++) {
            workers.push(worker());
        }
        await Promise.all(workers);

        $('btn-pause-batch').disabled = true;
        await refreshBalance(tok);
        isRunning = false;
        $('btn-pause-batch').disabled = false;
        $('btn-check-pass').disabled = false;
        setBatchInputsDisabled(false);
        $('btn-pause-batch').style.display = isPaused ? 'inline-flex' : 'none';
        if (isPaused) {
            $('btn-pause-batch').textContent = '▶ Retomar';
        } else {
            trackUmami('batch_csv_complete', { count: targetList.length, mode: currentMode });
        }
        renderResultsTable();
        updateCostAndButtons();
    }

    function cadastroLocal(nested, flat) {
        return (typeof nested === 'string' && nested.trim()) || (typeof flat === 'string' && flat.trim()) || '';
    }

    function exportCsv() {
        const header = ['CNPJ', 'Razao Social', 'Nome Fantasia', 'Situacao Cadastral', 'CNAE Principal', 'UF', 'Municipio', 'Simples Nacional', 'MEI', 'Sancoes CGU', 'Veredito KYB', 'Score KYB'];
        const lines = [header.map(csvEscape).join(';')];
        for (const cnpj of validCnpjs) {
            const item = resultsMap.get(cnpj);
            if (!item || !item.ok) continue;
            const p = item.payload || {};
            const emp = currentMode === 'dossier' ? (p.company ?? p.cnpj_data ?? {}) : (p.company || p);
            const tax = p.tax_regime ?? (currentMode === 'dossier' ? p.simples : null) ?? {};
            const endereco = emp.endereco ?? {};
            const sanc = p.sanctions || {};
            const verd = p.verdict || {};
            const row = [
                formatCnpj(cnpj),
                emp.razao_social || '',
                emp.nome_fantasia || '',
                emp.situacao_cadastral || (currentMode === 'dossier' ? emp.status : '') || '',
                emp.cnae_fiscal_descricao || emp.cnae_fiscal || '',
                cadastroLocal(endereco.uf, emp.uf),
                cadastroLocal(endereco.municipio, emp.municipio),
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
        trackUmami('lote_csv_exported', { page: 'lote_cnpj', mode: currentMode, batch_bucket: batchBucket(validCnpjs.length) });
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
            if (isRunning) return;
            $('cnpj-list-input').value = String(reader.result || '');
            parseInputText($('cnpj-list-input').value);
        };
        reader.readAsText(f, 'UTF-8');
    });

    $('cnpj-list-input').addEventListener('input', (e) => parseInputText(e.target.value));

    function downloadTemplateCsv() {
        const bom = '\uFEFF';
        const content = ['CNPJ', '00.000.000/0001-91', '33.000.167/0001-01', '60.701.190/0001-04'].join('\r\n');
        const blob = new Blob([bom + content], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'modelo-lote-cnpj-grid402.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
    }

    $('btn-load-sample').addEventListener('click', () => {
        $('cnpj-list-input').value = "00.000.000/0001-91\n33.000.167/0001-01\n60.701.190/0001-04";
        parseInputText($('cnpj-list-input').value);
    });
    $('btn-download-template').addEventListener('click', downloadTemplateCsv);
    $('btn-clear-list').addEventListener('click', () => {
        $('cnpj-list-input').value = '';
        $('csv-file-input').value = '';
        resetBatch();
        parseInputText('');
        $('results-section').style.display = 'none';
        $('preview-section').style.display = 'none';
    });

    document.querySelectorAll('input[name="batch_mode"]').forEach((rad) => {
        rad.addEventListener('change', () => {
            if (isRunning) return;
            const mode = rad.value === 'dossier' ? 'dossier' : 'cnpj';
            if (mode !== currentMode) resetBatch();
            currentMode = mode;
            $('card-mode-cnpj').classList.toggle('is-selected', currentMode === 'cnpj');
            $('card-mode-dossier').classList.toggle('is-selected', currentMode === 'dossier');
            updateCostAndButtons();
        });
    });

    $('btn-free-preview').addEventListener('click', runFreePreview);
    $('btn-check-pass').addEventListener('click', () => refreshBalance());
    $('lote-pass-token').addEventListener('input', () => {
        ++balanceRequest;
        currentBalance = null;
        $('res-credits-left').textContent = '—';
        $('lote-pass-balance-msg').textContent = '';
        updateCostAndButtons();
    });
    $('btn-lote-pix').addEventListener('click', generatePixForLote);
    $('btn-copy-lote-pix').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText($('lote-pix-code').value);
            trackUmami('pix_code_copied', { page: 'lote_cnpj' });
            $('btn-copy-lote-pix').textContent = '✓ Copiado';
            setTimeout(() => { $('btn-copy-lote-pix').textContent = 'Copiar'; }, 1800);
        } catch (_) {}
    });
    if ($('btn-lote-sandbox-approve')) {
        $('btn-lote-sandbox-approve').addEventListener('click', async () => {
            if (!activeOrderId) return;
            await fetch('/api/v1/pass/mp-sandbox-approve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...loteClaimHeaders() },
                body: JSON.stringify({ order_id: activeOrderId })
            });
            await pollPixOrder();
        });
    }

    $('btn-start-batch').addEventListener('click', () => {
        if (isRunning || isPaused || $('btn-start-batch').disabled) return;
        resetBatch();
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
        if (isRunning || isPaused) return;
        const failed = validCnpjs.filter((c) => resultsMap.has(c) && !resultsMap.get(c).ok);
        if (failed.length > 0) processQueue(failed);
    });

    function exportN8nMonitorJson() {
        if (validCnpjs.length === 0 || validCnpjs.length > MAX_VALID_CNPJS) return;
        const endpointPath = currentMode === 'dossier' ? '/api/v1/dossier' : '/api/v1/cnpj';
        const perItemCredits = ratePerCnpj();
        const estimated = validCnpjs.length * perItemCredits;
        const recommendedPlan = estimated > 1500 ? 'fleet_monthly' : 'pro_monthly';
        const items = validCnpjs.map((cnpj) => {
            const entry = resultsMap.get(cnpj);
            const payload = entry && entry.ok && entry.payload ? entry.payload : null;
            return {
                cnpj: cnpj,
                formatted_cnpj: formatCnpj(cnpj),
                last_status: payload ? (payload.verdict && payload.verdict.status ? payload.verdict.status : 'OK') : 'PENDING'
            };
        });
        const exportObj = {
            schema: 'grid402-n8n-monitor/v1',
            generated_at: new Date().toISOString(),
            mode: currentMode,
            endpoint: 'https://grid402.online' + endpointPath,
            credits_per_cnpj: perItemCredits,
            total_cnpjs: validCnpjs.length,
            estimated_credits_per_run: estimated,
            recommended_subscription_plan: recommendedPlan,
            subscription_url: 'https://grid402.online/pass#monthly-subscriptions',
            n8n_http_request_template: {
                method: 'GET',
                url: 'https://grid402.online' + endpointPath + '?cnpj={{$json.cnpj}}',
                headers: {
                    Accept: 'application/json',
                    'X-Payment': '={{$env.GRID402_SESSION_PASS}}'
                }
            },
            cron_curl_example: 'curl -sS -H "X-Payment: $GRID402_SESSION_PASS" "https://grid402.online' + endpointPath + '?cnpj=' + validCnpjs[0] + '"',
            cnpjs: items
        };
        const blob = new Blob([JSON.stringify(exportObj, null, 2)], { type: 'application/json;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'grid402-monitoramento-n8n-' + currentMode + '.json';
        document.body.appendChild(a);
        a.click();
        trackUmami('lote_n8n_monitor_exported', { page: 'lote_cnpj', mode: currentMode, batch_bucket: batchBucket(validCnpjs.length) });
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
    }

    $('btn-export-csv').addEventListener('click', exportCsv);
    const exportN8nEl = $('btn-export-n8n-monitor');
    if (exportN8nEl && typeof exportN8nEl.addEventListener === 'function') {
        exportN8nEl.addEventListener('click', exportN8nMonitorJson);
    }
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
    try {
        const pending = JSON.parse(sessionStorage.getItem(LOTE_PENDING_PIX_KEY) || 'null');
        if (pending && pending.order_id && Date.parse(pending.expires_at) > Date.now()) {
            showPendingLotePix(pending);
            pollPixOrder();
        } else if (pending) {
            sessionStorage.removeItem(LOTE_PENDING_PIX_KEY);
        }
    } catch (_) {}
})();
</script>
</body>
</html>
