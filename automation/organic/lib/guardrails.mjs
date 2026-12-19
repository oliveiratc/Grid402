/**
 * Grid402 Organic Autopilot // Guardrails Determinísticos Anti-Alucinação
 *
 * Valida a fila inicial e qualquer lote gerado automaticamente pela Gemini API:
 * - Schema e tipos obrigatórios por canal;
 * - IDs únicos e datas válidas;
 * - Canonical URL obrigatória em Dev.to e Hashnode sob https://grid402.online/;
 * - Bloqueio rigoroso de alegações falsas de QSA/CPF de sócios, domínios legados e preços legados.
 */

export const ALLOWED_CHANNELS = Object.freeze([
  'linkedin',
  'x',
  'farcaster',
  'devto',
  'hashnode',
  'reddit',
]);

const ALLOWED_LANGS = new Set(['pt-BR', 'en']);
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const ID_RE = /^[a-z0-9][a-z0-9-]{2,64}$/;

const FORBIDDEN_PATTERNS = [
  {
    name: 'Alegação indevida de retorno de QSA/CPF de sócios',
    re: /\b(retorna|inclui|traz|fornece|returns?|includes?)\w*\b[^.\n]{0,40}\b(qsa|quadro\s+societ[aá]rio|cpf\s+d[eo]s?\s+s[oó]cios)/i,
  },
  {
    name: 'Domínio legado grid402.com.br',
    re: /grid402\.com\.br/i,
  },
  {
    name: 'Preço legado 0.0005',
    re: /\b0\.0005\b/,
  },
  {
    name: 'Carteira legada proibida (0xa31c...)',
    re: /0xa31c(?:a8fbabbdac7ab34fb045ae2fc2019ba9356c|31069c43ac1c0075a93c325b0dcd7744356c)/i,
  },
];

function isValidIsoDate(str) {
  if (!DATE_RE.test(str)) return false;
  const [y, m, d] = str.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  return dt.getUTCFullYear() === y && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
}

function collectTexts(payload) {
  const texts = [];
  if (!payload || typeof payload !== 'object') return texts;
  for (const key of ['text', 'title', 'description', 'body_markdown', 'article_title', 'note']) {
    if (typeof payload[key] === 'string') texts.push(payload[key]);
  }
  if (Array.isArray(payload.posts)) {
    for (const p of payload.posts) {
      if (typeof p === 'string') texts.push(p);
    }
  }
  return texts;
}

export function validateQueueItem(item, seenIds = new Set()) {
  const errors = [];
  if (!item || typeof item !== 'object') {
    return { valid: false, errors: ['Item deve ser um objeto JSON.'] };
  }

  const id = String(item.id || '').trim();
  if (!ID_RE.test(id)) {
    errors.push(`ID inválido: "${id}"`);
  } else if (seenIds.has(id)) {
    errors.push(`ID duplicado: "${id}"`);
  }

  if (!Number.isInteger(item.week) || item.week < 1) {
    errors.push(`Campo week inválido em "${id}"`);
  }

  if (typeof item.scheduled_for !== 'string' || !isValidIsoDate(item.scheduled_for)) {
    errors.push(`Data scheduled_for inválida em "${id}": "${item.scheduled_for}"`);
  }

  if (!ALLOWED_CHANNELS.includes(item.channel)) {
    errors.push(`Canal não permitido em "${id}": "${item.channel}"`);
  }

  if (!ALLOWED_LANGS.has(item.lang)) {
    errors.push(`Idioma não permitido em "${id}": "${item.lang}"`);
  }

  const p = item.payload;
  if (!p || typeof p !== 'object') {
    errors.push(`Payload ausente em "${id}"`);
  } else {
    if (item.channel === 'linkedin') {
      if (typeof p.text !== 'string' || p.text.trim().length < 40) {
        errors.push(`LinkedIn "${id}" exige payload.text com ao menos 40 caracteres.`);
      }
      if (p.article_url && !String(p.article_url).startsWith('https://grid402.online')) {
        errors.push(`LinkedIn "${id}" possui article_url fora de https://grid402.online.`);
      }
    }

    if (item.channel === 'x') {
      if (!Array.isArray(p.posts) || p.posts.length === 0) {
        errors.push(`X "${id}" exige payload.posts não vazio.`);
      } else {
        p.posts.forEach((tw, idx) => {
          if (typeof tw !== 'string' || tw.trim().length === 0) {
            errors.push(`X "${id}" tweet #${idx + 1} vazio.`);
          } else if (tw.length > 280) {
            errors.push(`X "${id}" tweet #${idx + 1} excede 280 caracteres (${tw.length}).`);
          }
        });
      }
    }

    if (item.channel === 'farcaster') {
      if (!Array.isArray(p.posts) || p.posts.length === 0) {
        errors.push(`Farcaster "${id}" exige payload.posts não vazio.`);
      } else {
        p.posts.forEach((cast, idx) => {
          if (typeof cast !== 'string' || cast.trim().length === 0) {
            errors.push(`Farcaster "${id}" cast #${idx + 1} vazio.`);
          } else if (Buffer.byteLength(cast, 'utf8') > 1024) {
            errors.push(`Farcaster "${id}" cast #${idx + 1} excede 1024 bytes UTF-8.`);
          }
        });
      }
    }

    if (item.channel === 'devto' || item.channel === 'hashnode') {
      if (typeof p.title !== 'string' || p.title.trim().length < 10) {
        errors.push(`${item.channel} "${id}" exige payload.title.`);
      }
      if (typeof p.body_markdown !== 'string' || p.body_markdown.trim().length < 120) {
        errors.push(`${item.channel} "${id}" exige payload.body_markdown com ao menos 120 caracteres.`);
      }
      if (typeof p.canonical_url !== 'string' || !p.canonical_url.startsWith('https://grid402.online/')) {
        errors.push(`${item.channel} "${id}" exige payload.canonical_url iniciando com https://grid402.online/.`);
      }
    }

    if (item.channel === 'reddit') {
      if (typeof p.subreddit !== 'string' || !/^[a-zA-Z0-9_]{2,40}$/.test(p.subreddit)) {
        errors.push(`Reddit "${id}" exige payload.subreddit válido.`);
      }
      if (typeof p.title !== 'string' || p.title.trim().length < 10) {
        errors.push(`Reddit "${id}" exige payload.title.`);
      }
      if (typeof p.body_markdown !== 'string' || p.body_markdown.trim().length < 80) {
        errors.push(`Reddit "${id}" exige payload.body_markdown.`);
      }
    }

    const combined = collectTexts(p).join('\n');
    for (const rule of FORBIDDEN_PATTERNS) {
      if (rule.re.test(combined)) {
        errors.push(`Guardrail violado em "${id}": ${rule.name}`);
      }
    }
  }

  return { valid: errors.length === 0, errors };
}

export function validateQueueBatch(items, existingIds = new Set()) {
  if (!Array.isArray(items) || items.length === 0) {
    return { valid: false, errors: ['Lote de itens vazio ou não é array.'], validItems: [] };
  }

  const seen = new Set(existingIds);
  const allErrors = [];
  const validItems = [];

  for (const item of items) {
    const res = validateQueueItem(item, seen);
    if (res.valid) {
      seen.add(item.id);
      validItems.push(item);
    } else {
      allErrors.push(...res.errors);
    }
  }

  return {
    valid: allErrors.length === 0,
    errors: allErrors,
    validItems,
  };
}
