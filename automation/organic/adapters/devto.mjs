/**
 * Adaptador Dev.to REST API (/api/articles) preservando canonical_url
 */

import { httpRequest, sanitizeError } from '../lib/http.mjs';

export async function publish(item, { env, endpoints, dryRun }) {
  const apiKey = String(env?.DEVTO_API_KEY || '').trim();
  if (!apiKey) {
    return { status: 'skipped_missing_secret', error: 'DEVTO_API_KEY ausente' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const p = item.payload || {};
  const tags = Array.isArray(p.tags)
    ? p.tags.map((t) => String(t).toLowerCase().replace(/[^a-z0-9]/g, '')).filter(Boolean).slice(0, 4)
    : [];

  const res = await httpRequest(endpoints.devto, {
    method: 'POST',
    headers: {
      'api-key': apiKey,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      article: {
        title: String(p.title || ''),
        body_markdown: String(p.body_markdown || ''),
        published: true,
        description: String(p.description || ''),
        canonical_url: String(p.canonical_url || ''),
        tags,
        ...(p.cover_image ? { main_image: String(p.cover_image) } : {}),
      },
    }),
  });

  if (res.status === 401 || res.status === 403) {
    return { status: 'auth_error', error: sanitizeError(`Dev.to HTTP ${res.status}: ${res.text}`, [apiKey]) };
  }
  if (!res.ok || !res.data?.id) {
    return { status: 'failed', error: sanitizeError(`Dev.to HTTP ${res.status}: ${res.text}`, [apiKey]) };
  }

  return {
    status: 'published',
    external_id: String(res.data.id),
    external_url: res.data.url ? String(res.data.url) : undefined,
  };
}
