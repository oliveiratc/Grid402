<?php
/**
 * Grid402 // Verificador Público de Autenticidade Criptográfica ECDSA (/verificar)
 *
 * Interface 100% SSR em PT-BR (Zero-DB / Zero-PII) para auditar assinaturas ECDSA secp256k1
 * emitidas pelo Oráculo Grid402 em Dossiês KYB e respostas M2M, incluindo rastreio do QR Code
 * impresso nos PDFs oficiais (/verificar?hash=...).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/services/oracle_signer.php';
require_once __DIR__ . '/includes/legal_footer.php';
require_once __DIR__ . '/metrics.php';

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/verificar', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$oracleWallet = defined('GRID402_ORACLE_WALLET')
    ? strtolower((string) GRID402_ORACLE_WALLET)
    : (defined('GRID402_WALLET_ADDRESS') ? strtolower((string) GRID402_WALLET_ADDRESS) : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90');

// Sanitização estrita de ?hash=<8..64 hex> (aceita somente caracteres hexadecimais; ignora inválidos)
$rawHash = trim((string) ($_GET['hash'] ?? ''));
$cleanHash = (preg_match('/^[a-fA-F0-9]{8,64}$/', $rawHash) === 1) ? strtolower($rawHash) : '';

// Amostra oficial assinada em SSR com sandbox=true (nunca emite assinatura mainnet para dados demonstrativos)
$samplePayload = [
    'is_sample_demo' => true,
    'cnpj_raw' => '00000000000191',
    'verdict' => [
        'status' => 'APPROVED',
        'score' => 100,
        'summary' => 'AMOSTRA OFICIAL ASSINADA (Sandbox) — Empresa ativa na Receita Federal e sem apontamentos no CGU CEIS/CNEP.',
    ],
    'company' => [
        'cnpj' => '00.000.000/0001-91',
        'razao_social' => 'BANCO DO BRASIL SA',
        'situacao_cadastral' => 'ATIVA',
        'uf' => 'DF',
    ],
    'tax_regime' => [
        'opcao_pelo_simples' => false,
        'opcao_pelo_mei' => false,
    ],
    'sanctions' => [
        'has_sanctions' => false,
        'total_sanctions' => 0,
        'cadastros_consultados' => ['CEIS', 'CNEP'],
    ],
    '_meta' => [
        'service_id' => 'dossier',
        'upstream_source' => 'Receita Federal + CGU CEIS/CNEP (Amostra SSR)',
        'fetched_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'oracle_wallet' => $oracleWallet,
    ],
];
grid402_sign_data($samplePayload, true);
$samplePayloadJson = (string) json_encode(
    $samplePayload,
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificador Público de Autenticidade ECDSA (Zero-DB) | Grid402</title>
    <meta name="description" content="Valide gratuitamente a assinatura criptográfica ECDSA secp256k1 de Dossiês KYB em PDF e payloads JSON do Oráculo Grid402. Arquitetura Zero-DB e Zero-PII (LGPD).">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/verificar', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Verificador Público de Autenticidade ECDSA (Zero-DB) | Grid402',
    'description' => 'Valide gratuitamente a assinatura criptográfica ECDSA secp256k1 de Dossiês KYB em PDF e payloads JSON do Oráculo Grid402. Arquitetura Zero-DB e Zero-PII.',
    'path' => '/verificar',
    'card' => 'dossie-kyb',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Verificador Público de Assinatura ECDSA secp256k1",
      "url": "https://grid402.online/verificar",
      "applicationCategory": "SecurityApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Auditoria pública gratuita e Zero-DB de provas criptográficas ECDSA secp256k1 emitidas pelo Oráculo Grid402 em Dossiês KYB e APIs M2M.",
      "offers": {
        "@type": "Offer",
        "price": "0",
        "priceCurrency": "BRL"
      }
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
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.6;
        }
        .wrap { max-width: 980px; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        .badge-top {
            display: inline-flex; align-items: center; gap: .45rem;
            background: rgba(16, 185, 129, .12); color: #34D399;
            border: 1px solid rgba(16, 185, 129, .35);
            border-radius: 999px; padding: .28rem .85rem; font-size: .8rem; font-weight: 700;
            margin-bottom: .9rem;
        }
        h1 {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            font-size: clamp(1.7rem, 4vw, 2.35rem);
            line-height: 1.15; letter-spacing: -.03em; margin: 0 0 .75rem;
        }
        .lead { color: var(--muted); font-size: 1.02rem; max-width: 780px; margin: 0 0 1.4rem; }
        .card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 14px; padding: 1.4rem; margin-bottom: 1.25rem;
        }
        .card-highlight { border-color: rgba(0, 240, 255, .45); box-shadow: 0 10px 30px rgba(0, 82, 255, .15); }
        .qr-trace-card {
            background: linear-gradient(135deg, rgba(0, 240, 255, .09), rgba(0, 82, 255, .12));
            border: 1px solid rgba(0, 240, 255, .42);
            border-radius: 14px; padding: 1.35rem 1.45rem; margin-bottom: 1.25rem;
        }
        .zerodb-strip {
            background: rgba(16, 185, 129, .07); border: 1px solid rgba(16, 185, 129, .32);
            border-radius: 12px; padding: 1rem 1.2rem; margin-bottom: 1.25rem;
            font-size: .9rem; color: #CBD5E1;
        }
        label { display: block; font-size: .86rem; font-weight: 600; color: #CBD5E1; margin-bottom: .4rem; }
        textarea, .input {
            width: 100%; padding: .85rem .95rem; border-radius: 9px;
            border: 1px solid var(--border); background: #050914; color: #F8FAFC;
            font-size: .88rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        textarea:focus, .input:focus, button:focus-visible, a:focus-visible {
            outline: 2px solid var(--cyan); outline-offset: 2px;
        }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
            padding: .78rem 1.2rem; border-radius: 9px; font-weight: 700; font-size: .92rem;
            border: 0; cursor: pointer; text-decoration: none; transition: opacity .15s ease;
        }
        .btn:disabled { opacity: .55; cursor: not-allowed; }
        .btn-primary { background: linear-gradient(135deg, var(--blue), var(--cyan)); color: #041024; }
        .btn-pix { background: linear-gradient(135deg, #059669, #10B981); color: #04120D; }
        .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
        .btn-outline:hover { border-color: var(--cyan); color: var(--cyan); }
        .actions-row { display: flex; flex-wrap: wrap; gap: .65rem; margin-top: .9rem; align-items: center; }
        .alert { border-radius: 10px; padding: .95rem 1.15rem; margin: 1rem 0; font-size: .92rem; display: none; }
        .alert.show { display: block; }
        .alert-ok { background: rgba(16, 185, 129, .13); border: 1px solid rgba(16, 185, 129, .45); color: #A7F3D0; }
        .alert-err { background: rgba(239, 68, 68, .13); border: 1px solid rgba(239, 68, 68, .45); color: #FCA5A5; }
        .alert-warn { background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .5); color: #FDE68A; }
        .result-box { display: none; margin-top: 1.1rem; border-radius: 12px; padding: 1.2rem; border: 1px solid var(--border); background: #070E20; }
        .result-box.show { display: block; }
        .result-valid { border-color: rgba(16, 185, 129, .55); background: rgba(16, 185, 129, .08); }
        .result-invalid { border-color: rgba(239, 68, 68, .55); background: rgba(239, 68, 68, .08); }
        .kv-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .75rem; margin-top: .85rem; }
        .kv { background: rgba(6, 11, 25, .78); border: 1px solid var(--border); border-radius: 9px; padding: .7rem .85rem; }
        .kv-label { font-size: .74rem; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .kv-val { font-size: .92rem; font-weight: 700; color: #F8FAFC; margin-top: .2rem; word-break: break-all; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .b2b-cta {
            background: linear-gradient(135deg, rgba(0, 82, 255, .14), rgba(16, 185, 129, .1));
            border: 1px solid rgba(0, 240, 255, .38);
            border-radius: 14px; padding: 1.4rem; margin-top: 1.25rem;
        }
        .b2b-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: .85rem; margin-top: 1rem; }
        .b2b-item { background: rgba(6, 11, 25, .72); border: 1px solid var(--border); border-radius: 10px; padding: .95rem; }
        code { color: var(--cyan); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .86rem; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <span class="badge-top">🔐 Auditoria Criptográfica Gratuita · Zero-DB &amp; Zero-PII (LGPD)</span>
    <h1>Verificador Público de Autenticidade ECDSA (Oráculo Grid402)</h1>
    <p class="lead">
        Recebeu um <strong>Dossiê 360º KYB em PDF</strong> ou payload JSON assinado pelo Grid402? Valide em milissegundos a integridade matemática dos dados contra a chave pública oficial <code>ECDSA secp256k1</code> — sem cadastro e sem armazenar nenhum documento no servidor.
    </p>

    <?php if ($cleanHash !== ''): ?>
    <section id="qr-trace-card" class="qr-trace-card" aria-labelledby="qr-trace-title">
        <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.07em;color:var(--cyan);font-weight:700;">Rastreio de QR Code do Oráculo Grid402</div>
        <h2 id="qr-trace-title" style="margin:.25rem 0 .5rem;font-size:1.22rem;color:#F8FAFC;">
            Hash detectado no QR Code: <code>0x<?php echo htmlspecialchars($cleanHash, ENT_QUOTES, 'UTF-8'); ?>...</code>
        </h2>
        <p style="margin:0 0 .65rem;color:#CBD5E1;font-size:.93rem;">
            Por política estrita <strong>Zero-DB / Zero-PII</strong>, o Grid402 nunca grava dossiês PDF, CNPJs ou tabelas de hashes de terceiros em banco de dados no servidor. O QR Code do PDF contém o prefixo do digest SHA-256 original para impedir substituição silenciosa de arquivo.
        </p>
        <p style="margin:0;color:var(--muted);font-size:.88rem;">
            Carteira signatária oficial (Base Mainnet): <code><?php echo htmlspecialchars($oracleWallet, ENT_QUOTES, 'UTF-8'); ?></code>.
            Para concluir a auditoria criptográfica completa, cole ou envie abaixo o arquivo <code>.json</code> assinado entregue com o PDF — conferiremos automaticamente a assinatura ECDSA e se <code>_oracle_proof.data_hash</code> corresponde a <code>0x<?php echo htmlspecialchars($cleanHash, ENT_QUOTES, 'UTF-8'); ?>...</code>.
        </p>
    </section>
    <?php endif; ?>

    <section class="zerodb-strip" aria-label="Invariante Zero-DB e Zero-PII">
        <strong>Política Zero-DB / Zero-PII (LGPD Art. 1º):</strong>
        A verificação em <code>POST /api/v1/verify</code> ocorre 100% em memória RAM. Nenhum arquivo <code>.json</code> enviado ou colado aqui é gravado em disco, cache ou log de analytics.
    </section>

    <section class="card card-highlight" aria-labelledby="verify-form-title">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;margin-bottom:.85rem;">
            <h2 id="verify-form-title" style="margin:0;font-size:1.15rem;">Auditar JSON Assinado (_oracle_proof)</h2>
            <button type="button" id="btn-load-official-sample" class="btn btn-outline" style="padding:.55rem .95rem;font-size:.85rem;border-color:rgba(0,240,255,.5);color:var(--cyan);">
                🧪 Testar com Amostra Oficial Assinada
            </button>
        </div>

        <div style="margin-bottom:.85rem;">
            <label for="verify-file-input">Enviar arquivo <code>.json</code> assinado (máx. 64 KB) ou colar o conteúdo abaixo:</label>
            <input type="file" id="verify-file-input" accept=".json,application/json,text/plain" class="input" style="padding:.55rem .75rem;" />
        </div>

        <form id="verify-form" novalidate>
            <label for="verify-json-input">Conteúdo JSON completo (com o objeto <code>_oracle_proof</code>):</label>
            <textarea id="verify-json-input" rows="9" placeholder='{"cnpj_raw":"00000000000191", ... "_oracle_proof":{"oracle_address":"0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90", "data_hash":"0x...", "signature":"0x..."}}'></textarea>

            <div class="actions-row">
                <button type="submit" id="btn-verify-submit" class="btn btn-primary">🔐 Validar Assinatura ECDSA</button>
                <button type="button" id="btn-verify-clear" class="btn btn-outline">Limpar</button>
                <span style="font-size:.8rem;color:var(--muted);">Limite máximo por envio: 64 KB · Custo: R$ 0,00 (gratuito)</span>
            </div>
        </form>

        <div id="verify-error-alert" class="alert alert-err" role="alert"></div>
        <div id="hash-mismatch-warning" class="alert alert-warn" role="alert"></div>

        <div id="verify-result-box" class="result-box" aria-live="polite">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;">
                <strong id="verify-result-title" style="font-size:1.12rem;"></strong>
                <span id="verify-result-badge" style="font-size:.8rem;font-weight:700;padding:.22rem .65rem;border-radius:999px;"></span>
            </div>
            <p id="verify-result-desc" style="margin:.45rem 0 0;font-size:.9rem;color:#CBD5E1;"></p>
            <div id="verify-hash-match-note" style="display:none;margin-top:.65rem;padding:.55rem .8rem;border-radius:8px;background:rgba(16,185,129,.14);border:1px solid rgba(16,185,129,.45);color:#A7F3D0;font-size:.86rem;"></div>
            <div id="verify-result-kv" class="kv-grid"></div>
        </div>
    </section>

    <section class="b2b-cta" aria-labelledby="b2b-cta-title">
        <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.07em;color:var(--cyan);font-weight:700;">Precisa auditar fornecedores ou clientes da sua empresa?</div>
        <h2 id="b2b-cta-title" style="margin:.25rem 0 .4rem;font-size:1.22rem;">Emita seus próprios Dossiês KYB com Prova Criptográfica via Pix</h2>
        <p style="margin:0;color:#CBD5E1;font-size:.92rem;">
            Sem mensalidade e sem cadastro: consulte Receita Federal, Simples/MEI e Sanções CGU (CEIS/CNEP) em segundos ou peça para o fornecedor enviar o dossiê dele pronto.
        </p>
        <div class="b2b-grid">
            <div class="b2b-item">
                <strong style="color:#34D399;display:block;margin-bottom:.25rem;">Dossiê Individual (Micro Pix)</strong>
                <p style="margin:0 0 .75rem;font-size:.85rem;color:var(--muted);">5 dossiês 360º com PDF oficial e JSON assinado por <strong>R$ 4,90</strong> (ou peça direto ao fornecedor).</p>
                <a href="/dossie-kyb" class="btn btn-pix" style="width:100%;">Emitir ou Solicitar Dossiê →</a>
            </div>
            <div class="b2b-item">
                <strong style="color:var(--cyan);display:block;margin-bottom:.25rem;">Enriquecimento em Lote CSV</strong>
                <p style="margin:0 0 .75rem;font-size:.85rem;color:var(--muted);">Audite até <strong>500 CNPJs</strong> de uma vez no navegador com exportação Excel/CSV, PDF e n8n.</p>
                <a href="/lote-cnpj" class="btn btn-outline" style="width:100%;">Abrir Lote CNPJ (CSV) →</a>
            </div>
            <div class="b2b-item">
                <strong style="color:#F8FAFC;display:block;margin-bottom:.25rem;">Session Pass &amp; API Recorrente</strong>
                <p style="margin:0 0 .75rem;font-size:.85rem;color:var(--muted);">Planos Pix/Cartão/USDC para automações n8n, Python, Node e servidores MCP.</p>
                <a href="/pass?lang=pt" class="btn btn-outline" style="width:100%;">Ver Planos no /pass →</a>
            </div>
        </div>
    </section>

    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_verificar',
        'links' => [
            ['href' => '/dossie-kyb', 'label' => 'Gerador de Dossiê 360º KYB (Pix R$ 4,90)', 'type' => 'guide'],
            ['href' => '/trust', 'label' => 'Trust Center & Governança', 'type' => 'guide'],
            ['href' => '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil', 'label' => 'Guia: KYB de Fornecedores no Brasil', 'type' => 'guide'],
        ],
    ]); ?>
    <?php echo grid402_render_legal_footer(); ?>
</main>

<script id="g402-official-sample" type="application/json"><?php echo $samplePayloadJson; ?></script>
<script>
(function () {
    const MAX_PAYLOAD_BYTES = 65536;
    const EXPECTED_QR_HASH = <?php echo json_encode($cleanHash, JSON_UNESCAPED_SLASHES); ?>;
    const OFFICIAL_WALLET = <?php echo json_encode($oracleWallet, JSON_UNESCAPED_SLASHES); ?>;
    const $ = (id) => document.getElementById(id);

    function showError(msg) {
        const el = $('verify-error-alert');
        if (!el) return;
        if (!msg) {
            el.className = 'alert alert-err';
            el.textContent = '';
            return;
        }
        el.className = 'alert alert-err show';
        el.textContent = msg;
    }

    function showHashWarning(msg) {
        const el = $('hash-mismatch-warning');
        if (!el) return;
        if (!msg) {
            el.className = 'alert alert-warn';
            el.textContent = '';
            return;
        }
        el.className = 'alert alert-warn show';
        el.textContent = msg;
    }

    function setKvGrid(items) {
        const container = $('verify-result-kv');
        if (!container) return;
        container.textContent = '';
        for (let i = 0; i < items.length; i++) {
            const box = document.createElement('div');
            box.className = 'kv';
            const lbl = document.createElement('div');
            lbl.className = 'kv-label';
            lbl.textContent = String(items[i][0] || '');
            const val = document.createElement('div');
            val.className = 'kv-val';
            val.textContent = String(items[i][1] || '—');
            box.appendChild(lbl);
            box.appendChild(val);
            container.appendChild(box);
        }
    }

    function normalizeHex(val) {
        return String(val || '').trim().toLowerCase().replace(/^0x/, '');
    }

    async function verifyRawJson(rawText) {
        showError('');
        showHashWarning('');
        const matchNote = $('verify-hash-match-note');
        if (matchNote) {
            matchNote.style.display = 'none';
            matchNote.textContent = '';
        }
        const resBox = $('verify-result-box');
        if (resBox) resBox.className = 'result-box';

        const trimmed = String(rawText || '').trim();
        if (!trimmed) {
            showError('Cole o JSON assinado ou selecione um arquivo .json para validar.');
            return;
        }

        const byteLen = new Blob([trimmed]).size;
        if (byteLen > MAX_PAYLOAD_BYTES) {
            showError('O JSON informado possui ' + byteLen + ' bytes e excede o limite máximo de 64 KB (65.536 bytes) aceito por /api/v1/verify.');
            return;
        }

        let parsedInput;
        try {
            parsedInput = JSON.parse(trimmed);
            if (!parsedInput || typeof parsedInput !== 'object' || Array.isArray(parsedInput)) {
                throw new Error('Raiz deve ser um objeto JSON');
            }
        } catch (_) {
            showError('JSON inválido. Verifique se o conteúdo completo foi colado sem cortes.');
            return;
        }

        const btn = $('btn-verify-submit');
        const origText = btn ? btn.textContent : '';
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Validando assinatura...';
        }

        try {
            const resp = await fetch('/api/v1/verify', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: trimmed,
                cache: 'no-store'
            });
            const data = await resp.json().catch(() => null);
            if (!data || typeof data !== 'object') {
                showError('Resposta inesperada do motor de verificação (HTTP ' + resp.status + ').');
                return;
            }

            const isValid = data.valid === true && data.status === 'AUTHENTIC_ORACLE_DATA';
            const proofObj = (parsedInput._oracle_proof && typeof parsedInput._oracle_proof === 'object') ? parsedInput._oracle_proof : {};
            const proofDataHashRaw = String(proofObj.data_hash || data.expected_hash || '');
            const proofDataHashNorm = normalizeHex(proofDataHashRaw);

            // Checagem cruzada obrigatória contra ?hash= do QR Code (anti-substituição de PDF/JSON)
            let qrHashMatched = null;
            if (EXPECTED_QR_HASH) {
                if (!proofDataHashNorm || !proofDataHashNorm.startsWith(EXPECTED_QR_HASH)) {
                    qrHashMatched = false;
                    showHashWarning(
                        '⚠️ ALERTA DE DIVERGÊNCIA COM O QR CODE: O _oracle_proof.data_hash deste JSON ('
                        + (proofDataHashRaw || 'ausente')
                        + ') NÃO corresponde ao hash 0x' + EXPECTED_QR_HASH
                        + ' do QR Code escaneado. Mesmo que o JSON possua assinatura válida de outro dossiê, ele não pertence ao PDF consultado.'
                    );
                } else {
                    qrHashMatched = true;
                }
            }

            if (resBox) {
                resBox.className = 'result-box show ' + (isValid ? 'result-valid' : 'result-invalid');
            }
            const titleEl = $('verify-result-title');
            const badgeEl = $('verify-result-badge');
            const descEl = $('verify-result-desc');

            if (isValid) {
                if (titleEl) titleEl.textContent = '✓ Assinatura Autêntica — Dados Íntegros (AUTHENTIC_ORACLE_DATA)';
                if (badgeEl) {
                    badgeEl.textContent = data.sandbox ? 'SANDBOX / AMOSTRA' : 'MAINNET VERIFIED';
                    badgeEl.style.background = data.sandbox ? 'rgba(245,158,11,.2)' : 'rgba(16,185,129,.22)';
                    badgeEl.style.color = data.sandbox ? '#FDE68A' : '#6EE7B7';
                }
                if (descEl) {
                    descEl.textContent = data.sandbox
                        ? 'A prova criptográfica ECDSA secp256k1 é matematicamente válida para esta amostra demonstrativa (modo sandbox).'
                        : 'Os dados canônicos deste JSON batem 100% com o digest SHA-256 assinado pelo Oráculo Grid402, sem sinais de adulteração.';
                }
                if (qrHashMatched === true && matchNote) {
                    matchNote.textContent = '✓ Vínculo com o QR Code confirmado: _oracle_proof.data_hash corresponde exatamente ao prefixo 0x' + EXPECTED_QR_HASH + '.';
                    matchNote.style.display = 'block';
                }
            } else {
                if (titleEl) titleEl.textContent = '✕ Falha na Verificação Criptográfica (' + String(data.status || data.error || 'VERIFICATION_FAILED') + ')';
                if (badgeEl) {
                    badgeEl.textContent = String(data.error || 'INVÁLIDO / ADULTERADO');
                    badgeEl.style.background = 'rgba(239,68,68,.22)';
                    badgeEl.style.color = '#FCA5A5';
                }
                if (descEl) {
                    descEl.textContent = 'Motivo: ' + String(data.error || data.message || 'Assinatura incompatível ou conteúdo adulterado após a emissão.');
                }
            }

            const tsIso = data.timestamp ? new Date(Number(data.timestamp) * 1000).toISOString() : '—';
            setKvGrid([
                ['Status da Auditoria', String(data.status || 'VERIFICATION_FAILED')],
                ['Carteira Oráculo', String(data.oracle_address || proofObj.oracle_address || OFFICIAL_WALLET)],
                ['Data Hash (SHA-256)', proofDataHashRaw || '—'],
                ['Timestamp Emissão (UTC)', tsIso],
                ['Modo Assinatura', data.sandbox ? 'Sandbox / Amostra' : (isValid ? 'Produção (Mainnet)' : '—')],
                ['Tempo OpenSSL C', (data.verification_time_ms !== undefined ? data.verification_time_ms + ' ms' : '—')]
            ]);

            try {
                if (window.grid402Track) {
                    window.grid402Track('oracle_verify_checked', {
                        valid: isValid,
                        qr_hash_present: !!EXPECTED_QR_HASH,
                        qr_hash_matched: qrHashMatched
                    });
                }
            } catch (_) {}
        } catch (_) {
            showError('Erro de conexão ao consultar POST /api/v1/verify. Tente novamente.');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = origText;
            }
        }
    }

    if ($('verify-file-input')) {
        $('verify-file-input').addEventListener('change', (e) => {
            const file = e.target.files && e.target.files[0];
            if (!file) return;
            if (file.size > MAX_PAYLOAD_BYTES) {
                showError('O arquivo selecionado (' + file.size + ' bytes) ultrapassa o limite máximo de 64 KB.');
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                const content = String(reader.result || '');
                if ($('verify-json-input')) $('verify-json-input').value = content;
                verifyRawJson(content);
            };
            reader.readAsText(file, 'UTF-8');
        });
    }

    if ($('verify-form')) {
        $('verify-form').addEventListener('submit', (e) => {
            e.preventDefault();
            verifyRawJson($('verify-json-input') ? $('verify-json-input').value : '');
        });
    }

    if ($('btn-load-official-sample')) {
        $('btn-load-official-sample').addEventListener('click', () => {
            const el = $('g402-official-sample');
            if (!el) return;
            let formatted = el.textContent || '';
            try {
                formatted = JSON.stringify(JSON.parse(formatted), null, 2);
            } catch (_) {}
            if ($('verify-json-input')) $('verify-json-input').value = formatted;
            verifyRawJson(formatted);
        });
    }

    if ($('btn-verify-clear')) {
        $('btn-verify-clear').addEventListener('click', () => {
            if ($('verify-json-input')) $('verify-json-input').value = '';
            if ($('verify-file-input')) $('verify-file-input').value = '';
            showError('');
            showHashWarning('');
            const matchNote = $('verify-hash-match-note');
            if (matchNote) {
                matchNote.style.display = 'none';
                matchNote.textContent = '';
            }
            if ($('verify-result-box')) $('verify-result-box').className = 'result-box';
        });
    }
})();
</script>
</body>
</html>
