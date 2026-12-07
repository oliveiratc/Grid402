/**
 * Adaptador Hashnode GraphQL API (publishPost) preservando originalArticleURL
 */

import { httpRequest, sanitizeError } from '../lib/http.mjs';

const PUBLISH_MUTATION = `
mutation PublishPost($input: PublishPostInput!) {
  publishPost(input: $input) {
    post {
      id
      url
      slug
    }
  }
}
`;

export async function publish(item, { env, endpoints, dryRun }) {
  const token = String(env?.HASHNODE_TOKEN || '').trim();
  const publicationId = String(env?.HASHNODE_PUBLICATION_ID || '').trim();
  const secrets = [token];

  if (!token || !publicationId) {
    return { status: 'skipped_missing_secret', error: 'HASHNODE_TOKEN ou HASHNODE_PUBLICATION_ID ausente' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const p = item.payload || {};
  const tags = Array.isArray(p.tags)
    ? p.tags.slice(0, 5).map((t) => ({
        slug: String(t).toLowerCase().replace(/[^a-z0-9-]/g, ''),
        name: String(t),
      }))
    : [];

  const res = await httpRequest(endpoints.hashnode, {
    method: 'POST',
    headers: {
      Authorization: token,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      query: PUBLISH_MUTATION,
      variables: {
        input: {
          publicationId,
          title: String(p.title || ''),
          subtitle: String(p.description || ''),
          contentMarkdown: String(p.body_markdown || ''),
          originalArticleURL: String(p.canonical_url || ''),
          tags,
        },
      },
    }),
  });

  if (res.status === 401 || res.status === 403) {
    return { status: 'auth_error', error: sanitizeError(`Hashnode HTTP ${res.status}: ${res.text}`, secrets) };
  }

  const gqlErrors = Array.isArray(res.data?.errors) ? res.data.errors : [];
  if (gqlErrors.length > 0) {
    const isAuth = gqlErrors.some((e) => String(e?.extensions?.code || e?.message || '').toUpperCase().includes('UNAUTH'));
    return {
      status: isAuth ? 'auth_error' : 'failed',
      error: sanitizeError(`Hashnode GraphQL: ${gqlErrors.map((e) => e.message).join('; ')}`, secrets),
    };
  }

  const post = res.data?.data?.publishPost?.post;
  if (!res.ok || !post?.id) {
    return { status: 'failed', error: sanitizeError(`Hashnode HTTP ${res.status}: ${res.text}`, secrets) };
  }

  return {
    status: 'published',
    external_id: String(post.id),
    external_url: post.url ? String(post.url) : undefined,
  };
}
