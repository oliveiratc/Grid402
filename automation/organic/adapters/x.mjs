/**
 * Adaptador X / Twitter API v2 (/2/tweets) com OAuth 1.0a HMAC-SHA1 nativo (node:crypto) e threads
 */

import crypto from 'node:crypto';
import { httpRequest, sanitizeError } from '../lib/http.mjs';

function pctEncode(str) {
  return encodeURIComponent(String(str)).replace(/[!'()*]/g, (c) => '%' + c.charCodeAt(0).toString(16).toUpperCase());
}

export function buildOAuth1Header({
  method,
  url,
  apiKey,
  apiSecret,
  accessToken,
  accessTokenSecret,
  nonce = crypto.randomBytes(16).toString('hex'),
  timestamp = String(Math.floor(Date.now() / 1000)),
}) {
  const parsed = new URL(url);
  const baseUrl = `${parsed.origin}${parsed.pathname}`;

  const oauthParams = {
    oauth_consumer_key: apiKey,
    oauth_nonce: nonce,
    oauth_signature_method: 'HMAC-SHA1',
    oauth_timestamp: timestamp,
    oauth_token: accessToken,
    oauth_version: '1.0',
  };

  const allParams = [];
  for (const [k, v] of parsed.searchParams.entries()) {
    allParams.push([pctEncode(k), pctEncode(v)]);
  }
  for (const [k, v] of Object.entries(oauthParams)) {
    allParams.push([pctEncode(k), pctEncode(v)]);
  }
  allParams.sort((a, b) => (a[0] === b[0] ? a[1].localeCompare(b[1]) : a[0].localeCompare(b[0])));

  const paramString = allParams.map(([k, v]) => `${k}=${v}`).join('&');
  const baseString = [method.toUpperCase(), pctEncode(baseUrl), pctEncode(paramString)].join('&');
  const signingKey = `${pctEncode(apiSecret)}&${pctEncode(accessTokenSecret)}`;
  const signature = crypto.createHmac('sha1', signingKey).update(baseString).digest('base64');

  const headerParams = { ...oauthParams, oauth_signature: signature };
  const headerStr = Object.keys(headerParams)
    .sort()
    .map((k) => `${pctEncode(k)}="${pctEncode(headerParams[k])}"`)
    .join(', ');

  return `OAuth ${headerStr}`;
}

export async function publish(item, { env, endpoints, dryRun }) {
  const apiKey = String(env?.X_API_KEY || '').trim();
  const apiSecret = String(env?.X_API_SECRET || '').trim();
  const accessToken = String(env?.X_ACCESS_TOKEN || '').trim();
  const accessTokenSecret = String(env?.X_ACCESS_TOKEN_SECRET || '').trim();
  const secrets = [apiKey, apiSecret, accessToken, accessTokenSecret];

  if (!apiKey || !apiSecret || !accessToken || !accessTokenSecret) {
    return { status: 'skipped_missing_secret', error: 'Credenciais OAuth 1.0a do X (X_API_*) ausentes' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const posts = Array.isArray(item.payload?.posts) ? item.payload.posts : [];
  let firstId = null;
  let prevId = null;

  for (const text of posts) {
    const authHeader = buildOAuth1Header({
      method: 'POST',
      url: endpoints.x,
      apiKey,
      apiSecret,
      accessToken,
      accessTokenSecret,
    });

    const body = { text: String(text) };
    if (prevId) {
      body.reply = { in_reply_to_tweet_id: prevId };
    }

    const res = await httpRequest(endpoints.x, {
      method: 'POST',
      headers: {
        Authorization: authHeader,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(body),
    });

    if (res.status === 401 || res.status === 403) {
      return { status: 'auth_error', error: sanitizeError(`X HTTP ${res.status}: ${res.text}`, secrets) };
    }
    if (!res.ok || !res.data?.data?.id) {
      return { status: 'failed', error: sanitizeError(`X HTTP ${res.status}: ${res.text}`, secrets) };
    }

    prevId = String(res.data.data.id);
    if (!firstId) firstId = prevId;
  }

  return {
    status: 'published',
    external_id: firstId,
    external_url: firstId ? `https://x.com/i/web/status/${firstId}` : undefined,
  };
}
