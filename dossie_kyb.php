<?php
/**
 * Grid402 // Gerador Web Self-Service de Dossiê 360º KYB com PDF (/dossie-kyb)
 *
 * Interface 100% SSR em PT-BR para consulta corporativa de CNPJ:
 * - Prévia grátis real via HTTP 402 (/api/v1/dossier)
 * - Checkout Pix inline R$ 12 (Starter Pass = 400 créditos = 40 dossiês) via Mercado Pago
 * - Suporte a token pass_g402_... existente com persistência em localStorage
 * - Relatório visual completo (Classificação Determinística de Regras, Receita Federal, Simples/MEI, CGU CEIS/CNEP, _oracle_proof)
 * - Exportação para PDF via folha @media print A4 de alto contraste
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
    grid402_record_page_visit('/dossie-kyb', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$isSandboxMp = grid402_mp_is_sandbox();
$mpConfigured = $isSandboxMp || (grid402_mp_access_token() !== '');
$rapidApiKybUrl = 'https://rapidapi.com/oliveiratc/api/brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api';
$initialCnpj = preg_replace('/\D/', '', (string) ($_GET['cnpj'] ?? ''));
$isSolicitarMode = (trim((string) ($_GET['solicitar'] ?? '')) === '1');
$rawSolicitante = (string) ($_GET['solicitante'] ?? '');
$cleanSolicitante = strip_tags($rawSolicitante);
$cleanSolicitante = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $cleanSolicitante) ?? '';
// Remove esquemas/pseudo-URIs perigosos (http, https, ftp, javascript, data, vbscript, file), prefixos www. e dominios/encurtadores nus
$cleanSolicitante = preg_replace('#\b(?:https?|ftp|javascript|data|vbscript|file)\s*:\S*#iu', '', $cleanSolicitante) ?? '';
$cleanSolicitante = preg_replace('#\bwww\.[a-z0-9-]+(?:\.[a-z0-9-]+)*(?:/\S*)?#iu', '', $cleanSolicitante) ?? '';
$cleanSolicitante = preg_replace('#\b(?:[a-z0-9-]+\.)+(?:com|net|org|br|io|co|ly|me|app|dev|xyz|info|biz|top|site|online|link|click|club|shop|store|vip|tk|ml|ga|cf|gq|gg|to|cc|tv|ai|uk|us|de|fr|es|pt|gov|edu|mil)(?:\.[a-z]{2,3})?(?:[/?\#]\S*)?#iu', '', $cleanSolicitante) ?? '';
$cleanSolicitante = preg_replace('#\b[a-z0-9-]{1,63}(?:\.[a-z0-9-]{1,63})*\.[a-z]{2,24}(?::\d{1,5})?/\S*#iu', '', $cleanSolicitante) ?? '';
$cleanSolicitante = trim((string) preg_replace('/\s+/u', ' ', $cleanSolicitante));
if (function_exists('mb_substr')) {
    $cleanSolicitante = mb_substr($cleanSolicitante, 0, 80, 'UTF-8');
} else {
    $cleanSolicitante = substr($cleanSolicitante, 0, 80);
}
$cleanSolicitante = trim($cleanSolicitante);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerar Dossiê 360º KYB de CNPJ com Pix e PDF | Grid402</title>
    <meta name="description" content="Consulte CNPJ na Receita Federal, Simples/MEI e sanções CGU (CEIS/CNEP) com veredito de risco e PDF assinado. Pague no Pix a partir de R$ 4,90.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/dossie-kyb', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Gerar Dossiê 360º KYB de CNPJ com Pix e PDF | Grid402',
    'description' => 'Consulte CNPJ na Receita Federal, Simples/MEI e sanções CGU (CEIS/CNEP) com veredito de risco e PDF assinado. Pague no Pix a partir de R$ 4,90.',
    'path' => '/dossie-kyb',
    'card' => 'dossie-kyb',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Gerador de Dossiê 360º KYB de CNPJ",
      "url": "https://grid402.online/dossie-kyb",
      "applicationCategory": "BusinessApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Gerador self-service de Dossiê 360º KYB de empresas brasileiras (Receita Federal, Simples Nacional/MEI, Sanções CGU CEIS/CNEP e Classificação Determinística de Regras) com exportação PDF e pagamento via Pix sem mensalidade.",
      "offers": {
        "@type": "AggregateOffer",
        "lowPrice": "4.90",
        "highPrice": "12.00",
        "offerCount": "2",
        "priceCurrency": "BRL",
        "availability": "https://schema.org/InStock",
        "url": "https://grid402.online/pass?tier=starter&method=pix"
      }
    }
    </script>
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "BreadcrumbList",
      "itemListElement": [
        { "@type": "ListItem", "position": 1, "name": "Início", "item": "https://grid402.online/" },
        { "@type": "ListItem", "position": 2, "name": "Catálogo", "item": "https://grid402.online/catalog" },
        { "@type": "ListItem", "position": 3, "name": "Dossiê 360º KYB", "item": "https://grid402.online/dossie-kyb" }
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
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            line-height: 1.6;
        }
        .wrap { max-width: 1020px; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        .badge-top {
            display: inline-flex; align-items: center; gap: .45rem;
            background: rgba(16, 185, 129, .12); color: #34D399;
            border: 1px solid rgba(16, 185, 129, .35);
            border-radius: 999px; padding: .28rem .8rem; font-size: .8rem; font-weight: 700;
            margin-bottom: .9rem;
        }
        h1 {
            font-family: 'Space Grotesk', system-ui, sans-serif;
            font-size: clamp(1.75rem, 4.2vw, 2.45rem);
            line-height: 1.15; letter-spacing: -.03em; margin: 0 0 .75rem;
        }
        .lead { color: var(--muted); font-size: 1.03rem; max-width: 780px; margin: 0 0 1.5rem; }
        .card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 14px; padding: 1.5rem; margin-bottom: 1.25rem;
        }
        .card-highlight { border-color: rgba(0, 240, 255, .45); box-shadow: 0 10px 30px rgba(0, 82, 255, .15); }
        .form-grid { display: grid; grid-template-columns: 1fr auto; gap: .75rem; align-items: end; }
        @media (max-width: 680px) { .form-grid { grid-template-columns: 1fr; } }
        label { display: block; font-size: .85rem; font-weight: 600; color: #CBD5E1; margin-bottom: .35rem; }
        .input {
            width: 100%; padding: .82rem 1rem; border-radius: 9px;
            border: 1px solid var(--border); background: #050914; color: #fff;
            font-size: 1rem; font-family: 'JetBrains Mono', monospace;
        }
        .input:focus { outline: 2px solid var(--cyan); border-color: var(--cyan); }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
            padding: .82rem 1.25rem; border-radius: 9px; font-weight: 700; font-size: .95rem;
            border: none; cursor: pointer; text-decoration: none; transition: opacity .15s, transform .15s;
        }
        .btn:hover:not(:disabled) { opacity: .94; transform: translateY(-1px); }
        .btn:disabled { opacity: .55; cursor: not-allowed; }
        .btn-pix { background: linear-gradient(135deg, #059669, #10B981); color: #04120D; }
        .btn-primary { background: linear-gradient(135deg, var(--blue), var(--cyan)); color: #041024; }
        .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
        .btn-outline:hover { border-color: var(--cyan); color: var(--cyan); }
        .quick-samples { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; align-items: center; font-size: .82rem; color: var(--muted); }
        .chip {
            background: rgba(255,255,255,.04); border: 1px solid var(--border);
            color: #CBD5E1; border-radius: 999px; padding: .24rem .65rem;
            font-size: .78rem; font-family: 'JetBrains Mono', monospace; cursor: pointer;
        }
        .chip:hover { border-color: var(--cyan); color: var(--cyan); }
        .alert { border-radius: 10px; padding: .9rem 1.1rem; margin: 1rem 0; font-size: .92rem; display: none; }
        .alert.show { display: block; }
        .alert-err { background: rgba(239, 68, 68, .12); border: 1px solid rgba(239, 68, 68, .4); color: #FCA5A5; }
        .alert-ok { background: rgba(16, 185, 129, .12); border: 1px solid rgba(16, 185, 129, .4); color: #6EE7B7; }
        .two-col { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.25rem; margin-top: 1rem; }
        .preview-box { display: none; }
        .preview-box.show { display: block; }
        .kv-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .85rem; margin-top: .85rem; }
        .kv { background: #070D1F; border: 1px solid var(--border); border-radius: 9px; padding: .75rem .9rem; }
        .kv-label { font-size: .74rem; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .kv-val { font-size: .98rem; font-weight: 700; color: #fff; margin-top: .2rem; word-break: break-word; }
        .locked-pill {
            display: inline-block; font-size: .78rem; font-family: 'JetBrains Mono', monospace;
            background: rgba(245, 158, 11, .1); border: 1px solid rgba(245, 158, 11, .35);
            color: #FCD34D; border-radius: 6px; padding: .2rem .55rem; margin: .2rem .3rem .2rem 0;
        }
        .pix-panel { display: none; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border); }
        .pix-panel.show { display: block; }
        .pix-flex { display: flex; gap: 1.25rem; flex-wrap: wrap; align-items: center; }
        .qr-frame { background: #fff; padding: .55rem; border-radius: 10px; width: 205px; height: 205px; display: flex; align-items: center; justify-content: center; }
        .qr-frame img { max-width: 100%; max-height: 100%; display: block; }
        .g402-clickwrap-box { transition: border-color .2s ease, box-shadow .2s ease, background .2s ease; }
        .g402-clickwrap-box.clickwrap-ok { border-color: rgba(16, 185, 129, .7) !important; background: rgba(6, 78, 59, .38) !important; }
        .g402-clickwrap-box.clickwrap-warn { border-color: #F59E0B !important; box-shadow: 0 0 0 3px rgba(245, 158, 11, .25); background: rgba(120, 53, 15, .42) !important; }
        .report-wrap { display: none; }
        .report-wrap.show { display: block; }
        .verdict-banner {
            border-radius: 12px; padding: 1.25rem 1.4rem; margin-bottom: 1.25rem;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;
        }
        .verdict-APPROVED { background: rgba(16, 185, 129, .14); border: 1px solid rgba(16, 185, 129, .5); }
        .verdict-FLAGGED { background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .5); }
        .verdict-REJECTED { background: rgba(239, 68, 68, .14); border: 1px solid rgba(239, 68, 68, .5); }
        .score-circle {
            font-family: 'Space Grotesk', sans-serif; font-size: 2rem; font-weight: 800;
            padding: .45rem 1rem; border-radius: 12px; background: rgba(0, 0, 0, .28);
        }
        .section-h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.15rem; color: var(--cyan); margin: 1.5rem 0 .65rem; border-bottom: 1px solid var(--border); padding-bottom: .35rem; }
        .proof-code { font-family: 'JetBrains Mono', monospace; font-size: .78rem; color: #CBD5E1; word-break: break-all; background: #050914; border: 1px solid var(--border); border-radius: 8px; padding: .85rem; }
        .trust-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .85rem; margin-top: 2rem; }
        .trust-item { background: var(--surface); border: 1px solid var(--border); border-radius: 10px; padding: 1rem; font-size: .88rem; color: var(--muted); }
        .trust-item strong { color: #fff; display: block; margin-bottom: .25rem; }
        .print-only-header { display: none; }
        .seo-crosslinks { margin-top: 2.25rem; padding-top: 1.25rem; border-top: 1px solid var(--border); font-size: .88rem; color: var(--muted); }
        .seo-crosslinks a { color: var(--cyan); margin-right: 1rem; text-decoration: none; }
        .seo-crosslinks a:hover { text-decoration: underline; }
        .sub-cta-card {
            background: linear-gradient(135deg, rgba(0, 82, 255, .14), rgba(0, 240, 255, .07));
            border: 1px solid rgba(0, 240, 255, .38);
            border-radius: 14px;
            padding: 1.35rem 1.5rem;
            margin-bottom: 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.15rem;
        }
        .sub-cta-plans {
            display: flex;
            flex-wrap: wrap;
            gap: .65rem;
            margin-top: .75rem;
        }
        .sub-plan-pill {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            background: rgba(6, 11, 25, .72);
            border: 1px solid rgba(0, 240, 255, .28);
            border-radius: 9px;
            padding: .45rem .8rem;
            font-size: .84rem;
            color: #E2E8F0;
        }
        .sub-plan-pill strong { color: var(--cyan); font-family: 'Space Grotesk', system-ui, sans-serif; }
        .pix-meta-strip { display: flex; align-items: center; justify-content: space-between; gap: .6rem; flex-wrap: wrap; padding: .48rem .72rem; border-radius: 8px; background: rgba(6, 11, 25, .72); border: 1px solid var(--border); margin-bottom: .75rem; font-size: .8rem; color: #CBD5E1; }
        .pix-live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 999px; background: #10B981; margin-right: .4rem; animation: kybPulse 1.6s infinite; vertical-align: middle; }
        @keyframes kybPulse { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.65); } 70% { box-shadow: 0 0 0 7px rgba(16,185,129,0); } 100% { box-shadow: 0 0 0 0 rgba(16,185,129,0); } }
        .pix-countdown-pill { font-family: 'JetBrains Mono', monospace; font-weight: 700; font-size: .78rem; color: #6EE7B7; background: rgba(16, 185, 129, .14); border: 1px solid rgba(16, 185, 129, .38); padding: .18rem .58rem; border-radius: 999px; }
        .pix-countdown-pill.warn { color: #FCD34D; background: rgba(245, 158, 11, .16); border-color: rgba(245, 158, 11, .45); }
        .pix-steps-mini { display: flex; gap: .45rem; flex-wrap: wrap; margin-top: .65rem; font-size: .76rem; color: var(--muted); }
        .pix-steps-mini span { background: rgba(15, 23, 42, .72); border: 1px solid rgba(148, 163, 184, .2); border-radius: 999px; padding: .2rem .55rem; }
        .sub-cta-card a:focus-visible { outline: 2px solid var(--cyan); outline-offset: 2px; }

        /* Folha de estilo dedicada para exportação PDF via navegador (@media print) */
        @media print {
            @page { size: A4 portrait; margin: 14mm; }
            body { background: #FFFFFF !important; color: #0F172A !important; font-size: 11pt; }
            .g402-nav-header, .no-print, #lookup-card, #preview-card, #unlock-grid, .trust-strip, .seo-crosslinks, .alert {
                display: none !important;
            }
            .wrap { max-width: 100% !important; padding: 0 !important; margin: 0 !important; }
            .print-only-header {
                display: flex !important; justify-content: space-between; align-items: center;
                border-bottom: 2px solid #0F172A; padding-bottom: 10px; margin-bottom: 16px;
            }
            .card {
                background: #FFFFFF !important; border: 1px solid #CBD5E1 !important;
                box-shadow: none !important; color: #0F172A !important; padding: 14px !important;
                page-break-inside: avoid;
            }
            .verdict-banner {
                border: 2px solid #0F172A !important; background: #F8FAFC !important; color: #0F172A !important;
            }
            .score-circle { background: #E2E8F0 !important; color: #0F172A !important; }
            .section-h2 { color: #0F172A !important; border-bottom-color: #94A3B8 !important; }
            .kv { background: #F8FAFC !important; border: 1px solid #CBD5E1 !important; }
            .kv-label { color: #475569 !important; }
            .kv-val { color: #0F172A !important; }
            .proof-code { background: #F1F5F9 !important; color: #0F172A !important; border-color: #94A3B8 !important; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '/dossie-kyb', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <div class="no-print">
        <span class="badge-top">🇧🇷 Consulta Oficial em Tempo Real · Zero Cadastro · Zero-PII (LGPD Art. 1º)</span>
        <h1>Gerador de Dossiê 360º KYB de CNPJ com PDF</h1>
        <p class="lead">
            Audite qualquer empresa brasileira em segundos: <strong>Receita Federal (CNPJ)</strong> + <strong>Simples Nacional / MEI</strong> + <strong>Sanções Federais CGU (CEIS/CNEP)</strong> + <strong>Veredito de Risco (APPROVED / FLAGGED / REJECTED)</strong> e assinatura criptográfica ECDSA.
            Confira a <strong>amostra demonstrativa (dados fictícios)</strong> abaixo e comece no Pix por <strong>R$ 4,90 (5 dossiês)</strong> ou <strong>R$ 12 (40 dossiês — R$ 0,30 cada)</strong>.
        </p>
    </div>

    <?php if ($isSolicitarMode): ?>
    <section id="solicitar-homologacao-banner" class="card no-print" role="region" aria-labelledby="solicitar-banner-title" style="border-color:rgba(16,185,129,.55);background:linear-gradient(135deg,rgba(16,185,129,.12),rgba(0,240,255,.07));">
        <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.07em;color:#34D399;font-weight:700;margin-bottom:.25rem;">
            Homologação Reversa · Link Compartilhado
        </div>
        <h2 id="solicitar-banner-title" style="margin:0 0 .45rem;font-size:1.2rem;color:#F8FAFC;">
            Solicitação de Homologação Cadastral (KYB)
        </h2>
        <?php if ($cleanSolicitante !== ''): ?>
        <p style="margin:0 0 .45rem;color:#E2E8F0;font-size:.94rem;">
            Solicitante informado: <strong><?php echo htmlspecialchars($cleanSolicitante, ENT_QUOTES, 'UTF-8'); ?></strong>
            <span style="display:block;font-size:.79rem;color:#FCD34D;margin-top:.2rem;">
                Aviso de segurança: o nome acima é um campo declarativo informado no link compartilhado (sem validação cadastral prévia).
            </span>
        </p>
        <?php else: ?>
        <p style="margin:0 0 .45rem;color:#CBD5E1;font-size:.86rem;">
            Você recebeu uma solicitação para emitir seu Dossiê 360º KYB oficial e enviá-lo ao solicitante.
        </p>
        <?php endif; ?>
        <p style="margin:0;color:#CBD5E1;font-size:.9rem;">
            Confira o CNPJ abaixo e clique em <strong>Gerar QR Code Pix (Micro — R$ 4,90 = 5 Dossiês)</strong> para baixar o PDF oficial com QR Code de autenticidade e o JSON assinado. Sem cadastro nem mensalidade.
        </p>
    </section>
    <?php endif; ?>

    <!-- Passo 1: Formulário de CNPJ + Amostra Demonstrativa Fictícia -->
    <section id="lookup-card" class="card card-highlight no-print" aria-labelledby="titulo-busca">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.65rem;margin-bottom:.85rem;">
            <h2 id="titulo-busca" style="margin:0;font-size:1.15rem;">1. Informe o CNPJ ou abra a amostra demonstrativa (dados fictícios)</h2>
            <button type="button" id="btn-open-sample-dossier" class="btn btn-outline" style="padding:.52rem .95rem;font-size:.86rem;border-color:rgba(0,240,255,.5);color:var(--cyan);">👁️ Ver Amostra Demonstrativa (dados fictícios)</button>
        </div>
        <form id="cnpj-form" novalidate>
            <div class="form-grid">
                <div>
                    <label for="cnpj-input">CNPJ da empresa (14 dígitos)</label>
                    <input
                        id="cnpj-input"
                        name="cnpj"
                        type="text"
                        inputmode="numeric"
                        maxlength="18"
                        class="input"
                        placeholder="00.000.000/0001-91"
                        value="<?php echo htmlspecialchars($initialCnpj, ENT_QUOTES, 'UTF-8'); ?>"
                        autocomplete="off"
                        required
                    />
                </div>
                <div style="display:flex;gap:.55rem;flex-wrap:wrap;">
                    <button type="submit" id="btn-preview" class="btn btn-primary">🔍 Consultar CNPJ</button>
                    <button type="button" id="btn-direct-full" class="btn btn-pix" style="display:none;">⚡ Emitir Dossiê Completo</button>
                </div>
            </div>
        </form>
        <div class="quick-samples">
            <span>Exemplos rápidos:</span>
            <button type="button" class="chip" data-sample="00000000000191">Banco do Brasil (00.000.000/0001-91)</button>
            <button type="button" class="chip" data-sample="33000167000101">Petrobras (33.000.167/0001-01)</button>
            <button type="button" class="chip" data-sample="60701190000104">Itaú Unibanco (60.701.190/0001-04)</button>
        </div>
        <p style="margin:.7rem 0 0;font-size:.84rem;color:var(--muted);">
            Quer apenas conferir razão social e situação cadastral antes de gerar o dossiê? <a href="/api-cnpj" style="color:var(--cyan);">Consultar CNPJ de fornecedor</a>
        </p>
    </section>

    <div id="alert-box" class="alert" role="alert"></div>

    <!-- Prévia Grátis HTTP 402 -->
    <section id="preview-card" class="card preview-box no-print" aria-live="polite">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;">
            <strong style="font-size:1.08rem;color:var(--cyan);">Prévia Gratuita Confirmada (HTTP 402 Teaser)</strong>
            <span style="font-size:.82rem;color:var(--muted);">Custo do relatório completo: <strong>10 créditos</strong> (R$ 0,30 no Starter Pass)</span>
        </div>
        <div id="preview-kv" class="kv-grid"></div>
        <div style="margin-top:1rem;">
            <div style="font-size:.82rem;color:var(--muted);margin-bottom:.35rem;">Campos bloqueados liberados no Dossiê 360º Completo:</div>
            <div id="preview-locked"></div>
        </div>
    </section>

    <!-- Passo 2: Desbloquear via Pix (Micro R$ 4,90 ou Starter R$ 12) ou Session Pass existente -->
    <section id="unlock-grid" class="two-col no-print" aria-label="Opções de liberação do dossiê">
        <div class="card">
            <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.06em;color:#34D399;font-weight:700;">Sem cadastro · Liberação imediata via Pix</div>
            <h2 style="margin:.25rem 0 .45rem;font-size:1.2rem;">Escolha seu Pacote Pix</h2>
            <p style="color:var(--muted);font-size:.88rem;margin:0 0 .85rem;">
                Teste com <strong>R$ 4,90 (5 dossiês)</strong> ou leve o <strong>Starter por R$ 12,00 (40 dossiês — R$ 0,30 cada, 8x mais créditos)</strong>.
            </p>
            <div id="kyb-tier-selector" role="radiogroup" aria-label="Escolher pacote Pix" style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-bottom:.9rem;">
                <button type="button" id="btn-tier-micro" class="btn btn-outline kyb-tier-btn" data-tier="micro" style="flex-direction:column;align-items:flex-start;padding:.75rem;text-align:left;border-color:var(--border);">
                    <span style="font-size:.72rem;text-transform:uppercase;color:#94A3B8;">Entrada · Teste Rápido</span>
                    <strong style="font-size:1.08rem;color:#fff;">R$ 4,90</strong>
                    <span style="font-size:.78rem;color:#CBD5E1;">50 créditos · 5 dossiês (90d)</span>
                </button>
                <button type="button" id="btn-tier-starter" class="btn btn-outline kyb-tier-btn" data-tier="starter" style="flex-direction:column;align-items:flex-start;padding:.75rem;text-align:left;border-color:#10B981;background:rgba(16,185,129,.12);">
                    <span style="font-size:.72rem;text-transform:uppercase;color:#34D399;">Melhor Custo-Benefício</span>
                    <strong style="font-size:1.08rem;color:#fff;">R$ 12,00</strong>
                    <span style="font-size:.78rem;color:#E2E8F0;">400 créditos · 40 dossiês (R$ 0,30/un)</span>
                </button>
            </div>
            <?php if ($isSandboxMp): ?>
            <div style="font-size:.82rem;color:#FCD34D;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.35);border-radius:8px;padding:.55rem .75rem;margin-bottom:.85rem;">
                Modo Sandbox Mercado Pago ativo neste ambiente de homologação.
            </div>
            <?php elseif (!$mpConfigured): ?>
            <div id="kyb-mp-unavailable" style="font-size:.83rem;color:#FCA5A5;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.45);border-radius:8px;padding:.65rem .8rem;margin-bottom:.85rem;">
                Checkout BRL via Mercado Pago está temporariamente indisponível neste ambiente. Utilize <a href="/pass#multichain-web3" style="color:#00F0FF;">USDC Web3</a> ou <a href="<?php echo htmlspecialchars($rapidApiKybUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color:#00F0FF;">Cartão USD no RapidAPI</a>.
            </div>
            <?php endif; ?>
            <label for="pix-email">E-mail para recibo Pix (opcional)</label>
            <input type="email" id="pix-email" class="input" style="margin-bottom:.75rem;font-family:inherit;" placeholder="financeiro@suaempresa.com.br (opcional)" autocomplete="email" />
            <?php echo grid402_render_clickwrap_consent('kyb-clickwrap-consent', 'margin-bottom:.85rem;'); ?>
            <button type="button" id="btn-gen-pix" class="btn btn-pix" style="width:100%;" <?php echo !$mpConfigured ? 'disabled' : ''; ?>>⚡ Gerar QR Code Pix (Starter — R$ 12,00 = 40 Dossiês)</button>

            <div id="pix-panel" class="pix-panel" aria-live="polite">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.6rem;">
                    <strong id="pix-status-title" style="color:var(--cyan);">Escaneie o QR Code no app do seu banco</strong>
                    <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;">
                        <span id="kyb-pix-countdown" class="pix-countdown-pill">Expira em 30:00</span>
                        <span id="pix-status-badge" style="font-size:.78rem;padding:.2rem .6rem;border-radius:999px;background:rgba(245,158,11,.15);color:#FCD34D;border:1px solid rgba(245,158,11,.4);">Aguardando Pix...</span>
                    </div>
                </div>
                <div class="pix-meta-strip">
                    <span><span class="pix-live-dot" aria-hidden="true"></span>Verificando confirmação automaticamente a cada 2s</span>
                    <span style="color:#94A3B8;">Liberação imediata na mesma tela</span>
                </div>
                <div id="pix-qr-content" class="pix-flex">
                    <div class="qr-frame"><img id="pix-qr-img" src="" alt="QR Code Pix para Starter Pass Grid402" /></div>
                    <div style="flex:1;min-width:220px;">
                        <label for="pix-code">Pix Copia e Cola</label>
                        <input type="text" id="pix-code" class="input" readonly style="font-size:.8rem;margin-bottom:.55rem;" />
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            <button type="button" id="btn-copy-pix" class="btn btn-pix" style="flex:1;min-width:210px;padding:.65rem 1rem;font-size:.9rem;">📋 Copiar Código Pix (Copia e Cola)</button>
                            <button type="button" id="btn-verify-pix-now" class="btn btn-outline" style="padding:.62rem .9rem;font-size:.85rem;">🔄 Já paguei — Verificar agora</button>
                            <button type="button" id="btn-sandbox-approve" class="btn btn-primary" style="display:none;padding:.55rem .9rem;font-size:.85rem;">Aprovar Sandbox</button>
                        </div>
                        <div id="kyb-verify-feedback" style="font-size:.8rem;color:var(--muted);margin-top:.4rem;"></div>
                        <div class="pix-steps-mini">
                            <span>1. Copie ou escaneie</span>
                            <span>2. Pague no app do banco</span>
                            <span>3. Dossiê 360º abre automaticamente</span>
                        </div>
                        <p style="font-size:.8rem;color:var(--muted);margin:.55rem 0 0;">
                            Assim que o Pix for confirmado, seu token <code>pass_g402_...</code> é salvo automaticamente e o Dossiê completo aparece abaixo.
                        </p>
                    </div>
                </div>
                <div id="pix-approved-box" style="display:none;margin-top:.5rem;padding:.75rem .9rem;border-radius:10px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.4);color:#A7F3D0;font-size:.88rem;"></div>
            </div>
        </div>

        <div class="card">
            <div style="font-size:.76rem;text-transform:uppercase;letter-spacing:.06em;color:var(--cyan);font-weight:700;">Já possui créditos?</div>
            <h2 style="margin:.25rem 0 .4rem;font-size:1.2rem;">Usar Session Pass Existente</h2>
            <p style="color:var(--muted);font-size:.9rem;margin:0 0 .9rem;">
                Cole seu token <code>pass_g402_...</code> abaixo para emitir o Dossiê 360º instantaneamente (10 créditos por dossiê) e acompanhar seu saldo restante.
            </p>
            <label for="pass-token-input">Token Session Pass</label>
            <input type="text" id="pass-token-input" class="input" placeholder="pass_g402_..." autocomplete="off" style="margin-bottom:.75rem;font-size:.88rem;" />
            <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                <button type="button" id="btn-run-with-pass" class="btn btn-primary" style="flex:1;">📄 Emitir Dossiê Completo (10 cr)</button>
                <button type="button" id="btn-check-balance" class="btn btn-outline">Saldo</button>
            </div>
            <div id="pass-balance-info" style="margin-top:.75rem;font-size:.85rem;color:var(--muted);"></div>
            <p style="margin-top:1rem;font-size:.82rem;color:var(--muted);">
                Precisa de mais volume (1.200 ou 6.000 créditos) ou pagar com cartão/USDC? <a href="/pass?lang=pt" style="color:var(--cyan);">Ver planos no /pass →</a>
            </p>
        </div>
    </section>

    <section id="monthly-subscriptions-cta" class="sub-cta-card no-print" aria-labelledby="kyb-sub-cta-title">
        <div style="flex:1;min-width:260px;">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.07em;color:var(--cyan);font-weight:700;">Rotina recorrente de compliance ou onboarding B2B?</div>
            <h2 id="kyb-sub-cta-title" style="margin:.2rem 0 .35rem;font-size:1.18rem;font-family:'Space Grotesk',system-ui,sans-serif;">Assinatura Mensal com Renovação Automática de Créditos</h2>
            <p style="margin:0;font-size:.88rem;color:var(--muted);max-width:650px;">
                Reduza o custo por dossiê KYB com créditos renovados automaticamente todo mês via Mercado Pago (cancelamento simples, sem fidelidade):
            </p>
            <div class="sub-cta-plans">
                <span class="sub-plan-pill"><strong>Pro Mensal</strong> R$ 29/mês · 1.500 cr (até 150 dossiês)</span>
                <span class="sub-plan-pill"><strong>Fleet Mensal</strong> R$ 99/mês · 6.000 cr (até 600 dossiês)</span>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
            <a href="/pass#monthly-subscriptions" class="btn btn-primary" aria-label="Ver planos de assinatura mensal Pro e Fleet em /pass">Assinar Plano Mensal →</a>
            <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-outline" aria-label="Comprar créditos em dólar via cartão internacional Stripe">💳 Stripe USD ($5)</a>
        </div>
    </section>

    <section id="reverse-kyb-card" class="card no-print" aria-labelledby="reverse-kyb-title" style="border-color:rgba(0,240,255,.32);background:rgba(11,19,43,.92);">
        <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.07em;color:var(--cyan);font-weight:700;">Para Compras, Contabilidade, BPOs e Imobiliárias (B2B2B)</div>
        <h2 id="reverse-kyb-title" style="margin:.2rem 0 .35rem;font-size:1.16rem;">🔄 Pedir Dossiê ao Fornecedor (Homologação Reversa)</h2>
        <p style="margin:0 0 .9rem;font-size:.88rem;color:var(--muted);">
            Não quer pagar a consulta de cada novo parceiro? Gere um link direto para que o próprio fornecedor emita o Dossiê 360º KYB oficial dele via Pix (<strong>R$ 4,90</strong>) e envie o PDF autenticado para sua equipe.
        </p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.75rem;align-items:end;">
            <div>
                <label for="rev-supplier-cnpj">CNPJ do fornecedor (14 dígitos)</label>
                <input type="text" id="rev-supplier-cnpj" class="input" inputmode="numeric" maxlength="18" placeholder="00.000.000/0001-91" autocomplete="off" />
            </div>
            <div>
                <label for="rev-requester-name">Nome da sua empresa (opcional, até 80 caracteres)</label>
                <input type="text" id="rev-requester-name" class="input" maxlength="80" placeholder="Ex.: Construtora Horizonte Ltda" style="font-family:inherit;" autocomplete="organization" />
            </div>
            <div>
                <button type="button" id="btn-gen-reverse-link" class="btn btn-primary" style="width:100%;">🔗 Gerar Link e Convite</button>
            </div>
        </div>
        <div id="rev-error" style="display:none;margin-top:.65rem;color:#FCA5A5;font-size:.85rem;" role="alert"></div>
        <div id="rev-output" style="display:none;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border);">
            <div style="margin-bottom:.75rem;">
                <label for="rev-share-url">Link direto de Homologação Reversa (Zero-DB):</label>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                    <input type="text" id="rev-share-url" class="input" readonly style="flex:1;min-width:220px;font-size:.82rem;" />
                    <button type="button" id="btn-copy-rev-url" class="btn btn-outline">📋 Copiar Link</button>
                </div>
            </div>
            <div>
                <label for="rev-share-message">Mensagem pronta para WhatsApp ou E-mail (com aviso LGPD / opt-out):</label>
                <textarea id="rev-share-message" rows="5" class="input" readonly style="font-family:inherit;font-size:.85rem;line-height:1.5;"></textarea>
                <div style="display:flex;gap:.55rem;flex-wrap:wrap;margin-top:.55rem;align-items:center;">
                    <button type="button" id="btn-copy-rev-msg" class="btn btn-pix">💬 Copiar Mensagem Completa</button>
                    <span id="rev-copy-feedback" style="font-size:.82rem;color:#6EE7B7;"></span>
                </div>
            </div>
        </div>
    </section>

    <section class="card no-print" aria-label="Garantias Transparentes de Cobrança" style="border-color:rgba(16,185,129,.35);background:rgba(16,185,129,.06);">
        <div style="font-size:.82rem;text-transform:uppercase;letter-spacing:.06em;color:#34D399;font-weight:700;margin-bottom:.65rem;">Garantias Transparentes de Cobrança</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.85rem;font-size:.86rem;color:var(--muted);">
            <div><strong style="color:#F8FAFC;display:block;margin-bottom:.2rem;">Erro não cobra (estorno automático)</strong>Se a Receita ou CGU falhar (HTTP ≠ 200), seus 10 créditos são estornados na hora automaticamente.</div>
            <div><strong style="color:#F8FAFC;display:block;margin-bottom:.2rem;">Retentativa segura (300s)</strong>Integrações via API podem enviar <code>Idempotency-Key</code> para repetir chamadas por 5 minutos sem cobrança duplicada.</div>
            <div><strong style="color:#F8FAFC;display:block;margin-bottom:.2rem;">Leitura clara de créditos</strong><code>1 crédito = R$ 0,03</code> no Starter Pass; cada Dossiê 360º consome <code>10 créditos</code> (R$ 0,30) e 400 créditos rendem 40 dossiês ou 400 consultas padrão.</div>
        </div>
    </section>

    <!-- Passo 3: Relatório Visual Completo + Impressão PDF -->
    <article id="report-section" class="report-wrap" aria-live="polite">
        <div class="print-only-header">
            <div>
                <strong style="font-size:15pt;">Grid402 — Dossiê 360º KYB Corporativo</strong><br>
                <span id="print-demo-notice" style="display:none;color:#B45309;font-size:9.5pt;font-weight:700;">Amostra demonstrativa — dados fictícios (sem assinatura válida)</span>
                <span style="font-size:9pt;color:#475569;">Auditoria Verificável de Dados Públicos (Receita Federal · Simples/MEI · CGU CEIS/CNEP)</span>
            </div>
            <div style="text-align:right;font-size:9pt;color:#475569;">
                <div id="print-generated-at"></div>
                <div>https://grid402.online/dossie-kyb</div>
            </div>
        </div>

        <div class="no-print" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem;">
            <div id="credits-after-badge" style="font-size:.88rem;color:#6EE7B7;font-weight:600;"></div>
            <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                <button type="button" id="btn-download-pdf" class="btn btn-pix">⬇️ Baixar PDF Oficial (A4)</button>
                <button type="button" id="btn-print-pdf" class="btn btn-outline">🖨️ Imprimir (Navegador)</button>
                <button type="button" id="btn-download-json" class="btn btn-outline">⬇️ Baixar JSON Assinado</button>
            </div>
        </div>

        <div id="verdict-banner" class="verdict-banner verdict-APPROVED">
            <div>
                <div style="font-size:.78rem;text-transform:uppercase;letter-spacing:.08em;opacity:.85;font-weight:700;">Classificação Determinística de Regras (Pronta para IA)</div>
                <div id="verdict-label" style="font-family:'Space Grotesk',sans-serif;font-size:1.75rem;font-weight:800;line-height:1.2;">APPROVED</div>
                <div id="verdict-summary" style="font-size:.93rem;margin-top:.25rem;"></div>
            </div>
            <div style="text-align:center;">
                <div style="font-size:.74rem;text-transform:uppercase;letter-spacing:.06em;opacity:.85;">Score de Conformidade</div>
                <div id="verdict-score" class="score-circle">100/100</div>
            </div>
        </div>

        <div class="card">
            <h2 class="section-h2" style="margin-top:0;">1. Identidade Cadastral (Receita Federal — Zero-PII)</h2>
            <div id="report-cnpj-kv" class="kv-grid"></div>

            <h2 class="section-h2">2. Regime Tributário (Simples Nacional e MEI)</h2>
            <div id="report-simples-kv" class="kv-grid"></div>

            <h2 class="section-h2">3. Sanções Administrativas e Idoneidade (CGU + MTE — 5 Listas)</h2>
            <div id="report-sanctions-kv" class="kv-grid"></div>
            <div id="report-sanctions-list" style="margin-top:.75rem;"></div>

            <h2 class="section-h2">4. Verificação Criptográfica de Oráculo (_oracle_proof)</h2>
            <div id="report-proof-box" class="proof-code"></div>
            <p style="font-size:.8rem;color:var(--muted);margin:.6rem 0 0;">
                Este relatório processa exclusivamente registros públicos empresariais (LGPD Art. 1º / Lei 12.527/2011 — Zero-PII) e pode ser auditado offline via assinatura ECDSA secp256k1 em <code>POST https://grid402.online/api/v1/verify</code>. <strong>Limitações:</strong> não inclui QSA/CPF de sócios, certidões estaduais/municipais, protestos em cartório nem processos judiciais.
            </p>
        </div>
    </article>

    <section class="trust-strip no-print" aria-label="Garantias do Dossiê Grid402">
        <div class="trust-item">
            <strong>Fontes Oficiais Públicas</strong>
            Consolida Receita Federal, Simples/MEI e 5 listas (CGU + MTE Lista Suja) em chamada única de baixa latência.
        </div>
        <div class="trust-item">
            <strong>Assinatura ECDSA secp256k1</strong>
            Cada dossiê sai com digest SHA-256 e prova matemática auditável contra adulterações.
        </div>
        <div class="trust-item">
            <strong>Zero Mensalidade e Zero-PII</strong>
            Pague apenas pelos créditos usados via Pix. Não expõe CPF de sócios nem exige fidelidade.
        </div>
        <div class="trust-item">
            <strong>Pronto para API, n8n e IA</strong>
            O mesmo token <code>pass_g402_...</code> funciona na web, no n8n, em Python e no servidor MCP.
        </div>
    </section>

    <nav class="seo-crosslinks no-print" aria-label="Outras soluções em português">
        <strong>Guias Técnicos em PT-BR:</strong>
        <a href="/guias">Hub de Guias</a>
        <a href="/api-cnpj">API de Consulta CNPJ</a>
        <a href="/api-sancoes-cgu">API de Sanções CGU (CEIS/CNEP)</a>
        <a href="/api-dias-uteis-anbima">API de Dias Úteis ANBIMA</a>
        <a href="/pass?lang=pt">Planos Session Pass (Pix / USDC)</a>
    </nav>
    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_dossie_kyb',
        'links' => [
            ['href' => '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil', 'label' => 'Guia: Como fazer KYB no Brasil', 'type' => 'guide'],
            ['href' => '/api-dossie-kyb', 'label' => 'API Dossiê 360º KYB', 'type' => 'guide'],
            ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Comparativo API CNPJ sem Mensalidade', 'type' => 'comparison'],
        ],
    ]); ?>
    <?php echo grid402_render_legal_footer(); ?>
</main>

<script src="/assets/js/pass_storage.js?v=3.5.0"></script>
<script>
(function () {
    const STORAGE_KEY = 'grid402_active_pass_token';
    const IS_SOLICITAR_MODE = <?php echo $isSolicitarMode ? 'true' : 'false'; ?>;
    let selectedPixTier = 'starter';
    let lastDossierPayload = null;
    let currentOrderId = null;
    let pollInterval = null;

    const SAMPLE_REAL_DOSSIER = {
        is_sample_demo: true,
        cnpj: '00000000000000',
        verdict: {
            decision: 'APPROVED',
            score: 100,
            summary: 'DEMONSTRAÇÃO FICTÍCIA — Dados sintéticos apenas para visualização de layout. Não representa empresa real nem possui assinatura válida.'
        },
        cnpj_data: {
            cnpj: '00000000000000',
            razao_social: 'EMPRESA EXEMPLO DEMONSTRACAO LTDA (FICTICIA)',
            nome_fantasia: 'EXEMPLO DEMO',
            situacao_cadastral: 'ATIVA (EXEMPLO)',
            data_abertura: '2020-01-15',
            capital_social: 100000.00,
            cnae_fiscal: '6201501',
            cnae_fiscal_descricao: 'Desenvolvimento de programas de computador sob encomenda',
            logradouro: 'RUA EXEMPLO FICTICIO',
            numero: '100',
            bairro: 'CENTRO',
            municipio: 'SAO PAULO',
            uf: 'SP'
        },
        simples: {
            optante_simples: true,
            optante_mei: false,
            data_opcao_simples: '2020-01-15',
            data_exclusao_simples: '—'
        },
        sanctions: {
            has_sanctions: false,
            total_sanctions: 0,
            cadastros_consultados: ['CEIS', 'CNEP (CGU — exemplo fictício)'],
            sanctions: []
        },
        _meta: {
            source_authority: 'DEMONSTRAÇÃO FICTÍCIA ESTÁTICA (não é consulta oficial)',
            fetched_at: '2026-01-01T00:00:00Z'
        },
        _oracle_proof: {
            oracle_address: 'DEMONSTRACAO_SEM_CHAVE_APLICADA',
            algorithm: 'secp256k1-sha256 (ilustrativo)',
            data_hash: 'DEMONSTRACAO_FICTICIA_NAO_VALIDAVEL',
            signature: 'DEMONSTRACAO_FICTICIA_NAO_VALIDA_PARA_AUDITORIA'
        }
    };

    const $ = (id) => document.getElementById(id);

    function onlyDigits(v) { return String(v || '').replace(/\D/g, '').slice(0, 14); }
    function formatCnpj(v) {
        const d = onlyDigits(v);
        if (d.length <= 2) return d;
        if (d.length <= 5) return d.slice(0, 2) + '.' + d.slice(2);
        if (d.length <= 8) return d.slice(0, 2) + '.' + d.slice(2, 5) + '.' + d.slice(5);
        if (d.length <= 12) return d.slice(0, 2) + '.' + d.slice(2, 5) + '.' + d.slice(5, 8) + '/' + d.slice(8);
        return d.slice(0, 2) + '.' + d.slice(2, 5) + '.' + d.slice(5, 8) + '/' + d.slice(8, 12) + '-' + d.slice(12, 14);
    }

    function showAlert(msg, type = 'err') {
        const el = $('alert-box');
        el.className = 'alert show ' + (type === 'ok' ? 'alert-ok' : 'alert-err');
        el.textContent = msg;
    }
    function hideAlert() { $('alert-box').className = 'alert'; }

    function esc(s) {
        return String(s ?? '—')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderKv(containerId, items) {
        const el = $(containerId);
        el.innerHTML = items.map(([k, v]) =>
            '<div class="kv"><div class="kv-label">' + esc(k) + '</div><div class="kv-val">' + esc(v) + '</div></div>'
        ).join('');
    }

    function getActiveToken() {
        const typed = ($('pass-token-input').value || '').trim();
        if (typed) return typed;
        if (window.Grid402PassStorage) return window.Grid402PassStorage.load();
        try { return (localStorage.getItem(STORAGE_KEY) || localStorage.getItem('grid402_session_pass') || '').trim(); } catch (_) { return ''; }
    }

    function saveToken(token) {
        const clean = (token || '').trim();
        $('pass-token-input').value = clean;
        if (window.Grid402PassStorage && clean) {
            window.Grid402PassStorage.save(clean);
        } else {
            try { if (clean) localStorage.setItem(STORAGE_KEY, clean); } catch (_) {}
        }
        $('btn-direct-full').style.display = clean.startsWith('pass_g402_') ? 'inline-flex' : 'none';
    }

    function selectPixTier(tier) {
        selectedPixTier = (tier === 'micro') ? 'micro' : 'starter';
        document.querySelectorAll('.kyb-tier-btn').forEach((b) => {
            const active = b.getAttribute('data-tier') === selectedPixTier;
            b.style.borderColor = active ? '#10B981' : 'var(--border)';
            b.style.background = active ? 'rgba(16,185,129,.12)' : 'transparent';
        });
        const btn = $('btn-gen-pix');
        if (btn) {
            btn.textContent = selectedPixTier === 'micro'
                ? '⚡ Gerar QR Code Pix (Micro — R$ 4,90 = 5 Dossiês)'
                : '⚡ Gerar QR Code Pix (Starter — R$ 12,00 = 40 Dossiês)';
        }
    }

    function openRealSampleDossier() {
        hideAlert();
        lastDossierPayload = SAMPLE_REAL_DOSSIER;
        renderFullReport(SAMPLE_REAL_DOSSIER, null);
        $('credits-after-badge').textContent = '👁️ DEMONSTRAÇÃO FICTÍCIA (não é empresa real nem assinatura válida) — Teste o botão "Imprimir (Navegador)" ao lado ou consulte seu CNPJ real acima.';
    }

    async function loadPreview(cnpjDigits, options = {}) {
        try {
            if (window.grid402Track) {
                window.grid402Track('preview_cnpj_searched', { page: 'dossie_kyb' });
            } else if (window.umami) {
                window.umami.track('dossie_search_cnpj');
            }
        } catch (_) {}
        hideAlert();
        const activeTok = getActiveToken();
        if (!options.skipAutoFull && !IS_SOLICITAR_MODE && activeTok && activeTok.startsWith('pass_g402_')) {
            await fetchFullDossier(cnpjDigits, activeTok);
            return;
        }
        try {
            let previewData = null;
            let previewRateLimited = false;
            const prevRes = await fetch('/api/v1/tools/cnpj-preview', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ cnpj: cnpjDigits }),
                credentials: 'omit',
                cache: 'no-store'
            });
            if (prevRes.ok) {
                previewData = await prevRes.json().catch(() => null);
            } else if (prevRes.status === 404) {
                showAlert('CNPJ não encontrado na base oficial da Receita Federal.');
                return;
            } else if (prevRes.status === 429) {
                previewRateLimited = true;
            }

            const rawRazao = String(previewData?.razao_social || previewData?.legal_name || '');
            const rawSituacao = String(previewData?.situacao_cadastral || previewData?.status || '');
            const rawUf = String(previewData?.uf || previewData?.endereco?.uf || '');
            const hasRealPreview = !!rawRazao;

            const razao = hasRealPreview
                ? rawRazao
                : (previewRateLimited
                    ? '🔒 Limite diário de prévia gratuita atingido — libere o Dossiê 360º completo abaixo'
                    : '🔒 Razão Social, Capital Social e CNAE — pronto para liberação');
            const situacao = (rawSituacao && !rawSituacao.includes('[LOCKED'))
                ? rawSituacao
                : '🔒 Situação Cadastral e Simples Nacional/MEI';
            const uf = (rawUf && !rawUf.includes('[LOCKED')) ? rawUf : 'BR (Receita Federal)';
            renderKv('preview-kv', [
                ['CNPJ Consultado', formatCnpj(cnpjDigits) + ' (válido)'],
                ['Razão Social', razao],
                ['Situação Cadastral', situacao],
                ['UF / Fonte', uf]
            ]);
            $('preview-locked').innerHTML =
                '<div style="display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:.75rem;">' +
                '<span class="locked-pill">🔒 5 Listas de Sanções (CGU + MTE) + Classificação Determinística + PDF</span>' +
                '<span class="locked-pill">🔒 Simples Nacional / MEI + Capital Social + Endereço</span>' +
                '<span class="locked-pill">🔒 Assinatura Criptográfica (_oracle_proof)</span>' +
                '</div>' +
                '<button type="button" id="btn-unlock-preview-pix" class="btn btn-pix" style="width:auto;">⚡ Desbloquear Dossiê Completo via Pix (R$ 4,90 = 5 dossiês)</button>';
            const unlockPreviewBtn = $('btn-unlock-preview-pix');
            if (unlockPreviewBtn) {
                unlockPreviewBtn.addEventListener('click', () => {
                    selectPixTier('micro');
                    const genPixBtn = $('btn-gen-pix');
                    const consentCb = $('kyb-clickwrap-consent');
                    const consentBox = consentCb ? consentCb.closest('.g402-clickwrap-box') : null;
                    if (consentCb && consentCb.checked) {
                        generatePixSelected();
                    } else if (consentCb) {
                        if (consentBox) {
                            consentBox.classList.add('clickwrap-warn');
                            consentBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        } else if (genPixBtn) {
                            genPixBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        showAlert('Marque a caixa de aceite destacada abaixo para liberar o QR Code Pix instantaneamente.', 'ok');
                        consentCb.focus({ preventScroll: true });
                    }
                });
            }
            $('preview-card').classList.add('show');
            $('preview-card').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (_) {
            showAlert('Prévia carregada para ' + formatCnpj(cnpjDigits) + '. Escolha Micro (R$ 4,90 = 5 dossiês) ou Starter (R$ 12 = 40 dossiês) abaixo para emitir o Dossiê 360º via Pix.', 'ok');
        }
    }

    async function fetchFullDossier(cnpjDigits, token) {
        hideAlert();
        if (!token || !token.startsWith('pass_g402_')) {
            showAlert('Informe um token Session Pass válido (pass_g402_...) ou gere um Pix R$ 12 ao lado.');
            return;
        }
        const btn = $('btn-run-with-pass');
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Gerando Dossiê 360º...';
        try {
            const res = await fetch('/api/v1/dossier?cnpj=' + encodeURIComponent(cnpjDigits), {
                headers: {
                    'Accept': 'application/json',
                    'X-Payment': token
                }
            });
            const data = await res.json();
            if (!res.ok) {
                showAlert('Não foi possível emitir o dossiê: ' + (data.message || data.error || ('HTTP ' + res.status)));
                return;
            }
            saveToken(token);
            lastDossierPayload = data;
            renderFullReport(data, res.headers.get('X-Pass-Credits-Remaining'));
        } catch (_) {
            showAlert('Erro de conexão ao consultar /api/v1/dossier.');
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    }

    function renderFullReport(data, headerCreditsRemaining) {
        const verdictObj = data.verdict || {};
        const verdictStatus = String(verdictObj.decision || verdictObj.status || data.ai_verdict || 'APPROVED').toUpperCase();
        const score = verdictObj.score ?? data.compliance_score ?? data.score ?? '—';
        const isDemo = Boolean(data && data.is_sample_demo);
        const demoNotice = $('print-demo-notice');
        if (demoNotice) demoNotice.style.display = isDemo ? 'inline' : 'none';
        const pdfBtn = $('btn-download-pdf');
        if (pdfBtn) {
            pdfBtn.style.display = isDemo ? 'none' : '';
            pdfBtn.textContent = '⬇️ Baixar PDF Oficial (A4)';
        }
        const jsonBtn = $('btn-download-json');
        if (jsonBtn) {
            jsonBtn.textContent = isDemo ? '⬇️ Baixar JSON Demonstrativo' : '⬇️ Baixar JSON Assinado';
        }
        const summaryText = verdictObj.summary || verdictObj.reason || (Array.isArray(verdictObj.reasons) ? verdictObj.reasons.join(' · ') : 'Auditoria corporativa consolidada a partir de fontes públicas oficiais.');

        const banner = $('verdict-banner');
        banner.className = 'verdict-banner verdict-' + (['APPROVED', 'FLAGGED', 'REJECTED'].includes(verdictStatus) ? verdictStatus : 'FLAGGED');
        $('verdict-label').textContent = verdictStatus;
        $('verdict-summary').textContent = summaryText;
        $('verdict-score').textContent = score + '/100';

        const cnpjData = data.cnpj_data || data.company || data.receita_federal || data.registration || {};
        const addressParts = [
            cnpjData.logradouro || cnpjData.endereco?.logradouro,
            cnpjData.numero || cnpjData.endereco?.numero,
            cnpjData.bairro || cnpjData.endereco?.bairro,
            cnpjData.municipio || cnpjData.endereco?.municipio,
            cnpjData.uf || cnpjData.endereco?.uf
        ].filter(Boolean);

        renderKv('report-cnpj-kv', [
            ['CNPJ', formatCnpj(data.cnpj || cnpjData.cnpj || '')],
            ['Razão Social', cnpjData.razao_social || cnpjData.legal_name || '—'],
            ['Nome Fantasia', cnpjData.nome_fantasia || cnpjData.trade_name || '—'],
            ['Situação Cadastral', cnpjData.situacao_cadastral || cnpjData.status || '—'],
            ['Data de Abertura', cnpjData.data_abertura || cnpjData.opening_date || '—'],
            ['Capital Social', cnpjData.capital_social !== undefined ? ('R$ ' + Number(cnpjData.capital_social).toLocaleString('pt-BR', { minimumFractionDigits: 2 })) : '—'],
            ['CNAE Principal', [cnpjData.cnae_fiscal, cnpjData.cnae_fiscal_descricao].filter(Boolean).join(' - ') || '—'],
            ['Endereço Corporativo', addressParts.join(', ') || '—']
        ]);

        const simplesData = data.simples || data.tax_regime || {};
        renderKv('report-simples-kv', [
            ['Optante pelo Simples Nacional', simplesData.optante_simples === true ? 'Sim' : (simplesData.optante_simples === false ? 'Não' : 'Não informado')],
            ['Enquadramento MEI (SIMEI)', simplesData.optante_mei === true ? 'Sim (MEI)' : (simplesData.optante_mei === false ? 'Não' : 'Não informado')],
            ['Data de Opção Simples', simplesData.data_opcao_simples || '—'],
            ['Data de Exclusão Simples', simplesData.data_exclusao_simples || '—']
        ]);

        const sanctionsData = data.sanctions || data.cgu_sanctions || {};
        const totalSanctions = Number(sanctionsData.total_sanctions ?? (Array.isArray(sanctionsData.sanctions) ? sanctionsData.sanctions.length : 0));
        renderKv('report-sanctions-kv', [
            ['Possui Sanções Ativas (5 Listas CGU/MTE)', sanctionsData.has_sanctions ? 'SIM — Atenção' : 'NÃO (Nada Consta)'],
            ['Total de Ocorrências', String(totalSanctions)],
            ['Cadastros Auditados', Array.isArray(sanctionsData.cadastros_consultados) ? sanctionsData.cadastros_consultados.join(', ') : 'CEIS, CNEP (CGU)'],
            ['Política de Privacidade', 'Zero-PII (LGPD Art. 1º)']
        ]);

        const sList = Array.isArray(sanctionsData.sanctions) ? sanctionsData.sanctions : [];
        $('report-sanctions-list').innerHTML = sList.length > 0
            ? '<ul style="margin:0;padding-left:1.25rem;color:#FCA5A5;">' + sList.map((item) => '<li>' + esc(JSON.stringify(item)) + '</li>').join('') + '</ul>'
            : '<div style="font-size:.86rem;color:#6EE7B7;">Nenhuma sanção administrativa ou impedimento de licitar encontrado nos cadastros federais CEIS/CNEP.</div>';

        const proof = data._oracle_proof || {};
        const meta = data._meta || {};
        $('report-proof-box').textContent = [
            'oracle_address : ' + (proof.oracle_address || '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90'),
            'algorithm      : ' + (proof.algorithm || 'secp256k1-sha256'),
            'data_hash      : ' + (proof.data_hash || proof.digest_sha256 || '—'),
            'signature      : ' + (proof.signature || proof.signature_hex || '—'),
            'fetched_at_utc : ' + (meta.fetched_at || data.timestamp || new Date().toISOString()),
            'upstream_source: ' + (meta.source_authority || 'Receita Federal + CGU CEIS/CNEP')
        ].join('\n');

        $('print-generated-at').textContent = 'Emitido em: ' + new Date().toLocaleString('pt-BR');

        const rem = headerCreditsRemaining ?? data._billing?.credits_remaining;
        if (rem !== null && rem !== undefined && rem !== '') {
            const remNum = Number(rem);
            $('credits-after-badge').textContent = '✓ Dossiê emitido · Saldo restante no seu Pass: ' + remNum + ' créditos (~' + Math.floor(remNum / 10) + ' dossiês restantes)';
        } else {
            $('credits-after-badge').textContent = '✓ Dossiê 360º KYB emitido e assinado pelo Oráculo Grid402';
        }

        $('report-section').classList.add('show');
        $('report-section').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    let kybCountdownTimer = null;
    const KYB_PENDING_PIX_KEY = 'g402_pending_kyb_pix';
    function kybClaimHeaders() {
        let secret = '';
        try { secret = sessionStorage.getItem('g402_checkout_claim_' + currentOrderId) || ''; } catch (_) {}
        return secret ? { 'X-Grid402-Claim': secret } : {};
    }

    function stopKybPixCountdown() {
        if (kybCountdownTimer) {
            clearInterval(kybCountdownTimer);
            kybCountdownTimer = null;
        }
    }

    function clearPendingKybPix() {
        try { sessionStorage.removeItem(KYB_PENDING_PIX_KEY); } catch (_) {}
    }

    function startKybPixCountdown(expiresAtIso) {
        stopKybPixCountdown();
        const el = $('kyb-pix-countdown');
        if (!el) return;
        let expMs = expiresAtIso ? Date.parse(expiresAtIso) : NaN;
        if (!Number.isFinite(expMs) || expMs <= Date.now()) {
            expMs = Date.now() + 30 * 60 * 1000;
        }
        const tick = () => {
            const remSec = Math.max(0, Math.floor((expMs - Date.now()) / 1000));
            const mm = String(Math.floor(remSec / 60)).padStart(2, '0');
            const ss = String(remSec % 60).padStart(2, '0');
            if (remSec <= 0) {
                stopKybPixCountdown();
                if (pollInterval) { clearInterval(pollInterval); pollInterval = null; }
                clearPendingKybPix();
                el.classList.add('warn');
                el.textContent = 'Expirado';
                if ($('pix-status-badge')) {
                    $('pix-status-badge').textContent = 'Pix expirado — gere um novo QR';
                    $('pix-status-badge').style.color = '#FCA5A5';
                    $('pix-status-badge').style.borderColor = 'rgba(239,68,68,.5)';
                }
                showAlert('O QR Code Pix expirou. Clique em "Gerar QR Code Pix" acima para emitir um novo código.');
                return;
            }
            el.classList.toggle('warn', remSec <= 300);
            el.textContent = 'Expira em ' + mm + ':' + ss;
        };
        tick();
        kybCountdownTimer = setInterval(tick, 1000);
    }

    async function generatePixSelected() {
        const activeTok = getActiveToken();
        const currentTopup = (activeTok && activeTok.startsWith('pass_g402_')) ? activeTok : '';
        try {
            const pending = JSON.parse(sessionStorage.getItem(KYB_PENDING_PIX_KEY) || 'null');
            if (pending
                && pending.order_id
                && pending.tier === selectedPixTier
                && (pending.topup_token || '') === currentTopup
                && Date.parse(pending.expires_at) > Date.now()
            ) {
                currentOrderId = pending.order_id;
                $('pix-panel').classList.add('show');
                if (pending.qr_code) $('pix-code').value = pending.qr_code;
                if (pending.qr_code_base64) $('pix-qr-img').src = 'data:' + (pending.qr_mime || 'image/png') + ';base64,' + pending.qr_code_base64;
                if (pending.sandbox && $('btn-sandbox-approve')) $('btn-sandbox-approve').style.display = 'inline-flex';
                startKybPixCountdown(pending.expires_at);
                if (pollInterval) clearInterval(pollInterval);
                pollInterval = setInterval(() => checkPixStatus(false), 2000);
                await checkPixStatus(true);
                return;
            }
        } catch (_) {}
        const consentCb = $('kyb-clickwrap-consent');
        const consentBox = consentCb ? consentCb.closest('.g402-clickwrap-box') : null;
        if (consentCb && !consentCb.checked) {
            if (consentBox) {
                consentBox.classList.add('clickwrap-warn');
                consentBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            showAlert('Marque a caixa de aceite dos Termos, Privacidade e ciência CDC Art. 49 / Diretiva UE Art. 16(m) antes de gerar o Pix.');
            consentCb.focus({ preventScroll: true });
            return;
        }
        if (consentBox && consentCb && consentCb.checked) {
            consentBox.classList.remove('clickwrap-warn');
            consentBox.classList.add('clickwrap-ok');
        }
        try {
            if (window.grid402Track) {
                const tierPriceMap = { micro: 4.9, starter: 12, pro: 29, fleet: 115 };
                window.grid402Track('pix_checkout_started', {
                    page: 'dossie_kyb',
                    tier: selectedPixTier,
                    value: tierPriceMap[selectedPixTier] || undefined,
                    currency: 'BRL',
                    payment_method: 'pix'
                });
            } else if (window.umami) {
                window.umami.track('dossie_pix_start', { tier: selectedPixTier });
            }
        } catch (_) {}
        hideAlert();
        const emailInput = $('pix-email');
        const email = (emailInput ? emailInput.value : '').trim();
        const btn = $('btn-gen-pix');
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Gerando QR Code Pix...';
        try {
            const payload = { tier: selectedPixTier, email, source: 'dossie_kyb' };
            if (currentTopup) payload.topup_token = currentTopup;
            const res = await fetch('/api/v1/pass/mp-pix', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                showAlert(data.message || data.error || 'Falha ao gerar cobrança Pix.');
                return;
            }
            currentOrderId = data.order_id;
            try { if (data.claim_secret) sessionStorage.setItem('g402_checkout_claim_' + data.order_id, data.claim_secret); } catch (_) {}
            $('pix-panel').classList.add('show');
            if ($('pix-qr-content')) $('pix-qr-content').style.display = '';
            if ($('pix-approved-box')) {
                $('pix-approved-box').style.display = 'none';
                $('pix-approved-box').textContent = '';
            }
            if ($('pix-status-title')) $('pix-status-title').textContent = 'Escaneie o QR Code no app do seu banco';
            if ($('pix-status-badge')) {
                $('pix-status-badge').textContent = 'Aguardando Pix...';
                $('pix-status-badge').style.color = '#FCD34D';
                $('pix-status-badge').style.borderColor = 'rgba(245,158,11,.4)';
            }
            if (data.qr_code_base64) {
                const mime = data.qr_mime || 'image/png';
                $('pix-qr-img').src = 'data:' + mime + ';base64,' + data.qr_code_base64;
            }
            $('pix-code').value = data.qr_code || '';
            if ($('kyb-verify-feedback')) $('kyb-verify-feedback').textContent = '';
            if (data.sandbox) {
                $('btn-sandbox-approve').style.display = 'inline-flex';
            }
            startKybPixCountdown(data.expires_at);
            try {
                sessionStorage.setItem(KYB_PENDING_PIX_KEY, JSON.stringify({
                    order_id: data.order_id,
                    qr_code: data.qr_code || '',
                    qr_code_base64: data.qr_code_base64 || '',
                    qr_mime: data.qr_mime || 'image/png',
                    sandbox: !!data.sandbox,
                    expires_at: data.expires_at || '',
                    tier: selectedPixTier,
                    topup_token: currentTopup,
                    ts: Date.now()
                }));
            } catch (_) {}
            if (pollInterval) clearInterval(pollInterval);
            pollInterval = setInterval(() => checkPixStatus(false), 2000);
            $('pix-panel').scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (_) {
            showAlert('Erro de rede ao criar cobrança Pix. Tente novamente.');
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    }

    async function checkPixStatus(manual = false) {
        if (!currentOrderId) return;
        const fb = $('kyb-verify-feedback');
        try {
            const res = await fetch('/api/v1/pass/mp-status?order_id=' + encodeURIComponent(currentOrderId), { headers: kybClaimHeaders(), cache: 'no-store' });
            const data = await res.json();
            if (data.status === 'approved' && data.pass_token) {
                if (pollInterval) { clearInterval(pollInterval); pollInterval = null; }
                stopKybPixCountdown();
                clearPendingKybPix();
                if (fb) fb.textContent = '';
                try {
                    if (window.grid402TrackPurchase) {
                        window.grid402TrackPurchase({
                            page: 'dossie_kyb',
                            tier: data.tier || selectedPixTier || 'starter',
                            credits: data.credits || null,
                            value: data.amount_brl || null,
                            currency: 'BRL',
                            payment_method: 'pix',
                            transaction_id: data.order_id || currentOrderId || ''
                        });
                    } else if (window.umami) {
                        window.umami.track('purchase_completed', {
                            tier: data.tier || selectedPixTier || null,
                            credits: data.credits || null
                        });
                    }
                } catch (_) {}
                if ($('pix-qr-content')) $('pix-qr-content').style.display = 'none';
                if ($('btn-sandbox-approve')) $('btn-sandbox-approve').style.display = 'none';
                if ($('pix-status-title')) $('pix-status-title').textContent = 'Pagamento confirmado! Créditos liberados';
                $('pix-status-badge').textContent = 'Pix Aprovado!';
                $('pix-status-badge').style.color = '#6EE7B7';
                $('pix-status-badge').style.borderColor = 'rgba(16,185,129,.5)';
                const tierLabels = {
                    micro: 'Micro Pass',
                    starter: 'Starter Pass',
                    pro: 'Pro Pass',
                    fleet: 'Fleet Pass'
                };
                const tierKey = String(data.tier || selectedPixTier || 'starter').toLowerCase();
                const tierLabel = tierLabels[tierKey] || 'Starter Pass';
                const creditsNum = Number(data.credits ?? 0);
                saveToken(data.pass_token);
                if ($('pix-approved-box')) {
                    $('pix-approved-box').textContent = tierLabel + ' ativo com ' + creditsNum + ' créditos liberados (' + data.pass_token + '). Clique em "Emitir Dossiê Completo (10 cr)" ao lado para gerar o relatório.';
                    $('pix-approved-box').style.display = 'block';
                }
                showAlert('Pix confirmado! Seu ' + tierLabel + ' (' + creditsNum + ' créditos) foi salvo: ' + data.pass_token, 'ok');
                const cnpjDigits = onlyDigits($('cnpj-input').value);
                if (cnpjDigits.length === 14) {
                    await fetchFullDossier(cnpjDigits, data.pass_token);
                } else if ($('btn-run-with-pass')) {
                    $('btn-run-with-pass').focus();
                }
            } else if (data.status === 'approved') {
                if (pollInterval) { clearInterval(pollInterval); pollInterval = null; }
                stopKybPixCountdown();
                if ($('pix-status-badge')) $('pix-status-badge').textContent = 'Pagamento confirmado — entrega pendente';
                showAlert('Não pague novamente. Seu pagamento foi confirmado, mas a entrega do passe precisa de atendimento. Contate contato@grid402.online com a referência ' + currentOrderId + '. A referência sozinha não comprova titularidade.');
            } else if (data.status === 'expired' || data.status === 'rejected' || data.status === 'cancelled') {
                if (pollInterval) { clearInterval(pollInterval); pollInterval = null; }
                stopKybPixCountdown();
                clearPendingKybPix();
                if ($('pix-status-badge')) {
                    $('pix-status-badge').textContent = 'Pix ' + data.status;
                    $('pix-status-badge').style.color = '#FCA5A5';
                    $('pix-status-badge').style.borderColor = 'rgba(239,68,68,.5)';
                }
                showAlert('Esta cobrança Pix não foi concluída (' + data.status + '). Gere um novo QR Code acima.');
            } else if (manual && fb) {
                fb.style.color = '#FCD34D';
                fb.textContent = 'Ainda aguardando confirmação do banco (normal levar 2–5s).';
            }
        } catch (_) {}
    }

    $('cnpj-input').addEventListener('input', (e) => {
        e.target.value = formatCnpj(e.target.value);
    });

    document.querySelectorAll('.chip[data-sample]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const val = chip.getAttribute('data-sample');
            $('cnpj-input').value = formatCnpj(val);
            loadPreview(val);
        });
    });

    $('cnpj-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const digits = onlyDigits($('cnpj-input').value);
        if (digits.length !== 14) {
            showAlert('Digite um CNPJ completo com 14 dígitos.');
            return;
        }
        loadPreview(digits);
    });

    $('btn-direct-full').addEventListener('click', () => {
        const digits = onlyDigits($('cnpj-input').value);
        if (digits.length !== 14) {
            showAlert('Digite um CNPJ completo com 14 dígitos.');
            return;
        }
        fetchFullDossier(digits, getActiveToken());
    });

    $('btn-run-with-pass').addEventListener('click', () => {
        const digits = onlyDigits($('cnpj-input').value);
        if (digits.length !== 14) {
            showAlert('Digite um CNPJ completo com 14 dígitos no campo acima.');
            return;
        }
        fetchFullDossier(digits, getActiveToken());
    });

    $('btn-check-balance').addEventListener('click', async () => {
        const token = getActiveToken();
        if (!token) {
            $('pass-balance-info').textContent = 'Cole um token pass_g402_... primeiro.';
            return;
        }
        try {
            const res = await fetch('/api/v1/pass/balance?token=' + encodeURIComponent(token));
            const data = await res.json();
            if (data.ok) {
                saveToken(token);
                const cr = Number(data.credits_remaining ?? 0);
                $('pass-balance-info').textContent = '✓ Saldo ativo: ' + cr + ' créditos (~' + Math.floor(cr / 10) + ' dossiês KYB) · Validade: ' + (data.expires_at || 'ativa');
            } else {
                $('pass-balance-info').textContent = 'Token não encontrado ou expirado.';
            }
        } catch (_) {
            $('pass-balance-info').textContent = 'Erro ao consultar saldo.';
        }
    });

    $('btn-gen-pix').addEventListener('click', generatePixSelected);
    if ($('kyb-clickwrap-consent')) {
        $('kyb-clickwrap-consent').addEventListener('change', () => {
            const cb = $('kyb-clickwrap-consent');
            const box = cb ? cb.closest('.g402-clickwrap-box') : null;
            if (!box || !cb) return;
            box.classList.toggle('clickwrap-ok', !!cb.checked);
            if (cb.checked) box.classList.remove('clickwrap-warn');
        });
    }
    if ($('btn-open-sample-dossier')) {
        $('btn-open-sample-dossier').addEventListener('click', openRealSampleDossier);
    }
    document.querySelectorAll('.kyb-tier-btn').forEach((btn) => {
        btn.addEventListener('click', () => selectPixTier(btn.getAttribute('data-tier')));
    });

    $('btn-copy-pix').addEventListener('click', async () => {
        const input = $('pix-code');
        const code = input ? input.value : '';
        if (!code) return;
        const btn = $('btn-copy-pix');
        const markCopied = () => {
            try {
            if (window.grid402Track) {
                window.grid402Track('pix_code_copied', { page: 'dossie_kyb', tier: selectedPixTier });
            } else if (window.umami) {
                window.umami.track('pix_code_copied', { page: 'dossie_kyb', tier: selectedPixTier });
            }
        } catch (_) {}
            btn.textContent = '✓ Código Pix copiado! Abra o app do banco';
            setTimeout(() => { btn.textContent = '📋 Copiar Código Pix (Copia e Cola)'; }, 2400);
        };
        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(code);
                markCopied();
                return;
            }
        } catch (_) {}
        try {
            input.focus();
            input.select();
            input.setSelectionRange(0, code.length);
            if (document.execCommand('copy')) markCopied();
        } catch (_) {}
    });

    if ($('btn-verify-pix-now')) {
        $('btn-verify-pix-now').addEventListener('click', async () => {
            const btn = $('btn-verify-pix-now');
            const orig = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Verificando...';
            try {
                await checkPixStatus(true);
            } finally {
                btn.disabled = false;
                btn.textContent = orig;
            }
        });
    }

    $('btn-sandbox-approve').addEventListener('click', async () => {
        if (!currentOrderId) return;
        await fetch('/api/v1/pass/mp-sandbox-approve', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', ...kybClaimHeaders() },
            body: JSON.stringify({ order_id: currentOrderId })
        });
        await checkPixStatus();
    });

    if ($('btn-download-pdf')) {
        $('btn-download-pdf').addEventListener('click', async () => {
            if (!lastDossierPayload) return;
            const btn = $('btn-download-pdf');
            const orig = btn.textContent;
            btn.disabled = true;
            btn.textContent = '⏳ Gerando PDF (A4)...';
            try {
                const res = await fetch('/api/v1/dossier/pdf', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf' },
                    body: JSON.stringify({ dossier: lastDossierPayload })
                });
                if (!res.ok) {
                    let errMsg = 'Falha ao gerar PDF (' + res.status + '). Utilize o botão "Imprimir (Navegador)" ao lado.';
                    try {
                        const errData = await res.json();
                        if (errData && errData.message) errMsg = errData.message + ' Use "Imprimir (Navegador)" como alternativa.';
                    } catch (_) {}
                    showAlert(errMsg);
                    return;
                }
                const blob = await res.blob();
                const cnpjSlug = onlyDigits(lastDossierPayload.cnpj_raw || lastDossierPayload.cnpj || $('cnpj-input').value || 'kyb') || 'kyb';
                const fileName = 'dossie-kyb-' + cnpjSlug + (lastDossierPayload.is_sample_demo ? '-amostra' : '') + '.pdf';
                const blobUrl = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = blobUrl;
                a.download = fileName;
                document.body.appendChild(a);
                a.click();
                a.remove();
                try {
                    if (window.grid402Track) {
                        window.grid402Track('dossier_pdf_downloaded', { page: 'dossie_kyb' });
                    }
                } catch (_) {}
                setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
            } catch (_) {
                showAlert('Erro de conexão ao gerar PDF. Utilize o botão "Imprimir (Navegador)" ao lado.');
            } finally {
                btn.disabled = false;
                btn.textContent = orig;
            }
        });
    }

    $('btn-print-pdf').addEventListener('click', () => window.print());

    $('btn-download-json').addEventListener('click', () => {
        if (!lastDossierPayload) return;
        const blob = new Blob([JSON.stringify(lastDossierPayload, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = lastDossierPayload.is_sample_demo
            ? 'grid402_dossie_amostra.json'
            : 'grid402_dossie_' + onlyDigits($('cnpj-input').value || 'kyb') + '.json';
        a.click();
        URL.revokeObjectURL(url);
    });

    function sanitizeRequesterInput(raw) {
        return String(raw || '')
            .replace(/<[^>]*>/g, '')
            .replace(/[\x00-\x1F\x7F]+/g, ' ')
            .replace(/\b(?:https?|ftp|javascript|data|vbscript|file)\s*:\S*/gi, '')
            .replace(/\bwww\.[a-z0-9-]+(?:\.[a-z0-9-]+)*(?:\/\S*)?/gi, '')
            .replace(/\b(?:[a-z0-9-]+\.)+(?:com|net|org|br|io|co|ly|me|app|dev|xyz|info|biz|top|site|online|link|click|club|shop|store|vip|tk|ml|ga|cf|gq|gg|to|cc|tv|ai|uk|us|de|fr|es|pt|gov|edu|mil)(?:\.[a-z]{2,3})?(?:[/?#]\S*)?/gi, '')
            .replace(/\b[a-z0-9-]{1,63}(?:\.[a-z0-9-]{1,63})*\.[a-z]{2,24}(?::\d{1,5})?\/\S*/gi, '')
            .replace(/\s+/g, ' ')
            .trim()
            .slice(0, 80);
    }

    if ($('rev-supplier-cnpj')) {
        $('rev-supplier-cnpj').addEventListener('input', (e) => {
            e.target.value = formatCnpj(e.target.value);
        });
    }

    if ($('btn-gen-reverse-link')) {
        $('btn-gen-reverse-link').addEventListener('click', () => {
            const errEl = $('rev-error');
            const outEl = $('rev-output');
            if (errEl) {
                errEl.style.display = 'none';
                errEl.textContent = '';
            }
            const cnpjDigits = onlyDigits($('rev-supplier-cnpj') ? $('rev-supplier-cnpj').value : '');
            if (cnpjDigits.length !== 14) {
                if (outEl) outEl.style.display = 'none';
                if (errEl) {
                    errEl.textContent = 'Informe um CNPJ válido do fornecedor com 14 dígitos.';
                    errEl.style.display = 'block';
                }
                return;
            }
            const reqName = sanitizeRequesterInput($('rev-requester-name') ? $('rev-requester-name').value : '');
            const baseOrigin = (window.location && window.location.origin && window.location.origin.startsWith('http'))
                ? window.location.origin
                : 'https://grid402.online';
            let shareUrl = baseOrigin + '/dossie-kyb?cnpj=' + encodeURIComponent(cnpjDigits) + '&solicitar=1';
            if (reqName) {
                shareUrl += '&solicitante=' + encodeURIComponent(reqName);
            }
            const formattedCnpj = formatCnpj(cnpjDigits);
            const requesterLabel = reqName ? (' para ' + reqName) : '';
            const inviteMsg = 'Olá! Para concluirmos sua homologação cadastral' + requesterLabel + ', por favor emita o Dossiê 360º KYB oficial do CNPJ '
                + formattedCnpj + ' neste link direto:\n' + shareUrl + '\n\n'
                + 'O processo é instantâneo, sem cadastro (Pix R$ 4,90), e gera o PDF oficial com QR Code de autenticidade + arquivo .json assinado para nos enviar.\n'
                + 'Aviso de privacidade (LGPD): a ferramenta consulta exclusivamente dados públicos corporativos em arquitetura Zero-DB (sem retenção no servidor). Caso prefira não utilizar o link, você pode enviar suas certidões diretamente por este canal.';

            if ($('rev-share-url')) $('rev-share-url').value = shareUrl;
            if ($('rev-share-message')) $('rev-share-message').value = inviteMsg;
            if (outEl) outEl.style.display = 'block';
            if ($('rev-copy-feedback')) $('rev-copy-feedback').textContent = '';
        });
    }

    async function copyInputText(el, feedbackText) {
        if (!el || !el.value) return;
        const fb = $('rev-copy-feedback');
        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(el.value);
                if (fb) fb.textContent = feedbackText;
                return;
            }
        } catch (_) {}
        try {
            el.focus();
            el.select();
            if (document.execCommand('copy') && fb) fb.textContent = feedbackText;
        } catch (_) {}
    }

    if ($('btn-copy-rev-url')) {
        $('btn-copy-rev-url').addEventListener('click', () => copyInputText($('rev-share-url'), '✓ Link copiado!'));
    }
    if ($('btn-copy-rev-msg')) {
        $('btn-copy-rev-msg').addEventListener('click', () => copyInputText($('rev-share-message'), '✓ Mensagem copiada para WhatsApp/E-mail!'));
    }

    // Inicialização: restaura Session Pass salvo, sincroniza modo solicitar=1 e formata CNPJ da querystring
    if (IS_SOLICITAR_MODE) {
        selectPixTier('micro');
    }
    const saved = getActiveToken();
    if (saved) saveToken(saved);
    if ($('cnpj-input').value) {
        const d = onlyDigits($('cnpj-input').value);
        $('cnpj-input').value = formatCnpj(d);
        if (d.length === 14) loadPreview(d, { skipAutoFull: IS_SOLICITAR_MODE });
    }
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && currentOrderId && pollInterval) {
            checkPixStatus(false);
        }
    });
    try {
        const rawPending = sessionStorage.getItem(KYB_PENDING_PIX_KEY);
        if (rawPending) {
            const savedPending = JSON.parse(rawPending);
            if (savedPending && savedPending.order_id && (Date.now() - Number(savedPending.ts || 0)) < 35 * 60 * 1000) {
                currentOrderId = savedPending.order_id;
                if (savedPending.qr_code && Date.parse(savedPending.expires_at) > Date.now()) {
                    $('pix-panel').classList.add('show');
                    $('pix-code').value = savedPending.qr_code;
                    if (savedPending.qr_code_base64) $('pix-qr-img').src = 'data:' + (savedPending.qr_mime || 'image/png') + ';base64,' + savedPending.qr_code_base64;
                    if (savedPending.sandbox) $('btn-sandbox-approve').style.display = 'inline-flex';
                    startKybPixCountdown(savedPending.expires_at);
                    pollInterval = setInterval(() => checkPixStatus(false), 2000);
                }
                checkPixStatus(false);
            } else {
                clearPendingKybPix();
            }
        }
    } catch (_) {}
})();
</script>
</body>
</html>
