/**
 * Adaptador X / Twitter API v2 (/2/tweets) com suporte a OAuth 2.0 User Context (Bearer/Refresh) e OAuth 1.0a HMAC-SHA1 nativo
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

async function requestOAuth2Refresh({ clientId, clientSecret, refreshToken, tokenUrl, useBasicAuth }) {
  const params = {
    grant_type: 'refresh_token',
    refresh_token: refreshToken,
  };
  const headers = {
    'Content-Type': 'application/x-www-form-urlencoded',
  };
  if (useBasicAuth && clientSecret) {
    const basic = Buffer.from(`${clientId}:${clientSecret}`, 'utf8').toString('base64');
    headers.Authorization = `Basic ${basic}`;
  } else {
    params.client_id = clientId;
  }

  return httpRequest(tokenUrl, {
    method: 'POST',
    headers,
    body: new URLSearchParams(params).toString(),
  });
}

export async function resolveOAuth2BearerToken({ clientId, clientSecret, refreshToken, accessToken, tokenUrl, secrets, tokenCache }) {
  if (clientId && refreshToken) {
    const cacheKey = `${tokenUrl}|${clientId}|${clientSecret || ''}|${refreshToken}`;
    if (tokenCache instanceof Map && tokenCache.has(cacheKey)) {
      const cached = tokenCache.get(cacheKey);
      return {
        ok: true,
        token: cached.accessToken,
        rotatedRefreshToken: cached.rotatedRefreshToken || null,
        fromCache: true,
      };
    }

    let res = await requestOAuth2Refresh({
      clientId,
      clientSecret,
      refreshToken,
      tokenUrl,
      useBasicAuth: Boolean(clientSecret),
    });

    // Fallback para Public Client (PKCE) quando Basic Auth retornar 401 unauthorized_client
    if (
      clientSecret
      && res.status === 401
      && /unauthorized_client/i.test(String(res.text || ''))
    ) {
      res = await requestOAuth2Refresh({
        clientId,
        clientSecret: '',
        refreshToken,
        tokenUrl,
        useBasicAuth: false,
      });
    }

    if (res.status === 400 || res.status === 401 || res.status === 403) {
      return { ok: false, status: 'auth_error', error: sanitizeError(`X OAuth2 refresh HTTP ${res.status}: ${res.text}`, secrets) };
    }
    if (!res.ok || !res.data?.access_token) {
      return { ok: false, status: 'failed', error: sanitizeError(`X OAuth2 refresh HTTP ${res.status}: ${res.text}`, secrets) };
    }
    const token = String(res.data.access_token).trim();
    const rotatedRefreshToken = res.data?.refresh_token ? String(res.data.refresh_token).trim() : null;
    if (rotatedRefreshToken && Array.isArray(secrets)) {
      secrets.push(rotatedRefreshToken);
    }
    if (tokenCache instanceof Map) {
      tokenCache.set(cacheKey, { accessToken: token, rotatedRefreshToken });
    }
    return { ok: true, token, rotatedRefreshToken };
  }

  if (accessToken) {
    return { ok: true, token: accessToken, rotatedRefreshToken: null };
  }
  return { ok: false, status: 'skipped_missing_secret', error: 'Credenciais OAuth 2.0 do X ausentes' };
}

export async function publish(item, { env, endpoints, dryRun, tokenCache, onRotatedRefreshToken }) {
  const oauth2ClientId = String(env?.X_CLIENT_ID || '').trim();
  const oauth2ClientSecret = String(env?.X_CLIENT_SECRET || '').trim();
  const oauth2RefreshToken = String(env?.X_OAUTH2_REFRESH_TOKEN || '').trim();
  const oauth2AccessToken = String(env?.X_OAUTH2_ACCESS_TOKEN || '').trim();

  const apiKey = String(env?.X_API_KEY || '').trim();
  const apiSecret = String(env?.X_API_SECRET || '').trim();
  const accessToken = String(env?.X_ACCESS_TOKEN || '').trim();
  const accessTokenSecret = String(env?.X_ACCESS_TOKEN_SECRET || '').trim();

  const hasOAuth2 = Boolean(oauth2AccessToken || (oauth2ClientId && oauth2RefreshToken));
  const hasOAuth1 = Boolean(apiKey && apiSecret && accessToken && accessTokenSecret);
  const secrets = [
    oauth2ClientId,
    oauth2ClientSecret,
    oauth2RefreshToken,
    oauth2AccessToken,
    apiKey,
    apiSecret,
    accessToken,
    accessTokenSecret,
  ].filter(Boolean);

  if (!hasOAuth2 && !hasOAuth1) {
    return { status: 'skipped_missing_secret', error: 'Credenciais do X (OAuth 2.0 X_OAUTH2_* ou OAuth 1.0a X_API_*) ausentes' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  let bearerToken = null;
  if (hasOAuth2) {
    const tokenUrl = endpoints?.xOAuth2Token || 'https://api.x.com/2/oauth2/token';
    const tokRes = await resolveOAuth2BearerToken({
      clientId: oauth2ClientId,
      clientSecret: oauth2ClientSecret,
      refreshToken: oauth2RefreshToken,
      accessToken: oauth2AccessToken,
      tokenUrl,
      secrets,
      tokenCache,
    });
    if (!tokRes.ok) {
      return { status: tokRes.status, error: tokRes.error };
    }
    bearerToken = tokRes.token;
    secrets.push(bearerToken);
    if (tokRes.rotatedRefreshToken && typeof onRotatedRefreshToken === 'function') {
      onRotatedRefreshToken(tokRes.rotatedRefreshToken);
    }
  }

  const posts = Array.isArray(item.payload?.posts) ? item.payload.posts : [];
  let firstId = null;
  let prevId = null;

  for (const text of posts) {
    const authHeader = bearerToken
      ? `Bearer ${bearerToken}`
      : buildOAuth1Header({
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
