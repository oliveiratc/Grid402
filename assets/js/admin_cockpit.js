const __ADMIN_INIT = window.GRID402_ADMIN_INIT || {};
const SERVICES_CATALOG = Array.isArray(__ADMIN_INIT.servicesCatalog) ? __ADMIN_INIT.servicesCatalog : [];
const SERVICES_PRICING = (__ADMIN_INIT.servicesPricing && typeof __ADMIN_INIT.servicesPricing === "object") ? __ADMIN_INIT.servicesPricing : {};
let currentDailyHistory = Array.isArray(__ADMIN_INIT.dailyHistory) ? __ADMIN_INIT.dailyHistory : [];
let currentChartMetric = 'requests';
let chart14dInstance = null;
let currentFeedFilter = 'all';
let currentFeedSearchText = '';

function safeHtmlText(str) {
    return String(str ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}

/* ====== Navegação por 6 Abas (com aliases retrocompatíveis) ====== */
const TAB_HASH_ALIASES = {
    'tab-resumo': 'tab-resumo', 'overview': 'tab-resumo',
    'tab-tendencias': 'tab-tendencias', 'trends': 'tab-tendencias',
    'tab-audiencia': 'tab-audiencia', 'growth': 'tab-audiencia',
    'tab-receita': 'tab-receita', 'passes': 'tab-receita',
    'tab-saude': 'tab-saude', 'health': 'tab-saude',
    'tab-eventos': 'tab-eventos', 'telemetry': 'tab-eventos',
};
const TAB_ORDER = ['tab-resumo', 'tab-tendencias', 'tab-audiencia', 'tab-receita', 'tab-saude', 'tab-eventos'];

function renderTrendsPanel(snapshot, trends) {
    const closed = (day, date) => Boolean(date) && String(day.generated_at ?? '').slice(0, 10) > date;
    if (snapshot && typeof snapshot === 'object') {
        const isClosed = closed(snapshot, snapshot.date);
        const score = isClosed ? String(snapshot.trend_score ?? 'N/D') : 'N/D';
        const scoreColor = score === 'ALTA' ? '#10B981' : (score === 'QUEDA' ? '#EF4444' : '#F59E0B');
        const scoreEl = document.getElementById('trend-kpi-score');
        if (scoreEl) {
            scoreEl.textContent = score;
            scoreEl.style.color = scoreColor;
        }
        const headEl = document.getElementById('trend-kpi-headline');
        if (headEl) headEl.textContent = isClosed
            ? String(snapshot.summary_headline ?? '')
            : 'Variação disponível para snapshots de dias encerrados.';

        const rev = snapshot.revenue || {};
        const aud = snapshot.audience || {};
        const revEl = document.getElementById('trend-kpi-rev');
        if (revEl) revEl.textContent = 'US$ ' + Number(rev.today_usdc || 0).toFixed(4);
        const revSub = document.getElementById('trend-kpi-rev-sub');
        if (revSub) revSub.textContent = Number(rev.paid_requests || 0) + ' registros pagos (legado)';

        const umamiBadge = document.getElementById('trend-umami-api-badge');
        if (umamiBadge) {
            const uSt = String(aud.umami_status || 'unavailable');
            const uHttp = Number(aud.umami_http_status || 0);
            const uReason = String(aud.umami_reason || '');
            let uText = 'Umami API: UNAVAILABLE';
            let uClr = '#FDE68A';
            let uBdr = '#F59E0B';
            if (uSt === 'live') {
                uText = 'Umami API: LIVE'; uClr = '#34D399'; uBdr = '#10B981';
            } else if (uReason === 'missing_env') {
                uText = 'Umami Hobby (API exige Pro) · Visitantes via Zero-DB'; uClr = '#38BDF8'; uBdr = '#0284C7';
            } else if (uHttp > 0) {
                uText = 'Umami API: UNAVAILABLE · HTTP ' + uHttp; uClr = '#FCA5A5'; uBdr = '#EF4444';
            } else if (uReason === 'network_error' || uReason === 'curl_init_failed') {
                uText = 'Umami API: UNAVAILABLE · erro de rede'; uClr = '#FCA5A5'; uBdr = '#EF4444';
            }
            umamiBadge.textContent = uText;
            umamiBadge.style.color = uClr;
            umamiBadge.style.borderColor = uBdr;
        }
        const umamiLive = (String(aud.umami_status || '') === 'live' || Number(aud.umami_visitors || 0) > 0);
        const localUv = Number(aud.unique_visitors_local || 0);
        const showLocalUv = !umamiLive && localUv > 0;
        const viewsDisplay = Number(aud.umami_pageviews || 0) > 0 ? Number(aud.umami_pageviews || 0) : Number(aud.human_page_views || 0);
        const visLabelEl = document.getElementById('trend-kpi-visitors-label');
        if (visLabelEl) visLabelEl.textContent = umamiLive ? 'Visitantes Web (Umami 24h)' : (showLocalUv ? 'Visitantes Únicos 24h (Zero-DB)' : 'Audiência Web 24h (Zero-DB)');
        const visEl = document.getElementById('trend-kpi-visitors');
        if (visEl) visEl.textContent = String(umamiLive ? Number(aud.umami_visitors || 0) : (showLocalUv ? localUv : viewsDisplay));
        const visSub = document.getElementById('trend-kpi-visitors-sub');
        if (visSub) {
            const suffix = umamiLive
                ? (viewsDisplay + ' views')
                : (showLocalUv
                    ? (viewsDisplay + ' views HTML · <a href="https://cloud.umami.is" target="_blank" rel="noopener noreferrer" style="color: var(--accent);">Umami Hobby ↗</a>')
                    : 'views HTML humanos · <a href="https://cloud.umami.is" target="_blank" rel="noopener noreferrer" style="color: var(--accent);">Umami Hobby ↗</a>');
            visSub.innerHTML = suffix;
        }

        const balEl = document.getElementById('trend-kpi-balance');
        if (balEl) balEl.textContent = 'US$ ' + Number(rev.wallets_balance_total_usdc || 0).toFixed(4);
        const balSub = document.getElementById('trend-kpi-balance-sub');
        if (balSub) {
            balSub.textContent = 'Base: US$ ' + Number(rev.wallet_base_usdc || 0).toFixed(4) + ' · Solana: US$ ' + Number(rev.wallet_solana_usdc || 0).toFixed(4);
        }
    }

    const tbody = document.getElementById('trends-history-tbody');
    const daysObj = trends && typeof trends === 'object' ? trends.days : null;
    if (tbody && daysObj && typeof daysObj === 'object') {
        const keys = Object.keys(daysObj).sort().reverse();
        if (keys.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding: 1rem; color: var(--text-muted);">Nenhum histórico diário disponível ainda.</td></tr>';
        } else {
            tbody.innerHTML = keys.map(dKey => {
                const d = daysObj[dKey] || {};
                const dRev = d.revenue || {};
                const dAud = d.audience || {};
                const dScore = closed(d, dKey) ? String(d.trend_score ?? 'N/D') : 'N/D';
                const clr = dScore === 'ALTA' ? '#10B981' : (dScore === 'QUEDA' ? '#EF4444' : '#F59E0B');
                const rowViews = Number(dAud.umami_pageviews || 0) > 0 ? Number(dAud.umami_pageviews || 0) : Number(dAud.human_page_views || 0);
                return '<tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono); font-weight: 600; color: #fff;">' + safeHtmlText(dKey) + '</td>'
                    + '<td style="padding: 0.6rem; font-weight: 700; color: ' + clr + ';">' + safeHtmlText(dScore) + '</td>'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono); color: #00F0FF; font-weight: 700;">US$ ' + Number(dRev.today_usdc || 0).toFixed(4) + '</td>'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono);">' + Number(dRev.paid_requests || 0) + '</td>'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono);">'
                    + (Number(dAud.umami_visitors || 0) > 0
                        ? Number(dAud.umami_visitors || 0)
                        : (Number(dAud.unique_visitors_local || 0) > 0
                            ? (Number(dAud.unique_visitors_local || 0) + ' <small style="color: var(--text-muted); font-size: 0.68rem;">Zero-DB</small>')
                            : '0'))
                    + '</td>'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono);">' + rowViews + '</td>'
                    + '<td style="padding: 0.6rem; font-family: var(--font-mono); color: var(--text-muted);">US$ ' + Number(dRev.wallets_balance_total_usdc || 0).toFixed(4) + '</td>'
                    + '</tr>';
            }).join('');
        }
    }
}

async function triggerManualTrendReport() {
    const btn = document.getElementById('btn-force-trend-report');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '⏳ Gerando...';
    }
    try {
        const res = await fetch('/admin?api=generate_trend_report', {
            method: 'POST',
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();
        if (data.status === 'success' && data.snapshot) {
            renderTrendsPanel(data.snapshot, data.trends);
            if (btn) btn.textContent = '✅ Atualizado!';
            setTimeout(() => { if (btn) { btn.disabled = false; btn.textContent = '⚡ Gerar Relatório Agora'; } }, 2000);
            if (typeof fetchLiveStats === 'function') fetchLiveStats(true);
        } else {
            alert('Falha ao gerar relatório: ' + (data.message || 'Erro desconhecido'));
            if (btn) { btn.disabled = false; btn.textContent = '⚡ Gerar Relatório Agora'; }
        }
    } catch (e) {
        alert('Erro de conexão ao gerar relatório: ' + e.message);
        if (btn) { btn.disabled = false; btn.textContent = '⚡ Gerar Relatório Agora'; }
    }
}

function activateTab(tabId, updateHash = true) {
    const resolved = TAB_HASH_ALIASES[tabId] || 'tab-resumo';
    document.querySelectorAll('.tab-btn').forEach(btn => {
        const active = btn.getAttribute('data-tab') === resolved;
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
        btn.setAttribute('tabindex', active ? '0' : '-1');
    });
    document.querySelectorAll('.tab-panel').forEach(panel => {
        panel.classList.toggle('is-active', panel.id === resolved);
    });
    if (updateHash && window.location.hash !== '#' + resolved) {
        history.replaceState(null, '', '#' + resolved);
    }
    if (resolved === 'tab-resumo' && chart14dInstance) {
        chart14dInstance.resize();
    }
}

function syncTabFromHash() {
    const raw = (window.location.hash || '').replace(/^#/, '');
    if (raw && TAB_HASH_ALIASES[raw]) {
        activateTab(TAB_HASH_ALIASES[raw], false);
    }
}

document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => activateTab(btn.getAttribute('data-tab')));
    btn.addEventListener('keydown', (e) => {
        const idx = TAB_ORDER.indexOf(btn.getAttribute('data-tab'));
        let nextIdx = idx;
        if (e.key === 'ArrowRight') nextIdx = (idx + 1) % TAB_ORDER.length;
        else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + TAB_ORDER.length) % TAB_ORDER.length;
        else if (e.key === 'Home') nextIdx = 0;
        else if (e.key === 'End') nextIdx = TAB_ORDER.length - 1;
        else return;
        e.preventDefault();
        const nextId = TAB_ORDER[nextIdx];
        activateTab(nextId);
        const targetBtn = document.getElementById('btn-' + nextId);
        if (targetBtn) targetBtn.focus();
    });
});
window.addEventListener('hashchange', syncTabFromHash);

function toggleSettingsDrawer(forceState) {
    const drawer = document.getElementById('settings-drawer');
    const btn = document.getElementById('btn-toggle-settings');
    if (!drawer || !btn) return;
    const next = typeof forceState === 'boolean' ? forceState : !drawer.classList.contains('is-open');
    drawer.classList.toggle('is-open', next);
    btn.classList.toggle('is-active', next);
    btn.setAttribute('aria-expanded', next ? 'true' : 'false');
}

/* ====== Gráfico Chart.js v4 com Fallback Gracioso ====== */
const CHART_SERIES_META = {
    requests: { label: 'Requisições', bg: 'rgba(0, 240, 255, 0.55)', border: '#00F0FF' },
    page_views: { label: 'Page Views (HTML)', bg: 'rgba(56, 189, 248, 0.55)', border: '#38BDF8' },
    paid: { label: 'Registros pagos (legado)', bg: 'rgba(148, 163, 184, 0.65)', border: '#94A3B8' },
    commercial_queries: { label: 'Consultas comerciais observadas até o corte', bg: 'rgba(16, 185, 129, 0.65)', border: '#10B981' },
};

function setChartMetric(metricKey) {
    if (!CHART_SERIES_META[metricKey]) return;
    currentChartMetric = metricKey;
    document.querySelectorAll('[data-chart-metric]').forEach(btn => {
        btn.classList.toggle('active', btn.getAttribute('data-chart-metric') === metricKey);
    });
    renderDailyChart14d(currentDailyHistory);
}

function renderDailyChart14d(history) {
    if (!Array.isArray(history) || history.length === 0) return;
    currentDailyHistory = history;
    renderDailyTable14d(history);

    const wrap = document.getElementById('chart-14d-wrap');
    const fallback = document.getElementById('chart-14d-fallback');
    const canvas = document.getElementById('chart-14d-canvas');

    if (typeof window.Chart === 'undefined' || window.__chartJsLoadFailed || !canvas) {
        if (wrap) wrap.style.display = 'none';
        if (fallback) fallback.style.display = 'block';
        return;
    }
    if (wrap) wrap.style.display = 'block';
    if (fallback) fallback.style.display = 'none';

    const meta = CHART_SERIES_META[currentChartMetric] || CHART_SERIES_META.requests;
    const labels = history.map(d => String(d.label || d.date || ''));
    const field = currentChartMetric === 'paid' ? 'legacy_paid' : currentChartMetric;
    const values = history.map(d => d[field] == null ? null : Number(d[field]));

    if (chart14dInstance) {
        chart14dInstance.data.labels = labels;
        chart14dInstance.data.datasets[0].label = meta.label;
        chart14dInstance.data.datasets[0].data = values;
        chart14dInstance.data.datasets[0].backgroundColor = meta.bg;
        chart14dInstance.data.datasets[0].borderColor = meta.border;
        chart14dInstance.update('none');
        return;
    }

    chart14dInstance = new window.Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: meta.label,
                data: values,
                backgroundColor: meta.bg,
                borderColor: meta.border,
                borderWidth: 1.5,
                borderRadius: 5,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#0B132B',
                    borderColor: '#00F0FF',
                    borderWidth: 1,
                    titleColor: '#00F0FF',
                    bodyColor: '#F8FAFC',
                    callbacks: {
                        title: (items) => {
                            const idx = items[0] ? items[0].dataIndex : 0;
                            const d = currentDailyHistory[idx] || {};
                            return '📅 ' + String(d.date || d.label || '');
                        },
                        label: (ctx) => {
                            const d = currentDailyHistory[ctx.dataIndex] || {};
                            return [
                                'Requisições: ' + Number(d.requests || 0).toLocaleString('pt-BR'),
                                'Page Views: ' + Number(d.page_views || 0).toLocaleString('pt-BR'),
                                'Registros pagos (legado): ' + (d.legacy_paid == null ? 'N/D' : Number(d.legacy_paid).toLocaleString('pt-BR')),
                                'Consultas comerciais observadas até o corte: ' + (d.commercial_queries == null ? 'N/D' : Number(d.commercial_queries).toLocaleString('pt-BR')),
                                String(d.commercial_coverage_label || 'Sem cobertura'),
                                'Receita: US$ ' + Number(d.usdc || 0).toFixed(4),
                            ];
                        },
                    },
                },
            },
            scales: {
                x: { ticks: { color: '#94A3B8', font: { family: 'JetBrains Mono', size: 11 } }, grid: { color: 'rgba(255,255,255,0.04)' } },
                y: { beginAtZero: true, ticks: { color: '#94A3B8', font: { family: 'JetBrains Mono', size: 11 } }, grid: { color: 'rgba(255,255,255,0.06)' } },
            },
        },
    });
}

function renderDailyTable14d(history) {
    const tbody = document.getElementById('daily-history-14d-tbody');
    if (!tbody || !Array.isArray(history)) return;
    const rows = [...history].reverse();
    let html = '';
    rows.forEach(d => {
        html += `<tr>
            <td><strong>${safeHtmlText(d.label || '')}</strong> <span style="color: var(--text-muted); font-size: 0.72rem;">(${safeHtmlText(d.date || '')})</span></td>
            <td>${Number(d.requests || 0).toLocaleString('pt-BR')}</td>
            <td>${Number(d.page_views || 0).toLocaleString('pt-BR')}</td>
            <td>${d.legacy_paid == null ? 'N/D' : Number(d.legacy_paid).toLocaleString('pt-BR')}</td>
            <td>${d.commercial_queries == null ? 'N/D' : Number(d.commercial_queries).toLocaleString('pt-BR')}
                <small>${safeHtmlText(d.commercial_coverage_label || 'Sem cobertura')}</small></td>
            <td>US$ ${Number(d.usdc || 0).toFixed(4).replace('.', ',')}</td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

/* ====== Renderizadores Executivos ====== */
function renderTodayVsYesterday(tvsy) {
    if (!tvsy || !tvsy.metrics) return;
    const m = tvsy.metrics;
    const fmtCount = value => value == null ? 'N/D' : Number(value).toLocaleString('pt-BR');
    const lbl = document.getElementById('tvsy-dates-label');
    if (lbl) lbl.textContent = tvsy.period_label;

    const hdrToday = document.getElementById('header-today-pill');
    if (hdrToday) {
        hdrToday.innerHTML = `Hoje (${safeHtmlText(tvsy.today_label || '')}): <strong>${fmtCount(m.requests?.today)}</strong> reqs · <strong>${fmtCount(m.page_views?.today)}</strong> views · <strong>${fmtCount(m.paid?.today)}</strong> registros pagos (legado)`;
    }

    const tbody = document.getElementById('tvsy-tbody');
    if (!tbody) return;
    const specs = [
        { key: 'paid', label: 'Registros pagos (legado)', fmt: 'int' },
        { key: 'requests', label: 'Chamadas de API (Inclui 402/Sandbox)', fmt: 'int' },
        { key: 'page_views', label: 'Page Views HTML (Humanos)', fmt: 'int' },
        { key: 'bot_views', label: 'Page Views Bots/Crawlers (Filtrados)', fmt: 'int' },
        { key: 'revenue_usdc', label: 'Valor registrado na telemetria (USDC)', fmt: 'usdc' },
        { key: 'revenue_brl', label: 'Estimativa da telemetria (BRL)', fmt: 'brl' },
        { key: 'new_wallets', label: 'Novas Wallets Conectadas', fmt: 'int' },
    ];
    const fmtVal = (val, fmt) => {
        if (val == null) return 'N/D';
        if (fmt === 'usdc') return Number(val).toLocaleString('pt-BR', { minimumFractionDigits: 4, maximumFractionDigits: 4 }) + ' USDC';
        if (fmt === 'brl') return 'R$ ' + Number(val || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return Number(val || 0).toLocaleString('pt-BR');
    };
    let html = '';
    specs.forEach(s => {
        const row = m[s.key] ?? {};
        html += `<tr>
            <td style="font-family: var(--font-sans); font-weight: 600; color: #fff;">${s.label}</td>
            <td><strong>${fmtVal(row.today, s.fmt)}</strong></td>
            <td style="color: var(--text-muted);">${fmtVal(row.yesterday, s.fmt)}</td>
            <td style="color: var(--accent);">${fmtVal(row.total, s.fmt)}</td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderAlerts(alerts, summary) {
    const sum = summary || { high: 0, medium: 0, low: 0, total: (alerts || []).length };
    const hEl = document.getElementById('header-alert-high');
    const mEl = document.getElementById('header-alert-medium');
    const lEl = document.getElementById('header-alert-low');
    const tabBadge = document.getElementById('tab-badge-alerts');
    if (hEl) {
        hEl.className = 'strip-pill alert-pill-btn ' + (Number(sum.high || 0) > 0 ? 'danger' : 'ok');
        hEl.innerHTML = 'Alta: <strong>' + Number(sum.high || 0) + '</strong>';
    }
    if (mEl) {
        mEl.className = 'strip-pill alert-pill-btn ' + (Number(sum.medium || 0) > 0 ? 'warn' : '');
        mEl.innerHTML = 'Média: <strong>' + Number(sum.medium || 0) + '</strong>';
    }
    if (lEl) lEl.innerHTML = 'Baixa: <strong>' + Number(sum.low || 0) + '</strong>';
    if (tabBadge) tabBadge.textContent = String(Number(sum.total || 0));

    const box = document.getElementById('alerts-container');
    if (!box) return;
    if (!Array.isArray(alerts) || alerts.length === 0) {
        box.innerHTML = '<div class="alert-item sev-ok"><div class="alert-head"><span class="alert-title">✅ Nenhum ponto de atenção ativo</span></div><div class="alert-detail">Todos os indicadores operacionais e de conversão estão dentro dos limiares saudáveis.</div></div>';
        return;
    }
    let html = '';
    alerts.forEach(al => {
        const sev = String(al.severity || 'low');
        const sevLbl = sev === 'high' ? 'ALTA' : (sev === 'medium' ? 'MÉDIA' : 'BAIXA');
        html += `<div class="alert-item sev-${safeHtmlText(sev)}">
            <div class="alert-head">
                <span class="sev-tag ${safeHtmlText(sev)}">${sevLbl}</span>
                <span class="alert-title">${safeHtmlText(al.title || '')}</span>
            </div>
            <div class="alert-detail">${safeHtmlText(al.detail || '')}</div>
            <div class="alert-action">→ ${safeHtmlText(al.action || '')}</div>
        </div>`;
    });
    box.innerHTML = html;
}

function renderOperationalHealth(oh) {
    if (!oh) return;
    const up = Number(oh.services_up || 0);
    const tot = Number(oh.services_total || 25);
    const u30 = Number(oh.uptime_30d_pct || 100);
    const p50 = Number(oh.latency_p50_ms || 0);
    const p95 = Number(oh.latency_p95_ms || 0);

    const hdrPill = document.getElementById('header-services-pill');
    if (hdrPill) {
        hdrPill.className = 'strip-pill ' + (up >= tot && tot > 0 ? 'ok' : 'warn');
        hdrPill.innerHTML = `🟢 <strong>${up}/${tot} UP</strong> · Uptime 30d: ${u30.toFixed(1).replace('.', ',')}%`;
    }
    const svEl = document.getElementById('health-services-up');
    if (svEl) { svEl.textContent = `${up}/${tot} UP`; svEl.style.color = (up >= tot && tot > 0) ? '#10B981' : '#F59E0B'; }
    const uEl = document.getElementById('health-uptime-30d');
    if (uEl) uEl.textContent = 'Uptime 30d: ' + u30.toFixed(2).replace('.', ',') + '%';
    const latEl = document.getElementById('health-latencies');
    if (latEl) latEl.textContent = p50.toFixed(1).replace('.', ',') + ' / ' + p95.toFixed(1).replace('.', ',') + ' ms';
    const colV = document.getElementById('health-collector-val');
    const colS = document.getElementById('health-collector-sub');
    if (colV) { colV.textContent = oh.collector_stale ? 'ATRASADO' : 'SAUDÁVEL'; colV.style.color = oh.collector_stale ? '#EF4444' : '#10B981'; }
    if (colS) colS.textContent = oh.collector_age_sec === null ? 'Ausente' : ('Atualizado há ' + Number(oh.collector_age_sec) + 's');
    const facV = document.getElementById('health-facilitator-val');
    const facS = document.getElementById('health-facilitator-sub');
    if (facV) {
        facV.textContent = oh.cdp_configured ? 'CDP + PAYAI' : String(oh.facilitator_mode || 'unknown').toUpperCase();
        facV.style.color = oh.facilitator_mode === 'settle' ? '#10B981' : '#F59E0B';
    }
    if (facS) facS.textContent = `${oh.facilitator_host || 'local'} · ${Number(oh.multichain_accepts || 4)} chains${oh.solana_enabled ? ' · Solana ON' : ''}`;
    const sanV = document.getElementById('health-sanctions-val');
    const sanS = document.getElementById('health-sanctions-sub');
    if (sanV && oh.sanctions_available !== undefined) {
        const fresh = String(oh.sanctions_freshness || 'UNAVAILABLE').toUpperCase();
        sanV.textContent = oh.sanctions_available ? fresh : 'AUSENTE';
        sanV.style.color = (oh.sanctions_available && fresh === 'FRESH') ? '#10B981' : (oh.sanctions_available ? '#F59E0B' : '#EF4444');
    }
    if (sanS && oh.sanctions_available !== undefined) {
        if (oh.sanctions_available) {
            const agePart = (oh.sanctions_age_hours !== null && oh.sanctions_age_hours !== undefined) ? (' · ' + Number(oh.sanctions_age_hours).toFixed(1).replace('.', ',') + 'h') : '';
            sanS.textContent = Number(oh.sanctions_total_entities || 0).toLocaleString('pt-BR') + ' ent. · ' + Number(oh.sanctions_total_addresses || 0).toLocaleString('pt-BR') + ' wallets' + agePart;
        } else {
            sanS.textContent = 'Fail-closed ativo (/ofac 503)';
        }
    }
    const intV = document.getElementById('health-integrations-val');
    const rpcS = document.getElementById('health-rpc-sub');
    if (intV) intV.textContent = `RapidAPI: ${oh.rapidapi_configured ? ('OK (' + Math.max(1, Number(oh.rapidapi_count || 1)) + ')') : 'OFF'} · TG: ${oh.telegram_configured ? 'OK' : 'OFF'}`;
    if (rpcS) rpcS.textContent = 'Base Mainnet RPC: ' + (oh.rpc_operational ? 'Operacional' : 'Indisponível');
}

function renderPaidVsTotalServices(commercialMap, serviceCounts, metricsRevMap) {
    const tbody = document.getElementById('paid-vs-total-services-tbody');
    if (!tbody || !serviceCounts) return;
    const revMap = metricsRevMap || {};
    const rows = SERVICES_CATALOG.map(svc => ({
        service: svc,
        paid: commercialMap == null ? null : Number(commercialMap[svc] ?? 0),
        real_usdc: Number(revMap[svc] || 0),
        total: Number(serviceCounts[svc] || 0),
        price: Number(SERVICES_PRICING[svc] ?? 0.005),
    })).sort((a, b) => (b.real_usdc - a.real_usdc) || (b.paid - a.paid) || (b.total - a.total));

    let html = '';
    rows.forEach(r => {
        let sig = '<span class="tag-low-traction">Sem tráfego</span>';
        if (r.service === 'summary') sig = '<span style="color: var(--text-muted); font-size: 0.72rem;">Gratuito (/status)</span>';
        else if (r.service === 'verify') sig = '<span style="color: var(--text-muted); font-size: 0.72rem;">Gratuito (/api/v1/verify)</span>';
        else if (r.paid === null) sig = '<span class="tag-low-traction">N/D</span>';
        else if (r.paid >= 30) sig = '<span style="color: var(--ok); font-size: 0.72rem; font-weight: 700;">Ativo (Pago)</span>';
        else if (r.paid > 0) sig = '<span style="color: #38BDF8; font-size: 0.72rem; font-weight: 600;">Com tração paga</span>';
        else if (r.total > 0) sig = '<span class="tag-low-traction">Sem consultas comerciais observadas</span>';

        html += `<tr>
            <td><strong>${safeHtmlText(r.service)}</strong></td>
            <td style="color: ${r.paid > 0 ? '#34D399' : 'var(--text-muted)'};"><strong>${r.paid ?? 'N/D'}</strong></td>
            <td style="color: ${r.real_usdc > 0 ? '#34D399' : 'var(--text-muted)'};">$${r.real_usdc.toFixed(4)}</td>
            <td>${r.total.toLocaleString('pt-BR')}</td>
            <td>${sig}</td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderBreakdownBars(containerId, attrName, countsObj, labelsObj, isFailure) {
    const el = document.getElementById(containerId);
    if (!el || !countsObj || !labelsObj) return;
    const vals = Object.values(countsObj).map(v => Number(v || 0));
    const maxVal = Math.max(1, ...vals);
    const total = vals.reduce((a, b) => a + b, 0);
    const grad = isFailure ? 'linear-gradient(90deg, #EF4444, #F59E0B)' : 'linear-gradient(90deg, #06B6D4, #10B981)';
    let html = '';
    Object.keys(labelsObj).forEach(key => {
        const cnt = Number(countsObj[key] || 0);
        if (cnt === 0 && key === 'unknown') return;
        const w = Math.round((cnt / maxVal) * 100);
        const sh = total > 0 ? Math.round((cnt / total) * 100) : 0;
        html += `<div class="bar-row" ${attrName}="${safeHtmlText(key)}">
            <span class="bar-label wide">${safeHtmlText(labelsObj[key])}</span>
            <div class="bar-track"><div class="bar-fill" style="width: ${w}%; background: ${grad};"></div></div>
            <span class="bar-count">${cnt} (${sh}%)</span>
        </div>`;
    });
    el.innerHTML = html;
}

function formatCountryMetaJs(rawCc) {
    const cc = String(rawCc || '').trim().toUpperCase();
    if (!/^[A-Z]{2}$/.test(cc) || ['XX', 'T1', 'A1', 'A2', 'O1', 'ZZ', 'GL'].includes(cc)) {
        return { code: '', flag: '🌐', name: 'Não identificado', short: '' };
    }
    const flag = String.fromCodePoint(0x1F1E6 + cc.charCodeAt(0) - 65, 0x1F1E6 + cc.charCodeAt(1) - 65);
    let name = cc;
    try {
        if (typeof Intl !== 'undefined' && typeof Intl.DisplayNames === 'function') {
            const dn = new Intl.DisplayNames(['pt-BR'], { type: 'region' });
            const resolved = dn.of(cc);
            if (resolved) name = resolved;
        }
    } catch (e) {}
    return { code: cc, flag, name, short: `${flag} ${cc}` };
}

function renderTopConsumers(consumers) {
    const tbody = document.getElementById('top-consumers-tbody');
    if (!tbody) return;
    if (!consumers || consumers.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">Aguardando eventos no buffer.</td></tr>';
        return;
    }
    let html = '';
    consumers.forEach(c => {
        let pCls = 'profile-agent';
        if (c.paid > 0) pCls = 'profile-paid';
        else if (c.sandbox > 0) pCls = 'profile-sandbox';
        else if (c.challenges > 5) pCls = 'profile-402';
        const rkCls = (c.rank <= 3) ? 'top-' + c.rank : '';
        const cm = formatCountryMetaJs(c.country_code);
        const flagPrefix = cm.code ? `<span title="${safeHtmlText(cm.name + ' (' + cm.code + ')')}" style="margin-right: 0.35rem;">${safeHtmlText(cm.flag)}</span>` : '';
        html += `<tr>
            <td><span class="rank-badge ${rkCls}">${c.rank}</span></td>
            <td>${flagPrefix}<code>${safeHtmlText(c.ip_masked)}</code></td>
            <td><strong>${c.total}</strong> <span style="font-size: 0.7rem; color: var(--text-muted);">(${c.paid}p)</span></td>
            <td><span class="tag-profile ${pCls}">${safeHtmlText(c.profile)}</span></td>
            <td><code style="color: var(--accent);">${safeHtmlText(c.favorite_service)}</code></td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderCountryRevenue(countries) {
    const el = document.getElementById('country-revenue-bars-container');
    if (!el || !Array.isArray(countries)) return;
    if (countries.length === 0) {
        el.innerHTML = '<div style="font-size: 0.8rem; color: var(--text-muted); padding: 0.65rem 0;">Nenhum faturamento por país registrado até o momento (novas compras Pix, x402 e Web3 passam a contabilizar o país de origem).</div>';
        return;
    }
    const top15 = countries.slice(0, 15);
    const maxVal = Math.max(0.0001, ...top15.map(c => Number(c.revenue_usdc || 0)));
    let html = '';
    top15.forEach(c => {
        const code = String(c.code || 'UNKNOWN');
        const flag = String(c.flag || '🌐');
        const name = String(c.name || 'Não identificado');
        const paidCnt = Number(c.paid_count || 0);
        const rev = Number(c.revenue_usdc || 0);
        const share = Number(c.share_pct || 0);
        const pct = rev > 0 ? Math.max(3, Math.round((rev / maxVal) * 100)) : (paidCnt > 0 ? 5 : 0);
        const disp = code !== 'UNKNOWN' ? `${flag} ${name} (${code})` : `${flag} ${name}`;
        html += `<div class="bar-row" data-country-code="${safeHtmlText(code)}">
            <span class="bar-label wide">${safeHtmlText(disp)} <small style="color: var(--text-muted);">(${paidCnt} pagas)</small></span>
            <div class="bar-track"><div class="bar-fill" style="width: ${pct}%; background: linear-gradient(90deg, #38BDF8, #10B981);"></div></div>
            <span class="bar-count">$${rev.toFixed(4)} (${share.toFixed(1).replace('.', ',')}%)</span>
        </div>`;
    });
    el.innerHTML = html;
}

function renderServiceRevenue(services) {
    const el = document.getElementById('service-revenue-bars-container');
    if (!el || !services) return;
    const paidOnly = services.filter(s => Number(s.real_usdc || 0) > 0 || Number(s.estimated_usdc || 0) > 0 || Number(s.paid_count || 0) > 0);
    if (paidOnly.length === 0) {
        el.innerHTML = '<div style="font-size: 0.8rem; color: var(--text-muted); padding: 0.65rem 0;">Nenhuma receita real por serviço registrada até o momento (desafios 402, sandbox e passes promocionais não entram neste cálculo).</div>';
        return;
    }
    const top10 = paidOnly.slice(0, 10);
    const maxVal = Math.max(0.0001, ...top10.map(s => Number(s.real_usdc ?? s.estimated_usdc ?? 0)));
    let html = '';
    top10.forEach(s => {
        const rev = Number(s.real_usdc ?? s.estimated_usdc ?? 0);
        const paidCnt = Number(s.paid_count || 0);
        const p = rev > 0 ? Math.round((rev / maxVal) * 100) : 0;
        html += `<div class="bar-row">
            <span class="bar-label wide">${safeHtmlText(s.service)} <small style="color: var(--text-muted);">(${paidCnt} pagas)</small></span>
            <div class="bar-track"><div class="bar-fill" style="width: ${p}%; background: linear-gradient(90deg, #10B981, #00F0FF);"></div></div>
            <span class="bar-count">$${rev.toFixed(4)}</span>
        </div>`;
    });
    el.innerHTML = html;
}

function renderRecentPulse(pulse) {
    if (!pulse) return;
    const winBadge = document.getElementById('pulse-window-badge');
    if (winBadge) winBadge.textContent = `1h: ${Number(pulse.last_1h_count || 0)} reqs • 6h: ${Number(pulse.last_6h_count || 0)} • 24h: ${Number(pulse.last_24h_count || 0)}`;
    const c402 = document.getElementById('pulse-402-clean');
    if (c402) c402.innerHTML = `${Number(pulse.challenge_402_clean || 0)} <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 500;">desafios</span>`;
    const pf = document.getElementById('pulse-payment-failures');
    if (pf) pf.textContent = `${Number(pulse.payment_failures || 0)} falhas • ${Number(pulse.paid_count || 0)} registros pagos recentes (legado)`;
    const sbx = document.getElementById('pulse-sandbox-free');
    if (sbx) sbx.innerHTML = `${Number(pulse.sandbox_count || 0)} <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 500;">sandbox</span>`;
    const fr = document.getElementById('pulse-free-sub');
    if (fr) fr.textContent = `${Number(pulse.free_count || 0)} chamadas gratuitas (summary/status)`;
    const errEl = document.getElementById('pulse-errors-recent');
    const errSub = document.getElementById('pulse-errors-sub');
    const errCount = Number(pulse.error_non_402_count || 0);
    if (errEl) { errEl.textContent = String(errCount); errEl.style.color = errCount === 0 ? '#10B981' : '#EF4444'; }
    if (errSub) errSub.textContent = errCount === 0 ? 'Zero 400/403/5xx nos últimos eventos' : 'Verificar feed recente abaixo';
    const topWrap = document.getElementById('pulse-top-services');
    if (topWrap) {
        const items = Array.isArray(pulse.top_recent_services) ? pulse.top_recent_services : [];
        if (items.length === 0) {
            topWrap.innerHTML = '<span style="font-size: 0.78rem; color: var(--text-muted);">Sem eventos recentes</span>';
        } else {
            topWrap.innerHTML = items.map(it => `<span style="font-size: 0.74rem; font-family: var(--font-mono); padding: 0.2rem 0.55rem; border-radius: 999px; background: rgba(0, 240, 255, 0.08); border: 1px solid rgba(0, 240, 255, 0.25); color: #E2E8F0;">${safeHtmlText(it.service)}: <strong>${Number(it.count || 0)}</strong></span>`).join('');
        }
    }
}

function formatBrtUtcTimestamp(isoStr, timeOnly) {
    const raw = String(isoStr || '').trim();
    if (!raw) return { brt: '-', utc: '' };
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return { brt: timeOnly ? raw.substr(11, 8) : raw, utc: '' };
    const brtTime = d.toLocaleTimeString('pt-BR', { timeZone: 'America/Sao_Paulo', hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
    if (timeOnly) {
        const utcTime = d.toLocaleTimeString('pt-BR', { timeZone: 'UTC', hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        return { brt: brtTime + ' BRT', utc: utcTime + ' UTC' };
    }
    const brtDate = d.toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit' });
    return { brt: brtDate + ' ' + brtTime + ' BRT', utc: raw };
}

let currentPaymentFailureFilter = 'all';

function setPaymentFailureFilter(filter) {
    currentPaymentFailureFilter = filter;
    document.querySelectorAll('#payment-failures-panel .filter-btn').forEach(b => b.classList.remove('active'));
    const btnId = filter === 'payer_failure' ? 'pf-filter-btn-payer' : (filter === 'compliance_probe' ? 'pf-filter-btn-probe' : 'pf-filter-btn-all');
    const activeBtn = document.getElementById(btnId);
    if (activeBtn) activeBtn.classList.add('active');
    applyPaymentFailureFilter();
}

function applyPaymentFailureFilter() {
    document.querySelectorAll('#payment-failures-tbody .pf-row').forEach(r => {
        const origin = r.getAttribute('data-failure-origin') || 'payer_failure';
        r.style.display = (currentPaymentFailureFilter === 'all' || origin === currentPaymentFailureFilter) ? '' : 'none';
    });
}

function renderRecentPaymentFailures(failures, summary) {
    const tbody = document.getElementById('payment-failures-tbody');
    if (!tbody || !Array.isArray(failures)) return;
    const sum = summary || {
        total: failures.length,
        payer_failure: failures.filter(f => (f.failure_origin || 'payer_failure') !== 'compliance_probe').length,
        compliance_probe: failures.filter(f => f.failure_origin === 'compliance_probe').length,
    };
    const setPfTxt = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = String(Number(v || 0)); };
    setPfTxt('pf-count-all', sum.total);
    setPfTxt('pf-count-payer', sum.payer_failure);
    setPfTxt('pf-count-probe', sum.compliance_probe);

    if (failures.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: var(--ok); padding: 1.25rem;">Nenhuma falha real de pagamento registrada recentemente.</td></tr>';
        return;
    }
    let html = '';
    failures.forEach(pf => {
        const dualTs = formatBrtUtcTimestamp(pf.ts || '', false);
        const st = Number(pf.status || 402);
        const origin = pf.failure_origin === 'compliance_probe' ? 'compliance_probe' : 'payer_failure';
        const originBadge = origin === 'compliance_probe'
            ? '<span class="tag-status" style="margin-top: 0.25rem; display: inline-block; background: rgba(148,163,184,0.16); color: #CBD5E1; border: 1px solid rgba(148,163,184,0.35);">Probe Conformidade</span>'
            : '<span class="tag-status" style="margin-top: 0.25rem; display: inline-block; background: rgba(245,158,11,0.16); color: #FCD34D; border: 1px solid rgba(245,158,11,0.4);">Pagador Real</span>';
        html += `<tr class="pf-row" data-failure-origin="${origin}">
            <td style="white-space: nowrap;"><div>${safeHtmlText(dualTs.brt)}</div>${dualTs.utc ? `<div style="font-size: 0.7rem; color: var(--text-muted);">${safeHtmlText(dualTs.utc)}</div>` : ''}</td>
            <td><strong>${safeHtmlText(pf.service || '')}</strong></td>
            <td><span class="tag-status status-${st}">HTTP ${st}</span></td>
            <td><div>${safeHtmlText(pf.payment_source || 'unknown')}</div>${originBadge}</td>
            <td style="font-family: var(--font-mono); font-size: 0.78rem; color: #FCA5A5; word-break: break-word;">
                <div>${safeHtmlText(pf.error || '')}</div>
                ${pf.proof_diag ? `<div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.25rem;">${safeHtmlText(pf.proof_diag)}</div>` : ''}
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
    applyPaymentFailureFilter();
}

function setFeedFilter(filter) {
    currentFeedFilter = filter;
    document.querySelectorAll('.feed-toolbar .filter-btn').forEach(b => b.classList.remove('active'));
    const activeBtn = document.getElementById('filter-btn-' + (filter === 'challenge_402' ? 'challenge' : (filter === 'blocked_403' ? 'blocked' : filter)));
    if (activeBtn) activeBtn.classList.add('active');
    applyFeedFilterAndSearch();
}

function applyFeedSearch() {
    const input = document.getElementById('feed-search-input');
    currentFeedSearchText = input ? input.value.trim().toLowerCase() : '';
    applyFeedFilterAndSearch();
}

function applyFeedFilterAndSearch() {
    const rows = document.querySelectorAll('.event-row');
    let visible = 0, paid = 0, sbx = 0, c402 = 0, b403 = 0;
    const classifiedCounts = { commercial: 0, qa: 0, promotion: 0, unknown: 0 };
    rows.forEach(r => {
        const t = r.getAttribute('data-type') || 'free';
        if (Object.hasOwn(classifiedCounts, t)) classifiedCounts[t]++;
        if (t === 'paid') paid++;
        if (t === 'sandbox') sbx++;
        if (t === 'challenge_402') c402++;
        if (t === 'blocked_403') b403++;
        const okF = currentFeedFilter === 'all' || t === currentFeedFilter;
        const okS = !currentFeedSearchText || r.textContent.toLowerCase().includes(currentFeedSearchText);
        r.style.display = (okF && okS) ? '' : 'none';
        if (okF && okS) visible++;
    });
    const setTxt = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
    for (const [key, count] of Object.entries(classifiedCounts)) setTxt('count-' + key, count);
    setTxt('count-all', rows.length); setTxt('count-paid', paid); setTxt('count-sandbox', sbx);
    setTxt('count-challenge', c402); setTxt('count-blocked', b403);
    setTxt('feed-visible-count', `Mostrando ${visible} de ${rows.length}`);
}

function renderRapidApiStatusBadge(rs) {
    const el = document.getElementById('runtime-rapidapi-badge');
    if (!el || !rs) return;
    const rOk = Boolean(rs.configured);
    const rCount = Number(rs.count || 0);
    el.style.color = rOk ? '#10B981' : '#94A3B8';
    el.innerHTML = 'RapidAPI Bridge: <strong>' + (rOk ? (rCount > 1 ? `ativo (${rCount} APIs)` : 'ativo') : 'inativo') + '</strong>';
}

function renderTelegramStatusBadge(tg) {
    const el = document.getElementById('runtime-telegram-badge');
    if (!el || !tg) return;
    const configured = Boolean(tg.configured);
    const last = tg.last_status || null;
    const label = configured ? 'configurado' : (tg.disabled ? 'desabilitado' : 'não configurado (.env)');
    el.style.color = configured ? ((last && !last.ok) ? '#F59E0B' : '#10B981') : '#EF4444';
    let suffix = '';
    if (last) suffix = last.ok ? ' · último HTTP 200' : (' · erro: ' + String(last.error || ('HTTP ' + (last.http_code || 0))));
    el.innerHTML = 'Telegram: <strong>' + safeHtmlText(label) + '</strong>' + safeHtmlText(suffix);
}

function applyGrowthMetricsToDom(gm) {
    if (!gm) return;
    const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
    setText('growth-wallets', Number(gm.wallets_connected || 0).toLocaleString('pt-BR'));
    setText('growth-paying-sub', `${Number(gm.wallets_paying || 0)} pagantes • ${Number(gm.identified_profiles || 0)} perfis M2M • retenção ${Number(gm.wallet_retention || 0).toFixed(1).replace('.', ',')}%`);
    setText('growth-conversion', Number(gm.conversion_first_payment || 0).toFixed(1) + '%');
    setText('growth-conversion-2', Number(gm.conversion_second_payment || 0).toFixed(1) + '%');
    setText('growth-revenue-wallet', 'US$ ' + Number(gm.revenue_per_wallet_usdc || 0).toFixed(4));
    setText('growth-builders', Number(gm.builders_registered || 0).toLocaleString('pt-BR'));
    setText('growth-referrals', Number(gm.referrals_registered || 0).toLocaleString('pt-BR'));
    setText('growth-promo-credits', Number(gm.promo_credits_total || 0).toLocaleString('pt-BR'));
}

let statsPollTimer = null;
let growthPollTimer = null;
let isFetchingLiveStats = false;
let isFetchingGrowth = false;
let liveStatsAbortController = null;
let consecutiveStatsErrors = 0;

function setLiveStatusBadge(state, detail = '') {
    const pill = document.getElementById('live-indicator-pill');
    const dot = document.getElementById('live-pulse-dot');
    const lbl = document.getElementById('live-timer-text');
    if (state === 'syncing') {
        if (lbl) lbl.textContent = 'Atualizando...';
        if (dot) dot.style.background = '#00F0FF';
        if (pill) pill.title = 'Buscando snapshot em tempo real...';
    } else if (state === 'error') {
        if (lbl) lbl.textContent = 'Reconectando...';
        if (dot) dot.style.background = '#F59E0B';
        if (pill) pill.title = 'Falha temporária no polling' + (detail ? (': ' + detail) : '');
    } else {
        const nowStr = new Date().toLocaleTimeString('pt-BR', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        if (lbl) lbl.textContent = 'Ao Vivo · ' + nowStr;
        if (dot) dot.style.background = '#10B981';
        if (pill) pill.title = 'Atualizado automaticamente às ' + nowStr;
    }
}

function scheduleNextGrowthPoll() {
    if (growthPollTimer) clearTimeout(growthPollTimer);
    const delay = document.hidden ? 30000 : 15000;
    growthPollTimer = setTimeout(() => fetchGrowthAdmin(false), delay);
}

async function fetchGrowthAdmin(isManual = false) {
    const manual = isManual === true;
    if (isFetchingGrowth && !manual) return;
    if (growthPollTimer) { clearTimeout(growthPollTimer); growthPollTimer = null; }
    isFetchingGrowth = true;
    const controller = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    const timeoutId = controller ? setTimeout(() => controller.abort(), 10000) : null;
    try {
        const res = await fetch('/admin?api=growth&_t=' + Date.now(), {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: controller ? controller.signal : undefined,
        });
        if (res.status === 401) { window.location.href = '/admin?expired=idle_timeout'; return; }
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        if (data && data.metrics) applyGrowthMetricsToDom(data.metrics);
    } catch (e) {
        if (!e || e.name !== 'AbortError') {
            console.warn('Erro ao buscar métricas de growth:', e);
        }
    } finally {
        if (timeoutId) clearTimeout(timeoutId);
        isFetchingGrowth = false;
        scheduleNextGrowthPoll();
    }
}

let userInteractedSinceLastTouch = false;
let lastSessionTouchAt = Date.now();
['mousemove', 'keydown', 'click', 'touchstart'].forEach(ev => {
    window.addEventListener(ev, () => { userInteractedSinceLastTouch = true; }, { passive: true });
});

function maskX402WalletShort(addr) {
    const s = String(addr || '').trim();
    if (!s) return '—';
    return s.length <= 12 ? s : (s.slice(0, 6) + '...' + s.slice(-4));
}

function renderX402scanPanel(xs) {
    if (!xs || typeof xs !== 'object') return;
    const status = String(xs.status || 'unavailable');
    const metaMap = {
        live: { label: 'Ao vivo', color: '#10B981' },
        cached: { label: 'Cache 5m', color: '#00F0FF' },
        stale_cache: { label: 'Cache anterior · upstream indisponível', color: '#F59E0B' },
        unavailable: { label: 'Indisponível', color: '#EF4444' },
    };
    const stMeta = metaMap[status] || metaMap.unavailable;
    const origin = xs.origin || {};
    const hasV2 = Boolean(origin.has_x402_v2);
    const serverUrl = String(xs.server_url || 'https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50');

    const sumBadge = document.getElementById('x402scan-summary-badge');
    if (sumBadge) {
        sumBadge.textContent = stMeta.label + (hasV2 ? ' · x402 v2' : '');
        sumBadge.style.color = stMeta.color;
        sumBadge.style.borderColor = stMeta.color;
    }
    const stBadge = document.getElementById('x402scan-status-badge');
    if (stBadge) {
        stBadge.textContent = stMeta.label;
        stBadge.style.color = stMeta.color;
    }
    const v2Badge = document.getElementById('x402scan-v2-badge');
    if (v2Badge) {
        v2Badge.textContent = hasV2 ? 'x402 v2 ativo' : 'x402';
    }

    const sumLink = document.getElementById('x402scan-summary-link');
    if (sumLink) sumLink.setAttribute('href', serverUrl);
    const panelLink = document.getElementById('x402scan-link');
    if (panelLink) panelLink.setAttribute('href', serverUrl);

    const wins = xs.windows || {};
    const d30 = wins.d30 || {};
    const sumMetrics = document.getElementById('x402scan-summary-metrics');
    if (sumMetrics) {
        if (d30.transactions !== null && d30.transactions !== undefined) {
            const txsFmt = Number(d30.transactions).toLocaleString('pt-BR');
            const volFmt = Number(d30.volume_usdc || 0).toFixed(4);
            const buyFmt = Number(d30.unique_buyers || 0);
            sumMetrics.innerHTML = `<strong>${txsFmt}</strong> txs · <strong style="color: #00F0FF;">US$ ${volFmt}</strong> · <strong>${buyFmt}</strong> buyers`;
        } else {
            sumMetrics.textContent = 'Índice x402scan indisponível no momento';
        }
    }

    const tbody = document.getElementById('x402scan-tbody');
    if (tbody) {
        const winDefs = [
            { key: 'd1', label: 'Últimas 24h (1d)' },
            { key: 'd7', label: 'Últimos 7 dias (7d)' },
            { key: 'd30', label: 'Últimos 30 dias (30d)' },
        ];
        tbody.innerHTML = winDefs.map(def => {
            const row = wins[def.key] || {};
            const hasData = row.transactions !== null && row.transactions !== undefined;
            const txsTxt = hasData ? Number(row.transactions).toLocaleString('pt-BR') : '—';
            const volTxt = (row.volume_usdc !== null && row.volume_usdc !== undefined)
                ? ('US$ ' + Number(row.volume_usdc).toFixed(4))
                : '—';
            const buyTxt = (row.unique_buyers !== null && row.unique_buyers !== undefined)
                ? String(Number(row.unique_buyers))
                : '—';
            const tsTxt = row.latest_tx_at ? safeHtmlText(String(row.latest_tx_at)) : '—';
            return `<tr data-x402scan-win="${def.key}"><td style="font-family: var(--font-sans); font-weight: 600; color: #fff;">${def.label}</td><td style="font-family: var(--font-mono);">${txsTxt}</td><td style="font-family: var(--font-mono); color: #00F0FF; font-weight: 700;">${volTxt}</td><td style="font-family: var(--font-mono);">${buyTxt}</td><td style="font-family: var(--font-mono); font-size: 0.78rem; color: var(--text-muted);">${tsTxt}</td></tr>`;
        }).join('');
    }

    const wMeta = document.getElementById('x402scan-wallets-meta');
    if (wMeta && xs.wallets) {
        wMeta.textContent = `Carteiras: EVM ${maskX402WalletShort(xs.wallets.evm)} · Solana ${maskX402WalletShort(xs.wallets.solana)}`;
    }
    const oUpd = document.getElementById('x402scan-origin-updated');
    if (oUpd) {
        oUpd.textContent = 'Atualizado no índice: ' + (origin.updated_at ? String(origin.updated_at) : '—');
    }
}

function scheduleNextStatsPoll() {
    if (statsPollTimer) clearTimeout(statsPollTimer);
    let delay = 5000;
    if (document.hidden || consecutiveStatsErrors >= 3) delay = 15000;
    statsPollTimer = setTimeout(() => fetchLiveStats(false), delay);
}

async function fetchLiveStats(isManual = false) {
    const manual = isManual === true;
    if (isFetchingLiveStats) {
        if (!manual) return;
        if (liveStatsAbortController) {
            try { liveStatsAbortController.abort(); } catch (e) {}
        }
    }
    if (statsPollTimer) { clearTimeout(statsPollTimer); statsPollTimer = null; }

    isFetchingLiveStats = true;
    const refreshBtn = document.getElementById('btn-manual-refresh');
    if (manual) {
        setLiveStatusBadge('syncing');
        if (refreshBtn) { refreshBtn.disabled = true; refreshBtn.textContent = '⏳ Atualizando...'; }
    }

    const controller = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    liveStatsAbortController = controller;
    const timeoutId = controller ? setTimeout(() => controller.abort(), 12000) : null;
    let sessionExpired = false;

    try {
        let statsUrl = '/admin?api=stats&_t=' + Date.now();
        if (manual || (userInteractedSinceLastTouch && (Date.now() - lastSessionTouchAt) > 30000)) {
            statsUrl += '&touch=1';
            userInteractedSinceLastTouch = false;
            lastSessionTouchAt = Date.now();
        }
        if (manual) {
            statsUrl += '&refresh=1';
        }
        const res = await fetch(statsUrl, {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: controller ? controller.signal : undefined,
        });
        if (res.status === 401) {
            sessionExpired = true;
            window.location.href = '/admin?expired=idle_timeout';
            return;
        }
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        if (!data || data.status !== 'success') throw new Error('Payload inválido');

        const setTxt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        const cockpitMetrics = data.cockpit_metrics_v1;
        for (const [id, label] of Object.entries(cockpitMetrics?.revenue_labels ?? {})) {
            setTxt(id, label);
        }
        for (const [id, label] of Object.entries(cockpitMetrics?.pass_activity?.labels ?? {})) {
            setTxt(id, label);
        }
        setTxt('kpi-total-reqs', Number(data.real_api_requests ?? data.total_requests ?? 0).toLocaleString('pt-BR'));
        setTxt('kpi-total-reqs-sub', 'Bruto: ' + Number(data.total_requests || 0).toLocaleString('pt-BR') + ' · ' + Number(data.total_crawler_requests || 0).toLocaleString('pt-BR') + ' crawlers x402');
        setTxt('kpi-total-visits', Number(data.total_page_views || 0).toLocaleString('pt-BR'));
        setTxt('kpi-today-visits', Number(data.today_page_views || 0).toLocaleString('pt-BR') + ' hoje · ' + Number(data.total_bot_views || 0).toLocaleString('pt-BR') + ' bots filtrados');
        if (Array.isArray(data.page_views_by_route)) {
            const pvTbody = document.getElementById('page-views-by-route-tbody');
            if (pvTbody) {
                pvTbody.textContent = '';
                if (data.page_views_by_route.length === 0) {
                    const tr = document.createElement('tr');
                    const td = document.createElement('td');
                    td.colSpan = 5;
                    td.style.cssText = 'color: var(--text-muted); text-align: center; padding: 1rem;';
                    td.textContent = 'Nenhuma visita humana por rota registrada ainda neste período.';
                    tr.appendChild(td);
                    pvTbody.appendChild(tr);
                } else {
                    const funnelSet = new Set(['/pass', '/dossie-kyb', '/calculadora-dias-uteis-anbima', '/lote-cnpj', '/verificador-email-b2b']);
                    data.page_views_by_route.forEach((row) => {
                        const tr = document.createElement('tr');
                        const routeStr = String(row.route || '/');
                        const isKey = funnelSet.has(routeStr);
                        const todayVal = Number(row.today || 0);
                        const totalVal = Number(row.total || 0);
                        const shareVal = Number(row.share_today_pct || 0);

                        const tdRoute = document.createElement('td');
                        const stRoute = document.createElement('strong');
                        stRoute.style.color = isKey ? '#38BDF8' : '#E2E8F0';
                        stRoute.textContent = routeStr;
                        tdRoute.appendChild(stRoute);

                        const tdRole = document.createElement('td');
                        tdRole.style.cssText = 'font-size: 0.82rem; color: ' + (isKey ? '#34D399' : 'var(--text-muted)') + ';';
                        tdRole.textContent = String(row.role || 'Página Pública / SEO');

                        const tdToday = document.createElement('td');
                        tdToday.style.color = todayVal > 0 ? '#34D399' : 'var(--text-muted)';
                        const stToday = document.createElement('strong');
                        stToday.textContent = todayVal.toLocaleString('pt-BR');
                        tdToday.appendChild(stToday);

                        const tdTotal = document.createElement('td');
                        tdTotal.textContent = totalVal.toLocaleString('pt-BR');

                        const tdShare = document.createElement('td');
                        tdShare.style.color = 'var(--text-muted)';
                        tdShare.textContent = shareVal.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';

                        tr.appendChild(tdRoute);
                        tr.appendChild(tdRole);
                        tr.appendChild(tdToday);
                        tr.appendChild(tdTotal);
                        tr.appendChild(tdShare);
                        pvTbody.appendChild(tr);
                    });
                }
            }
        }
        const err5xx = Number(data.error_5xx_count || 0);
        const slaEl = document.getElementById('kpi-sla-tech');
        if (slaEl) { slaEl.textContent = Number(data.technical_success_rate ?? 100).toFixed(1) + '%'; slaEl.style.color = err5xx === 0 ? '#10B981' : '#EF4444'; }
        setTxt('kpi-latency-p95', (err5xx === 0 ? 'Sem erros 5xx' : (err5xx + ' erro(s) 5xx')) + ' · Latência p95: ' + Number(data.latency_p95_ms || 0).toFixed(1).replace('.', ',') + ' ms');


        if (data.wallet_balances) {
            const w = data.wallet_balances;
            const totMulti = Number(w.total_usdc_balance ?? w.usdc_balance ?? 0);
            setTxt('kpi-wallet-usdc', 'US$ ' + Number(w.usdc_balance || 0).toFixed(4));
            const ethEl = document.getElementById('kpi-wallet-eth');
            if (ethEl) ethEl.innerHTML = `Reserva Gas: ${Number(w.eth_balance || 0).toFixed(5)} ETH · Total Multi-Chain: <strong>US$ ${totMulti.toFixed(4)}</strong>`;
            const mcEl = document.getElementById('kpi-wallet-multichain');
            if (mcEl && w.chains) {
                const pU = Number(w.chains.polygon?.usdc_balance || 0).toFixed(4);
                const aU = Number(w.chains.arbitrum?.usdc_balance || 0).toFixed(4);
                const sU = Number(w.chains.solana?.usdc_balance || 0).toFixed(4);
                const sSol = Number(w.chains.solana?.sol_balance || 0).toFixed(4);
                const sAta = w.chains.solana?.ata_initialized;
                const ataBadge = sAta === false ? ' <span style="color:#F59E0B;">(ATA ausente)</span>' : (sAta === true ? ' <span style="color:#10B981;">(ATA OK)</span>' : '');
                const solFlag = data.facilitator_status?.solana_enabled ? ' <span style="color:#10B981;">· x402 ON</span>' : ' <span style="color:#94A3B8;">· x402 OFF</span>';
                mcEl.innerHTML = `Poly: $${pU} · Arb: $${aU} · Sol: $${sU} (${sSol} SOL)${ataBadge}${solFlag}`;
            }
            const rpcEl = document.getElementById('kpi-rpc-status');
            if (rpcEl) { rpcEl.textContent = w.rpc_operational ? 'RPC ATIVO' : 'CACHE OFFLINE'; rpcEl.style.color = w.rpc_operational ? '#10B981' : '#F59E0B'; }
        }

        if (data.facilitator_status) {
            const fs = data.facilitator_status;
            const facBadge = document.getElementById('runtime-facilitator-badge');
            if (facBadge) {
                facBadge.style.color = fs.mode === 'settle' ? '#10B981' : '#F59E0B';
                const fLbl = fs.cdp_configured ? 'Coinbase CDP (Base) + PayAI' : (safeHtmlText(fs.host || 'local') + ' · ' + safeHtmlText(fs.auth_mode || ''));
                const sLbl = fs.solana_enabled ? ' · Solana ON' : ' · Solana OFF';
                facBadge.innerHTML = `Facilitador x402: <strong>${safeHtmlText(fs.mode || 'unknown')}</strong> (${fLbl} · ${Number(fs.multichain_accepts || 4)} chains${sLbl})`;
            }
        }
        if (data.rapidapi_status) renderRapidApiStatusBadge(data.rapidapi_status);
        if (data.collector_status) {
            const cs = data.collector_status;
            const colBadge = document.getElementById('runtime-collector-badge');
            if (colBadge) {
                colBadge.style.color = cs.summary_stale ? '#F59E0B' : '#10B981';
                const ageTxt = cs.summary_age_sec === null ? 'ausente' : (cs.summary_age_sec < 120 ? cs.summary_age_sec + 's atrás' : Math.round(cs.summary_age_sec / 60) + ' min atrás');
                colBadge.innerHTML = 'Coletor (/status): <strong>' + safeHtmlText(ageTxt) + '</strong>';
            }
        }
        if (data.telegram_status) renderTelegramStatusBadge(data.telegram_status);
        if (data.backup) {
            const bk = data.backup;
            const bkVal = document.getElementById('health-backup-val');
            const bkSub = document.getElementById('health-backup-sub');
            const bkMap = {
                ok: ['OK', '#10B981'],
                degraded: ['DEGRADADO', '#F59E0B'],
                stale: ['ATRASADO (>28h)', '#F59E0B'],
                failed: ['FALHA', '#EF4444'],
                never: ['AGUARDANDO', '#94A3B8'],
            };
            const [lbl, col] = bkMap[bk.status] || [String(bk.status || 'AGUARDANDO').toUpperCase(), '#94A3B8'];
            if (bkVal) { bkVal.textContent = lbl; bkVal.style.color = col; }
            if (bkSub) {
                const kb = (Number(bk.size_bytes || 0) / 1024).toFixed(1).replace('.', ',');
                const dtTxt = bk.last_success_at ? new Date(bk.last_success_at).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : 'Nunca executado';
                const lTxt = bk.local_ok ? 'Local OK' : 'Local OFF';
                const tgTxt = bk.telegram_configured ? (bk.telegram_ok ? 'TG OK' : 'TG ERRO') : 'TG OFF';
                const ghTxt = bk.github_configured ? (bk.github_ok ? 'GitHub OK' : 'GitHub ERRO') : 'GitHub OFF';
                const gTxt = bk.gcs_configured ? (bk.gcs_ok ? ' · GCS OK' : ' · GCS ERRO') : '';
                bkSub.textContent = `${dtTxt} · ${kb} KB (${Number(bk.files_count || 0)} arq.) · ${lTxt} · ${tgTxt} · ${ghTxt}${gTxt}`;
            }
        }
        if (data.x402scan) renderX402scanPanel(data.x402scan);
        if (data.mcp_funnel) renderMcpFunnel(data.mcp_funnel);
        if (data.subscriptions) {
            const sb = data.subscriptions;
            const sv = document.getElementById('health-sub-val');
            const ss = document.getElementById('health-sub-sub');
            if (sv) sv.textContent = `${Number(sb.active_count || 0)} ativas · R$ ${Number(sb.mrr_brl || 0).toFixed(2).replace('.', ',')}/mês`;
            if (ss) ss.textContent = `${Number(sb.renewals_total || 0)} ciclos renovados · ${Number(sb.topups_total || 0)} recargas (top-ups)`;
        }

        if (cockpitMetrics?.today_vs_yesterday) renderTodayVsYesterday(cockpitMetrics.today_vs_yesterday);
        if (data.alerts) renderAlerts(data.alerts, data.alerts_summary);
        if (data.operational_health) renderOperationalHealth(data.operational_health);
        if (data.growth_metrics) applyGrowthMetricsToDom(data.growth_metrics);
        if (data.daily_history_14d) renderDailyChart14d(data.daily_history_14d);
        if (data.top_consumers) renderTopConsumers(data.top_consumers);
        if (data.service_revenue) renderServiceRevenue(data.service_revenue);
        if (Array.isArray(data.country_revenue)) renderCountryRevenue(data.country_revenue);
        if (data.recent_pulse) renderRecentPulse(data.recent_pulse);
        if (data.service_counts) {
            renderPaidVsTotalServices(cockpitMetrics?.pass_activity?.commercial_by_service, data.service_counts, data.service_revenue_usdc || {});
            const sBars = document.getElementById('service-bars-container');
            if (sBars) {
                const maxS = Math.max(1, ...Object.values(data.service_counts).map(v => Number(v || 0)));
                sBars.innerHTML = SERVICES_CATALOG.map(s => {
                    const c = Number(data.service_counts[s] || 0);
                    const p = Math.round((c / maxS) * 100);
                    return `<div class="bar-row"><span class="bar-label">${safeHtmlText(s)}</span><div class="bar-track"><div class="bar-fill" style="width: ${p}%;"></div></div><span class="bar-count">${c}</span></div>`;
                }).join('');
            }
        }

        renderBreakdownBars('payment-source-bars-container', 'data-source-key', data.payment_sources, data.payment_source_labels, false);
        renderBreakdownBars('failure-bars-container', 'data-failure-key', data.failure_categories, data.failure_category_labels, true);

        if (Array.isArray(data.recent_payment_failures)) renderRecentPaymentFailures(data.recent_payment_failures, data.payment_failures_summary);

        const tbody = document.getElementById('recent-events-tbody');
        const events = data.recent_events || [];
        const sourceLabels = data.payment_source_labels || {};
        const failureLabels = data.failure_category_labels || {};
        if (tbody) {
            if (events.length === 0) {
                tbody.innerHTML = '<tr id="no-events-row"><td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">Nenhuma consulta registrada até o momento.</td></tr>';
            } else {
                tbody.innerHTML = events.map(ev => {
                    const dualTs = formatBrtUtcTimestamp(ev.timestamp || '', true);
                    const st = Number(ev.status || 200);
                    const rawType = ev.display_type || ev.type || (ev.is_paid ? 'paid' : 'free');
                    let typeBadge = '<span style="color: var(--text-muted); font-size: 0.74rem;">GRATUITO</span>';
                    if (rawType === 'paid') typeBadge = '<span class="tag-paid">PAGO (LEGADO)</span>';
                    else if (rawType === 'commercial') typeBadge = '<span class="tag-paid">COMERCIAL</span>';
                    else if (rawType === 'qa') typeBadge = '<span class="tag-source">QA</span>';
                    else if (rawType === 'promotion') typeBadge = '<span class="tag-source">PROMOÇÃO</span>';
                    else if (rawType === 'unknown') typeBadge = '<span class="tag-source">SEM CLASSIFICAÇÃO</span>';
                    else if (rawType === 'sandbox') typeBadge = '<span class="tag-status status-sandbox">SANDBOX (demo)</span>';
                    else if (rawType === 'challenge_402') typeBadge = '<span class="tag-status status-402">DESAFIO 402</span>';
                    else if (rawType === 'blocked_403') typeBadge = '<span class="tag-status status-403">BLOQUEADO 403</span>';

                    const fk = String(ev.failure_category || '');
                    const sk = String(ev.payment_source || '');
                    let orig = '<span style="color: var(--text-muted);">-</span>';
                    if (fk && fk !== 'unknown') orig = `<span class="tag-failure">${safeHtmlText(failureLabels[fk] || fk)}</span>`;
                    else if (sk && sk !== 'unknown') orig = `<span class="tag-source">${safeHtmlText(sourceLabels[sk] || sk)}</span>`;

                    const rawTx = String(ev.settlement_tx || ev.tx_hash || '');
                    const isHex = /^0x[a-f0-9]{64}$/i.test(rawTx);
                    const isSol = !isHex && /^[1-9A-HJ-NP-Za-km-z]{64,96}$/.test(rawTx);
                    let expBase = 'https://basescan.org/tx/';
                    if (isSol || sk === 'solana_spl') expBase = 'https://solscan.io/tx/';
                    else if (sk === 'evm_polygon') expBase = 'https://polygonscan.com/tx/';
                    else if (sk === 'evm_arbitrum') expBase = 'https://arbiscan.io/tx/';
                    else if (sk === 'evm_optimism') expBase = 'https://optimistic.etherscan.io/tx/';
                    else if (sk === 'evm_ethereum') expBase = 'https://etherscan.io/tx/';
                    const txHtml = (isHex || isSol)
                        ? `<a href="${expBase}${encodeURIComponent(rawTx)}" target="_blank" rel="noopener" class="tx-link">${safeHtmlText(rawTx.substr(0, 8))}...${safeHtmlText(rawTx.substr(-6))} ↗</a>`
                        : '<span style="color: var(--text-muted);">-</span>';

                    const cmEv = formatCountryMetaJs(ev.country_code);
                    const countryHtml = cmEv.code
                        ? `<span title="${safeHtmlText(cmEv.name)}" style="font-family: var(--font-mono); font-size: 0.76rem; color: #E2E8F0;">${safeHtmlText(cmEv.short)}</span>`
                        : '<span style="color: var(--text-muted);">-</span>';

                    return `<tr class="event-row" data-type="${safeHtmlText(rawType)}">
                        <td style="white-space: nowrap;"><div>${safeHtmlText(dualTs.brt)}</div>${dualTs.utc ? `<div style="font-size: 0.7rem; color: var(--text-muted);">${safeHtmlText(dualTs.utc)}</div>` : ''}</td>
                        <td><strong>${safeHtmlText(ev.service || '')}</strong></td>
                        <td><span class="tag-status status-${st}">HTTP ${st}</span></td>
                        <td>${typeBadge}</td>
                        <td>${orig}</td>
                        <td>${ev.is_paid ? '$' + safeHtmlText(ev.price_usdc) : '-'}</td>
                        <td>${txHtml}</td>
                        <td style="white-space: nowrap;">${countryHtml}</td>
                        <td style="color: var(--text-muted);">${safeHtmlText(ev.ip_masked || 'xxx.xxx.xxx.xxx')}</td>
                    </tr>`;
                }).join('');
            }
        }

        const billingPanel = document.getElementById('billing-funnel-mrr-panel');
        if (billingPanel && typeof cockpitMetrics?.billing_funnel_html === 'string') {
            billingPanel.outerHTML = cockpitMetrics.billing_funnel_html;
        }
        if (data.trends && data.trends.days && typeof data.trends.days === 'object') {
            const trendKeys = Object.keys(data.trends.days).sort().reverse();
            const latestTrendSnap = trendKeys.length > 0 ? data.trends.days[trendKeys[0]] : null;
            renderTrendsPanel(latestTrendSnap, data.trends);
        }

        consecutiveStatsErrors = 0;
        setLiveStatusBadge('live');
        setTxt('last-updated-text', 'Última atualização: ' + new Date().toLocaleTimeString('pt-BR'));
        applyFeedFilterAndSearch();
    } catch (e) {
        if (e && e.name === 'AbortError' && liveStatsAbortController !== controller) {
            return;
        }
        consecutiveStatsErrors++;
        console.error('Erro ao buscar stats em tempo real:', e);
        setLiveStatusBadge('error', e ? e.message : 'erro de rede');
    } finally {
        if (timeoutId) clearTimeout(timeoutId);
        if (liveStatsAbortController === controller) {
            liveStatsAbortController = null;
            isFetchingLiveStats = false;
        }
        if (manual && refreshBtn) {
            refreshBtn.disabled = false;
            refreshBtn.textContent = '🔄 Atualizar';
        }
        if (!sessionExpired) {
            scheduleNextStatsPoll();
        }
    }
}

/* ====== Modais de Segurança, Telegram e RapidAPI (100% preservados) ====== */
async function triggerTelegramTest() {
    const btn = document.getElementById('btn-test-telegram');
    if (!btn) return;
    const origText = btn.textContent;
    btn.disabled = true; btn.textContent = 'Enviando teste...';
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData(); fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=test_telegram', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal }, body: fd });
        const data = await res.json();
        if (data.telegram_status) renderTelegramStatusBadge(data.telegram_status);
        btn.textContent = data.success ? '✓ Alerta enviado!' : '✗ Falhou';
        if (!data.success && data.message) alert(data.message);
        setTimeout(() => { btn.textContent = origText; btn.disabled = false; }, 2500);
    } catch (err) {
        btn.textContent = '✗ Erro de rede';
        setTimeout(() => { btn.textContent = origText; btn.disabled = false; }, 2500);
    }
}

async function triggerSanctionsSync() {
    const btn = document.getElementById('btn-sync-sanctions');
    const fb = document.getElementById('sync-sanctions-feedback');
    if (!btn) return;
    const origText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Sincronizando 5 blocos...';
    if (fb) {
        fb.style.display = 'block';
        fb.style.color = '#94A3B8';
        fb.textContent = 'Baixando OFAC, ONU, UE, UK e DFAT (pode levar 20-60s)...';
    }
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData();
        fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=sync_sanctions', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal },
            body: fd
        });
        if (res.status === 401) {
            window.location.href = '/admin?expired=idle_timeout';
            return;
        }
        const data = await res.json();
        if (data && data.success) {
            const sanV = document.getElementById('health-sanctions-val');
            const sanS = document.getElementById('health-sanctions-sub');
            const hasDegraded = Boolean(data.degraded_sources && Object.keys(data.degraded_sources).length > 0);
            const freshness = (data.sanctions_index && data.sanctions_index.freshness_status) ? data.sanctions_index.freshness_status : 'FRESH';
            const ageHours = (data.sanctions_index && data.sanctions_index.age_hours !== null && data.sanctions_index.age_hours !== undefined)
                ? Number(data.sanctions_index.age_hours).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + 'h'
                : '0,0h';
            if (sanV) {
                sanV.textContent = freshness;
                sanV.style.color = (freshness === 'FRESH' && !hasDegraded) ? '#10B981' : '#F59E0B';
            }
            if (sanS) {
                sanS.textContent = Number(data.total_entities || 0).toLocaleString('pt-BR') + ' ent. · ' + Number(data.total_addresses || 0).toLocaleString('pt-BR') + ' wallets · ' + ageHours;
            }
            if (fb) {
                fb.style.color = hasDegraded ? '#F59E0B' : '#10B981';
                fb.textContent = data.message || 'Índice sincronizado com sucesso.';
            }
            if (typeof fetchLiveStats === 'function') fetchLiveStats(true);
        } else {
            if (fb) {
                fb.style.color = '#EF4444';
                fb.textContent = (data && (data.error || data.message)) ? (data.error || data.message) : 'Falha ao sincronizar.';
            }
        }
    } catch (err) {
        if (fb) {
            fb.style.color = '#EF4444';
            fb.textContent = 'Erro de rede ou timeout durante a sincronização.';
        }
    } finally {
        btn.disabled = false;
        btn.textContent = origText;
    }
}

async function uploadDfatXlsx(inputEl) {
    const file = inputEl && inputEl.files && inputEl.files[0];
    if (!file) return;
    const btn = document.getElementById('btn-upload-dfat');
    const fb = document.getElementById('sync-sanctions-feedback');
    const origText = btn ? btn.textContent : '📤 Importar XLSX DFAT';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Importando XLSX...';
    }
    if (fb) {
        fb.style.display = 'block';
        fb.style.color = '#94A3B8';
        fb.textContent = 'Validando XLSX da DFAT e consolidando os 5 blocos...';
    }
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData();
        fd.append('csrf_token', csrfVal);
        fd.append('dfat_xlsx', file);
        const res = await fetch('/admin?action=upload_dfat_xlsx', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal },
            body: fd
        });
        if (res.status === 401) {
            window.location.href = '/admin?expired=idle_timeout';
            return;
        }
        const data = await res.json();
        if (data && data.success) {
            const sanV = document.getElementById('health-sanctions-val');
            const sanS = document.getElementById('health-sanctions-sub');
            const hasDegraded = Boolean(data.degraded_sources && Object.keys(data.degraded_sources).length > 0);
            const freshness = (data.sanctions_index && data.sanctions_index.freshness_status) ? data.sanctions_index.freshness_status : 'FRESH';
            const ageHours = (data.sanctions_index && data.sanctions_index.age_hours !== null && data.sanctions_index.age_hours !== undefined)
                ? Number(data.sanctions_index.age_hours).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + 'h'
                : '0,0h';
            if (sanV) {
                sanV.textContent = freshness;
                sanV.style.color = (freshness === 'FRESH' && !hasDegraded) ? '#10B981' : '#F59E0B';
            }
            if (sanS) {
                sanS.textContent = Number(data.total_entities || 0).toLocaleString('pt-BR') + ' ent. · ' + Number(data.total_addresses || 0).toLocaleString('pt-BR') + ' wallets · ' + ageHours;
            }
            if (fb) {
                fb.style.color = hasDegraded ? '#F59E0B' : '#10B981';
                fb.textContent = data.message || 'XLSX DFAT importado com sucesso.';
            }
            if (typeof fetchLiveStats === 'function') fetchLiveStats(true);
        } else {
            if (fb) {
                fb.style.color = '#EF4444';
                fb.textContent = (data && (data.error || data.message)) ? (data.error || data.message) : 'Falha ao importar XLSX.';
            }
        }
    } catch (err) {
        if (fb) {
            fb.style.color = '#EF4444';
            fb.textContent = 'Erro de rede ou arquivo inválido ao enviar XLSX da DFAT.';
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = origText;
        }
        if (inputEl) inputEl.value = '';
    }
}

async function submitPartnerTestPass(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-issue-partner-pass');
    const fb = document.getElementById('partner-pass-feedback');
    const box = document.getElementById('partner-pass-result');
    const origText = btn ? btn.textContent : '🎟️ Emitir Test Pass';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Emitindo...';
    }
    if (fb) {
        fb.style.display = 'none';
    }
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData(document.getElementById('partner-pass-form'));
        fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=issue_partner_pass', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal },
            body: fd
        });
        if (res.status === 401) {
            window.location.href = '/admin?expired=idle_timeout';
            return;
        }
        const data = await res.json();
        if (data && data.success && data.pass_token) {
            const eps = Array.isArray(data.allowed_endpoints) && data.allowed_endpoints.length > 0
                ? data.allowed_endpoints.join(', ')
                : 'todos (exceto /pass)';
            const tokEl = document.getElementById('pp-token-output');
            const sumEl = document.getElementById('pp-summary-output');
            const curlEl = document.getElementById('pp-curl-output');
            if (tokEl) tokEl.textContent = data.pass_token;
            if (sumEl) sumEl.textContent = `Parceiro: ${data.partner_label} · ${data.credits_total} cr · ${data.daily_credit_limit} cr/dia · Expira: ${data.expires_at} · Endpoints: ${eps}`;
            const sampleEp = (Array.isArray(data.allowed_endpoints) && data.allowed_endpoints.length > 0) ? data.allowed_endpoints[0] : 'lei';
            if (curlEl) curlEl.textContent = `curl -H "X-Payment: ${data.pass_token}" "https://grid402.online/api/v1/pass/balance"`;
            if (box) box.style.display = 'block';
            if (fb) {
                fb.style.display = 'block';
                fb.style.color = '#10B981';
                fb.textContent = `Partner Test Pass emitido com sucesso (id: ${data.pass_id}).`;
            }
            if (typeof fetchLiveStats === 'function') fetchLiveStats(true);
        } else {
            if (box) box.style.display = 'none';
            if (fb) {
                fb.style.display = 'block';
                fb.style.color = '#EF4444';
                fb.textContent = (data && (data.error || data.message)) ? (data.error || data.message) : 'Falha ao emitir Partner Test Pass.';
            }
        }
    } catch (err) {
        if (fb) {
            fb.style.display = 'block';
            fb.style.color = '#EF4444';
            fb.textContent = 'Erro de rede ao emitir Partner Test Pass.';
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }
}

function copyPartnerPassToken() {
    const tok = document.getElementById('pp-token-output')?.textContent?.trim() || '';
    if (!tok || !navigator.clipboard) return;
    navigator.clipboard.writeText(tok).then(() => {
        const fb = document.getElementById('partner-pass-feedback');
        if (fb) {
            fb.style.display = 'block';
            fb.style.color = '#38BDF8';
            fb.textContent = 'Token copiado para a área de transferência.';
        }
    }).catch(() => {});
}

function openPasswordModal() {
    const ov = document.getElementById('password-modal-overlay');
    const al = document.getElementById('password-modal-alert');
    if (al) al.style.display = 'none';
    if (ov) ov.classList.add('active');
    document.getElementById('modal-curr-pass')?.focus();
}
function closePasswordModal() {
    document.getElementById('password-modal-overlay')?.classList.remove('active');
    document.getElementById('change-password-form')?.reset();
}
function handlePasswordOverlayClick(e) { if (e.target.id === 'password-modal-overlay') closePasswordModal(); }

async function submitPasswordChange(e) {
    e.preventDefault();
    const newUser = document.getElementById('modal-new-user')?.value.trim() || '';
    const twoFactorVal = document.getElementById('modal-2fa-telegram')?.checked ? '1' : '0';
    const currPass = document.getElementById('modal-curr-pass').value;
    const newPass = document.getElementById('modal-new-pass').value;
    const confirmPass = document.getElementById('modal-confirm-pass').value;
    const alertBox = document.getElementById('password-modal-alert');
    const btn = document.getElementById('btn-submit-password');
    if (newPass !== '' && newPass !== confirmPass) {
        alertBox.style.display = 'block'; alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
        alertBox.textContent = 'A nova senha e a confirmação não coincidem.'; return;
    }
    btn.disabled = true; btn.textContent = 'Salvando...';
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData();
        fd.append('current_password', currPass); fd.append('new_password', newPass); fd.append('new_password_confirm', confirmPass);
        fd.append('new_username', newUser); fd.append('two_factor_telegram', twoFactorVal); fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=change_password', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal }, body: fd });
        const data = await res.json();
        alertBox.style.display = 'block';
        if (data.success) {
            alertBox.style.background = 'rgba(16, 185, 129, 0.15)'; alertBox.style.color = '#34D399';
            alertBox.textContent = data.message || 'Segurança atualizada com sucesso!';
            const secTextEl = document.getElementById('runtime-security-text');
            if (secTextEl && typeof data.two_factor_telegram === 'boolean') {
                secTextEl.textContent = (data.two_factor_telegram ? '2FA Telegram ativo' : '2FA desativado') + ' · 30m timeout · IP/UA vinculado';
            }
            setTimeout(closePasswordModal, 1500);
        } else {
            alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
            alertBox.textContent = data.error || 'Não foi possível atualizar as configurações.';
        }
    } catch (err) {
        alertBox.style.display = 'block'; alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
        alertBox.textContent = 'Erro ao conectar ao servidor: ' + err.message;
    } finally { btn.disabled = false; btn.textContent = 'Salvar Segurança'; }
}

function openTelegramModal() {
    const al = document.getElementById('telegram-modal-alert'); if (al) al.style.display = 'none';
    document.getElementById('telegram-modal-overlay')?.classList.add('active');
    document.getElementById('modal-tg-token')?.focus();
}
function closeTelegramModal() {
    document.getElementById('telegram-modal-overlay')?.classList.remove('active');
    document.getElementById('telegram-config-form')?.reset();
}
function handleTelegramOverlayClick(e) { if (e.target.id === 'telegram-modal-overlay') closeTelegramModal(); }

async function submitTelegramConfig(e) {
    e.preventDefault();
    const tokenVal = document.getElementById('modal-tg-token').value.trim();
    const chatVal = document.getElementById('modal-tg-chat').value.trim();
    const alertBox = document.getElementById('telegram-modal-alert');
    const btn = document.getElementById('btn-submit-telegram');
    btn.disabled = true; btn.textContent = 'Salvando e testando...';
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData(); fd.append('bot_token', tokenVal); fd.append('chat_id', chatVal); fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=save_telegram_config', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal }, body: fd });
        const data = await res.json();
        if (data.telegram_status) renderTelegramStatusBadge(data.telegram_status);
        alertBox.style.display = 'block';
        if (data.success && data.test_sent) {
            alertBox.style.background = 'rgba(16, 185, 129, 0.15)'; alertBox.style.color = '#34D399';
            alertBox.textContent = data.message || 'Credenciais salvas e alerta de teste entregue!';
            setTimeout(closeTelegramModal, 1500);
        } else if (data.success) {
            alertBox.style.background = 'rgba(245, 158, 11, 0.15)'; alertBox.style.color = '#FBBF24';
            alertBox.textContent = data.message || 'Credenciais salvas, mas o teste falhou.';
        } else {
            alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
            alertBox.textContent = data.error || 'Não foi possível salvar as credenciais do Telegram.';
        }
    } catch (err) {
        alertBox.style.display = 'block'; alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
        alertBox.textContent = 'Erro ao conectar ao servidor: ' + err.message;
    } finally { btn.disabled = false; btn.textContent = 'Salvar e Testar'; }
}

function openRapidApiModal() {
    const al = document.getElementById('rapidapi-modal-alert'); if (al) al.style.display = 'none';
    document.getElementById('rapidapi-modal-overlay')?.classList.add('active');
    document.getElementById('modal-rapidapi-secret')?.focus();
}
function closeRapidApiModal() {
    document.getElementById('rapidapi-modal-overlay')?.classList.remove('active');
    document.getElementById('rapidapi-config-form')?.reset();
}
function handleRapidApiOverlayClick(e) { if (e.target.id === 'rapidapi-modal-overlay') closeRapidApiModal(); }

async function submitRapidApiConfig(e) {
    e.preventDefault();
    const secretVal = document.getElementById('modal-rapidapi-secret').value.trim();
    const alertBox = document.getElementById('rapidapi-modal-alert');
    const btn = document.getElementById('btn-submit-rapidapi');
    btn.disabled = true; btn.textContent = 'Salvando...';
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData(); fd.append('proxy_secret', secretVal); fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=save_rapidapi_config', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal }, body: fd });
        const data = await res.json();
        if (data.rapidapi_status) renderRapidApiStatusBadge(data.rapidapi_status);
        alertBox.style.display = 'block';
        if (data.success) {
            alertBox.style.background = 'rgba(16, 185, 129, 0.15)'; alertBox.style.color = '#34D399';
            alertBox.textContent = data.message || 'RapidAPI Bridge ativado com sucesso!';
            setTimeout(closeRapidApiModal, 1500);
        } else {
            alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
            alertBox.textContent = data.error || 'Não foi possível salvar o segredo RapidAPI.';
        }
    } catch (err) {
        alertBox.style.display = 'block'; alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
        alertBox.textContent = 'Erro ao conectar ao servidor: ' + err.message;
    } finally { btn.disabled = false; btn.textContent = 'Salvar'; }
}

async function clearRapidApiConfig() {
    const alertBox = document.getElementById('rapidapi-modal-alert');
    const btn = document.getElementById('btn-clear-rapidapi');
    btn.disabled = true; btn.textContent = 'Removendo...';
    try {
        const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const fd = new FormData(); fd.append('clear', '1'); fd.append('csrf_token', csrfVal);
        const res = await fetch('/admin?action=save_rapidapi_config', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfVal }, body: fd });
        const data = await res.json();
        if (data.rapidapi_status) renderRapidApiStatusBadge(data.rapidapi_status);
        alertBox.style.display = 'block';
        if (data.success) {
            alertBox.style.background = 'rgba(16, 185, 129, 0.15)'; alertBox.style.color = '#34D399';
            alertBox.textContent = data.message || 'Configuração RapidAPI removida.';
            const inp = document.getElementById('modal-rapidapi-secret'); if (inp) inp.value = '';
        } else {
            alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
            alertBox.textContent = data.error || 'Não foi possível remover a configuração.';
        }
    } catch (err) {
        alertBox.style.display = 'block'; alertBox.style.background = 'rgba(239, 68, 68, 0.15)'; alertBox.style.color = '#FCA5A5';
        alertBox.textContent = 'Erro ao conectar ao servidor: ' + err.message;
    } finally { btn.disabled = false; btn.textContent = 'Desativar'; }
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closePasswordModal();
        closeTelegramModal();
        closeRapidApiModal();
    }
});

/* ====== Funil /mcp (Zero-DB / Zero-PII) ====== */
let currentMcpWindow = 'last_7d';
let currentMcpFunnel = (window.GRID402_ADMIN_INIT && window.GRID402_ADMIN_INIT.mcpFunnel) || null;

function escMcpHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[ch]));
}

function fmtMcpInt(n) {
    return Number(n || 0).toLocaleString('pt-BR');
}

function fmtMcpPct(n) {
    return Number(n || 0).toFixed(1).replace('.', ',') + '%';
}

function renderMcpFunnel(funnel) {
    if (!funnel || typeof funnel !== 'object') return;
    currentMcpFunnel = funnel;
    const w7 = funnel.last_7d || {};
    const avail = Boolean(funnel.available);

    const badge = document.getElementById('mcp-summary-badge');
    if (badge) {
        badge.textContent = avail ? 'ATIVO · Zero-PII' : 'AGUARDANDO TRÁFEGO';
        badge.style.borderColor = avail ? '#10B981' : '#94A3B8';
        badge.style.color = avail ? '#34D399' : '#94A3B8';
    }
    const sumMetrics = document.getElementById('mcp-summary-metrics');
    if (sumMetrics) {
        sumMetrics.innerHTML = `<strong>${fmtMcpInt(w7.initialize)}</strong> init · `
            + `<strong>${fmtMcpInt(w7.tools_list)}</strong> list · `
            + `<strong>${fmtMcpInt(w7.free_calls)}</strong> free · `
            + `<strong>${fmtMcpInt(w7.challenges_402)}</strong> 402 · `
            + `<strong style="color: #34D399;">${fmtMcpInt(w7.paid_calls_ok)}</strong> pagas · `
            + `<strong style="color: #00F0FF;">${fmtMcpPct(w7.conversion_rate_pct)}</strong> conv.`;
    }

    const sub = document.getElementById('mcp-funnel-subtitle');
    if (sub) {
        const upd = funnel.updated_at ? ` · atualizado ${new Date(funnel.updated_at).toLocaleString('pt-BR')}` : '';
        sub.textContent = (avail ? 'Contadores dedicados em mcp_metrics.json (resistentes à rotação de logs)' : 'Aguardando primeiras chamadas ao /mcp após deploy (zeros honestos)')
            + ` · auto-trial: ${Number(funnel.auto_trial_daily_limit || 0)}/dia${upd}`;
    }

    const win = funnel[currentMcpWindow] || w7;
    const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
    setTxt('mcp-kpi-init', fmtMcpInt(win.initialize));
    setTxt('mcp-kpi-list', fmtMcpInt(win.tools_list));
    setTxt('mcp-kpi-free', fmtMcpInt(win.free_calls));
    setTxt('mcp-kpi-402', fmtMcpInt(win.challenges_402));
    setTxt('mcp-kpi-failures', fmtMcpInt(win.payment_failures));
    setTxt('mcp-kpi-paid', fmtMcpInt(win.paid_calls_ok));
    setTxt('mcp-kpi-sandbox', fmtMcpInt(win.sandbox_calls));
    setTxt('mcp-kpi-conv', fmtMcpPct(win.conversion_rate_pct));
    setTxt('mcp-kpi-disc', fmtMcpPct(win.discovery_to_call_pct));

    const toolsBody = document.getElementById('mcp-top-tools-tbody');
    if (toolsBody) {
        const rows = Array.isArray(funnel.top_tools) ? funnel.top_tools : [];
        if (rows.length === 0) {
            toolsBody.innerHTML = '<tr><td colspan="5" style="color: var(--text-muted); text-align: center; padding: 0.9rem;">Nenhuma chamada /mcp registrada ainda.</td></tr>';
        } else {
            toolsBody.innerHTML = rows.map((r) => `<tr><td><strong>${escMcpHtml(r.tool || '_unknown')}</strong></td><td>${fmtMcpInt(r.free)}</td><td style="color: #F59E0B;">${fmtMcpInt(r.challenges_402)}</td><td style="color: #FCA5A5;">${fmtMcpInt(r.failures)}</td><td style="color: #34D399;"><strong>${fmtMcpInt(r.paid_ok)}</strong></td></tr>`).join('');
        }
    }

    const failsBody = document.getElementById('mcp-failures-tbody');
    if (failsBody) {
        const labels = funnel.failure_category_labels || {};
        const fTot = (funnel.failure_categories && funnel.failure_categories.total) || {};
        const f7d = (funnel.failure_categories && funnel.failure_categories.last_7d) || {};
        const keys = Object.keys(labels);
        if (keys.length === 0) {
            failsBody.innerHTML = '<tr><td colspan="3" style="color: var(--text-muted); text-align: center; padding: 0.9rem;">Sem categorias registradas.</td></tr>';
        } else {
            failsBody.innerHTML = keys.map((k) => {
                const v7 = Number(f7d[k] || 0);
                const vt = Number(fTot[k] || 0);
                const isHot = (k === 'insufficient_funds' || k === 'sandbox_rate_limited') && (v7 > 0 || vt > 0);
                return `<tr><td style="font-family: var(--font-sans); color: ${isHot ? '#FDE68A' : '#E2E8F0'};">${escMcpHtml(labels[k])}</td><td style="color: ${v7 > 0 ? '#FCA5A5' : 'var(--text-muted)'};">${fmtMcpInt(v7)}</td><td>${fmtMcpInt(vt)}</td></tr>`;
            }).join('');
        }
    }
}

document.querySelectorAll('.mcp-win-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        const w = btn.getAttribute('data-mcp-win');
        if (!w) return;
        currentMcpWindow = w;
        document.querySelectorAll('.mcp-win-btn').forEach((b) => {
            const active = (b === btn);
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
            b.style.borderColor = active ? 'var(--accent)' : '';
            b.style.color = active ? 'var(--accent)' : '';
        });
        if (currentMcpFunnel) renderMcpFunnel(currentMcpFunnel);
    });
});

const mcpSummaryOpenBtn = document.getElementById('mcp-summary-open-btn');
if (mcpSummaryOpenBtn) {
    mcpSummaryOpenBtn.addEventListener('click', () => {
        if (typeof activateTab === 'function') activateTab('tab-audiencia');
        setTimeout(() => {
            const el = document.getElementById('panel-mcp-funnel');
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 60);
    });
}

/* ====== Inicialização ====== */
syncTabFromHash();
renderDailyChart14d(currentDailyHistory);
if (currentMcpFunnel) renderMcpFunnel(currentMcpFunnel);
applyFeedFilterAndSearch();
fetchLiveStats(false);
fetchGrowthAdmin(false);

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        fetchLiveStats(false);
        fetchGrowthAdmin(false);
    }
});
window.addEventListener('online', () => {
    fetchLiveStats(false);
    fetchGrowthAdmin(false);
});
