/**
 * Adaptador LinkedIn Posts API (/rest/posts)
 */

import { httpRequest, sanitizeError } from '../lib/http.mjs';

export async function publish(item, { env, endpoints, dryRun }) {
  const token = String(env?.LINKEDIN_ACCESS_TOKEN || '').trim();
  const authorUrn = String(env?.LINKEDIN_AUTHOR_URN || '').trim();

  if (!token || !authorUrn) {
    return { status: 'skipped_missing_secret', error: 'LINKEDIN_ACCESS_TOKEN ou LINKEDIN_AUTHOR_URN ausente' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const p = item.payload || {};
  const body = {
    author: authorUrn,
    commentary: String(p.text || ''),
    visibility: 'PUBLIC',
    distribution: {
      feedDistribution: 'MAIN_FEED',
      targetEntities: [],
      thirdPartyDistributionChannels: [],
    },
    lifecycleState: 'PUBLISHED',
    isReshareDisabledByAuthor: false,
  };

  if (p.article_url) {
    body.content = {
      article: {
        source: String(p.article_url),
        title: String(p.article_title || 'Grid402'),
      },
    };
  }

  const res = await httpRequest(endpoints.linkedin, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Content-Type': 'application/json',
      'Linkedin-Version': String(env?.LINKEDIN_VERSION || '202611').trim(),
      'X-Restli-Protocol-Version': '2.0.0',
    },
    body: JSON.stringify(body),
  });

  if (res.status === 401 || res.status === 403) {
    return {
      status: 'auth_error',
      error: sanitizeError(`LinkedIn HTTP ${res.status}: ${res.text}`, [token]),
    };
  }

  if (!res.ok) {
    return {
      status: 'failed',
      error: sanitizeError(`LinkedIn HTTP ${res.status}: ${res.text}`, [token]),
    };
  }

  const postId = res.headers.get('x-restli-id') || res.data?.id || 'published';
  return {
    status: 'published',
    external_id: String(postId),
    external_url: postId.startsWith('urn:') ? `https://www.linkedin.com/feed/update/${postId}` : undefined,
  };
}
