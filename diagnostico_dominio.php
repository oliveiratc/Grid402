<?php
/**
 * Grid402 // Diagnóstico Express de Domínio, SSL e Entregabilidade B2B (/diagnostico-dominio)
 *
 * Ferramenta gratuita 100% SSR em PT-BR conectada ao endpoint GET /api/v1/tools/domain-check:
 * - Avalia saúde de DNS (A, MX), autenticidade de e-mail (SPF, DMARC) e certificado SSL/TLS (porta 443)
 * - Zero-DB e Zero-PII: nenhum domínio consultado é gravado em disco ou logs
 * - Rate-limit dedicado de 3 diagnósticos gratuitos/dia por IP HMAC + funil Pix / Stripe / MCP / n8n
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/includes/legal_footer.php';
require_once __DIR__ . '/services/tools_rate_limit.php';
require_once __DIR__ . '/services/domain_health_tool.php';

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/diagnostico-dominio', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$dailyLimit = max(1, (int) grid402_env('GRID402_TOOLS_DOMAIN_DAILY_LIMIT', '3'));
$quotaNow = grid402_tools_rate_limit_check('domain_check', null, $dailyLimit, false);

// Sanitização estrita de ?domain= inicial (anti-XSS e Zero-PII: apenas FQDN válido pré-preenche o input)
$initialDomain = '';
if (isset($_GET['domain']) && is_string($_GET['domain'])) {
    $parsedInitial = grid402_domain_tool_normalize_and_validate($_GET['domain']);
    if (!empty($parsedInitial['ok']) && !empty($parsedInitial['domain'])) {
        $initialDomain = (string) $parsedInitial['domain'];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico Express de Domínio, SSL/TLS, SPF e DMARC Gratuito | Grid402</title>
    <meta name="description" content="Audite gratuitamente a saúde técnica de qualquer domínio: validade do certificado SSL/TLS, registros DNS A e MX, SPF e DMARC contra spoofing. Score 0 a 100 instantâneo e API via Pix/Stripe.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/diagnostico-dominio', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Diagnóstico Express de Domínio, SSL/TLS, SPF e DMARC Gratuito | Grid402',
    'description' => 'Verifique certificado SSL, DNS A/MX, SPF e DMARC de domínios corporativos e clientes em segundos. Sem cadastro, Zero-PII e integração para n8n e MCP.',
    'path' => '/diagnostico-dominio',
    'card' => 'global',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Diagnóstico Express de Domínio, SSL e Entregabilidade",
      "url": "https://grid402.online/diagnostico-dominio",
      "applicationCategory": "SecurityApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Ferramenta gratuita de diagnóstico técnico de domínios (SSL/TLS, DNS A/MX, SPF e DMARC) com score de saúde 0-100 e detecção de vulnerabilidades de entregabilidade.",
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
        .wrap { max-width: 960px; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        .badge-top {
            display: inline-flex; align-items: center; gap: .45rem;
            background: rgba(0, 240, 255, .1); color: var(--cyan);
            border: 1px solid rgba(0, 240, 255, .35);
            border-radius: 999px; padding: .28rem .8rem; font-size: .8rem; font-weight: 700;
            margin-bottom: .9rem;
        }
        h1 {
            font-family: system-ui, -apple-system, 'Segoe UI', sans-serif;
            font-size: clamp(1.7rem, 4vw, 2.35rem);
            line-height: 1.15; letter-spacing: -.03em; margin: 0 0 .7rem;
        }
        .lead { color: var(--muted); font-size: 1.02rem; max-width: 780px; margin: 0 0 1.4rem; }
        .card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 14px; padding: 1.4rem; margin-bottom: 1.25rem;
        }
        .card-highlight { border-color: rgba(0, 240, 255, .45); box-shadow: 0 10px 30px rgba(0, 82, 255, .15); }
        .form-row { display: grid; grid-template-columns: 1fr auto; gap: .75rem; align-items: end; }
        @media (max-width: 640px) { .form-row { grid-template-columns: 1fr; } }
        label { display: block; font-size: .85rem; font-weight: 600; color: #CBD5E1; margin-bottom: .35rem; }
        .input {
            width: 100%; padding: .82rem .95rem; border-radius: 9px;
            border: 1px solid var(--border); background: #050914; color: #fff;
            font-size: .96rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .input:focus, button:focus-visible, a:focus-visible { outline: 2px solid var(--cyan); outline-offset: 2px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            padding: .82rem 1.25rem; border-radius: 9px; border: 0; font-weight: 700;
            cursor: pointer; text-decoration: none; font-size: .92rem;
        }
        .btn:disabled { opacity: .6; cursor: not-allowed; }
        .btn-primary { background: linear-gradient(135deg, var(--blue), var(--cyan)); color: #041024; }
        .btn-pix { background: linear-gradient(135deg, #059669, #10B981); color: #04120D; }
        .btn-stripe { background: linear-gradient(135deg, #4F46E5, #6366F1); color: #F8FAFC; }
        .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
        .btn-outline:hover { border-color: var(--cyan); color: var(--cyan); }
        .quick-samples { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; align-items: center; font-size: .82rem; color: var(--muted); }
        .chip {
            background: rgba(255, 255, 255, .04); border: 1px solid var(--border);
            color: #CBD5E1; border-radius: 999px; padding: .24rem .7rem;
            font-size: .78rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; cursor: pointer;
        }
        .chip:hover { border-color: var(--cyan); color: var(--cyan); }
        .quota-bar { margin-top: .75rem; font-size: .84rem; color: var(--muted); }
        .result-box { display: none; margin-top: 1.25rem; background: #070E20; border: 1px solid var(--border); border-radius: 12px; padding: 1.2rem; }
        .result-box.show { display: block; }
        .score-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border); }
        .score-gauge-wrap { display: flex; align-items: center; gap: 1rem; }
        .score-circle {
            width: 74px; height: 74px; border-radius: 50%;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            border: 4px solid var(--green); background: rgba(16, 185, 129, .1);
            font-weight: 800; line-height: 1.05;
        }
        .score-circle.v-ATTENTION { border-color: var(--amber); background: rgba(245, 158, 11, .12); }
        .score-circle.v-CRITICAL { border-color: var(--red); background: rgba(239, 68, 68, .12); }
        .score-num { font-size: 1.45rem; color: #fff; }
        .score-sub { font-size: .68rem; color: var(--muted); }
        .verdict-pill { display: inline-block; padding: .28rem .8rem; border-radius: 999px; font-weight: 800; font-size: .82rem; }
        .v-HEALTHY { background: rgba(16, 185, 129, .15); color: #34D399; border: 1px solid rgba(16, 185, 129, .4); }
        .v-ATTENTION { background: rgba(245, 158, 11, .15); color: #FBBF24; border: 1px solid rgba(245, 158, 11, .4); }
        .v-CRITICAL { background: rgba(239, 68, 68, .15); color: #F87171; border: 1px solid rgba(239, 68, 68, .4); }
        .signals { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .7rem; margin-top: 1rem; }
        .sig { background: var(--surface); border: 1px solid var(--border); border-radius: 9px; padding: .75rem .85rem; }
        .sig-v { font-weight: 800; font-size: 1rem; color: #fff; word-break: break-word; }
        .sig-l { font-size: .76rem; color: var(--muted); margin-top: .15rem; }
        .findings-list { list-style: none; margin: 1rem 0 0; padding: 0; display: grid; gap: .6rem; }
        .finding-item {
            display: flex; align-items: flex-start; gap: .65rem;
            background: rgba(255, 255, 255, .02); border: 1px solid var(--border);
            border-radius: 9px; padding: .72rem .9rem; font-size: .88rem;
        }
        .sev-tag {
            flex-shrink: 0; padding: .15rem .5rem; border-radius: 6px;
            font-size: .72rem; font-weight: 800; font-family: ui-monospace, monospace;
        }
        .sev-CRITICAL { background: rgba(239, 68, 68, .18); color: #FCA5A5; border: 1px solid rgba(239, 68, 68, .4); }
        .sev-WARNING { background: rgba(245, 158, 11, .18); color: #FCD34D; border: 1px solid rgba(245, 158, 11, .4); }
        .locked-card {
            margin-top: 1rem; padding: .95rem 1.05rem; border-radius: 10px;
            background: rgba(0, 82, 255, .1); border: 1px dashed rgba(0, 240, 255, .45);
        }
        .locked-pills { display: flex; flex-wrap: wrap; gap: .45rem; margin-top: .55rem; }
        .locked-pill {
            font-size: .78rem; padding: .22rem .6rem; border-radius: 6px;
            background: #050914; border: 1px solid var(--border); color: #93C5FD;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .upsell-429 { display: none; margin-top: 1rem; background: rgba(245, 158, 11, .12); border: 1px solid rgba(245, 158, 11, .45); border-radius: 12px; padding: 1.15rem; }
        .upsell-429.show { display: block; }
        .upsell-box {
            background: linear-gradient(135deg, rgba(16, 185, 129, .12), rgba(0, 82, 255, .12));
            border: 1px solid rgba(16, 185, 129, .45); border-radius: 14px; padding: 1.35rem; margin-bottom: 1.25rem;
        }
        pre {
            background: #050914; border: 1px solid var(--border); border-radius: 10px;
            padding: .95rem; overflow-x: auto; color: #E2E8F0; font-size: .83rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <div class="badge-top">🛡️ SSL/TLS + DNS A/MX + SPF/DMARC · <?php echo (int) $dailyLimit; ?> diagnósticos grátis/dia · Zero-PII</div>
    <h1>Diagnóstico Express de Domínio, SSL e Entregabilidade B2B</h1>
    <p class="lead">
        Avalie em segundos a infraestrutura de qualquer site ou fornecedor: validade do certificado <strong>SSL/TLS</strong>, resolução <strong>DNS (A/MX)</strong> e proteção contra spoofing (<strong>SPF</strong> e <strong>DMARC</strong>). Ideal para agências, devhouses, SaaS, times de SecOps e Compras.
    </p>

    <section class="card card-highlight" aria-labelledby="domain-tool-heading">
        <h2 id="domain-tool-heading" style="margin-top:0;font-size:1.15rem;">Auditoria Instantânea de Saúde do Domínio (Score 0–100)</h2>
        <form id="domain-check-form" class="form-row">
            <div>
                <label for="domain-input">Domínio (FQDN) para diagnosticar:</label>
                <input
                    type="text"
                    id="domain-input"
                    name="domain"
                    class="input"
                    placeholder="suaempresa.com.br"
                    value="<?php echo htmlspecialchars($initialDomain, ENT_QUOTES, 'UTF-8'); ?>"
                    required
                    autocomplete="off"
                />
            </div>
            <div>
                <button type="submit" class="btn btn-primary" id="btn-domain-submit">Diagnosticar Domínio</button>
            </div>
        </form>

        <div class="quick-samples">
            <span>Exemplos rápidos:</span>
            <button type="button" class="chip" data-sample="grid402.online">grid402.online</button>
            <button type="button" class="chip" data-sample="base.org">base.org</button>
            <button type="button" class="chip" data-sample="github.com">github.com</button>
        </div>

        <div class="quota-bar" id="domain-quota-bar">
            Cota gratuita restante hoje: <strong id="domain-quota-rem"><?php echo (int) $quotaNow['remaining']; ?></strong> / <span id="domain-quota-limit"><?php echo (int) $quotaNow['limit']; ?></span> diagnósticos
        </div>

        <div id="domain-error" style="display:none;margin-top:.85rem;color:#FCA5A5;font-size:.9rem;" role="alert"></div>

        <div id="domain-limit-card" class="upsell-429<?php echo ((int) $quotaNow['remaining'] <= 0) ? ' show' : ''; ?>" role="region" aria-live="polite">
            <strong style="color:#FCD34D;">Você atingiu o limite gratuito de <?php echo (int) $dailyLimit; ?> diagnósticos de hoje.</strong>
            <p style="margin:.4rem 0 .85rem;color:#FDE68A;font-size:.92rem;">
                Desbloqueie auditorias completas (DNS completo, SSL, BGP/ASN e prova criptográfica ECDSA) via <strong>Pix Starter (R$ 12 = 133 auditorias)</strong>, <strong>Pix Micro (R$ 4,90)</strong> ou <strong>Stripe USD ($5 = 333 auditorias)</strong>.
            </p>
            <div style="display:flex;gap:.65rem;flex-wrap:wrap;">
                <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Starter Pix (R$ 12 · 133 auditorias)</a>
                <a href="/pass?tier=micro&amp;method=pix&amp;lang=pt" class="btn btn-outline">Pix Micro (R$ 4,90)</a>
                <a href="/pass#monthly-subscriptions" class="btn btn-primary">Mensal (R$ 29 / R$ 99)</a>
                <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-stripe">💳 Stripe USD ($5)</a>
            </div>
        </div>

        <div id="domain-result" class="result-box" aria-live="polite">
            <div class="score-header">
                <div class="score-gauge-wrap">
                    <div id="res-score-circle" class="score-circle">
                        <span class="score-num" id="res-score-num">--</span>
                        <span class="score-sub">/ 100</span>
                    </div>
                    <div>
                        <div style="font-size:.82rem;color:var(--muted);">Domínio auditado</div>
                        <div style="font-size:1.15rem;font-weight:800;color:#fff;" id="res-domain-name">-</div>
                    </div>
                </div>
                <div>
                    <span id="res-verdict" class="verdict-pill v-HEALTHY">HEALTHY</span>
                </div>
            </div>

            <div class="signals" id="res-summary-cards"></div>

            <div id="res-findings-wrap" style="margin-top:1rem;">
                <strong style="font-size:.9rem;color:#E2E8F0;">Achados e Recomendações Acionáveis:</strong>
                <ul class="findings-list" id="res-findings-list"></ul>
            </div>

            <div class="locked-card">
                <strong style="font-size:.9rem;color:#00F0FF;">🔒 Campos Avançados Disponíveis na Auditoria Completa (<code>/api/v1/domain-audit</code>):</strong>
                <div class="locked-pills" id="res-locked-pills"></div>
                <p style="margin:.6rem 0 .85rem;font-size:.85rem;color:#CBD5E1;">
                    Consome apenas <strong>3 créditos</strong> por auditoria completa (aprox. R$ 0,09 no Pix Starter) com assinatura ECDSA <code>secp256k1</code>.
                </p>
                <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                    <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Desbloquear 133 auditorias por R$ 12 (Pix)</a>
                    <a href="/pass?tier=micro&amp;method=pix&amp;lang=pt" class="btn btn-outline">Testar com R$ 4,90 (Pix Micro)</a>
                    <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-stripe">💳 $5 USD (Stripe / Cartão)</a>
                </div>
            </div>
        </div>
    </section>

    <section class="upsell-box" aria-labelledby="upsell-domain-title">
        <h2 id="upsell-domain-title" style="margin-top:0;font-size:1.25rem;color:#34D399;">Monitore carteiras de clientes ou fornecedores via API, n8n e MCP</h2>
        <p style="margin:.4rem 0 1rem;color:#E2E8F0;">
            Conecte <code>GET /api/v1/domain-audit</code> (3 créditos), <code>GET /api/v1/ssl</code> (1 crédito) e <code>POST /api/v1/email-verify</code> (1 crédito) direto no seu pipeline <strong>n8n</strong> (<code>@oliveiratco1/n8n-nodes-grid402</code>) ou servidor <strong>MCP</strong> (<code>https://grid402.online/mcp</code>) sem mensalidade fixa.
        </p>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
            <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Starter Pix (R$ 12 · 400 cr)</a>
            <a href="/pass?tier=micro&amp;method=pix&amp;lang=pt" class="btn btn-outline">Pix Micro (R$ 4,90 · 50 cr)</a>
            <a href="/pass#monthly-subscriptions" class="btn btn-primary">Planos Mensais (R$ 29 / R$ 99)</a>
            <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-stripe">💳 Stripe USD ($5 · 1.000 cr)</a>
            <a href="/agents" class="btn btn-outline">Documentação MCP &amp; APIs →</a>
        </div>
    </section>

    <section class="card">
        <h2 style="margin-top:0;font-size:1.1rem;">Automação Rápida via cURL, n8n ou MCP</h2>
        <pre>curl -s "https://grid402.online/api/v1/domain-audit?domain=suaempresa.com.br" \
  -H "X-Payment: pass_g402_SEU_TOKEN"</pre>
        <p style="margin:.65rem 0 0;font-size:.86rem;color:var(--muted);">
            Para agentes autônomos de IA (Claude, Cursor, Codex): conecte o endpoint remoto <code>https://grid402.online/mcp</code> e use as ferramentas <code>grid402_domain_audit</code>, <code>grid402_ssl</code> e <code>grid402_email_verify</code>.
        </p>
    </section>

    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_diagnostico_dominio',
        'links' => [
            ['href' => '/verificador-email-b2b', 'label' => 'Verificador Gratuito de E-mail B2B', 'type' => 'guide'],
            ['href' => '/dossie-kyb', 'label' => 'Gerador de Dossiê 360º KYB de CNPJ', 'type' => 'guide'],
            ['href' => '/guias', 'label' => 'Hub de Guias Técnicos (/guias)', 'type' => 'guide'],
        ],
    ]); ?>

    <?php echo grid402_render_legal_footer(); ?>
</main>

<script>
(function () {
    const $ = (id) => document.getElementById(id);

    function trackUmami(ev, data) {
        try {
            if (typeof window.grid402Track === 'function') {
                window.grid402Track(ev, data || {});
            } else if (window.umami && typeof window.umami.track === 'function') {
                window.umami.track(ev, data || {});
            }
        } catch (_) {}
    }

    function createTextEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function verdictLabelPt(verdict) {
        if (verdict === 'HEALTHY') return 'HEALTHY · SAUDÁVEL';
        if (verdict === 'ATTENTION') return 'ATTENTION · ATENÇÃO';
        if (verdict === 'CRITICAL') return 'CRITICAL · CRÍTICO';
        return String(verdict || 'ATTENTION');
    }

    document.querySelectorAll('.chip[data-sample]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const sample = btn.getAttribute('data-sample') || '';
            if (sample) {
                $('domain-input').value = sample;
                $('domain-input').focus();
            }
        });
    });

    $('domain-check-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        $('domain-error').style.display = 'none';
        $('domain-limit-card').classList.remove('show');

        const rawDomain = ($('domain-input').value || '').trim();
        if (!rawDomain) return;

        $('btn-domain-submit').disabled = true;
        try {
            const r = await fetch('/api/v1/tools/domain-check?domain=' + encodeURIComponent(rawDomain), {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            const d = await r.json().catch(() => ({}));

            if (typeof d.quota_remaining_today === 'number') {
                $('domain-quota-rem').textContent = String(d.quota_remaining_today);
            }
            if (typeof d.quota_limit_per_day === 'number') {
                $('domain-quota-limit').textContent = String(d.quota_limit_per_day);
            }

            if (r.status === 429) {
                $('domain-quota-rem').textContent = '0';
                $('domain-result').classList.remove('show');
                $('domain-limit-card').classList.add('show');
                trackUmami('seo_tool_domain_limit_429');
                return;
            }

            if (!r.ok || !d.ok) {
                $('domain-result').classList.remove('show');
                $('domain-error').textContent = d.message || 'Não foi possível diagnosticar este domínio.';
                $('domain-error').style.display = 'block';
                return;
            }

            trackUmami('seo_tool_domain_check', { verdict: d.verdict, score: d.health_score });

            const score = typeof d.health_score === 'number' ? d.health_score : 0;
            const verdict = d.verdict || 'ATTENTION';
            $('res-score-num').textContent = String(score);
            $('res-score-circle').className = 'score-circle v-' + verdict;
            $('res-domain-name').textContent = d.domain || rawDomain;

            const vPill = $('res-verdict');
            vPill.textContent = verdictLabelPt(verdict);
            vPill.className = 'verdict-pill v-' + verdict;

            const s = d.summary || {};
            const summaryItems = [
                {
                    v: s.ssl_valid ? ('Válido (' + (s.ssl_days_remaining != null ? s.ssl_days_remaining + 'd' : 'OK') + ')') : 'Inválido / Ausente',
                    l: 'Certificado SSL/TLS'
                },
                {
                    v: s.ssl_issuer || 'Não identificado',
                    l: 'Emissor SSL'
                },
                {
                    v: s.has_a_record ? 'Configurado' : 'Ausente',
                    l: 'Registro DNS A'
                },
                {
                    v: s.has_mx ? 'Ativo' : 'Ausente',
                    l: 'Servidor MX (E-mail)'
                },
                {
                    v: s.has_spf ? 'Configurado' : 'Ausente',
                    l: 'Política SPF'
                },
                {
                    v: s.has_dmarc ? 'Configurado' : 'Ausente',
                    l: 'Política DMARC'
                }
            ];

            const cardsWrap = $('res-summary-cards');
            cardsWrap.replaceChildren();
            summaryItems.forEach((it) => {
                const box = createTextEl('div', 'sig');
                box.appendChild(createTextEl('div', 'sig-v', it.v));
                box.appendChild(createTextEl('div', 'sig-l', it.l));
                cardsWrap.appendChild(box);
            });

            const findingsList = $('res-findings-list');
            findingsList.replaceChildren();
            const findings = Array.isArray(d.findings) ? d.findings : [];
            if (findings.length === 0) {
                const li = createTextEl('li', 'finding-item');
                li.appendChild(createTextEl('span', 'sev-tag', 'OK'));
                li.appendChild(createTextEl('span', '', 'Nenhum problema crítico ou alerta encontrado nas verificações expressas.'));
                findingsList.appendChild(li);
            } else {
                findings.forEach((f) => {
                    const sev = (f && f.severity === 'CRITICAL') ? 'CRITICAL' : 'WARNING';
                    const li = createTextEl('li', 'finding-item');
                    li.appendChild(createTextEl('span', 'sev-tag sev-' + sev, sev + ' · ' + (f.code || 'INFO')));
                    li.appendChild(createTextEl('span', '', f.message || ''));
                    findingsList.appendChild(li);
                });
            }

            const lockedWrap = $('res-locked-pills');
            lockedWrap.replaceChildren();
            const locked = Array.isArray(d.locked_insights) ? d.locked_insights : [];
            locked.forEach((field) => {
                lockedWrap.appendChild(createTextEl('span', 'locked-pill', '🔒 ' + field));
            });

            $('domain-result').classList.add('show');
        } catch (_) {
            $('domain-error').textContent = 'Erro de rede ao executar diagnóstico de domínio.';
            $('domain-error').style.display = 'block';
        } finally {
            $('btn-domain-submit').disabled = false;
        }
    });
})();
</script>
</body>
</html>
