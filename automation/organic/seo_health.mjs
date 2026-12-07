#!/usr/bin/env node
/**
 * Grid402 Organic Autopilot // Auditoria Semanal de Saúde SEO/GEO em Produção
 */

import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { getEndpointConfig, httpRequest } from './lib/http.mjs';
import { sendTelegramMessage } from './lib/telegram.mjs';

const CHECKED_ROUTES = [
  '/',
  '/guias',
  '/guias/como-consultar-cnpj-e-cgu-no-n8n',
  '/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp',
  '/api-cnpj',
  '/api-dossie-kyb',
  '/api-lote-cnpj',
  '/api-n8n-cnpj',
  '/alternativa-api-cnpj-sem-mensalidade',
  '/alternativa-firecrawl-url-markdown',
  '/alternativa-zerobounce-zero-pii',
];

export async function runSeoHealth(options = {}) {
  const {
    env = process.env,
    siteUrl = null,
    sendTelegram = true,
  } = options;

  const endpoints = getEndpointConfig(env);
  const base = String(siteUrl || endpoints.site || 'https://grid402.online').replace(/\/+$/, '');
  const checks = [];

  for (const route of CHECKED_ROUTES) {
    try {
      const res = await httpRequest(`${base}${route}`, { method: 'GET', timeoutMs: 12000 });
      checks.push({
        target: route,
        ok: res.status === 200,
        detail: `HTTP ${res.status}`,
      });
    } catch (err) {
      checks.push({ target: route, ok: false, detail: String(err?.message || err) });
    }
  }

  // Sitemap
  try {
    const sm = await httpRequest(`${base}/sitemap.xml`, { method: 'GET', timeoutMs: 12000 });
    const ok = sm.status === 200 && sm.text.includes('<urlset') && sm.text.includes('https://grid402.online/guias');
    checks.push({ target: '/sitemap.xml', ok, detail: ok ? 'XML válido + /guias presente' : `Falha HTTP ${sm.status}` });
  } catch (err) {
    checks.push({ target: '/sitemap.xml', ok: false, detail: String(err?.message || err) });
  }

  // Robots
  try {
    const rb = await httpRequest(`${base}/robots.txt`, { method: 'GET', timeoutMs: 12000 });
    const ok = rb.status === 200 && rb.text.includes('Allow: /guias');
    checks.push({ target: '/robots.txt', ok, detail: ok ? 'Allow: /guias ativo' : `Falha HTTP ${rb.status}` });
  } catch (err) {
    checks.push({ target: '/robots.txt', ok: false, detail: String(err?.message || err) });
  }

  // llms.txt (zero ampersand &)
  try {
    const lm = await httpRequest(`${base}/llms.txt`, { method: 'GET', timeoutMs: 12000 });
    const hasAmp = lm.text.includes('&');
    const hasGuias = lm.text.includes('https://grid402.online/guias');
    const ok = lm.status === 200 && !hasAmp && hasGuias;
    checks.push({
      target: '/llms.txt',
      ok,
      detail: ok ? 'HTTP 200, /guias listado e zero &' : `HTTP ${lm.status} | hasAmp=${hasAmp} | hasGuias=${hasGuias}`,
    });
  } catch (err) {
    checks.push({ target: '/llms.txt', ok: false, detail: String(err?.message || err) });
  }

  const failures = checks.filter((c) => !c.ok);
  const ok = failures.length === 0;

  const lines = [
    `${ok ? '✅' : '🚨'} Grid402 Auditoria Semanal SEO/GEO (${base})`,
    `Verificações: ${checks.length - failures.length}/${checks.length} OK`,
  ];
  if (failures.length > 0) {
    lines.push('', '❌ Falhas detectadas:');
    for (const f of failures) {
      lines.push(`- ${f.target}: ${f.detail}`);
    }
  } else {
    lines.push('Todas as rotas SEO, comparativos, /guias, sitemap.xml, robots.txt e llms.txt estão saudáveis.');
  }

  let telegram = null;
  if (sendTelegram) {
    telegram = await sendTelegramMessage(lines.join('\n'), env, endpoints);
  }

  return { ok, base, total: checks.length, failures, checks, telegram };
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const args = process.argv.slice(2);
  let siteUrl = null;
  let sendTelegram = true;
  for (const a of args) {
    if (a.startsWith('--site-url=')) siteUrl = a.slice('--site-url='.length);
    if (a === '--no-telegram') sendTelegram = false;
  }

  runSeoHealth({ siteUrl, sendTelegram })
    .then((report) => {
      console.log(JSON.stringify(report, null, 2));
      process.exit(report.ok ? 0 : 1);
    })
    .catch((err) => {
      console.error(`ERRO FATAL seo_health.mjs: ${err?.message || err}`);
      process.exit(1);
    });
}
