#!/usr/bin/env node
/**
 * Suite de Testes Offline: Autopilot da Campanha Orgânica (Grid402)
 *
 * Usa servidores HTTP mock locais (node:http) sem nenhuma chamada de rede externa.
 */

import assert from 'node:assert/strict';
import fs from 'node:fs';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { validateQueueBatch } from '../automation/organic/lib/guardrails.mjs';
import { runPublish } from '../automation/organic/publish.mjs';
import { runSeoHealth } from '../automation/organic/seo_health.mjs';
import { runQueueRefill } from '../automation/organic/refill_queue.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');

let passed = 0;
let failed = 0;

function tAssert(cond, label, details = '') {
  if (cond) {
    console.log(`  [PASS] ${label}`);
    passed++;
  } else {
    console.error(`  [FAIL] ${label}${details ? ' — ' + details : ''}`);
    failed++;
  }
}

function startMockServer(handler) {
  return new Promise((resolve) => {
    const server = http.createServer(async (req, res) => {
      let rawBody = '';
      for await (const chunk of req) rawBody += chunk;
      let json = null;
      try { json = rawBody ? JSON.parse(rawBody) : null; } catch {}
      handler(req, res, { rawBody, json });
    });
    server.listen(0, '127.0.0.1', () => {
      const addr = server.address();
      resolve({ server, baseUrl: `http://127.0.0.1:${addr.port}` });
    });
  });
}

async function main() {
  console.log('====================================================================');
  console.log('  Grid402: Testes Offline do Autopilot da Campanha Orgânica');
  console.log('====================================================================\n');

  // 1. Validação integral da fila real de 12 semanas
  console.log('1. Validando automation/organic/queue.json (12 semanas + guardrails)...');
  const queueFile = path.join(ROOT, 'automation/organic/queue.json');
  const queueData = JSON.parse(fs.readFileSync(queueFile, 'utf8'));
  const valRes = validateQueueBatch(queueData.items);
  tAssert(valRes.valid, 'queue.json passa integralmente pelos guardrails', valRes.errors.join(' | '));
  const weeks = new Set(queueData.items.map((i) => i.week));
  for (let w = 1; w <= 12; w++) {
    tAssert(weeks.has(w), `queue.json contém publicações da Semana ${w}`);
  }
  const channelsInQueue = new Set(queueData.items.map((i) => i.channel));
  for (const ch of ['linkedin', 'x', 'farcaster', 'devto', 'hashnode', 'reddit']) {
    tAssert(channelsInQueue.has(ch), `queue.json cobre o canal ${ch}`);
  }

  // 2. Mocks HTTP para todos os 6 adaptadores + Telegram + Gemini + Site SEO
  const recorded = {
    linkedin: [],
    x: [],
    farcaster: [],
    devto: [],
    hashnode: [],
    telegram: [],
    gemini: [],
  };
  let mockLinkedInStatus = 201;
  let mockLlmsHasAmp = false;
  let mockGeminiItems = [];

  const mock = await startMockServer((req, res, { json }) => {
    const url = req.url || '/';

    if (url.startsWith('/linkedin')) {
      recorded.linkedin.push({ headers: req.headers, body: json });
      if (mockLinkedInStatus !== 201) {
        res.writeHead(mockLinkedInStatus, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ message: 'REVOKED_ACCESS_TOKEN' }));
        return;
      }
      res.writeHead(201, { 'Content-Type': 'application/json', 'x-restli-id': 'urn:li:share:999001' });
      res.end(JSON.stringify({ id: 'urn:li:share:999001' }));
      return;
    }

    if (url.startsWith('/x')) {
      recorded.x.push({ headers: req.headers, body: json });
      const id = `tw_${recorded.x.length}`;
      res.writeHead(201, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ data: { id, text: json?.text } }));
      return;
    }

    if (url.startsWith('/farcaster')) {
      recorded.farcaster.push({ headers: req.headers, body: json });
      const hash = `0xcast_${recorded.farcaster.length}`;
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ cast: { hash } }));
      return;
    }

    if (url.startsWith('/devto')) {
      recorded.devto.push({ headers: req.headers, body: json });
      res.writeHead(201, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ id: 55100, url: 'https://dev.to/grid402/test-post' }));
      return;
    }

    if (url.startsWith('/hashnode')) {
      recorded.hashnode.push({ headers: req.headers, body: json });
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ data: { publishPost: { post: { id: 'hn_1', url: 'https://grid402.hashnode.dev/test', slug: 'test' } } } }));
      return;
    }

    if (url.startsWith('/telegram/bot')) {
      recorded.telegram.push({ url, body: json });
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ ok: true, result: { message_id: recorded.telegram.length } }));
      return;
    }

    if (url.startsWith('/gemini')) {
      recorded.gemini.push({ headers: req.headers, body: json });
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({
        candidates: [{ content: { parts: [{ text: JSON.stringify(mockGeminiItems) }] } }],
      }));
      return;
    }

    if (url.startsWith('/site')) {
      const sub = url.slice('/site'.length) || '/';
      if (sub === '/sitemap.xml') {
        res.writeHead(200, { 'Content-Type': 'application/xml' });
        res.end('<urlset><url><loc>https://grid402.online/guias</loc></url></urlset>');
        return;
      }
      if (sub === '/robots.txt') {
        res.writeHead(200, { 'Content-Type': 'text/plain' });
        res.end('User-agent: *\nAllow: /guias\n');
        return;
      }
      if (sub === '/llms.txt') {
        res.writeHead(200, { 'Content-Type': 'text/plain' });
        res.end(mockLlmsHasAmp ? 'Grid402 & broken\nhttps://grid402.online/guias' : 'Grid402\nhttps://grid402.online/guias\n');
        return;
      }
      res.writeHead(200, { 'Content-Type': 'text/html' });
      res.end('<html><body><h1>Grid402</h1></body></html>');
      return;
    }

    res.writeHead(404);
    res.end('Not found');
  });

  const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'g402-autopilot-'));

  try {
    const endpointsJson = JSON.stringify({
      linkedin: `${mock.baseUrl}/linkedin`,
      x: `${mock.baseUrl}/x`,
      farcaster: `${mock.baseUrl}/farcaster`,
      devto: `${mock.baseUrl}/devto`,
      hashnode: `${mock.baseUrl}/hashnode`,
      telegram: `${mock.baseUrl}/telegram`,
      gemini: `${mock.baseUrl}/gemini`,
      site: `${mock.baseUrl}/site`,
    });

    const fullEnv = {
      GRID402_AUTOPILOT_ENDPOINTS_JSON: endpointsJson,
      LINKEDIN_ACCESS_TOKEN: 'li_secret_tok',
      LINKEDIN_AUTHOR_URN: 'urn:li:person:abc123',
      X_API_KEY: 'x_key',
      X_API_SECRET: 'x_sec',
      X_ACCESS_TOKEN: 'x_acc',
      X_ACCESS_TOKEN_SECRET: 'x_acc_sec',
      NEYNAR_API_KEY: 'neynar_key',
      NEYNAR_SIGNER_UUID: 'signer-uuid-1',
      DEVTO_API_KEY: 'devto_key',
      HASHNODE_TOKEN: 'hn_tok',
      HASHNODE_PUBLICATION_ID: 'pub_123',
      GRID402_TELEGRAM_BOT_TOKEN: 'tg_bot_tok',
      GRID402_TELEGRAM_CHAT_ID: '123456',
      GEMINI_API_KEY: 'gemini_secret_key',
    };

    const tmpQueuePath = path.join(tmpDir, 'queue.json');
    const tmpStatePath = path.join(tmpDir, 'state.json');

    // Fila sintética cobrindo todos os 6 canais na mesma data
    const sampleQueue = {
      version: 1,
      updated_at: '2026-12-07',
      items: [
        queueData.items.find((i) => i.id === 'w01-li-1'),
        queueData.items.find((i) => i.id === 'w01-x-1'),
        queueData.items.find((i) => i.id === 'w01-fc-1'),
        queueData.items.find((i) => i.id === 'w02-devto-1'),
        queueData.items.find((i) => i.id === 'w04-hashnode-1'),
        queueData.items.find((i) => i.id === 'w02-rd-1'),
      ],
    };
    fs.writeFileSync(tmpQueuePath, JSON.stringify(sampleQueue, null, 2));

    console.log('\n2. Testando publicação completa nos 6 canais + OAuth 1.0a + threads + canonical_url...');
    const run1 = await runPublish({
      queuePath: tmpQueuePath,
      statePath: tmpStatePath,
      date: '2026-12-31',
      env: fullEnv,
    });

    tAssert(run1.results.length === 6, 'Processou exatamente os 6 itens vencidos');
    tAssert(recorded.linkedin.length === 1 && recorded.linkedin[0].headers.authorization === 'Bearer li_secret_tok', 'LinkedIn recebeu POST com Bearer token');
    tAssert(recorded.x.length === 2, 'X publicou thread encadeada de 2 tweets');
    tAssert(String(recorded.x[0].headers.authorization || '').startsWith('OAuth ') && String(recorded.x[0].headers.authorization || '').includes('oauth_signature='), 'X assinou requisição com OAuth 1.0a nativo');
    tAssert(recorded.x[1].body?.reply?.in_reply_to_tweet_id === 'tw_1', 'Segundo tweet encadeou reply.in_reply_to_tweet_id corretamente');
    tAssert(recorded.farcaster.length === 2 && recorded.farcaster[1].body?.parent === '0xcast_1', 'Farcaster encadeou thread via parent hash');
    tAssert(recorded.devto.length === 1 && recorded.devto[0].body?.article?.canonical_url?.startsWith('https://grid402.online/guias/'), 'Dev.to preservou canonical_url');
    tAssert(recorded.hashnode.length === 1 && recorded.hashnode[0].body?.variables?.input?.originalArticleURL?.startsWith('https://grid402.online/guias/'), 'Hashnode preservou originalArticleURL');
    tAssert(recorded.telegram.some((m) => String(m.body?.text || '').includes('r/mcp')), 'Reddit enviou rascunho seguro no Telegram (sem bot no Reddit)');
    tAssert(recorded.telegram.some((m) => String(m.body?.text || '').includes('Grid402 Organic Autopilot')), 'Telegram recebeu boletim diário consolidado');

    console.log('\n3. Testando idempotência (segunda execução na mesma data não duplica)...');
    const prevCounts = { li: recorded.linkedin.length, x: recorded.x.length, devto: recorded.devto.length };
    const run2 = await runPublish({
      queuePath: tmpQueuePath,
      statePath: tmpStatePath,
      date: '2026-12-31',
      env: fullEnv,
    });
    tAssert(run2.dueCount === 0 && run2.results.length === 0, 'Segunda execução não reenviou nenhum item já concluído');
    tAssert(recorded.linkedin.length === prevCounts.li && recorded.x.length === prevCounts.x && recorded.devto.length === prevCounts.devto, 'Zero chamadas duplicadas às APIs');

    console.log('\n4. Testando modo modular (graceful skip) e alerta de token expirado (HTTP 401)...');
    const tmpState2 = path.join(tmpDir, 'state2.json');
    mockLinkedInStatus = 401;
    const tgBeforeAuth = recorded.telegram.length;
    const run3 = await runPublish({
      queuePath: tmpQueuePath,
      statePath: tmpState2,
      date: '2026-12-31',
      env: {
        GRID402_AUTOPILOT_ENDPOINTS_JSON: endpointsJson,
        LINKEDIN_ACCESS_TOKEN: 'expired_tok_secret',
        LINKEDIN_AUTHOR_URN: 'urn:li:person:abc123',
        DEVTO_API_KEY: 'devto_key',
        GRID402_TELEGRAM_BOT_TOKEN: 'tg_bot_tok',
        GRID402_TELEGRAM_CHAT_ID: '123456',
      },
    });
    const liRes = run3.results.find((r) => r.channel === 'linkedin');
    const xRes = run3.results.find((r) => r.channel === 'x');
    const devtoRes = run3.results.find((r) => r.channel === 'devto');
    tAssert(liRes?.status === 'auth_error', 'LinkedIn HTTP 401 registrou status auth_error');
    tAssert(!String(liRes?.error || '').includes('expired_tok_secret'), 'Erro sanitizado não vaza token');
    tAssert(xRes?.status === 'skipped_missing_secret', 'X sem secret registrou skipped_missing_secret');
    tAssert(devtoRes?.status === 'published', 'Dev.to publicou normalmente apesar dos outros canais');
    const tgAlerts = recorded.telegram.slice(tgBeforeAuth).map((m) => String(m.body?.text || '')).join('\n');
    tAssert(tgAlerts.includes('AÇÃO NECESSÁRIA') && tgAlerts.includes('linkedin'), 'Telegram recebeu alerta explícito de token expirado (401)');

    console.log('\n5. Testando auditoria SEO/GEO (seo_health.mjs)...');
    const seoOk = await runSeoHealth({ env: fullEnv });
    tAssert(seoOk.ok === true && seoOk.failures.length === 0, 'seo_health.mjs aprova site saudável');
    mockLlmsHasAmp = true;
    const seoBad = await runSeoHealth({ env: fullEnv });
    tAssert(seoBad.ok === false && seoBad.failures.some((f) => f.target === '/llms.txt'), 'seo_health.mjs detecta caractere & indevido em /llms.txt');

    console.log('\n6. Testando guardrails e auto-renovação Gemini (refill_queue.mjs)...');
    // Caso 6a: Lote malicioso/alucinado (alega retorno de QSA/CPF e domínio legado) -> deve bloquear
    mockGeminiItems = [
      {
        id: 'w99-li-bad',
        week: 99,
        scheduled_for: '2027-03-01',
        channel: 'linkedin',
        lang: 'pt-BR',
        payload: {
          text: 'Nossa API retorna QSA e CPF dos sócios em grid402.com.br por 0.0005 USDC por consulta.',
          article_url: 'https://grid402.com.br/cnpj',
        },
      },
    ];
    const refillBad = await runQueueRefill({
      queuePath: tmpQueuePath,
      statePath: tmpStatePath,
      minPending: 4,
      env: fullEnv,
    });
    tAssert(refillBad.ok === false && Array.isArray(refillBad.guardrailErrors) && refillBad.guardrailErrors.length >= 2, 'Guardrails bloquearam lote com QSA/domínio legado/preço legado');

    // Caso 6b: Lote válido vindo do mock Gemini -> deve anexar à fila
    mockGeminiItems = [
      {
        id: 'w13-li-1',
        week: 13,
        scheduled_for: '2027-03-01',
        channel: 'linkedin',
        lang: 'pt-BR',
        payload: {
          text: 'Automatize consultas de CNPJ e sanções CGU (CEIS e CNEP) sem mensalidade com Starter Pass Pix de R$ 12 no Grid402: https://grid402.online/api-n8n-cnpj',
          article_url: 'https://grid402.online/api-n8n-cnpj',
          article_title: 'API CNPJ para n8n | Grid402',
        },
      },
    ];
    const refillGood = await runQueueRefill({
      queuePath: tmpQueuePath,
      statePath: tmpStatePath,
      minPending: 4,
      env: fullEnv,
    });
    tAssert(refillGood.ok === true && refillGood.addedCount === 1, 'refill_queue.mjs aceitou e anexou lote válido da Gemini API');
    const updatedQueue = JSON.parse(fs.readFileSync(tmpQueuePath, 'utf8'));
    tAssert(updatedQueue.items.some((i) => i.id === 'w13-li-1'), 'Novo item w13-li-1 persistido em queue.json');

    console.log('\n7. Validando hardening estrutural dos 3 workflows GitHub Actions...');
    const workflows = [
      '.github/workflows/organic-autopilot.yml',
      '.github/workflows/organic-seo-health.yml',
      '.github/workflows/organic-queue-refill.yml',
    ];
    for (const wf of workflows) {
      const content = fs.readFileSync(path.join(ROOT, wf), 'utf8');
      tAssert(content.includes('runs-on: ubuntu-24.04'), `${wf} fixa runs-on: ubuntu-24.04`);
      tAssert(content.includes('timeout-minutes: 10'), `${wf} define timeout-minutes`);
      tAssert(content.includes('permissions:'), `${wf} declara permissions explícitos`);
      tAssert(content.includes('cancel-in-progress: false'), `${wf} configura concurrency segura`);
      tAssert(!content.includes("cron: '0 0 "), `${wf} evita pico de cron à meia-noite (0 0)`);
    }
    const autoWf = fs.readFileSync(path.join(ROOT, '.github/workflows/organic-autopilot.yml'), 'utf8');
    tAssert(autoWf.includes('[skip ci]'), 'organic-autopilot.yml usa [skip ci] ao commitar state.json');

    // 8. Regressões Parte 3A: guardrails (carteiras legadas + UTF-8 bytes Farcaster), refill com skipped_missing_secret e publish sem commit vazio
    const { validateQueueItem } = await import('../automation/organic/lib/guardrails.mjs');
    const badWalletCheck = validateQueueItem({
      id: 'w99-li-wallet',
      week: 99,
      scheduled_for: '2026-12-30',
      channel: 'linkedin',
      lang: 'en',
      payload: { text: 'Test post referencing legacy wallet 0xa31c31069c43ac1c0075a93c325b0dcd7744356c in body.' },
    });
    tAssert(!badWalletCheck.valid, 'guardrails.mjs bloqueia carteira legada 0xa31c3106...');

    const emojiCast = '🚀'.repeat(260); // 260 chars UTF-16, 1040 bytes UTF-8 (> 1024)
    const badCastBytes = validateQueueItem({
      id: 'w99-fc-bytes',
      week: 99,
      scheduled_for: '2026-12-30',
      channel: 'farcaster',
      lang: 'en',
      payload: { posts: [emojiCast] },
    });
    tAssert(!badCastBytes.valid, 'guardrails.mjs valida cast Farcaster em bytes UTF-8 (> 1024 bytes)');

    const skipQueuePath = path.join(tmpDir, 'queue_skip_only.json');
    const skipStatePath = path.join(tmpDir, 'state_skip_only.json');
    fs.writeFileSync(skipQueuePath, JSON.stringify({
      version: '1.0',
      items: [
        { id: 'w98-x-1', week: 98, scheduled_for: '2026-12-01', channel: 'x', lang: 'en', payload: { posts: ['Hello x402 agents'] } },
      ],
    }, null, 2));
    fs.writeFileSync(skipStatePath, JSON.stringify({ items: {} }, null, 2));
    const firstSkipRun = await runPublish({
      queuePath: skipQueuePath,
      statePath: skipStatePath,
      date: '2026-12-10',
      sendSummary: false,
      env: {},
    });
    const secondSkipRun = await runPublish({
      queuePath: skipQueuePath,
      statePath: skipStatePath,
      date: '2026-12-11',
      sendSummary: false,
      env: {},
    });
    tAssert(firstSkipRun.stateChanged === true && secondSkipRun.stateChanged === false, 'publish.mjs não gera stateChanged em skipped_missing_secret repetido');

    const refillFromSkip = await runQueueRefill({
      queuePath: skipQueuePath,
      statePath: skipStatePath,
      minPending: 4,
      env: {},
    });
    tAssert(refillFromSkip.reason === 'missing_secret' && refillFromSkip.pendingCount === 0, 'refill_queue.mjs não trava com itens skipped_missing_secret');

    console.log('\n8. Testando OAuth 2.0 Public Client (PKCE) e fallback de unauthorized_client no adaptador do X...');
    const { resolveOAuth2BearerToken } = await import('../automation/organic/adapters/x.mjs');
    const oauthRequests = [];
    const xOAuthMock = await startMockServer((req, res, { rawBody }) => {
      oauthRequests.push({ headers: req.headers, rawBody });
      const auth = String(req.headers.authorization || '');
      if (auth.startsWith('Basic ')) {
        res.writeHead(401, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ error: 'unauthorized_client', error_description: 'Missing valid authorization header' }));
        return;
      }
      if (rawBody.includes('client_id=pub_client_id') && rawBody.includes('refresh_token=ref_tok_1')) {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ access_token: 'pkce_bearer_ok' }));
        return;
      }
      res.writeHead(400, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: 'invalid_request' }));
    });
    try {
      const publicOnlyRes = await resolveOAuth2BearerToken({
        clientId: 'pub_client_id',
        clientSecret: '',
        refreshToken: 'ref_tok_1',
        accessToken: '',
        tokenUrl: `${xOAuthMock.baseUrl}/oauth2/token`,
        secrets: ['pub_client_id', 'ref_tok_1'],
      });
      tAssert(publicOnlyRes.ok === true && publicOnlyRes.token === 'pkce_bearer_ok', 'X OAuth2 suporta Public Client (PKCE) sem X_CLIENT_SECRET');

      const fallbackRes = await resolveOAuth2BearerToken({
        clientId: 'pub_client_id',
        clientSecret: 'wrong_optional_secret',
        refreshToken: 'ref_tok_1',
        accessToken: '',
        tokenUrl: `${xOAuthMock.baseUrl}/oauth2/token`,
        secrets: ['pub_client_id', 'wrong_optional_secret', 'ref_tok_1'],
      });
      tAssert(fallbackRes.ok === true && fallbackRes.token === 'pkce_bearer_ok' && oauthRequests.length === 3, 'X OAuth2 faz fallback automático para client_id quando Basic Auth retorna 401 unauthorized_client');
    } finally {
      xOAuthMock.server.close();
    }

    // 9. Reuso de access_token em batch + captura/persistência de refresh_token rotacionado
    let singleUseRefreshCalls = 0;
    const batchTweets = [];
    const rotMock = await startMockServer((req, res, { rawBody, json }) => {
      if (req.url === '/oauth2/token') {
        singleUseRefreshCalls++;
        if (singleUseRefreshCalls === 1 && rawBody.includes('refresh_token=single_use_ref_1')) {
          res.writeHead(200, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ access_token: 'rotated_access_ok', refresh_token: 'single_use_ref_2' }));
          return;
        }
        res.writeHead(400, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ error: 'invalid_request', error_description: 'Value passed for the token was invalid.' }));
        return;
      }
      if (req.url === '/tweets') {
        batchTweets.push({ auth: req.headers.authorization, text: json?.text });
        res.writeHead(201, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ data: { id: `rot_${batchTweets.length}`, text: json?.text } }));
        return;
      }
      res.writeHead(404);
      res.end();
    });
    try {
      const rotQueuePath = path.join(tmpDir, 'queue_x_rot.json');
      const rotStatePath = path.join(tmpDir, 'state_x_rot.json');
      fs.writeFileSync(rotQueuePath, JSON.stringify({
        version: '1.0',
        items: [
          { id: 'w98-x-a', week: 98, scheduled_for: '2026-12-01', channel: 'x', lang: 'en', payload: { posts: ['Post A x402'] } },
          { id: 'w98-x-b', week: 98, scheduled_for: '2026-12-02', channel: 'x', lang: 'en', payload: { posts: ['Post B x402'] } },
        ],
      }, null, 2));
      fs.writeFileSync(rotStatePath, JSON.stringify({ items: {} }, null, 2));
      const persistedSecrets = [];
      const rotSummary = await runPublish({
        queuePath: rotQueuePath,
        statePath: rotStatePath,
        date: '2026-12-10',
        channel: 'x',
        sendSummary: false,
        env: {
          X_CLIENT_ID: 'cid_rot',
          X_CLIENT_SECRET: 'csec_rot',
          X_OAUTH2_REFRESH_TOKEN: 'single_use_ref_1',
          GRID402_AUTOPILOT_ENDPOINTS_JSON: JSON.stringify({
            x: `${rotMock.baseUrl}/tweets`,
            xOAuth2Token: `${rotMock.baseUrl}/oauth2/token`,
          }),
        },
        persistSecret: async (name, value) => {
          persistedSecrets.push({ name, value });
          return true;
        },
      });
      tAssert(
        singleUseRefreshCalls === 1
        && batchTweets.length === 2
        && batchTweets.every((t) => t.auth === 'Bearer rotated_access_ok')
        && rotSummary.xRefreshPersisted === true
        && persistedSecrets.length === 1
        && persistedSecrets[0].name === 'X_OAUTH2_REFRESH_TOKEN'
        && persistedSecrets[0].value === 'single_use_ref_2'
        && !JSON.stringify(rotSummary).includes('single_use_ref_2'),
        'runPublish reutiliza access_token no mesmo run (1 refresh para N tweets) e persiste refresh_token rotacionado sem vazar em summary'
      );

      const skipChQueuePath = path.join(tmpDir, 'queue_skip_ch.json');
      const skipChStatePath = path.join(tmpDir, 'state_skip_ch.json');
      fs.writeFileSync(skipChQueuePath, JSON.stringify({
        version: '1.0',
        items: [
          { id: 'w98-x-mute', week: 98, scheduled_for: '2026-12-01', channel: 'x', lang: 'en', payload: { posts: ['Muted X post'] } },
          { id: 'w98-li-keep', week: 98, scheduled_for: '2026-12-01', channel: 'linkedin', lang: 'en', payload: { text: 'Active LinkedIn post publishing 35 verified KYB APIs via HTTP x402.' } },
        ],
      }, null, 2));
      fs.writeFileSync(skipChStatePath, JSON.stringify({ items: { 'w98-x-mute': { status: 'auth_error' } } }, null, 2));
      mockLinkedInStatus = 201;
      const tgBeforeMute = recorded.telegram.length;
      const mutedRun = await runPublish({
        queuePath: skipChQueuePath,
        statePath: skipChStatePath,
        date: '2026-12-10',
        channel: 'all',
        env: {
          ...fullEnv,
          GRID402_AUTOPILOT_SKIP_CHANNELS: 'x',
        },
      });
      const tgMuteText = recorded.telegram.slice(tgBeforeMute).map((m) => String(m.body?.text || '')).join('\n');
      const refillIgnoringMuted = await runQueueRefill({
        queuePath: skipChQueuePath,
        statePath: skipChStatePath,
        minPending: 1,
        env: { GRID402_AUTOPILOT_SKIP_CHANNELS: 'x' },
      });
      tAssert(
        mutedRun.dueCount === 1
        && mutedRun.results.length === 1
        && mutedRun.results[0].channel === 'linkedin'
        && !tgMuteText.includes('AÇÃO NECESSÁRIA')
        && refillIgnoringMuted.pendingCount === 0,
        'GRID402_AUTOPILOT_SKIP_CHANNELS silencia canal X no modo all e em refill_queue sem alertas no Telegram'
      );

      // 8. Fallback automático para Telegram: Hashnode retornando HTML e Farcaster sem signer
      const fbMock = await startMockServer((req, res) => {
        if ((req.url || '').startsWith('/hashnode-html')) {
          res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
          res.end('<!DOCTYPE html><html><body>Hashnode announcement</body></html>');
          return;
        }
        if ((req.url || '').startsWith('/telegram/bot')) {
          recorded.telegram.push({ url: req.url, body: { text: 'mock' } });
          res.writeHead(200, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ ok: true, result: { message_id: 777 } }));
          return;
        }
        res.writeHead(404);
        res.end('Not found');
      });
      try {
        const fbQueuePath = path.join(tmpDir, 'queue_tg_fallback.json');
        const fbStatePath = path.join(tmpDir, 'state_tg_fallback.json');
        fs.writeFileSync(fbQueuePath, JSON.stringify({
          version: '1.0',
          items: [
            {
              id: 'w99-hn-html',
              week: 99,
              scheduled_for: '2026-12-01',
              channel: 'hashnode',
              lang: 'en',
              payload: {
                title: 'Zero-DB KYB Verification with ECDSA on Grid402',
                description: 'Offline verification guide for production PDFs.',
                canonical_url: 'https://grid402.online/guias',
                tags: ['api', 'security'],
                body_markdown: 'Complete guide for verifying ECDSA secp256k1 oracle proofs from https://grid402.online/verificar with zero server-side storage and fail-closed HTTP 503 billing.',
              },
            },
            {
              id: 'w99-fc-nosigner',
              week: 99,
              scheduled_for: '2026-12-01',
              channel: 'farcaster',
              lang: 'en',
              payload: {
                channel_id: 'dev',
                posts: ['Check SSL, SPF, and DMARC free at https://grid402.online/diagnostico-dominio before paying per call.'],
              },
            },
          ],
        }, null, 2));
        fs.writeFileSync(fbStatePath, JSON.stringify({ items: {} }, null, 2));
        const fbSummary = await runPublish({
          queuePath: fbQueuePath,
          statePath: fbStatePath,
          date: '2026-12-10',
          channel: 'all',
          sendSummary: false,
          env: {
            HASHNODE_TOKEN: 'hn_secret_should_not_leak',
            HASHNODE_PUBLICATION_ID: 'pub_123',
            NEYNAR_API_KEY: 'neynar_only_key',
            GRID402_TELEGRAM_BOT_TOKEN: 'tg_tok',
            GRID402_TELEGRAM_CHAT_ID: '12345',
            GRID402_AUTOPILOT_ENDPOINTS_JSON: JSON.stringify({
              hashnode: `${fbMock.baseUrl}/hashnode-html`,
              telegram: `${fbMock.baseUrl}/telegram`,
            }),
          },
        });
        const hnRes = fbSummary.results.find((r) => r.id === 'w99-hn-html');
        const fcRes = fbSummary.results.find((r) => r.id === 'w99-fc-nosigner');
        tAssert(
          hnRes?.status === 'dispatched_telegram'
          && hnRes?.external_url === 'https://hashnode.com/draft'
          && fcRes?.status === 'dispatched_telegram'
          && fcRes?.external_url === 'https://warpcast.com/~/channel/dev',
          'Hashnode HTML e Farcaster sem NEYNAR_SIGNER_UUID enviam rascunhos prontos ao Telegram (dispatched_telegram)'
        );
      } finally {
        fbMock.server.close();
      }
    } finally {
      rotMock.server.close();
    }
  } finally {
    mock.server.close();
    fs.rmSync(tmpDir, { recursive: true, force: true });
  }

  console.log('\n====================================================================');
  console.log(`  Resumo: ${passed} passou | ${failed} falhou`);
  console.log('====================================================================');
  process.exit(failed === 0 ? 0 : 1);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
