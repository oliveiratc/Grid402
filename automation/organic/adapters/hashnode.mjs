/**
 * Adaptador Hashnode GraphQL API (publishPost) preservando originalArticleURL
 */

import { httpRequest, sanitizeError } from '../lib/http.mjs';
import { sendTelegramMessage } from '../lib/telegram.mjs';

const HASHNODE_DRAFT_URL = 'https://hashnode.com/draft';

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

function isHtmlFallbackResponse(res) {
  const txt = String(res?.text || '').trimStart().toLowerCase();
  const ct = String(res?.headers?.['content-type'] || '').toLowerCase();
  return ct.includes('text/html') || txt.startsWith('<!doctype html') || txt.startsWith('<html');
}

async function dispatchHashnodeToTelegram(item, env, endpoints, reason) {
  const tgToken = String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim();
  const tgChat = String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim();
  if (!tgToken || !tgChat) {
    return null;
  }

  const p = item.payload || {};
  const tagsLine = Array.isArray(p.tags) && p.tags.length > 0 ? p.tags.slice(0, 5).join(', ') : '';
  const msg = [
    '📝 Artigo Hashnode pronto para publicação manual',
    `ID: ${item.id}`,
    `Motivo do envio manual: ${reason}`,
    `Editor: ${HASHNODE_DRAFT_URL}`,
    p.canonical_url ? `Canonical URL: ${p.canonical_url}` : '',
    tagsLine ? `Tags: ${tagsLine}` : '',
    '',
    '📌 TÍTULO:',
    String(p.title || ''),
    p.description ? `\nSubtítulo: ${String(p.description)}` : '',
    '',
    '📄 MARKDOWN:',
    String(p.body_markdown || ''),
  ].filter(Boolean).join('\n');

  const tgRes = await sendTelegramMessage(msg, env, endpoints);
  if (!tgRes.ok) {
    return null;
  }
  return {
    status: 'dispatched_telegram',
    external_id: String(tgRes.message_id || 'sent'),
    external_url: HASHNODE_DRAFT_URL,
  };
}

export async function publish(item, { env, endpoints, dryRun }) {
  const token = String(env?.HASHNODE_TOKEN || '').trim();
  const publicationId = String(env?.HASHNODE_PUBLICATION_ID || '').trim();
  const secrets = [token];

  if (!token || !publicationId) {
    if (!dryRun) {
      const dispatched = await dispatchHashnodeToTelegram(
        item,
        env,
        endpoints,
        'HASHNODE_TOKEN ou HASHNODE_PUBLICATION_ID ausente',
      );
      if (dispatched) return dispatched;
    }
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
          ...(p.cover_image ? { coverImageOptions: { coverImageURL: String(p.cover_image) } } : {}),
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
    if (isHtmlFallbackResponse(res)) {
      const dispatched = await dispatchHashnodeToTelegram(
        item,
        env,
        endpoints,
        'API GraphQL pública do Hashnode retornou HTML (redirect/descontinuada)',
      );
      if (dispatched) return dispatched;
    }
    return { status: 'failed', error: sanitizeError(`Hashnode HTTP ${res.status}: ${res.text}`, secrets) };
  }

  return {
    status: 'published',
    external_id: String(post.id),
    external_url: post.url ? String(post.url) : undefined,
  };
}
