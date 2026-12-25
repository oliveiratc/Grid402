#!/usr/bin/env node
/**
 * Grid402 // Bazaar Batch Seeder (Multi-Chain x402 v2: Polygon/Arbitrum/Solana -> PayAI Bazaar; Base -> CDP)
 *
 * Descobre os 35 endpoints pagos de `/.well-known/x402.json` (com fallback canonico),
 * verifica quais ja estao indexados no Bazaar alvo (PayAI para Polygon/Arbitrum/Solana
 * ou Coinbase CDP `/v2/x402/validate` para Base) e executa 1 liquidacao gasless x402 v2
 * real por rota faltante (EIP-3009 em EVM ou SPL USDC TransferChecked em Solana)
 * para popular o catalogo publico.
 *
 * Importante: em producao, Base (eip155:8453) roteia para Coinbase CDP; para atualizar
 * o PayAI Bazaar use `--network=solana`, `--network=polygon` (padrao) ou `--network=arbitrum`.
 *
 * Seguranca:
 * - Por padrao roda em `--dry-run` (nao gasta nada). Passe `--execute` para assinar.
 * - A chave privada vem APENAS de `process.env.GRID402_SOLANA_PRIVATE_KEY` (Solana) ou
 *   `process.env.GRID402_BUYER_PRIVATE_KEY` (EVM/Solana) em memoria.
 * - Pula `/api/v1/pass` (2.0000 USDC) por padrao; inclua `--include-pass` ou `--endpoints=pass`.
 *
 * Uso:
 *   node scripts/bazaar_seed.mjs --dry-run --only-missing --network=polygon
 *   node scripts/bazaar_seed.mjs --dry-run --only-missing --network=base --include-pass
 *   node scripts/bazaar_seed.mjs --network=polygon --endpoints=bcb-sgs,inflation-br,macro-br,abn,batch
 *   $env:GRID402_SOLANA_PRIVATE_KEY='SUA_CHAVE_BASE58'; node scripts/bazaar_seed.mjs --network=solana --execute
 *   $env:GRID402_BUYER_PRIVATE_KEY='0x...'; node scripts/bazaar_seed.mjs --network=polygon --execute
 */

import crypto from 'node:crypto';
import { ethers } from 'ethers';
import readline from 'node:readline/promises';
import {
  parseSolanaKeypair,
  buildSolanaX402PaymentPayload,
  callSolanaRpc,
  GRID402_SOLANA_RECIPIENT_WALLET,
  USDC_MINT_SOLANA,
  PAYAI_SOLANA_FEE_PAYER,
} from '../mcp/x402_payer.mjs';

const BASE_URL = (process.env.GRID402_BASE_URL || 'https://grid402.online').replace(/\/+$/, '');
const PAY_TO = '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';
const PAY_TO_SOLANA = GRID402_SOLANA_RECIPIENT_WALLET;
const DISCOVERY_URL_EVM = `https://facilitator.payai.network/discovery/resources?limit=100&payTo=${encodeURIComponent(PAY_TO)}`;
const DISCOVERY_URL_SOLANA = `https://facilitator.payai.network/discovery/resources?limit=100&payTo=${encodeURIComponent(PAY_TO_SOLANA)}`;
const CDP_VALIDATE_URL = 'https://api.cdp.coinbase.com/platform/v2/x402/validate';
const CANONICAL_PAID_SLUGS = [
  'forex', 'crypto', 'dns', 'ssl', 'asn', 'domain-audit', 'kyb-audit', 'dossier',
  'market-snapshot', 'cep', 'cnpj', 'indicators', 'bcb-sgs', 'inflation-br', 'macro-br',
  'holidays', 'workdays', 'sanctions', 'simples', 'compliance', 'lei', 'abn', 'ofac',
  'notarize', 'global-markets', 'extract', 'email-verify', 'token-safety',
  'prediction-markets', 'batch', 'sec-company', 'vuln-audit', 'chain-telemetry', 'pass',
];
const NETWORK_CONFIGS = {
  polygon: {
    label: 'Polygon Mainnet',
    kind: 'evm',
    caip2: 'eip155:137',
    chainId: 137,
    rpc: 'https://polygon-bor-rpc.publicnode.com',
    usdc: '0x3c499c542cEF5E3811e1192ce70d8cC03d5c3359',
    payTo: PAY_TO,
  },
  arbitrum: {
    label: 'Arbitrum One',
    kind: 'evm',
    caip2: 'eip155:42161',
    chainId: 42161,
    rpc: 'https://arb1.arbitrum.io/rpc',
    usdc: '0xaf88d065e77c8cC2239327C5EDb3A432268e5831',
    payTo: PAY_TO,
  },
  base: {
    label: 'Base Mainnet',
    kind: 'evm',
    caip2: 'eip155:8453',
    chainId: 8453,
    rpc: 'https://mainnet.base.org',
    usdc: '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
    payTo: PAY_TO,
  },
  solana: {
    label: 'Solana Mainnet',
    kind: 'svm',
    caip2: 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
    rpc: process.env.GRID402_SOLANA_RPC_URL || null,
    usdc: USDC_MINT_SOLANA,
    payTo: PAY_TO_SOLANA,
  },
};

const QUERY_DEFAULTS = {
  'dns': { domain: 'base.org' },
  'domain-audit': { domain: 'base.org' },
  'ssl': { host: 'base.org' },
  'asn': { ip: '1.1.1.1' },
  'cep': { code: '01310100' },
  'cnpj': { cnpj: '00000000000191' },
  'bcb-sgs': { series: '432', last: '12' },
  'sanctions': { cnpj: '00000000000191' },
  'simples': { cnpj: '00000000000191' },
  'compliance': { cnpj: '00000000000191' },
  'kyb-audit': { cnpj: '00000000000191' },
  'dossier': { cnpj: '00000000000191' },
  'holidays': { year: '2026' },
  'workdays': { start_date: '2026-12-23', end_date: '2026-12-28' },
  'lei': { lei: '5493006MHB84DD0ZWV18' },
  'ofac': { target: '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90' },
  'notarize': { content: 'Grid402-M2M-Contract-v1' },
  'global-markets': { market: 'US', base: 'USD' },
  'extract': { url: 'https://example.com' },
  'token-safety': { chain: 'base', address: '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913' },
  'prediction-markets': { q: 'bitcoin', limit: '5' },
  'sec-company': { ticker: 'AAPL', forms: '10-K,10-Q', limit: '5' },
  'vuln-audit': { id: 'CVE-2021-44228' },
  'chain-telemetry': { chain: 'base' },
  'abn': { abn: '53004085616' },
  'pass': { tier: 'starter' },
};

const POST_BODIES = {
  'email-verify': {
    email: 'contato@grid402.online',
  },
  'batch': {
    items: [
      { service: 'dns', params: { domain: 'base.org' } },
      { service: 'notarize', params: { content: 'Grid402-Bazaar-Seed-v1' } },
    ],
  },
};

function parseFlags(argv) {
  const execute = argv.includes('--execute');
  const dryRunFlag = argv.includes('--dry-run');
  if (execute && dryRunFlag) {
    throw new Error('Nao combine --execute e --dry-run na mesma execucao.');
  }
  const onlyMissingFlag = argv.includes('--only-missing');
  const includeExistingFlag = argv.includes('--include-existing');
  if (onlyMissingFlag && includeExistingFlag) {
    throw new Error('Nao combine --only-missing e --include-existing na mesma execucao.');
  }
  const flags = {
    execute,
    includeExisting: includeExistingFlag,
    includePass: argv.includes('--include-pass'),
    network: 'polygon',
    only: null,
  };
  const netArg = argv.find((a) => a.startsWith('--network='));
  if (netArg) {
    const netVal = netArg.slice('--network='.length).trim().toLowerCase();
    if (!NETWORK_CONFIGS[netVal]) {
      throw new Error(`Rede invalida em --network=${netVal}. Use: polygon, arbitrum, base ou solana.`);
    }
    flags.network = netVal;
  }
  const endpointsArg = argv.find((a) => a.startsWith('--endpoints=')) || argv.find((a) => a.startsWith('--only='));
  if (endpointsArg) {
    const rawList = endpointsArg.includes('--endpoints=')
      ? endpointsArg.slice('--endpoints='.length)
      : endpointsArg.slice('--only='.length);
    flags.only = new Set(
      rawList
        .split(',')
        .map((s) => s.trim().toLowerCase().replace(/^\/?api\/v1\//, '').replace(/\/+$/, ''))
        .filter(Boolean)
    );
  }
  return flags;
}

function buildTargetUrl(slug) {
  const params = QUERY_DEFAULTS[slug];
  const base = `${BASE_URL}/api/v1/${slug}`;
  if (!params) return base;
  const qs = new URLSearchParams(params).toString();
  return qs ? `${base}?${qs}` : base;
}

async function fetchJson(url) {
  const res = await fetch(url, { headers: { Accept: 'application/json' } });
  const text = await res.text();
  return { status: res.status, headers: res.headers, json: JSON.parse(text) };
}

async function readUsdcBalanceRaw(address, netCfg) {
  const padded = address.toLowerCase().replace(/^0x/, '').padStart(64, '0');
  const res = await fetch(netCfg.rpc, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      jsonrpc: '2.0',
      id: 1,
      method: 'eth_call',
      params: [{ to: netCfg.usdc, data: `0x70a08231${padded}` }, 'latest'],
    }),
  });
  const data = await res.json();
  return BigInt(data?.result || '0x0');
}

async function signTransferAuthorization(wallet, accept, slug, challenge, netCfg) {
  const amount = String(accept.amount);
  const nonce = '0x' + Buffer.from(ethers.randomBytes(32)).toString('hex');
  const validAfter = 0n;
  const validBefore = BigInt(Math.floor(Date.now() / 1000) + 300);

  const domain = {
    name: accept.extra?.name || 'USD Coin',
    version: accept.extra?.version || '2',
    chainId: netCfg.chainId,
    verifyingContract: ethers.getAddress(accept.asset),
  };
  const types = {
    TransferWithAuthorization: [
      { name: 'from', type: 'address' },
      { name: 'to', type: 'address' },
      { name: 'value', type: 'uint256' },
      { name: 'validAfter', type: 'uint256' },
      { name: 'validBefore', type: 'uint256' },
      { name: 'nonce', type: 'bytes32' },
    ],
  };
  const value = {
    from: wallet.address,
    to: ethers.getAddress(accept.payTo),
    value: BigInt(amount),
    validAfter,
    validBefore,
    nonce,
  };
  const signature = await wallet.signTypedData(domain, types, value);

  const envelope = {
    x402Version: 2,
    resource: {
      ...(challenge.resource || {}),
      url: `${BASE_URL}/api/v1/${slug}`,
    },
    accepted: accept,
    payload: {
      signature,
      authorization: {
        from: wallet.address.toLowerCase(),
        to: ethers.getAddress(accept.payTo).toLowerCase(),
        value: amount,
        validAfter: validAfter.toString(),
        validBefore: validBefore.toString(),
        nonce,
      },
    },
  };
  if (challenge.extensions && typeof challenge.extensions === 'object') {
    envelope.extensions = challenge.extensions;
  }
  return Buffer.from(JSON.stringify(envelope)).toString('base64');
}

async function fetchBazaarStatus() {
  const [{ json: evmDisc }, { json: solDisc }] = await Promise.all([
    fetchJson(DISCOVERY_URL_EVM),
    fetchJson(DISCOVERY_URL_SOLANA),
  ]);
  const extractUrls = (disc) => new Set(
    (disc.items || disc.resources || []).map((it) => String(it.resource || '').replace(/\/+$/, '')).filter(Boolean)
  );
  const evmUrls = extractUrls(evmDisc);
  const solanaUrls = extractUrls(solDisc);
  const allUrls = new Set([...evmUrls, ...solanaUrls]);
  return { evmUrls, solanaUrls, allUrls };
}

async function fetchCdpIndexedUrls(slugs) {
  const indexed = new Set();
  await Promise.all(slugs.map(async (slug) => {
    const resourceUrl = `${BASE_URL}/api/v1/${slug}`;
    const methods = slug === 'batch' ? ['POST'] : (slug === 'email-verify' ? ['POST', 'GET'] : ['GET']);
    for (const method of methods) {
      try {
        const res = await fetch(CDP_VALIDATE_URL, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ resource: resourceUrl, method }),
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data?.index?.active === true) {
          indexed.add(resourceUrl);
          break;
        }
      } catch {
        // segue para fallback/proximo metodo sem abortar o dry-run
      }
    }
  }));
  return indexed;
}

function collectPaidSlugs(manifest) {
  const slugSet = new Set();
  for (const entry of manifest?.resources || []) {
    const cleanUrl = String(entry.resource || '').replace(/\/+$/, '');
    const m = cleanUrl.match(/\/api\/v1\/([a-z0-9-]+)$/i);
    if (!m) continue;
    const slug = m[1].toLowerCase();
    if (slug !== 'verify') slugSet.add(slug);
  }
  for (const slug of CANONICAL_PAID_SLUGS) {
    slugSet.add(slug);
  }
  return Array.from(slugSet);
}

async function resolveSolanaTokenAccount(ownerPubkey, mint, rpcUrl) {
  const accountsRes = await callSolanaRpc(
    'getTokenAccountsByOwner',
    [ownerPubkey, { mint }, { encoding: 'jsonParsed' }],
    rpcUrl
  );
  const entries = Array.isArray(accountsRes?.value) ? accountsRes.value : [];
  if (entries.length === 0) {
    return null;
  }
  let best = null;
  for (const entry of entries) {
    const pubkey = entry?.pubkey;
    const rawAmt = BigInt(entry?.account?.data?.parsed?.info?.tokenAmount?.amount || '0');
    if (!pubkey) continue;
    if (!best || rawAmt > best.balanceRaw) {
      best = { pubkey, balanceRaw: rawAmt };
    }
  }
  return best;
}

async function main() {
  const flags = parseFlags(process.argv.slice(2));
  const netCfg = NETWORK_CONFIGS[flags.network];
  const manifestRes = await fetchJson(`${BASE_URL}/.well-known/x402.json`);
  const allPaidSlugs = collectPaidSlugs(manifestRes.json);
  const isCdpTarget = flags.network === 'base';

  let indexedUrls;
  if (isCdpTarget) {
    const slugsToCheck = flags.only ? allPaidSlugs.filter((s) => flags.only.has(s)) : allPaidSlugs;
    indexedUrls = await fetchCdpIndexedUrls(slugsToCheck);
    console.log(
      `Coinbase CDP Bazaar atual (amostra verificada): ${indexedUrls.size}/${slugsToCheck.length} ativo(s) | Rede alvo: ${netCfg.label} (${netCfg.caip2})`
    );
  } else {
    const bazaarBefore = await fetchBazaarStatus();
    indexedUrls = flags.network === 'solana' ? bazaarBefore.solanaUrls : bazaarBefore.evmUrls;
    console.log(
      `PayAI Bazaar atual: ${bazaarBefore.allUrls.size} unico(s) (EVM: ${bazaarBefore.evmUrls.size} | Solana: ${bazaarBefore.solanaUrls.size}) | Rede alvo: ${netCfg.label} (${netCfg.caip2})`
    );
  }

  const candidates = [];
  for (const slug of allPaidSlugs) {
    const cleanUrl = `${BASE_URL}/api/v1/${slug}`;
    if (flags.only && !flags.only.has(slug)) continue;
    if (!flags.includePass && slug === 'pass' && !(flags.only && flags.only.has('pass'))) continue;
    if (!flags.includeExisting && indexedUrls.has(cleanUrl)) {
      console.log(`  [SKIP] ${slug.padEnd(18)} ja indexado (${cleanUrl})`);
      continue;
    }
    candidates.push(slug);
  }

  if (candidates.length === 0) {
    console.log('\nNenhum endpoint pendente para indexar.');
    return;
  }

  console.log(`\nProbing ${candidates.length} endpoint(s) em ${BASE_URL}...`);
  const ready = [];
  let totalRaw = 0n;

  for (const slug of candidates) {
    const url = buildTargetUrl(slug);
    const postBody = POST_BODIES[slug] ? JSON.stringify(POST_BODIES[slug]) : null;
    const probeInit = postBody
      ? { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: postBody }
      : { headers: { Accept: 'application/json' } };
    const res = await fetch(url, probeInit);
    const hdr = res.headers.get('payment-required');
    if (res.status !== 402 || !hdr) {
      console.log(`  [WARN] ${slug.padEnd(16)} retornou HTTP ${res.status} (esperado 402 + payment-required)`);
      continue;
    }
    const decoded = JSON.parse(Buffer.from(hdr, 'base64').toString('utf8'));
    const accept = (decoded.accepts || []).find(
      (a) => a.network === netCfg.caip2
        && a.scheme === 'exact'
        && String(a.asset || '').toLowerCase() === netCfg.usdc.toLowerCase()
    );
    if (!accept) {
      console.log(`  [WARN] ${slug.padEnd(16)} sem oferta ${netCfg.label} USDC exact`);
      continue;
    }
    const rawAmt = BigInt(accept.amount);
    totalRaw += rawAmt;
    ready.push({ slug, url, decoded, accept, rawAmt });
    console.log(`  [PLAN] ${slug.padEnd(16)} ${(Number(rawAmt) / 1e6).toFixed(4)} USDC (${netCfg.caip2}) -> ${url}`);
  }

  const totalUsdc = (Number(totalRaw) / 1e6).toFixed(4);
  console.log(`\nTotal estimado para ${ready.length} rota(s) em ${netCfg.label}: ${totalUsdc} USDC (100% retorna para ${netCfg.payTo})`);

  if (!flags.execute) {
    console.log(`\nModo --dry-run ativo. Para executar pagamentos reais em ${netCfg.label}:`);
    if (netCfg.kind === 'svm') {
      console.log(`  $env:GRID402_SOLANA_PRIVATE_KEY='SUA_CHAVE_BASE58'; node scripts/bazaar_seed.mjs --network=${flags.network} --execute`);
    } else {
      console.log(`  $env:GRID402_BUYER_PRIVATE_KEY='0xSUA_CHAVE'; node scripts/bazaar_seed.mjs --network=${flags.network} --execute`);
    }
    return;
  }

  let okCount = 0;

  if (netCfg.kind === 'svm') {
    let pk = (process.env.GRID402_SOLANA_PRIVATE_KEY || process.env.GRID402_BUYER_PRIVATE_KEY || '').trim();
    if (!pk && process.stdin.isTTY) {
      const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
      try {
        const answer = await rl.question('\nCole a chave privada Solana (Base58 ou JSON array): ');
        pk = answer.trim();
      } finally {
        rl.close();
      }
    }
    if (!pk) {
      console.error('\nERRO: informe GRID402_SOLANA_PRIVATE_KEY (ou GRID402_BUYER_PRIVATE_KEY) com a chave Solana em Base58 ou JSON array.');
      process.exit(1);
    }

    const keypair = parseSolanaKeypair(pk);
    const senderAta = await resolveSolanaTokenAccount(keypair.publicKeyBase58, netCfg.usdc, netCfg.rpc);
    if (!senderAta) {
      console.error(`\nERRO: conta SPL USDC nao encontrada na carteira Solana ${keypair.publicKeyBase58}.`);
      process.exit(1);
    }

    const isSelfTransfer = keypair.publicKeyBase58 === netCfg.payTo;
    const recipientAta = isSelfTransfer
      ? senderAta
      : await resolveSolanaTokenAccount(netCfg.payTo, netCfg.usdc, netCfg.rpc);
    if (!recipientAta) {
      console.error(`\nERRO: conta SPL USDC (ATA) de destino nao encontrada para ${netCfg.payTo}.`);
      process.exit(1);
    }

    const maxItemRaw = ready.reduce((max, item) => (item.rawAmt > max ? item.rawAmt : max), 0n);
    const minRequiredRaw = isSelfTransfer ? maxItemRaw : totalRaw;
    const selfNote = isSelfTransfer
      ? ' (auto-transferencia: 100% do USDC permanece na propria carteira; gas patrocinado pelo PayAI)'
      : '';
    console.log(
      `\nCarteira pagadora Solana: ${keypair.publicKeyBase58} | ATA: ${senderAta.pubkey} | Saldo SPL USDC: ${(Number(senderAta.balanceRaw) / 1e6).toFixed(6)}${selfNote}`
    );
    if (senderAta.balanceRaw < minRequiredRaw) {
      console.error(
        `ERRO: saldo insuficiente (${(Number(senderAta.balanceRaw) / 1e6).toFixed(6)} < ${(Number(minRequiredRaw) / 1e6).toFixed(4)} USDC).`
      );
      process.exit(1);
    }

    for (const item of ready) {
      const bhRes = await callSolanaRpc('getLatestBlockhash', [{ commitment: 'confirmed' }], netCfg.rpc);
      const recentBlockhash = bhRes?.value?.blockhash;
      if (!recentBlockhash) {
        console.log(`  [FAIL] ${item.slug.padEnd(16)} nao foi possivel obter recentBlockhash da Solana Mainnet`);
        continue;
      }

      const built = buildSolanaX402PaymentPayload({
        privateKey: pk,
        sourceTokenAccount: senderAta.pubkey,
        destinationTokenAccount: recipientAta.pubkey,
        recentBlockhash,
        rawUnits: item.rawAmt,
        recipient: item.accept.payTo,
        mint: item.accept.asset,
        feePayer: item.accept.extra?.feePayer || PAYAI_SOLANA_FEE_PAYER,
        computeUnitLimit: 20000 + crypto.randomInt(1, 5000),
        computeUnitPrice: 1n,
        accepted: item.accept,
        resource: {
          ...(item.decoded.resource || {}),
          url: `${BASE_URL}/api/v1/${item.slug}`,
        },
        extensions: item.decoded.extensions && typeof item.decoded.extensions === 'object'
          ? item.decoded.extensions
          : null,
      });

      const postBody = POST_BODIES[item.slug] ? JSON.stringify(POST_BODIES[item.slug]) : null;
      const reqHeaders = {
        Accept: 'application/json',
        'PAYMENT-SIGNATURE': built.payloadBase64,
      };
      if (postBody) {
        reqHeaders['Content-Type'] = 'application/json';
      }
      const fetchOpts = postBody ? { method: 'POST', headers: reqHeaders, body: postBody } : { headers: reqHeaders };
      const res = await fetch(item.url, fetchOpts);
      const text = await res.text();
      if (res.status === 200) {
        okCount++;
        console.log(`  [OK]   ${item.slug.padEnd(16)} HTTP 200 (${(Number(item.rawAmt) / 1e6).toFixed(4)} USDC | Solana)`);
      } else {
        console.log(`  [FAIL] ${item.slug.padEnd(16)} HTTP ${res.status}: ${text.slice(0, 200)}`);
      }
      await new Promise((r) => setTimeout(r, 800));
    }
  } else {
    let pk = (process.env.GRID402_BUYER_PRIVATE_KEY || '').trim();
    if (!pk || (!pk.startsWith('0x') && pk.length !== 64) || (pk.startsWith('0x') && pk.length !== 66)) {
      if (process.stdin.isTTY) {
        const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
        try {
          const answer = await rl.question('\nCole a chave privada da carteira compradora (0x...): ');
          pk = answer.trim();
        } finally {
          rl.close();
        }
      }
    }

    if (!pk.startsWith('0x') && pk.length === 64) {
      pk = '0x' + pk;
    }

    if (!pk.startsWith('0x') || pk.length !== 66) {
      console.error('\nERRO: chave privada invalida (deve conter 64 caracteres hexadecimais).');
      process.exit(1);
    }

    const wallet = new ethers.Wallet(pk);
    const balanceRaw = await readUsdcBalanceRaw(wallet.address, netCfg);
    console.log(`\nCarteira pagadora: ${wallet.address} | Saldo ${netCfg.label} USDC: ${(Number(balanceRaw) / 1e6).toFixed(6)}`);
    if (balanceRaw < totalRaw) {
      console.error(`ERRO: saldo insuficiente (${(Number(balanceRaw) / 1e6).toFixed(6)} < ${totalUsdc} USDC).`);
      process.exit(1);
    }

    for (const item of ready) {
      const proof = await signTransferAuthorization(wallet, item.accept, item.slug, item.decoded, netCfg);
      const postBody = POST_BODIES[item.slug] ? JSON.stringify(POST_BODIES[item.slug]) : null;
      const reqHeaders = {
        Accept: 'application/json',
        'PAYMENT-SIGNATURE': proof,
      };
      if (postBody) {
        reqHeaders['Content-Type'] = 'application/json';
      }
      const fetchOpts = postBody ? { method: 'POST', headers: reqHeaders, body: postBody } : { headers: reqHeaders };
      const res = await fetch(item.url, fetchOpts);
      const text = await res.text();
      if (res.status === 200) {
        okCount++;
        console.log(`  [OK]   ${item.slug.padEnd(16)} HTTP 200 (${(Number(item.rawAmt) / 1e6).toFixed(4)} USDC)`);
      } else {
        console.log(`  [FAIL] ${item.slug.padEnd(16)} HTTP ${res.status}: ${text.slice(0, 180)}`);
      }
      await new Promise((r) => setTimeout(r, 800));
    }
  }

  if (isCdpTarget) {
    const cdpAfter = await fetchCdpIndexedUrls(ready.map((r) => r.slug));
    console.log(
      `\nConcluido: ${okCount}/${ready.length} liquidados. CDP Bazaar agora confirma ${cdpAfter.size}/${ready.length} recem-testados ativos (crawling CDP pode levar alguns minutos).`
    );
  } else {
    const bazaarAfter = await fetchBazaarStatus();
    console.log(
      `\nConcluido: ${okCount}/${ready.length} liquidados. PayAI Bazaar agora lista ${bazaarAfter.allUrls.size} unico(s) (EVM: ${bazaarAfter.evmUrls.size} | Solana: ${bazaarAfter.solanaUrls.size}).`
    );
  }
}

main().catch((err) => {
  console.error('Falha:', err?.message || err);
  process.exit(1);
});
