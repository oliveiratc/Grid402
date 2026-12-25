/**
 * Adaptador Farcaster via Neynar API v2 (/v2/farcaster/cast) com suporte a threads
 */

import { httpRequest, sanitizeError } from '../lib/http.mjs';
import { sendTelegramMessage } from '../lib/telegram.mjs';

export async function publish(item, { env, endpoints, dryRun }) {
  const apiKey = String(env?.NEYNAR_API_KEY || '').trim();
  const signerUuid = String(env?.NEYNAR_SIGNER_UUID || '').trim();
  const secrets = [apiKey, signerUuid];

  if (!apiKey || !signerUuid) {
    const tgToken = String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim();
    const tgChat = String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim();
    if (!dryRun && tgToken && tgChat) {
      const posts = Array.isArray(item.payload?.posts) ? item.payload.posts : [];
      const channelId = item.payload?.channel_id ? String(item.payload.channel_id) : '';
      const composerUrl = channelId
        ? `https://warpcast.com/~/channel/${encodeURIComponent(channelId)}`
        : 'https://warpcast.com/';
      const msg = [
        '🟣 Cast Farcaster pronto para publicação manual',
        `ID: ${item.id}${channelId ? ` | Canal: /${channelId}` : ''}`,
        `Motivo: NEYNAR_API_KEY ou NEYNAR_SIGNER_UUID ausente`,
        `Link: ${composerUrl}`,
        '',
        ...posts.map((text, idx) => (posts.length > 1 ? `[${idx + 1}/${posts.length}] ${String(text)}` : String(text))),
      ].join('\n');
      const tgRes = await sendTelegramMessage(msg, env, endpoints);
      if (tgRes.ok) {
        return {
          status: 'dispatched_telegram',
          external_id: String(tgRes.message_id || 'sent'),
          external_url: composerUrl,
        };
      }
    }
    return { status: 'skipped_missing_secret', error: 'NEYNAR_API_KEY ou NEYNAR_SIGNER_UUID ausente' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const posts = Array.isArray(item.payload?.posts) ? item.payload.posts : [];
  const channelId = item.payload?.channel_id ? String(item.payload.channel_id) : undefined;
  let firstHash = null;
  let prevHash = null;

  for (const text of posts) {
    const body = {
      signer_uuid: signerUuid,
      text: String(text),
    };
    if (channelId && !prevHash) {
      body.channel_id = channelId;
    }
    if (prevHash) {
      body.parent = prevHash;
    }

    const res = await httpRequest(endpoints.farcaster, {
      method: 'POST',
      headers: {
        'x-api-key': apiKey,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(body),
    });

    if (res.status === 401 || res.status === 403) {
      return { status: 'auth_error', error: sanitizeError(`Neynar HTTP ${res.status}: ${res.text}`, secrets) };
    }
    const castHash = res.data?.cast?.hash;
    if (!res.ok || !castHash) {
      return { status: 'failed', error: sanitizeError(`Neynar HTTP ${res.status}: ${res.text}`, secrets) };
    }

    prevHash = String(castHash);
    if (!firstHash) firstHash = prevHash;
  }

  return {
    status: 'published',
    external_id: firstHash,
    external_url: firstHash ? `https://warpcast.com/~/conversations/${firstHash}` : undefined,
  };
}
