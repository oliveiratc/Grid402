#!/usr/bin/env node
/**
 * Grid402 // Campanha de Lançamento Horizonte 1 (v3.12.0 + grid402-mcp@2.4.0)
 *
 * Publica nas contas oficiais conectadas via API (LinkedIn com imagem + 1º comentário,
 * Dev.to com cover_image, Hashnode) e envia ao Telegram as 3 artes originais + copies
 * prontos (PT-BR e EN, com CTA no 1º comentário) para redes pessoais/Grid sem API ativa
 * (Instagram, X pessoal/Grid, Farcaster, Reddit e LinkedIn Company Page).
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { getEndpointConfig } from './lib/http.mjs';
import { sendTelegramMessage } from './lib/telegram.mjs';
import * as linkedinAdapter from './adapters/linkedin.mjs';
import * as devtoAdapter from './adapters/devto.mjs';
import * as hashnodeAdapter from './adapters/hashnode.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(__dirname, '../..');
const socialDir = path.join(repoRoot, 'public_html/assets/social');

const dryRun = process.argv.includes('--dry-run');
const onlyArg = process.argv.find((a) => a.startsWith('--only='));
const onlyFilter = onlyArg ? onlyArg.slice('--only='.length).split(',').map((s) => s.trim().toLowerCase()).filter(Boolean) : [];
const shouldRun = (key) => onlyFilter.length === 0 || onlyFilter.includes(key.toLowerCase());

const IMG_BR = path.join(socialDir, 'grid402-horizonte1-br.jpg');
const IMG_GLOBAL = path.join(socialDir, 'grid402-horizonte1-global.jpg');
const IMG_VIBE = path.join(socialDir, 'grid402-vibe-coding-mcp.jpg');

const URL_BR = 'https://grid402.online/assets/social/grid402-horizonte1-br.jpg';
const URL_GLOBAL = 'https://grid402.online/assets/social/grid402-horizonte1-global.jpg';
const URL_VIBE = 'https://grid402.online/assets/social/grid402-vibe-coding-mcp.jpg';

const LAUNCH_POSTS = {
  linkedin_br: {
    id: 'h1-launch-li-br',
    channel: 'linkedin',
    payload: {
      image_path: IMG_BR,
      image_alt: 'Grid402 v3.12.0 — 43 APIs públicas brasileiras Zero-PII sem cadastro PJ',
      text: [
        '43 APIs públicas brasileiras no ar. Zero cadastro PJ. Zero mensalidade obrigatória.',
        '',
        'Chega de travar produto atrás de "preço sob consulta" e recarga mínima alta só para consultar dados abertos oficiais.',
        '',
        'No Horizonte 1 do Grid402 (v3.12.0), entraram 6 novas APIs prontas para produção — com prova criptográfica ECDSA (_oracle_proof) e política estrita Zero-PII:',
        '',
        '• TCU Inidôneos (art. 46 da Lei 8.443/1992, via dados oficiais CGU/CEIS)',
        '• CVM Participantes (companhias abertas e regulados PJ)',
        '• BCB Quadros de Proibidos e Inabilitados (Entity-Only, CPFs descartados na origem + sync diário automático)',
        '• Extrator e Validador CNJ Módulo 97-10 (execução 100% em RAM, zero retenção)',
        '• Correção Monetária oficial (IPCA, INPC, IGP-M, IGP-DI, Selic e TR via BCB SGS)',
        '• Tabela DDD Anatel / PGCN com códigos IBGE',
        '',
        'E as 3 bases regulatórias já enriquecem o Dossiê KYB 360 e o Compliance Score sem aumentar o preço.',
        '',
        'Pix a partir de R$ 4,90 (ou 100% M2M via x402 v2).',
        'E na primeira compra avulsa de créditos, você ainda ganha +50% de bônus (ex.: Starter R$ 12 vai de 400 para 600 créditos).',
        '',
        'Deixei os links diretos, a nova página /apis-para-lovable e o cupom BEMVINDO50 no primeiro comentário 👇',
        '',
        '#APIs #DadosAbertos #Compliance #KYB #DevBrasil #Fintech #InteligenciaArtificial',
      ].join('\n'),
      first_comment: [
        '🚀 Comece agora em segundos (links oficiais):',
        '',
        '• Guia para Lovable, Cursor, Bolt, v0 e n8n: https://grid402.online/apis-para-lovable',
        '• Pix com +50% de bônus na 1ª compra avulsa (cupom BEMVINDO50): https://grid402.online/pass?tier=starter&method=pix&ref=BEMVINDO50',
        '• Comparativo transparente de custos: https://grid402.online/comparar-kyb-brasil',
        '',
        'Bônus válido apenas na 1ª compra avulsa (micro, starter, pro ou fleet). Exclui finance_pack, top-ups e assinaturas mensais.',
      ].join('\n'),
    },
  },

  linkedin_global: {
    id: 'h1-launch-li-en',
    channel: 'linkedin',
    payload: {
      image_path: IMG_GLOBAL,
      image_alt: 'Grid402 v3.12.0 and grid402-mcp v2.4.0 — 43 verifiable APIs and 45 MCP tools',
      text: [
        'Grid402 v3.12.0 and grid402-mcp@2.4.0 are live: 43 verifiable APIs. 45 MCP tools.',
        '',
        'Autonomous AI agents and fintech teams should not need enterprise sales calls just to query open government data with cryptographic provenance.',
        '',
        'What shipped in this release:',
        '',
        '• 6 new Zero-PII public data APIs (TCU, CVM, BCB Entity-Only with automated daily OData sync, CNJ Mod-97 RAM-only extractor, BCB SGS monetary correction, Anatel area codes)',
        '• Enriched KYB 360 Dossier and Compliance Score at unchanged pricing',
        '• Fail-closed HTTP 503 policy (zero billing on upstream outages, zero synthetic fallbacks)',
        '• ECDSA secp256k1 _oracle_proof on every paid response',
        '• Gasless HTTP x402 v2 settlement (Base, Polygon, Arbitrum, Solana) + $5 USD Stripe Starter Pass (1,000 credits)',
        '• Fresh npm release: grid402-mcp@2.4.0 with 45 tools ready for Claude Desktop and Cursor',
        '',
        'First one-time credit pack gets +50% bonus credits (e.g., $5 Starter Pack jumps from 1,000 to 1,500 credits).',
        '',
        'Full links, MCP one-liner and coupon BEMVINDO50 are in the first comment 👇',
        '',
        '#MCP #AIagents #x402 #OpenData #Fintech #Base #Web3 #DeveloperTools',
      ].join('\n'),
      first_comment: [
        '⚡ Try Grid402 v3.12.0 + MCP v2.4.0 right now:',
        '',
        '• One-line MCP server: npx -y grid402-mcp',
        '• $5 USD Starter Pass with +50% first-topup bonus (BEMVINDO50): https://grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50',
        '• Live status & 43-API catalog: https://grid402.online/catalog',
        '• Public trust & changelog: https://grid402.online/trust',
        '',
        'Bonus applies to first one-time credit pack only (excludes subscriptions and top-ups).',
      ].join('\n'),
    },
  },

  linkedin_vibe: {
    id: 'h1-launch-li-vibe',
    channel: 'linkedin',
    payload: {
      image_path: IMG_VIBE,
      image_alt: 'Grid402 — Conecte APIs brasileiras em 1 clique no Lovable, Cursor, Bolt, v0 e n8n',
      text: [
        'Construindo app no Lovable, Cursor, Bolt, v0 ou n8n?',
        '',
        'Agora você conecta 43 APIs públicas brasileiras — CNPJ, Sanções CGU, TCU, CVM, BCB, CNJ Módulo 97, Correção Monetária, ANBIMA e DDD Anatel — em literalmente 1 comando.',
        '',
        'Sem reunião comercial.',
        'Sem CNPJ obrigatório para ver o preço.',
        'Sem mensalidade presa no cartão.',
        '',
        'Publicamos a página dedicada /apis-para-lovable com snippets prontos para copiar e colar em cada ferramenta, além do servidor MCP oficial atualizado (grid402-mcp@2.4.0, com 45 tools).',
        '',
        'E ainda tem comparativo honesto mostrando quando usar outra solução faz mais sentido.',
        '',
        'Link da página e cupom BEMVINDO50 (+50% de créditos na 1ª recarga avulsa) no primeiro comentário 👇',
        '',
        '#Lovable #Cursor #Bolt #v0 #n8n #VibeCoding #BuildInPublic #DevBrasil',
      ].join('\n'),
      first_comment: [
        '🧩 Snippets prontos + MCP em 1 clique:',
        '',
        '• https://grid402.online/apis-para-lovable',
        '• Terminal MCP: npx -y grid402-mcp',
        '• Pix Starter R$ 12 -> 600 créditos com cupom BEMVINDO50: https://grid402.online/pass?tier=starter&method=pix&ref=BEMVINDO50',
      ].join('\n'),
    },
  },

  devto_en: {
    id: 'h1-launch-devto-en',
    channel: 'devto',
    payload: {
      title: 'Grid402 v3.12.0 & grid402-mcp@2.4.0: 43 Verifiable Public Data APIs, 45 MCP Tools, Zero-PII',
      description: '6 new Zero-PII Brazilian public data APIs, automated Entity-Only BCB OData sync via GitHub Actions, ECDSA _oracle_proofs, x402 v2 gasless USDC, and +50% first-topup bonus.',
      canonical_url: 'https://grid402.online/trust?release=v3-12-0',
      cover_image: URL_GLOBAL,
      tags: ['api', 'mcp', 'web3', 'aiagents'],
      body_markdown: [
        'We just shipped **Grid402 v3.12.0** alongside **`grid402-mcp@2.4.0`** on npm — expanding the open-data oracle gateway to **43 verifiable APIs** and **45 MCP tools**, with transparent per-call pricing and zero sales gates.',
        '',
        '## What shipped in Horizon 1',
        '',
        '### 6 new Zero-PII public data APIs',
        '1. **`GET /api/v1/tcu-inidoneos`** — TCU debarred suppliers (Art. 46, Entity-Only, cached vs `?fresh=1`).',
        '2. **`GET /api/v1/cvm-participants`** — CVM open-data registry for regulated legal entities (`latin-1` to UTF-8 normalized).',
        '3. **`GET /api/v1/bcb-proibidos`** — Central Bank of Brazil QGP/QGI boards, **strictly Entity-Only** (every CPF/natural-person row is dropped before persistence and before transit).',
        '4. **`GET/POST /api/v1/cnj-extract`** — Volatile RAM-only CNJ lawsuit-number extractor with pure-string Mod-97-10 check digit validation (`zero_retention: true`).',
        '5. **`GET /api/v1/monetary-correction`** — Compound official index adjustment (`ipca`, `inpc`, `igpm`, `igpdi`, `selic`, `tr`) powered by BCB SGS.',
        '6. **`GET /api/v1/ddd-anatel`** — All 67 Brazilian PGCN/Anatel area codes mapped to UF, region, municipalities, and IBGE codes.',
        '',
        'All three regulatory feeds (`tcu_inidoneos`, `cvm_participants`, `bcb_proibidos`) are now surfaced inside `cadastros_status` on `/api/v1/dossier` and `/api/v1/compliance` **with zero price increase**.',
        '',
        '## Production engineering note: Handling WAF HTTP 403 cleanly',
        '',
        'When we deployed `bcb-proibidos`, our shared-host IP received HTTP 403 from the Central Bank Olinda WAF. Instead of bypassing anything or emitting synthetic data, our service failed closed (`HTTP 503`, zero credits charged, `UNAVAILABLE` status).',
        '',
        'We then inspected the official OData `$metadata`, aligned our schema (`CPF_CNPJ`, `PAS`, `Inicio_do_cumprimento`, `Prazo_final_penalidade`, `Prazo_em_anos`), added a `CRON_SECRET`-authenticated ingest endpoint with mandatory server-side Entity-Only re-filtering, and shipped a daily GitHub Actions workflow (`sync-bcb-proibidos.yml`) that drops all 377 natural-person rows on the runner before uploading only PJ records.',
        '',
        '## Quick start',
        '',
        '```bash',
        '# One-line MCP server (45 tools, v2.4.0)',
        'npx -y grid402-mcp',
        '',
        '# Free sandbox test (3 req/day per IP)',
        'curl -H "X-Payment: demo" "https://grid402.online/api/v1/bcb-proibidos?cnpj=00000000000191"',
        '```',
        '',
        '## First-topup bonus (+50%)',
        '',
        'Use coupon **`BEMVINDO50`** on your first one-time Session Pass credit pack:',
        '- **Global (Stripe USD Card / Apple Pay):** `$5.00` Starter Pass → **`1,000 → 1,500 credits`**: [grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50](https://grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50)',
        '- **Brazil (Pix):** `R$ 12` Starter Pass → **`400 → 600 credits`**: [grid402.online/pass?tier=starter&method=pix&ref=BEMVINDO50](https://grid402.online/pass?tier=starter&method=pix&ref=BEMVINDO50)',
        '- **Lovable / Cursor / Bolt / v0 / n8n guide:** [grid402.online/apis-para-lovable](https://grid402.online/apis-para-lovable)',
        '',
        '*Note: Bonus applies only to the first one-time credit pack (excludes `finance_pack`, subsequent top-ups, and monthly subscriptions). Anti-abuse uses irreversible Zero-PII HMAC digests.*',
        '',
        'Every paid response includes `_meta` provenance and an ECDSA secp256k1 `_oracle_proof` you can verify for free at `POST /api/v1/verify`.',
      ].join('\n'),
    },
  },

  hashnode_en: {
    id: 'h1-launch-hashnode-en',
    channel: 'hashnode',
    payload: {
      title: 'Grid402 v3.12.0: 43 Verifiable Public Data APIs and 45 MCP Tools (grid402-mcp@2.4.0)',
      description: '6 new Zero-PII Brazilian public data APIs, automated Entity-Only BCB OData sync, x402 v2 gasless USDC, Stripe $5 Starter Pass, and +50% first-topup bonus.',
      canonical_url: 'https://grid402.online/catalog',
      cover_image: URL_GLOBAL,
      tags: ['api', 'mcp', 'web3', 'opensource', 'fintech'],
      body_markdown: [
        'Grid402 v3.12.0 and `grid402-mcp@2.4.0` are now live with **43 verifiable APIs** and **45 MCP tools**.',
        '',
        'New endpoints: `/api/v1/tcu-inidoneos`, `/api/v1/cvm-participants`, `/api/v1/bcb-proibidos` (Entity-Only), `/api/v1/cnj-extract` (Mod-97-10 RAM-only), `/api/v1/monetary-correction` (BCB SGS), and `/api/v1/ddd-anatel`.',
        '',
        'Run locally with `npx -y grid402-mcp`, test via `X-Payment: demo`, or claim **+50% bonus credits** on your first one-time credit pack with coupon `BEMVINDO50`: https://grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50',
      ].join('\n'),
    },
  },
};

async function sendTelegramPhoto(photoPath, caption, env, endpoints) {
  const token = String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim();
  const chatId = String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim();
  if (!token || !chatId || !fs.existsSync(photoPath)) {
    return { ok: false, skipped: true };
  }
  const baseUrl = endpoints.telegram.replace(/\/sendMessage$/, '');
  const form = new FormData();
  form.append('chat_id', chatId);
  form.append('caption', caption.slice(0, 1020));
  const bytes = fs.readFileSync(photoPath);
  form.append('photo', new Blob([bytes], { type: 'image/jpeg' }), path.basename(photoPath));

  const res = await fetch(`${baseUrl}/sendPhoto`, {
    method: 'POST',
    body: form,
    signal: AbortSignal.timeout(30000),
  });
  const data = await res.json().catch(() => null);
  return { ok: res.ok && Boolean(data?.ok), status: res.status };
}

async function main() {
  const env = process.env;
  const endpoints = getEndpointConfig(env);
  const summary = [];

  for (const [key, item] of Object.entries(LAUNCH_POSTS)) {
    if (!shouldRun(key)) continue;
    let res;
    try {
      if (item.channel === 'linkedin') {
        res = await linkedinAdapter.publish(item, { env, endpoints, dryRun });
      } else if (item.channel === 'devto') {
        res = await devtoAdapter.publish(item, { env, endpoints, dryRun });
      } else if (item.channel === 'hashnode') {
        res = await hashnodeAdapter.publish(item, { env, endpoints, dryRun });
      }
    } catch (err) {
      res = { status: 'failed', error: String(err?.message || err) };
    }
    summary.push({ key, channel: item.channel, ...res });
    console.log(`[${key}]`, JSON.stringify(res));
  }

  // Envia kit completo com as 3 fotos + copies para redes pessoais/Grid sem API ativa
  if (shouldRun('telegram_kit')) {
    const hasTg = Boolean(String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim() && String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim());
    if (dryRun || !hasTg) {
      console.log(`[telegram_kit] ${dryRun ? 'dry_run' : 'skipped_missing_secret'}`);
      summary.push({ key: 'telegram_kit', status: dryRun ? 'dry_run' : 'skipped_missing_secret' });
    } else {
      await sendTelegramPhoto(IMG_BR, '🇧🇷 ARTE 1/3 (PT-BR — LinkedIn Pessoal/Grid, Instagram, Feed)\nURL pública: ' + URL_BR, env, endpoints);
      await sendTelegramPhoto(IMG_GLOBAL, '🌍 ARTE 2/3 (EN — X, Farcaster, LinkedIn Global, Dev.to, Hashnode)\nURL pública: ' + URL_GLOBAL, env, endpoints);
      await sendTelegramPhoto(IMG_VIBE, '🧩 ARTE 3/3 (1:1 Builders — Instagram, LinkedIn, /apis-para-lovable)\nURL pública: ' + URL_VIBE, env, endpoints);

      const kitText = [
        '🚀 KIT DE DIVULGAÇÃO HORIZONTE 1 (GRID402 v3.12.0 · MCP v2.4.0)',
        '',
        '📌 COPY X / THREAD (EN — conta pessoal e do Grid):',
        '1/ Grid402 v3.12.0 + grid402-mcp@2.4.0 are live: 43 verifiable APIs & 45 MCP tools ⚡',
        '6 new Zero-PII public data APIs (TCU, CVM, BCB Entity-Only w/ daily OData sync, CNJ Mod-97 RAM-only, BCB SGS monetary correction, Anatel area codes) + ECDSA _oracle_proof.',
        'Anexe a arte 2/3. Links no reply 👇',
        '',
        'Reply (CTA):',
        '• npx -y grid402-mcp\n• $5 Starter Pass (+50% 1st top-up w/ BEMVINDO50 -> 1,500 cr): https://grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50\n• Catalog: https://grid402.online/catalog',
        '',
        '📌 COPY INSTAGRAM / LINKEDIN PÁGINA DO GRID (PT-BR):',
        '43 APIs públicas BR no ar. Zero cadastro PJ. Zero mensalidade presa.',
        'TCU, CVM, BCB (Entity-Only), CNJ Módulo 97, Correção Monetária e DDD Anatel — com prova ECDSA e Pix a partir de R$ 4,90.',
        'Anexe arte 1/3 ou 3/3 e poste o CTA no 1º comentário:',
        '👉 https://grid402.online/apis-para-lovable | +50% na 1ª compra avulsa com cupom BEMVINDO50: https://grid402.online/pass?tier=starter&method=pix&ref=BEMVINDO50',
        '',
        '📌 COPY FARCASTER (EN — Warpcast):',
        'Just shipped Grid402 v3.12.0 + grid402-mcp@2.4.0: 43 verifiable APIs, 45 MCP tools, Zero-PII, gasless x402 v2 on Base/Polygon/Arbitrum/Solana. +50% bonus on your first credit pack (reply below 👇)',
        'Reply: npx -y grid402-mcp | https://grid402.online/pass?lang=en&tier=starter_usd&ref=BEMVINDO50',
        '',
        '📌 RASCUNHO REDDIT (r/MCP ou r/brdev — manual, zero bot):',
        'Título: [Release] Grid402 v3.12.0 / grid402-mcp@2.4.0 — 43 verifiable public data APIs & 45 MCP tools (how we handled a government WAF HTTP 403 fail-closed)',
        'Link nos comentários: https://grid402.online/apis-para-lovable',
      ].join('\n');
      const tgMsg = await sendTelegramMessage(kitText, env, endpoints);
      console.log('[telegram_kit]', JSON.stringify(tgMsg));
      summary.push({ key: 'telegram_kit', status: tgMsg.ok ? 'dispatched_telegram' : 'failed' });
    }
  }

  // Envia boletim de status da campanha ao Telegram
  if (!dryRun && String(env?.GRID402_TELEGRAM_BOT_TOKEN || '').trim() && String(env?.GRID402_TELEGRAM_CHAT_ID || '').trim()) {
    const lines = ['📣 Relatório do Lançamento Horizonte 1 nas Redes:'];
    for (const s of summary) {
      lines.push(`• ${s.key}: ${s.status}${s.external_url ? ` → ${s.external_url}` : ''}${s.media_warning ? ` (${s.media_warning})` : ''}${s.first_comment_status ? ` | 1º comentário: ${s.first_comment_status.ok ? 'OK' : s.first_comment_status.error}` : ''}`);
    }
    await sendTelegramMessage(lines.join('\n'), env, endpoints);
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
