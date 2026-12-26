<?php
/**
 * Grid402 // Verificador Gratuito de E-mail B2B Zero-PII (/verificador-email-b2b)
 *
 * Ferramenta isca 100% SSR em PT-BR conectada ao endpoint POST /api/v1/tools/email-check:
 * - Verifica sintaxe RFC, registros DNS MX, SPF, DMARC, provedor gratuito e descartável
 * - Zero-PII: nenhum e-mail é gravado em disco, cache ou logs
 * - Rate-limit dedicado de 5 verificações gratuitas/dia por IP HMAC + funil para Pix/n8n
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/services/tools_rate_limit.php';

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/verificador-email-b2b', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$dailyLimit = max(1, (int) grid402_env('GRID402_TOOLS_EMAIL_DAILY_LIMIT', '5'));
$quotaNow = grid402_tools_rate_limit_check('email_check', null, $dailyLimit, false);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificador Gratuito de E-mail B2B (LGPD) | Grid402</title>
    <meta name="description" content="Cheque entregabilidade de e-mails B2B (RFC, MX, SPF, DMARC e descartáveis) grátis e Zero-PII: nenhum endereço é salvo em disco, logs ou listas.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/verificador-email-b2b', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Verificador Gratuito de E-mail B2B (LGPD) | Grid402',
    'description' => 'Cheque entregabilidade de e-mails B2B (RFC, MX, SPF, DMARC e descartáveis) grátis e Zero-PII: nenhum endereço é salvo em disco, logs ou listas.',
    'path' => '/verificador-email-b2b',
    'card' => 'global',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Verificador de E-mail B2B Zero-PII",
      "url": "https://grid402.online/verificador-email-b2b",
      "applicationCategory": "DeveloperApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Auditoria gratuita de entregabilidade de e-mail B2B (RFC, MX, SPF, DMARC e domínios descartáveis) sem armazenamento de PII.",
      "offers": {
        "@type": "Offer",
        "price": "0",
        "priceCurrency": "BRL"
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
        { "@type": "ListItem", "position": 3, "name": "Verificador de E-mail B2B", "item": "https://grid402.online/verificador-email-b2b" }
      ]
    }
    </script>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; --amber:#F59E0B; --red:#EF4444; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.6; }
        .wrap { max-width:920px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .badge-top { display:inline-flex; align-items:center; gap:.45rem; background:rgba(16,185,129,.12); color:#34D399; border:1px solid rgba(16,185,129,.35); border-radius:999px; padding:.28rem .8rem; font-size:.8rem; font-weight:700; margin-bottom:.9rem; }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:clamp(1.7rem,4vw,2.35rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .7rem; }
        .lead { color:var(--muted); font-size:1.02rem; max-width:760px; margin:0 0 1.4rem; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:1.4rem; margin-bottom:1.25rem; }
        .card-highlight { border-color:rgba(0,240,255,.45); box-shadow:0 10px 30px rgba(0,82,255,.15); }
        .form-row { display:grid; grid-template-columns:1fr auto; gap:.75rem; align-items:end; }
        @media (max-width:640px) { .form-row { grid-template-columns:1fr; } }
        label { display:block; font-size:.85rem; font-weight:600; color:#CBD5E1; margin-bottom:.35rem; }
        .input { width:100%; padding:.82rem .95rem; border-radius:9px; border:1px solid var(--border); background:#050914; color:#fff; font-size:.96rem; font-family:'JetBrains Mono',monospace; }
        .input:focus, button:focus-visible, a:focus-visible { outline:2px solid var(--cyan); outline-offset:2px; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:.82rem 1.25rem; border-radius:9px; border:0; font-weight:700; cursor:pointer; text-decoration:none; font-size:.92rem; }
        .btn-primary { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-stripe { background:linear-gradient(135deg,#4F46E5,#6366F1); color:#F8FAFC; }
        .btn-outline { background:transparent; border:1px solid var(--border); color:var(--text); }
        .quota-bar { margin-top:.65rem; font-size:.84rem; color:var(--muted); }
        .result-box { display:none; margin-top:1.15rem; background:#070E20; border:1px solid var(--border); border-radius:12px; padding:1.15rem; }
        .result-box.show { display:block; }
        .verdict-pill { display:inline-block; padding:.25rem .75rem; border-radius:999px; font-weight:800; font-size:.82rem; }
        .v-VALID { background:rgba(16,185,129,.15); color:#34D399; border:1px solid rgba(16,185,129,.4); }
        .v-RISKY { background:rgba(245,158,11,.15); color:#FBBF24; border:1px solid rgba(245,158,11,.4); }
        .v-INVALID { background:rgba(239,68,68,.15); color:#F87171; border:1px solid rgba(239,68,68,.4); }
        .signals { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.7rem; margin-top:.9rem; }
        .sig { background:var(--surface); border:1px solid var(--border); border-radius:9px; padding:.7rem .85rem; }
        .sig-v { font-weight:800; font-size:1.05rem; color:#fff; }
        .sig-l { font-size:.76rem; color:var(--muted); }
        .upsell-429 { display:none; margin-top:1rem; background:rgba(245,158,11,.12); border:1px solid rgba(245,158,11,.45); border-radius:12px; padding:1.15rem; }
        .upsell-429.show { display:block; }
        .upsell-box { background:linear-gradient(135deg,rgba(16,185,129,.12),rgba(0,82,255,.12)); border:1px solid rgba(16,185,129,.45); border-radius:14px; padding:1.35rem; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <div class="badge-top">🛡️ Zero-PII &amp; Zero-Retention (LGPD) · MX / SPF / DMARC</div>
    <h1>Verificador Gratuito de E-mail B2B (MX, SPF, DMARC e Descartáveis)</h1>
    <p class="lead">
        Descubra em segundos se um e-mail corporativo possui servidor MX ativo, autenticação SPF/DMARC ou se pertence a um domínio temporário/descartável. Processado 100% em RAM — <strong>nunca gravamos o e-mail consultado em disco</strong>.
    </p>

    <section class="card card-highlight" aria-labelledby="email-tool-heading">
        <h2 id="email-tool-heading" style="margin-top:0;font-size:1.15rem;">Auditoria Instantânea de Entregabilidade</h2>
        <form id="email-check-form" class="form-row">
            <div>
                <label for="email-input">Endereço de e-mail para auditar:</label>
                <input type="email" id="email-input" class="input" placeholder="contato@empresa.com.br" required autocomplete="off" />
            </div>
            <div>
                <button type="submit" class="btn btn-primary" id="btn-email-submit">Verificar E-mail</button>
            </div>
        </form>
        <div class="quota-bar" id="email-quota-bar">
            Cota gratuita restante hoje: <strong id="quota-rem-val"><?php echo (int) $quotaNow['remaining']; ?></strong> / <?php echo (int) $quotaNow['limit']; ?> verificações
        </div>

        <div id="email-error" style="display:none;margin-top:.85rem;color:#FCA5A5;font-size:.9rem;" role="alert"></div>

        <div id="email-limit-card" class="upsell-429" role="region" aria-live="polite">
            <strong style="color:#FCD34D;">Você atingiu o limite gratuito de <?php echo (int) $dailyLimit; ?> consultas de hoje.</strong>
            <p style="margin:.4rem 0 .85rem;color:#FDE68A;font-size:.92rem;">
                Continue validando leads e cadastros no n8n, Python ou Node por apenas <strong>R$ 0,03 por e-mail</strong> com o Starter Pass via Pix (R$ 12 = 400 validações), assinatura mensal recorrente ou cartão internacional (Stripe USD).
            </p>
            <div style="display:flex;gap:.65rem;flex-wrap:wrap;">
                <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Liberar 400 validações por R$ 12 no Pix</a>
                <a href="/pass#monthly-subscriptions" class="btn btn-primary">Assinar Mensal (R$ 29/mês)</a>
                <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-stripe">💳 Stripe USD ($5)</a>
                <a href="/zero-pii-email-verification-api" class="btn btn-outline">Ver documentação da API →</a>
            </div>
        </div>

        <div id="email-result" class="result-box" aria-live="polite">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
                <div>
                    <span id="res-verdict" class="verdict-pill v-VALID">VALID</span>
                    <span style="margin-left:.6rem;font-weight:700;" id="res-score">Score: 100/100</span>
                </div>
                <span style="font-size:.82rem;color:var(--muted);" id="res-hash"></span>
            </div>
            <div class="signals" id="res-signals"></div>
        </div>
    </section>

    <section class="upsell-box" aria-labelledby="upsell-email-title">
        <h2 id="upsell-email-title" style="margin-top:0;font-size:1.25rem;color:#34D399;">Valide leads automaticamente antes de gastar tokens de IA ou disparos de e-mail</h2>
        <p style="margin:.4rem 0 1rem;color:#E2E8F0;">
            Integre <code>POST /api/v1/email-verify</code> (JSON body) no <strong>n8n, Make, CRM ou MCP</strong> por apenas <strong>1 crédito</strong> por verificação (R$ 12 no Pix = 400 leads auditados, <strong>Pro Mensal R$ 29/mês</strong> = 1.500 cr ou <strong>Stripe USD $5</strong> = 1.000 cr).
        </p>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
            <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Comprar Starter Pass Pix (R$ 12 = 400 créditos)</a>
            <a href="/pass#monthly-subscriptions" class="btn btn-primary">Planos Mensais (R$ 29 / R$ 99)</a>
            <a href="/pass?tier=starter_usd&amp;lang=en" class="btn btn-stripe">💳 Stripe USD ($5 · 1.000 cr)</a>
            <a href="/zero-pii-email-verification-api" class="btn btn-outline">Documentação API &amp; n8n →</a>
        </div>
    </section>

    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_verificador_email',
        'links' => [
            ['href' => '/alternativa-zerobounce-zero-pii', 'label' => 'Comparativo: Alternativa ZeroBounce Zero-PII', 'type' => 'comparison'],
            ['href' => '/guias', 'label' => 'Hub de Guias Técnicos (/guias)', 'type' => 'guide'],
            ['href' => '/zero-pii-email-verification-api', 'label' => 'API Zero-PII Email Verification', 'type' => 'guide'],
        ],
    ]); ?>
</main>

<script>
(function () {
    const $ = (id) => document.getElementById(id);

    function trackUmami(ev, data) {
        try { if (window.umami && typeof window.umami.track === 'function') window.umami.track(ev, data || {}); } catch (_) {}
    }

    $('email-check-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        $('email-error').style.display = 'none';
        $('email-limit-card').classList.remove('show');
        const email = ($('email-input').value || '').trim();
        if (!email) return;

        $('btn-email-submit').disabled = true;
        try {
            const r = await fetch('/api/v1/tools/email-check', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ email: email })
            });
            const d = await r.json();
            if (d.quota_remaining_today != null) {
                $('quota-rem-val').textContent = String(d.quota_remaining_today);
            }
            if (r.status === 429) {
                $('email-result').classList.remove('show');
                $('email-limit-card').classList.add('show');
                return;
            }
            if (!r.ok || !d.ok) {
                $('email-result').classList.remove('show');
                $('email-error').textContent = d.message || 'Endereço de e-mail inválido.';
                $('email-error').style.display = 'block';
                return;
            }

            trackUmami('seo_tool_email_check', { verdict: d.verdict });

            const pill = $('res-verdict');
            pill.textContent = d.verdict || 'VALID';
            pill.className = 'verdict-pill v-' + (d.verdict || 'VALID');
            $('res-score').textContent = 'Score de Entregabilidade: ' + (d.deliverability_score ?? 0) + '/100';
            $('res-hash').textContent = 'SHA-256: ' + String(d.email_hash_sha256 || '').slice(0, 16) + '...';

            const items = [
                { v: d.has_mx ? 'Ativo (' + (d.mx_count || 1) + ')' : 'Ausente', l: 'Registros MX' },
                { v: d.has_spf ? 'Configurado' : 'Ausente', l: 'Política SPF' },
                { v: d.has_dmarc ? 'Configurado' : 'Ausente', l: 'Política DMARC' },
                { v: d.disposable ? 'SIM (Risco)' : 'Não', l: 'Domínio Descartável' },
                { v: d.free_provider ? 'Gratuito' : 'Corporativo', l: 'Tipo de Provedor' },
                { v: d.role_based ? 'Sim (ex.: contato@)' : 'Pessoal', l: 'Caixa Funcional' }
            ];
            $('res-signals').innerHTML = items.map((it) => '<div class="sig"><div class="sig-v">' + it.v + '</div><div class="sig-l">' + it.l + '</div></div>').join('');
            $('email-result').classList.add('show');
        } catch (_) {
            $('email-error').textContent = 'Erro de rede ao verificar e-mail.';
            $('email-error').style.display = 'block';
        } finally {
            $('btn-email-submit').disabled = false;
        }
    });
})();
</script>
</body>
</html>
