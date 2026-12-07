/**
 * Adaptador Reddit Seguro (Anti-Ban): nunca faz auto-post via bot no Reddit;
 * envia o rascunho pronto + link direto de submissão no Telegram do operador.
 */

import { sendTelegramMessage } from '../lib/telegram.mjs';

export async function publish(item, { env, endpoints, dryRun }) {
  const token = String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim();
  const chatId = String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim();

  if (!token || !chatId) {
    return { status: 'skipped_missing_secret', error: 'GRID402_TELEGRAM_BOT_TOKEN ou CHAT_ID ausente para envio Reddit' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const p = item.payload || {};
  const sub = String(p.subreddit || 'webdev');
  const submitUrl = `https://www.reddit.com/r/${sub}/submit`;

  const msg = [
    `📝 Post Reddit pronto para publicação manual segura (anti-ban)`,
    `ID: ${item.id} | Subreddit: r/${sub}`,
    `Link direto: ${submitUrl}`,
    '',
    `📌 TÍTULO:`,
    String(p.title || ''),
    '',
    `📄 CORPO:`,
    String(p.body_markdown || ''),
    p.note ? `\n💡 Nota: ${p.note}` : '',
  ].filter(Boolean).join('\n');

  const res = await sendTelegramMessage(msg, env, endpoints);
  if (!res.ok) {
    return {
      status: res.status === 401 || res.status === 403 ? 'auth_error' : 'failed',
      error: res.error || 'Falha ao enviar rascunho Reddit para o Telegram',
    };
  }

  return {
    status: 'dispatched_telegram',
    external_id: String(res.message_id || 'sent'),
    external_url: submitUrl,
  };
}
