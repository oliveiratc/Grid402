#!/usr/bin/env node
/**
 * Grid402 Organic Autopilot // Auto-Renovação da Fila via Gemini API com Guardrails
 *
 * Acionado semanalmente: quando restarem < minPending itens pendentes em queue.json,
 * solicita à Gemini API um novo lote de 4 semanas, valida com guardrails determinísticos
 * e grava em queue.json (para o workflow abrir um Pull Request de revisão).
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { getEndpointConfig, httpRequest, sanitizeError } from './lib/http.mjs';
import { validateQueueBatch } from './lib/guardrails.mjs';
import { sendTelegramMessage } from './lib/telegram.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const DEFAULT_QUEUE_PATH = path.join(__dirname, 'queue.json');
const DEFAULT_STATE_PATH = path.join(__dirname, 'state.json');
const TERMINAL_STATUSES = new Set(['published', 'dispatched_telegram', 'failed_permanent', 'skipped_missing_secret']);

function addDaysIso(isoDate, days) {
  const [y, m, d] = isoDate.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d + days));
  return dt.toISOString().slice(0, 10);
}

function buildRefillPrompt({ nextWeek, startDate, existingIds }) {
  return [
    'You are the technical marketing engineer for Grid402 (https://grid402.online).',
    'Generate a strictly valid JSON array of 12 organic campaign items covering 4 weeks starting at week ' + nextWeek + ' and date ' + startDate + '.',
    'Mix: 8 LinkedIn posts (pt-BR), 2 X threads (en, <= 280 chars per tweet), 1 Farcaster cast (en), 1 Reddit technical post (en).',
    'STRICT FACTUAL RULES (ZERO HALLUCINATION):',
    '- Real pricing only: Pix Micro R$ 4,90 (50 cr), Starter R$ 12 (400 cr), Pro R$ 29 (1.200 cr), Fleet R$ 115 (6.000 cr), Finance Pack R$ 29,90 (10.000 cr), Stripe USD $5 (1,000 cr), x402 USDC $0.0050-$0.0500.',
    '- NEVER claim Grid402 returns QSA or shareholder CPFs (strictly Zero-PII LGPD Art. 1).',
    '- NEVER mention grid402.com.br or price 0.0005.',
    '- Use only canonical URLs under https://grid402.online/ (/guias, /dossie-kyb, /lote-cnpj, /calculadora-dias-uteis-anbima, /verificador-email-b2b, /api-n8n-cnpj, /alternativa-api-cnpj-sem-mensalidade, /alternativa-firecrawl-url-markdown, /global-kyb-api, /agents, /growth).',
    '- Do NOT reuse any existing IDs: ' + Array.from(existingIds).slice(-12).join(', '),
    'Return ONLY a raw JSON array matching schema: { id, week, scheduled_for (YYYY-MM-DD), channel, lang, payload }.',
  ].join('\n');
}

function parseSkippedChannels(skipChannels, env) {
  const raw = skipChannels ?? env?.GRID402_AUTOPILOT_SKIP_CHANNELS ?? '';
  const list = Array.isArray(raw) ? raw : String(raw).split(',');
  return new Set(list.map((c) => String(c || '').trim().toLowerCase()).filter(Boolean));
}

export async function runQueueRefill(options = {}) {
  const {
    queuePath = DEFAULT_QUEUE_PATH,
    statePath = DEFAULT_STATE_PATH,
    minPending = 4,
    force = false,
    dryRun = false,
    skipChannels = null,
    env = process.env,
  } = options;

  const queue = JSON.parse(fs.readFileSync(queuePath, 'utf8'));
  const items = Array.isArray(queue.items) ? queue.items : [];
  let state = { items: {} };
  if (fs.existsSync(statePath)) {
    state = JSON.parse(fs.readFileSync(statePath, 'utf8'));
  }

  const skipSet = parseSkippedChannels(skipChannels, env);
  const pendingItems = items.filter((it) => {
    if (skipSet.has(String(it.channel || '').toLowerCase())) return false;
    const st = state.items?.[it.id];
    return !st || !TERMINAL_STATUSES.has(st.status);
  });

  if (pendingItems.length >= minPending && !force) {
    return { triggered: false, reason: 'enough_pending', pendingCount: pendingItems.length };
  }

  const apiKey = String(env?.GEMINI_API_KEY || '').trim();
  if (!apiKey) {
    return { triggered: false, reason: 'missing_secret', pendingCount: pendingItems.length };
  }

  const existingIds = new Set(items.map((i) => i.id));
  const maxWeek = items.reduce((acc, i) => Math.max(acc, Number(i.week || 0)), 0);
  const lastDate = items.reduce((acc, i) => (i.scheduled_for > acc ? i.scheduled_for : acc), '2026-12-07');
  const nextWeek = maxWeek + 1;
  const startDate = addDaysIso(lastDate, 3);

  const endpoints = getEndpointConfig(env);
  const prompt = buildRefillPrompt({ nextWeek, startDate, existingIds });

  const res = await httpRequest(endpoints.gemini, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'x-goog-api-key': apiKey,
    },
    body: JSON.stringify({
      contents: [{ role: 'user', parts: [{ text: prompt }] }],
      generationConfig: {
        responseMimeType: 'application/json',
        temperature: 0.4,
      },
    }),
    timeoutMs: 30000,
  });

  if (!res.ok) {
    const errMsg = sanitizeError(`Gemini HTTP ${res.status}: ${res.text}`, [apiKey]);
    await sendTelegramMessage(`🚨 Grid402 Queue Refill falhou: ${errMsg}`, env, endpoints);
    return { triggered: true, ok: false, error: errMsg };
  }

  const rawText = res.data?.candidates?.[0]?.content?.parts?.[0]?.text || '';
  let generated;
  try {
    generated = JSON.parse(rawText);
    if (generated && !Array.isArray(generated) && Array.isArray(generated.items)) {
      generated = generated.items;
    }
  } catch (err) {
    const errMsg = `Gemini retornou JSON inválido: ${String(err?.message || err)}`;
    await sendTelegramMessage(`🚨 Grid402 Queue Refill rejeitado: ${errMsg}`, env, endpoints);
    return { triggered: true, ok: false, error: errMsg };
  }

  const validation = validateQueueBatch(generated, existingIds);
  if (!validation.valid) {
    const errMsg = `Guardrails bloquearam lote gerado: ${validation.errors.join(' | ')}`;
    await sendTelegramMessage(`🛡️ Grid402 Guardrails bloquearam refill automático:\n${errMsg}`, env, endpoints);
    return { triggered: true, ok: false, error: errMsg, guardrailErrors: validation.errors };
  }

  if (!dryRun) {
    queue.items = [...items, ...validation.validItems];
    queue.updated_at = new Date().toISOString().slice(0, 10);
    fs.writeFileSync(queuePath, JSON.stringify(queue, null, 2) + '\n', 'utf8');
  }

  return {
    triggered: true,
    ok: true,
    dryRun,
    addedCount: validation.validItems.length,
    newWeekRange: [nextWeek, nextWeek + 3],
  };
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const args = process.argv.slice(2);
  const opts = {};
  for (const a of args) {
    if (a === '--force') opts.force = true;
    else if (a === '--dry-run') opts.dryRun = true;
    else if (a.startsWith('--min-pending=')) opts.minPending = Number(a.slice('--min-pending='.length));
    else if (a.startsWith('--queue=')) opts.queuePath = a.slice('--queue='.length);
    else if (a.startsWith('--state=')) opts.statePath = a.slice('--state='.length);
  }

  runQueueRefill(opts)
    .then((result) => {
      console.log(JSON.stringify(result, null, 2));
      process.exit(result.ok === false ? 1 : 0);
    })
    .catch((err) => {
      console.error(`ERRO FATAL refill_queue.mjs: ${err?.message || err}`);
      process.exit(1);
    });
}
