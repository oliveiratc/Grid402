/**
 * Grid402 Organic Autopilot // Cliente HTTP nativo (Node 20+) e sanitização de segredos
 */

export const DEFAULT_ENDPOINTS = Object.freeze({
  linkedin: 'https://api.linkedin.com/rest/posts',
  x: 'https://api.x.com/2/tweets',
  farcaster: 'https://api.neynar.com/v2/farcaster/cast',
  devto: 'https://dev.to/api/articles',
  hashnode: 'https://gql.hashnode.com/',
  telegram: 'https://api.telegram.org',
  gemini: 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent',
  site: 'https://grid402.online',
});

/**
 * Resolve URLs base permitindo override via GRID402_AUTOPILOT_ENDPOINTS_JSON em testes offline.
 */
export function getEndpointConfig(env = process.env) {
  const overridesRaw = env?.GRID402_AUTOPILOT_ENDPOINTS_JSON;
  if (!overridesRaw) {
    return { ...DEFAULT_ENDPOINTS };
  }
  try {
    const parsed = JSON.parse(overridesRaw);
    if (parsed && typeof parsed === 'object') {
      return { ...DEFAULT_ENDPOINTS, ...parsed };
    }
  } catch {
    // Ignora JSON inválido e mantém padrões seguros
  }
  return { ...DEFAULT_ENDPOINTS };
}

/**
 * Remove qualquer ocorrência de segredos antes de imprimir logs ou salvar em state.json.
 */
export function sanitizeError(message, secrets = []) {
  let out = String(message ?? '');
  for (const secret of secrets) {
    if (typeof secret === 'string' && secret.trim().length >= 4) {
      out = out.split(secret).join('[REDACTED]');
    }
  }
  return out.slice(0, 500);
}

/**
 * Executa requisição HTTP com timeout controlado via AbortController.
 */
export async function httpRequest(url, options = {}) {
  const {
    method = 'GET',
    headers = {},
    body = undefined,
    timeoutMs = 15000,
  } = options;

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);

  try {
    const res = await fetch(url, {
      method,
      headers,
      body,
      signal: controller.signal,
    });
    const text = await res.text();
    let data = null;
    try {
      data = text ? JSON.parse(text) : null;
    } catch {
      data = null;
    }
    return {
      ok: res.ok,
      status: res.status,
      data,
      text,
      headers: res.headers,
    };
  } finally {
    clearTimeout(timer);
  }
}
