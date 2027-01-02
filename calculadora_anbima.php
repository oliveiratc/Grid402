<?php
/**
 * Grid402 // Calculadora Gratuita de Dias Úteis ANBIMA (/calculadora-dias-uteis-anbima)
 *
 * Ferramenta isca 100% SSR em PT-BR (determinística, custo zero de upstream),
 * conectada ao endpoint público GET /api/v1/tools/anbima-calc com funil direto
 * para o Passe Financeiro (finance_pack R$ 29,90 = 10.000 cálculos) e /api-dias-uteis-anbima.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/services/tools_rate_limit.php';
require_once __DIR__ . '/services/workdays.php';

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/calculadora-dias-uteis-anbima', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$today = gmdate('Y-m-d');
$plus30 = gmdate('Y-m-d', strtotime('+30 days'));
$dailyLimit = max(1, (int) grid402_env('GRID402_TOOLS_ANBIMA_DAILY_LIMIT', '5'));
$quotaNow = grid402_tools_rate_limit_check('anbima_calc', null, $dailyLimit, false);
$initialCalc = grid402_service_workdays(['mode' => 'range', 'start_date' => $today, 'end_date' => $plus30]);
$initialHols = is_array($initialCalc['holidays_in_range'] ?? null) ? $initialCalc['holidays_in_range'] : [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calculadora de Dias Úteis ANBIMA Gratuita | Grid402</title>
    <meta name="description" content="Calcule dias úteis bancários na convenção ANBIMA/Febraban, projete vencimentos D+N e consulte feriados nacionais grátis. Integre via API REST.">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . '/calculadora-dias-uteis-anbima', ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => 'Calculadora de Dias Úteis ANBIMA Gratuita | Grid402',
    'description' => 'Calcule dias úteis bancários na convenção ANBIMA/Febraban, projete vencimentos D+N e consulte feriados nacionais grátis. Integre via API REST.',
    'path' => '/calculadora-dias-uteis-anbima',
    'card' => 'global',
    'locale' => 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "Grid402 Calculadora de Dias Úteis ANBIMA e Feriados Bancários",
      "url": "https://grid402.online/calculadora-dias-uteis-anbima",
      "applicationCategory": "FinanceApplication",
      "operatingSystem": "Web",
      "inLanguage": "pt-BR",
      "description": "Calculadora gratuita de dias úteis na convenção ANBIMA/Febraban, projeção D+N/D-N e calendário de feriados bancários nacionais.",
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
        { "@type": "ListItem", "position": 3, "name": "Calculadora ANBIMA", "item": "https://grid402.online/calculadora-dias-uteis-anbima" }
      ]
    }
    </script>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --surface-2:#111C38; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; --red:#EF4444; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.6; }
        .wrap { max-width:960px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .badge-top { display:inline-flex; align-items:center; gap:.45rem; background:rgba(0,240,255,.1); color:var(--cyan); border:1px solid rgba(0,240,255,.35); border-radius:999px; padding:.28rem .8rem; font-size:.8rem; font-weight:700; margin-bottom:.9rem; }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:clamp(1.7rem,4vw,2.35rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .7rem; }
        .lead { color:var(--muted); font-size:1.02rem; max-width:780px; margin:0 0 1.5rem; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:1.4rem; margin-bottom:1.25rem; }
        .card-highlight { border-color:rgba(0,240,255,.45); box-shadow:0 10px 30px rgba(0,82,255,.15); }
        .tabs { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.1rem; }
        .tab-btn { padding:.55rem .95rem; border-radius:8px; border:1px solid var(--border); background:#070E20; color:var(--muted); font-weight:700; cursor:pointer; font-size:.88rem; }
        .tab-btn.active { background:rgba(0,240,255,.12); border-color:var(--cyan); color:#fff; }
        .grid-2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:.85rem; align-items:end; }
        label { display:block; font-size:.85rem; font-weight:600; color:#CBD5E1; margin-bottom:.35rem; }
        .input { width:100%; padding:.78rem .95rem; border-radius:9px; border:1px solid var(--border); background:#050914; color:#fff; font-size:.95rem; font-family:'JetBrains Mono',monospace; }
        .input:focus, button:focus-visible, a:focus-visible { outline:2px solid var(--cyan); outline-offset:2px; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:.78rem 1.2rem; border-radius:9px; border:0; font-weight:700; cursor:pointer; text-decoration:none; font-size:.92rem; }
        .btn-primary { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-outline { background:transparent; border:1px solid var(--border); color:var(--text); }
        .result-box { display:none; margin-top:1.15rem; background:#070E20; border:1px solid rgba(16,185,129,.45); border-radius:12px; padding:1.1rem; }
        .result-box.show { display:block; }
        .kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:.75rem; margin-bottom:.9rem; }
        .kpi { background:var(--surface); border:1px solid var(--border); border-radius:9px; padding:.75rem; }
        .kpi-val { font-size:1.45rem; font-weight:800; color:var(--cyan); font-family:'Space Grotesk',sans-serif; }
        .kpi-lbl { font-size:.78rem; color:var(--muted); }
        pre { background:#050914; border:1px solid var(--border); border-radius:10px; padding:.95rem; overflow-x:auto; color:#E2E8F0; font-size:.84rem; font-family:'JetBrains Mono',monospace; }
        .upsell { background:linear-gradient(135deg,rgba(16,185,129,.12),rgba(0,82,255,.12)); border:1px solid rgba(16,185,129,.45); border-radius:14px; padding:1.4rem; }
        .quota-bar { margin-top:.8rem; font-size:.86rem; color:var(--muted); }
        .upsell-429 { display:none; margin-top:1rem; background:rgba(245,158,11,.12); border:1px solid rgba(245,158,11,.45); border-radius:12px; padding:1.15rem; }
        .upsell-429.show { display:block; }
        table { width:100%; border-collapse:collapse; font-size:.86rem; margin-top:.6rem; }
        th, td { text-align:left; padding:.5rem .65rem; border-bottom:1px solid var(--border); }
        th { color:var(--muted); }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => '', 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <div class="badge-top">📅 Convenção ANBIMA / Febraban · <?php echo (int) $dailyLimit; ?> cálculos grátis/dia · API Pix R$ 0,003/req</div>
    <h1>Calculadora Gratuita de Dias Úteis ANBIMA e Vencimento D+N</h1>
    <p class="lead">
        Conte dias úteis bancários entre duas datas, projete vencimentos <strong>D+N / D-N</strong> de boletos, títulos e CDI, ou confira se uma data é dia útil bancário considerando Carnaval, Sexta-Feira Santa, Corpus Christi e todos os feriados nacionais.
    </p>

    <section class="card card-highlight" aria-labelledby="calc-heading">
        <h2 id="calc-heading" style="margin-top:0;font-size:1.15rem;">Simulador Online ANBIMA</h2>
        <div class="tabs" role="tablist" aria-label="Modo de cálculo">
            <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-mode="range">Contar dias úteis (entre datas)</button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-mode="project">Projetar vencimento (D+N / D-N)</button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-mode="check">Verificar data pontual</button>
        </div>

        <form id="anbima-form" class="grid-2">
            <div>
                <label for="calc-start">Data inicial (YYYY-MM-DD):</label>
                <input type="date" id="calc-start" class="input" value="<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>
            <div id="field-end">
                <label for="calc-end">Data final (YYYY-MM-DD):</label>
                <input type="date" id="calc-end" class="input" value="<?php echo htmlspecialchars($plus30, ENT_QUOTES, 'UTF-8'); ?>" />
            </div>
            <div id="field-days" style="display:none;">
                <label for="calc-days">Dias úteis (ex.: 5 para D+5 ou -3 para D-3):</label>
                <input type="number" id="calc-days" class="input" value="5" min="-3650" max="3650" />
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;" id="btn-calc-submit">Calcular Dias Úteis</button>
            </div>
        </form>
        <div class="quota-bar" id="anbima-quota-bar">
            Cota gratuita restante hoje: <strong id="anbima-quota-rem-val"><?php echo (int) $quotaNow['remaining']; ?></strong> / <?php echo (int) $quotaNow['limit']; ?> cálculos
        </div>

        <div id="anbima-limit-card" class="upsell-429<?php echo ((int) $quotaNow['remaining'] <= 0) ? ' show' : ''; ?>" role="region" aria-live="polite">
            <strong style="color:#FCD34D;">Você atingiu o limite gratuito de <?php echo (int) $dailyLimit; ?> cálculos ANBIMA de hoje.</strong>
            <p style="margin:.4rem 0 .85rem;color:#FDE68A;font-size:.92rem;">
                Libere <strong>10.000 cálculos financeiros</strong> por apenas <strong>R$ 29,90 no Pix</strong> (<code>R$ 0,003</code>/cálculo, validade 365 dias) para usar na API, ERP ou n8n, ou comece no Starter Pix por R$ 12 (400 cálculos).
            </p>
            <div style="display:flex;gap:.65rem;flex-wrap:wrap;">
                <a href="/pass?tier=finance_pack&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Liberar 10.000 cálculos por R$ 29,90 no Pix</a>
                <a href="/pass?tier=starter&amp;method=pix&amp;lang=pt" class="btn btn-outline">Starter Pix (R$ 12 · 400 cr)</a>
            </div>
        </div>

        <div id="calc-error" style="display:none;margin-top:.85rem;color:#FCA5A5;font-size:.9rem;" role="alert"></div>

        <div id="calc-result" class="result-box<?php echo (!empty($initialCalc['workdays']) || isset($initialCalc['workdays'])) ? ' show' : ''; ?>" aria-live="polite">
            <div class="kpis" id="calc-kpis">
                <?php if (isset($initialCalc['workdays'])): ?>
                <div class="kpi"><div class="kpi-val"><?php echo (int) $initialCalc['workdays']; ?></div><div class="kpi-lbl">Dias úteis ANBIMA</div></div>
                <div class="kpi"><div class="kpi-val"><?php echo (int) ($initialCalc['calendar_days'] ?? 0); ?></div><div class="kpi-lbl">Dias corridos</div></div>
                <div class="kpi"><div class="kpi-val"><?php echo count($initialHols); ?></div><div class="kpi-lbl">Feriados no período</div></div>
                <?php endif; ?>
            </div>
            <div id="calc-holidays-wrap" style="display:<?php echo !empty($initialHols) ? 'block' : 'none'; ?>;">
                <strong style="font-size:.9rem;color:#CBD5E1;">Feriados bancários no período:</strong>
                <table>
                    <thead><tr><th>Data</th><th>Feriado Nacional / Bancário</th></tr></thead>
                    <tbody id="calc-holidays-body">
                        <?php foreach ($initialHols as $hRow): ?>
                        <tr><td><code><?php echo htmlspecialchars((string) ($hRow['date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td><td><?php echo htmlspecialchars((string) ($hRow['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="upsell" aria-labelledby="upsell-title">
        <h2 id="upsell-title" style="margin-top:0;font-size:1.25rem;color:#34D399;">Precisa desse cálculo automático no seu ERP, boleto ou n8n?</h2>
        <p style="margin:.4rem 0 1rem;color:#E2E8F0;">
            Com o <strong>Passe Financeiro &amp; Automação (<code>finance_pack</code>)</strong> você paga apenas <strong>R$ 29,90 no Pix</strong> e libera <strong>10.000 chamadas</strong> válidas por 365 dias (<code>R$ 0,003</code> por cálculo) para usar em <code>/api/v1/workdays</code>, <code>/api/v1/holidays</code>, <code>/api/v1/indicators</code> (Selic, CDI, IPCA) e <code>/api/v1/forex</code> (PTAX).
        </p>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
            <a href="/pass?tier=finance_pack&amp;method=pix&amp;lang=pt" class="btn btn-pix">⚡ Ativar Passe Financeiro (R$ 29,90 · 10.000 cr)</a>
            <a href="/api-dias-uteis-anbima" class="btn btn-outline">Ver documentação da API ANBIMA →</a>
        </div>
    </section>

    <section class="card" style="margin-top:1.25rem;">
        <h2 style="margin-top:0;font-size:1.1rem;">Exemplo rápido via cURL / n8n</h2>
        <pre>curl -sL "https://grid402.online/api/v1/workdays?start_date=<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>&amp;days=5" \
  -H "X-Payment: pass_g402_SEU_TOKEN"</pre>
    </section>

    <?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
        'lang' => 'pt-BR',
        'context' => 'tool_calculadora_anbima',
        'links' => [
            ['href' => '/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api', 'label' => 'Guia: Dias Úteis ANBIMA e Boletos via API', 'type' => 'guide'],
            ['href' => '/api-dias-uteis-anbima', 'label' => 'API de Dias Úteis ANBIMA', 'type' => 'guide'],
            ['href' => '/guias', 'label' => 'Ver todos os Guias Técnicos', 'type' => 'guide'],
        ],
    ]); ?>
</main>

<script>
(function () {
    let mode = 'range';
    const $ = (id) => document.getElementById(id);

    function trackUmami(ev, data) {
        try { if (window.umami && typeof window.umami.track === 'function') window.umami.track(ev, data || {}); } catch (_) {}
    }

    document.querySelectorAll('.tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            mode = btn.getAttribute('data-mode') || 'range';
            document.querySelectorAll('.tab-btn').forEach((b) => {
                b.classList.toggle('active', b === btn);
                b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
            });
            $('field-end').style.display = mode === 'range' ? 'block' : 'none';
            $('field-days').style.display = mode === 'project' ? 'block' : 'none';
        });
    });

    async function runCalc(e) {
        if (e) e.preventDefault();
        $('calc-error').style.display = 'none';
        $('anbima-limit-card').classList.remove('show');
        const start = $('calc-start').value;
        let qs = 'mode=' + encodeURIComponent(mode) + '&start_date=' + encodeURIComponent(start);
        if (mode === 'range') {
            qs += '&end_date=' + encodeURIComponent($('calc-end').value);
        } else if (mode === 'project') {
            qs += '&days=' + encodeURIComponent($('calc-days').value);
        } else {
            qs = 'mode=check&date=' + encodeURIComponent(start);
        }

        try {
            const r = await fetch('/api/v1/tools/anbima-calc?' + qs);
            const d = await r.json().catch(() => ({}));
            if (r.status === 429) {
                $('anbima-quota-rem-val').textContent = '0';
                $('anbima-limit-card').classList.add('show');
                $('calc-result').classList.remove('show');
                trackUmami('seo_tool_anbima_limit_429', { mode: mode });
                return;
            }
            if (!r.ok || !d.ok) {
                $('calc-result').classList.remove('show');
                $('calc-error').textContent = d.message || 'Parâmetros de data inválidos.';
                $('calc-error').style.display = 'block';
                return;
            }
            if (typeof d.quota_remaining_today === 'number') {
                $('anbima-quota-rem-val').textContent = String(d.quota_remaining_today);
            }
            trackUmami('seo_tool_anbima_calc', { mode: mode });

            const kpis = [];
            if (d.mode === 'range') {
                kpis.push({ val: d.workdays, lbl: 'Dias úteis ANBIMA' });
                kpis.push({ val: d.calendar_days, lbl: 'Dias corridos' });
                kpis.push({ val: (d.holidays_in_range || []).length, lbl: 'Feriados no período' });
            } else if (d.mode === 'projection') {
                kpis.push({ val: d.target_date, lbl: 'Vencimento projetado' });
                kpis.push({ val: d.calendar_days, lbl: 'Dias corridos totais' });
                kpis.push({ val: d.workdays, lbl: 'Dias úteis contados' });
            } else {
                kpis.push({ val: d.is_workday ? 'SIM' : 'NÃO', lbl: 'É dia útil bancário?' });
                kpis.push({ val: d.description || d.day_type, lbl: 'Classificação' });
                kpis.push({ val: d.next_workday || d.date, lbl: 'Próximo dia útil' });
            }
            $('calc-kpis').innerHTML = kpis.map((k) => '<div class="kpi"><div class="kpi-val">' + String(k.val) + '</div><div class="kpi-lbl">' + String(k.lbl) + '</div></div>').join('');

            const hols = d.holidays_in_range || [];
            if (hols.length > 0) {
                $('calc-holidays-wrap').style.display = 'block';
                $('calc-holidays-body').innerHTML = hols.map((h) => '<tr><td><code>' + h.date + '</code></td><td>' + h.name + '</td></tr>').join('');
            } else {
                $('calc-holidays-wrap').style.display = 'none';
            }
            $('calc-result').classList.add('show');
        } catch (_) {
            $('calc-error').textContent = 'Erro de comunicação com o servidor.';
            $('calc-error').style.display = 'block';
        }
    }

    $('anbima-form').addEventListener('submit', runCalc);
})();
</script>
</body>
</html>
