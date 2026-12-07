#!/usr/bin/env node
/**
 * Grid402 Organic Autopilot // Motor Publicador Modular (CLI + Módulo Exportável)
 *
 * Uso:
 *   node automation/organic/publish.mjs [--dry-run] [--channel=linkedin] [--date=YYYY-MM-DD]
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { getEndpointConfig } from './lib/http.mjs';
import { validateQueueBatch } from './lib/guardrails.mjs';
import { formatDailyReport, sendTelegramMessage } from './lib/telegram.mjs';
import * as linkedinAdapter from './adapters/linkedin.mjs';
import * as xAdapter from './adapters/x.mjs';
import * as farcasterAdapter from './adapters/farcaster.mjs';
import * as devtoAdapter from './adapters/devto.mjs';
import * as hashnodeAdapter from './adapters/hashnode.mjs';
import * as redditAdapter from './adapters/reddit_telegram.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const DEFAULT_QUEUE_PATH = path.join(__dirname, 'queue.json');
const DEFAULT_STATE_PATH = path.join(__dirname, 'state.json');

const ADAPTERS = {
  linkedin: linkedinAdapter,
  x: xAdapter,
  farcaster: farcasterAdapter,
  devto: devtoAdapter,
  hashnode: hashnodeAdapter,
  reddit: redditAdapter,
};

const TERMINAL_STATUSES = new Set(['published', 'dispatched_telegram']);

function todayIsoUtc() {
  return new Date().toISOString().slice(0, 10);
}

export async function runPublish(options = {}) {
  const {
    queuePath = DEFAULT_QUEUE_PATH,
    statePath = DEFAULT_STATE_PATH,
    date = todayIsoUtc(),
    channel = 'all',
    dryRun = false,
    sendSummary = true,
    env = process.env,
  } = options;

  const queueRaw = JSON.parse(fs.readFileSync(queuePath, 'utf8'));
  const validation = validateQueueBatch(queueRaw.items || []);
  if (!validation.valid) {
    throw new Error(`Fila inválida (${queuePath}): ${validation.errors.join(' | ')}`);
  }

  let state = { version: 1, updated_at: null, items: {} };
  if (fs.existsSync(statePath)) {
    state = JSON.parse(fs.readFileSync(statePath, 'utf8'));
    if (!state.items || typeof state.items !== 'object') {
      state.items = {};
    }
  }

  const endpoints = getEndpointConfig(env);
  const dueItems = queueRaw.items.filter((item) => {
    if (channel && channel !== 'all' && item.channel !== channel) return false;
    if (item.scheduled_for > date) return false;
    const prev = state.items[item.id];
    if (prev && TERMINAL_STATUSES.has(prev.status)) return false;
    return true;
  });

  const results = [];
  let stateChanged = false;

  for (const item of dueItems) {
    const adapter = ADAPTERS[item.channel];
    let res;
    try {
      res = await adapter.publish(item, { env, endpoints, dryRun });
    } catch (err) {
      res = { status: 'failed', error: String(err?.message || err) };
    }

    const record = {
      id: item.id,
      channel: item.channel,
      scheduled_for: item.scheduled_for,
      status: res.status,
      external_id: res.external_id || null,
      external_url: res.external_url || null,
      error: res.error || null,
      updated_at: new Date().toISOString(),
    };
    results.push(record);

    if (!dryRun) {
      state.items[item.id] = record;
      stateChanged = true;
    }
  }

  if (!dryRun && stateChanged) {
    state.updated_at = new Date().toISOString();
    fs.writeFileSync(statePath, JSON.stringify(state, null, 2) + '\n', 'utf8');
  }

  const summary = {
    date,
    dryRun,
    dueCount: dueItems.length,
    stateChanged,
    results,
  };

  if (sendSummary && !dryRun && results.length > 0) {
    const reportText = formatDailyReport(summary);
    summary.telegram = await sendTelegramMessage(reportText, env, endpoints);
  }

  return summary;
}

function parseCliArgs(argv) {
  const opts = { dryRun: false, channel: 'all', sendSummary: true };
  for (const arg of argv) {
    if (arg === '--dry-run') opts.dryRun = true;
    else if (arg === '--no-telegram-summary') opts.sendSummary = false;
    else if (arg.startsWith('--channel=')) opts.channel = arg.slice('--channel='.length);
    else if (arg.startsWith('--date=')) opts.date = arg.slice('--date='.length);
    else if (arg.startsWith('--queue=')) opts.queuePath = arg.slice('--queue='.length);
    else if (arg.startsWith('--state=')) opts.statePath = arg.slice('--state='.length);
  }
  return opts;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const opts = parseCliArgs(process.argv.slice(2));
  runPublish(opts)
    .then((summary) => {
      console.log(JSON.stringify(summary, null, 2));
      process.exit(0);
    })
    .catch((err) => {
      console.error(`ERRO FATAL publish.mjs: ${err?.message || err}`);
      process.exit(1);
    });
}
