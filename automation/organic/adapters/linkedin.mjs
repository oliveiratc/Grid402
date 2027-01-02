/**
 * Adaptador LinkedIn Posts API (/rest/posts)
 */

import fs from 'node:fs';
import { httpRequest, sanitizeError } from '../lib/http.mjs';

async function uploadLinkedInImage(imagePath, { token, authorUrn, linkedinVersion }) {
  const initRes = await httpRequest('https://api.linkedin.com/rest/images?action=initializeUpload', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Content-Type': 'application/json',
      'Linkedin-Version': linkedinVersion,
      'X-Restli-Protocol-Version': '2.0.0',
    },
    body: JSON.stringify({
      initializeUploadRequest: { owner: authorUrn },
    }),
  });
  if (!initRes.ok) {
    return { ok: false, error: `init HTTP ${initRes.status}: ${String(initRes.text || '').slice(0, 200)}` };
  }
  const uploadUrl = initRes.data?.value?.uploadUrl;
  const imageUrn = initRes.data?.value?.image;
  if (!uploadUrl || !imageUrn) {
    return { ok: false, error: 'uploadUrl ou image URN ausente' };
  }

  const bytes = fs.readFileSync(imagePath);
  const contentType = /\.png$/i.test(imagePath) ? 'image/png' : 'image/jpeg';
  const putRes = await fetch(uploadUrl, {
    method: 'PUT',
    headers: {
      Authorization: `Bearer ${token}`,
      'Content-Type': contentType,
    },
    body: bytes,
    signal: AbortSignal.timeout(30000),
  });
  if (!putRes.ok) {
    const putTxt = await putRes.text().catch(() => '');
    return { ok: false, error: `upload PUT HTTP ${putRes.status}: ${putTxt.slice(0, 200)}` };
  }
  return { ok: true, imageUrn };
}

async function postLinkedInFirstComment(postUrn, message, { token, authorUrn, linkedinVersion }) {
  const url = `https://api.linkedin.com/rest/socialActions/${encodeURIComponent(postUrn)}/comments`;
  const res = await httpRequest(url, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Content-Type': 'application/json',
      'Linkedin-Version': linkedinVersion,
      'X-Restli-Protocol-Version': '2.0.0',
    },
    body: JSON.stringify({
      actor: authorUrn,
      message: { text: String(message) },
    }),
  });
  if (!res.ok) {
    return { ok: false, error: `comment HTTP ${res.status}: ${String(res.text || '').slice(0, 200)}` };
  }
  return { ok: true, commentUrn: res.data?.id || res.headers.get('x-restli-id') || 'posted' };
}

export async function publish(item, { env, endpoints, dryRun }) {
  const token = String(env?.LINKEDIN_ACCESS_TOKEN || '').trim();
  const authorUrn = String(env?.LINKEDIN_AUTHOR_URN || '').trim();

  if (!token || !authorUrn) {
    return { status: 'skipped_missing_secret', error: 'LINKEDIN_ACCESS_TOKEN ou LINKEDIN_AUTHOR_URN ausente' };
  }

  if (dryRun) {
    return { status: 'dry_run' };
  }

  const linkedinVersion = String(env?.LINKEDIN_VERSION || '202611').trim();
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

  let mediaWarning = null;
  if (p.image_path && fs.existsSync(String(p.image_path))) {
    const imgRes = await uploadLinkedInImage(String(p.image_path), { token, authorUrn, linkedinVersion });
    if (imgRes.ok) {
      body.content = {
        media: {
          title: String(p.image_alt || p.article_title || 'Grid402'),
          id: imgRes.imageUrn,
        },
      };
    } else {
      mediaWarning = sanitizeError(`media_fallback: ${imgRes.error}`, [token]);
    }
  } else if (p.article_url) {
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
      'Linkedin-Version': linkedinVersion,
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

  const postId = String(res.headers.get('x-restli-id') || res.data?.id || 'published');
  let commentStatus = null;
  if (p.first_comment && postId.startsWith('urn:')) {
    const cRes = await postLinkedInFirstComment(postId, String(p.first_comment), { token, authorUrn, linkedinVersion });
    commentStatus = cRes.ok
      ? { ok: true, id: cRes.commentUrn }
      : { ok: false, error: sanitizeError(cRes.error, [token]) };
  }

  return {
    status: 'published',
    external_id: postId,
    external_url: postId.startsWith('urn:') ? `https://www.linkedin.com/feed/update/${postId}` : undefined,
    ...(mediaWarning ? { media_warning: mediaWarning } : {}),
    ...(commentStatus ? { first_comment_status: commentStatus } : {}),
  };
}
