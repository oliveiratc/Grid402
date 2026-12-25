/**
 * Grid402 Organic Autopilot // Notificações e Alertas via Telegram Bot API
 */

import { getEndpointConfig, httpRequest, sanitizeError } from './http.mjs';

const MAX_TELEGRAM_CHUNK = 3800;

function splitChunks(text) {
  const str = String(text ?? '');
  if (str.length <= MAX_TELEGRAM_CHUNK) return [str];
  const chunks = [];
  let cursor = 0;
  while (cursor < str.length) {
    let end = Math.min(cursor + MAX_TELEGRAM_CHUNK, str.length);
    if (end < str.length) {
      const nl = str.lastIndexOf('\n', end);
      if (nl > cursor + 200) end = nl;
    }
    chunks.push(str.slice(cursor, end).trim());
    cursor = end;
  }
  return chunks.filter(Boolean);
}

export async function sendTelegramMessage(text, env = process.env, endpoints = null) {
  const token = String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim();
  const chatId = String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim();

  if (!token || !chatId) {
    return { ok: false, skipped: true, reason: 'missing_secret' };
  }

  const resolvedEndpoints = endpoints || getEndpointConfig(env);
  const base = String(resolvedEndpoints.telegram || 'https://api.telegram.org').replace(/\/+$/, '');
  const url = `${base}/bot${token}/sendMessage`;

  const chunks = splitChunks(text);
  let lastMessageId = null;

  for (const chunk of chunks) {
    const res = await httpRequest(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        chat_id: chatId,
        text: chunk,
        disable_web_page_preview: true,
      }),
    });

    if (!res.ok || !res.data?.ok) {
      return {
        ok: false,
        status: res.status,
        error: sanitizeError(`Telegram HTTP ${res.status}: ${res.text}`, [token]),
      };
    }
    lastMessageId = res.data?.result?.message_id ?? lastMessageId;
  }

  return { ok: true, message_id: lastMessageId };
}

export function formatDailyReport(summary) {
  const { date, dryRun, results = [] } = summary;
  const counts = {
    published: 0,
    dispatched_telegram: 0,
    skipped_missing_secret: 0,
    auth_error: 0,
    failed: 0,
    failed_permanent: 0,
    dry_run: 0,
  };

  for (const r of results) {
    if (Object.prototype.hasOwnProperty.call(counts, r.status)) {
      counts[r.status]++;
    }
  }

  const lines = [
    `🤖 Grid402 Organic Autopilot (${date})${dryRun ? ' [DRY-RUN]' : ''}`,
    '',
    `✅ Publicados: ${counts.published}`,
    `📨 Enviados ao Telegram (postagem manual): ${counts.dispatched_telegram}`,
    `⏭️ Pulados (sem secret): ${counts.skipped_missing_secret}`,
    `🔐 Erros de autenticação (401/403): ${counts.auth_error}`,
    `❌ Falhas transitórias: ${counts.failed}`,
    `⛔ Falhas permanentes (não-retentáveis): ${counts.failed_permanent}`,
  ];

  const authAlerts = results.filter((r) => r.status === 'auth_error');
  if (authAlerts.length > 0) {
    lines.push('', '⚠️ AÇÃO NECESSÁRIA — Token expirado ou inválido:');
    for (const a of authAlerts) {
      lines.push(`- ${a.channel} (${a.id}): renovar GitHub Secret correspondente (${a.error || 'HTTP 401/403'})`);
    }
  }

  const publishedList = results.filter((r) => r.status === 'published' || r.status === 'dispatched_telegram');
  if (publishedList.length > 0) {
    lines.push('', '📌 Detalhes:');
    for (const p of publishedList) {
      lines.push(`- [${p.channel}] ${p.id}${p.external_url ? ` → ${p.external_url}` : ''}`);
    }
  }

  return lines.join('\n');
}
