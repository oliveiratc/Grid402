#!/usr/bin/env node
/**
 * Grid402 - Metadata, Version, Count & Scope Parity Checker (CI Guard)
 *
 * Verifica sem dependencias externas (fonte unica da verdade):
 * 1. Paridade de versao MCP entre mcp/package.json (fonte canonica), package.json raiz,
 *    package-lock.json raiz, server.json, mcp/smithery.yaml, mcp/index.mjs,
 *    public_html/mcp.php e public_html/.well-known/mcp.json.
 * 2. Paridade da contagem de tools MCP entre mcp/tools.mjs, public_html/mcp.php,
 *    public_html/.well-known/mcp.json e public_html/.well-known/mcp/server-card.json.
 * 3. Paridade de contagens de servicos/APIs/tools (derivadas de public_html/config.php
 *    e mcp/tools.mjs) em arquivos ativos de UI, manifestos, SDKs e READMEs.
 * 4. Paridade de versao de cache-busting ?v= para /assets/js/i18n.js em public_html/*.php.
 * 5. Ausencia do caractere '&' nos manifestos/READMEs exigidos por test_agentkit_integration.php.
 * 6. Ausencia de carteiras EVM legadas e escopos legados @402guard/(core|sdk) em arquivos ativos.
 */

import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const root = path.resolve(path.dirname(__filename), '..');

const errors = [];
const passes = [];

function readText(relPath) {
  return fs.readFileSync(path.join(root, relPath), 'utf8');
}

function readJson(relPath) {
  return JSON.parse(readText(relPath));
}

function assertEq(actual, expected, label) {
  if (actual === expected) {
    passes.push(`[PASS] ${label}: ${actual}`);
  } else {
    errors.push(`[FAIL] ${label}: esperado '${expected}', obtido '${actual}'`);
  }
}

// 0. Fonte unica da verdade de servicos (public_html/config.php)
let canonicalServiceCount = 0;
try {
  const out = execFileSync(
    'php',
    ['-r', "define('GRID402_EXEC', true); require 'public_html/config.php'; echo count(grid402_get_utility_services());"],
    { cwd: root, encoding: 'utf8' },
  ).trim();
  canonicalServiceCount = Number.parseInt(out, 10);
} catch {
  // Fallback sem PHP no PATH (ex.: job test-sdks): x402.json lista 35 recursos pagos + summary gratuito = 36
  const x402Manifest = readJson('public_html/.well-known/x402.json');
  const paidCount = Array.isArray(x402Manifest.resources) ? x402Manifest.resources.length : 0;
  canonicalServiceCount = paidCount > 0 ? paidCount + 1 : 0;
}
if (!Number.isInteger(canonicalServiceCount) || canonicalServiceCount < 30) {
  errors.push(`[FAIL] Nao foi possivel determinar contagem canonica de servicos (${canonicalServiceCount})`);
} else {
  passes.push(`[PASS] Contagem canonica de servicos: ${canonicalServiceCount}`);
}
const canonicalPaidCount = canonicalServiceCount - 1; // exclui summary (gratuito)

// 1. Versao canonica do servidor MCP (mcp/package.json)
const mcpPkg = readJson('mcp/package.json');
const canonicalMcpVersion = String(mcpPkg.version || '').trim();
if (!/^\d+\.\d+\.\d+$/.test(canonicalMcpVersion)) {
  errors.push(`[FAIL] mcp/package.json version invalida: '${canonicalMcpVersion}'`);
} else {
  passes.push(`[PASS] Versao canonica MCP: ${canonicalMcpVersion}`);
}

const rootPkg = readJson('package.json');
assertEq(String(rootPkg.version || ''), canonicalMcpVersion, 'package.json raiz version');

const rootLock = readJson('package-lock.json');
assertEq(String(rootLock.version || ''), canonicalMcpVersion, 'package-lock.json raiz version');
assertEq(String(rootLock.packages?.['']?.version || ''), canonicalMcpVersion, 'package-lock.json packages[""].version');

const serverJson = readJson('server.json');
assertEq(String(serverJson.version || ''), canonicalMcpVersion, 'server.json version');

const wellKnownMcp = readJson('public_html/.well-known/mcp.json');
assertEq(String(wellKnownMcp.version || ''), canonicalMcpVersion, 'public_html/.well-known/mcp.json version');

const serverCard = readJson('public_html/.well-known/mcp/server-card.json');
assertEq(String(serverCard.version || ''), canonicalMcpVersion, 'public_html/.well-known/mcp/server-card.json version');

const mcpSmithery = readText('mcp/smithery.yaml');
const smitheryVerMatch = mcpSmithery.match(/^version:\s*["']?([^"'\s]+)["']?/m);
assertEq(smitheryVerMatch ? smitheryVerMatch[1] : '', canonicalMcpVersion, 'mcp/smithery.yaml version');

const mcpIndex = readText('mcp/index.mjs');
const mcpIndexMatch = mcpIndex.match(/version:\s*['"](\d+\.\d+\.\d+)['"]/);
assertEq(mcpIndexMatch ? mcpIndexMatch[1] : '', canonicalMcpVersion, 'mcp/index.mjs serverInfo version');

const mcpPhp = readText('public_html/mcp.php');
const mcpPhpMatch = mcpPhp.match(/const\s+MCP_SERVER_VERSION\s*=\s*['"](\d+\.\d+\.\d+)['"]/);
assertEq(mcpPhpMatch ? mcpPhpMatch[1] : '', canonicalMcpVersion, 'public_html/mcp.php MCP_SERVER_VERSION');

// 1b. Paridade de versao da plataforma (trust.json, openapi.json e collector.php /status)
const trustJson = readJson('public_html/.well-known/trust.json');
const openapiJson = readJson('public_html/openapi.json');
const collectorPhp = readText('public_html/collector.php');
const collectorVerMatch = collectorPhp.match(/'version'\s*=>\s*'(\d+\.\d+\.\d+)'/);
const canonicalPlatformVersion = String(trustJson.release || '').trim();
assertEq(String(openapiJson.info?.version || ''), canonicalPlatformVersion, 'public_html/openapi.json info.version');
assertEq(collectorVerMatch ? collectorVerMatch[1] : '', canonicalPlatformVersion, 'public_html/collector.php /status version');

// 2. Paridade de contagem de ferramentas MCP (incluindo server-card.json)
const toolsMjs = readText('mcp/tools.mjs');
const toolsMjsCount = (toolsMjs.match(/^\s*name:\s*['"]grid402_/gm) || []).length;
const mcpPhpCount = (mcpPhp.match(/'name'\s*=>\s*'grid402_/g) || []).length;
const wellKnownCount = Array.isArray(wellKnownMcp.tools) ? wellKnownMcp.tools.length : 0;
const serverCardCount = Array.isArray(serverCard.tools) ? serverCard.tools.length : 0;

if (toolsMjsCount < canonicalServiceCount) {
  errors.push(`[FAIL] mcp/tools.mjs expos apenas ${toolsMjsCount} tools (esperado >= ${canonicalServiceCount})`);
} else {
  passes.push(`[PASS] mcp/tools.mjs tools: ${toolsMjsCount}`);
}
assertEq(mcpPhpCount, toolsMjsCount, 'public_html/mcp.php tool count');
assertEq(wellKnownCount, toolsMjsCount, 'public_html/.well-known/mcp.json tool count');
assertEq(serverCardCount, toolsMjsCount, 'public_html/.well-known/mcp/server-card.json tool count');

// 3. Regra de ausencia de '&' em docs/manifestos MCP
const noAmpFiles = [
  'README.md',
  'mcp/README.md',
  'integrations/agentkit/README.md',
  'smithery.yaml',
  'mcp/smithery.yaml',
];
for (const rel of noAmpFiles) {
  const full = path.join(root, rel);
  if (!fs.existsSync(full)) continue;
  const content = fs.readFileSync(full, 'utf8');
  if (content.includes('&')) {
    errors.push(`[FAIL] Caractere '&' proibido encontrado em ${rel}`);
  } else {
    passes.push(`[PASS] Sem '&' em ${rel}`);
  }
}

// 4. Bloqueio de carteiras EVM legadas e escopo npm legado @402guard/(core|sdk)
const legacyWallets = [
  '0xa31ca8fbabbdac7ab34fb045ae2fc2019ba9356c',
  '0xa31c31069c43ac1c0075a93c325b0dcd7744356c',
];
const scanExtensions = new Set(['.php', '.mjs', '.js', '.json', '.yaml', '.yml', '.txt', '.svg', '.md']);

function walkAndCheck(relDir) {
  const absDir = path.join(root, relDir);
  if (!fs.existsSync(absDir)) return;
  for (const entry of fs.readdirSync(absDir, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === 'private_data' || entry.name === '.git') continue;
    const rel = path.join(relDir, entry.name);
    if (entry.isDirectory()) {
      walkAndCheck(rel);
      continue;
    }
    const ext = path.extname(entry.name).toLowerCase();
    if (!scanExtensions.has(ext)) continue;
    const normalized = rel.replace(/\\/g, '/');
    if (normalized === 'mcp/test_mcp.mjs') continue;
    const raw = fs.readFileSync(path.join(root, rel), 'utf8');
    const lower = raw.toLowerCase();
    for (const wallet of legacyWallets) {
      if (lower.includes(wallet)) {
        errors.push(`[FAIL] Carteira legada ${wallet} encontrada em ${normalized}`);
      }
    }
    if (/@402guard\/(?:core|sdk)/.test(raw)) {
      errors.push(`[FAIL] Escopo npm legado @402guard/(core|sdk) encontrado em ${normalized}`);
    }
  }
}
walkAndCheck('public_html');
walkAndCheck('mcp');
passes.push('[PASS] Varredura de carteiras legadas e escopos @402guard/ concluida em public_html/ e mcp/');

// 5. Trava anti-regressao de contagens em arquivos ativos (UI, manifestos, SDKs e READMEs)
const activeCountFiles = [
  'package.json',
  'mcp/package.json',
  'server.json',
  'glama.json',
  'mcp/index.mjs',
  'mcp/tools.mjs',
  'mcp/README.md',
  'smithery.yaml',
  'mcp/smithery.yaml',
  'README.md',
  'README.pt-BR.md',
  'ROADMAP.md',
  'sdk/node/README.md',
  'python/README.md',
  'integrations/agentkit/README.md',
  'public_html/a2a.php',
  'public_html/agents.php',
  'public_html/assets/js/i18n.js',
  'public_html/assets/mcprush-card.svg',
  'public_html/guides.php',
  'public_html/includes/guides_catalog.php',
  'public_html/includes/legal_pages.php',
  'public_html/includes/pass-reengagement-banner.php',
  'public_html/includes/admin_cockpit_view.php',
  'public_html/index.php',
  'public_html/metrics.php',
  'public_html/pass.php',
  'public_html/seo_landing.php',
  'public_html/x402.php',
  'public_html/.well-known/mcp/server-card.json',
  'public_html/.well-known/mcp.json',
  'public_html/.well-known/ai-agent.json',
  'public_html/.well-known/ai-plugin.json',
  'public_html/.well-known/x402.json',
  'public_html/llms.txt',
  'public_html/llms-full.txt',
];

const apiCountRe = /\b(\d{2})\s*(?:\+\s*)?(?:verified\s+|active\s+|global\s+|public\s+|live\s+|total\s+)?(?:APIs?|apis?|endpoints?|micro-?servi[cç]os?|microservices?|servi[cç]os?|services?)\b/gi;
const toolCountRe = /\b(\d{2})\s*(?:typed\s+|on-chain\s+|oracle\s+|verifiable\s+|MCP\s+|mcp\s+)?(?:tools?|ferramentas?)\b/gi;
const badgeCountRe = /\b(\d{2})_(?:APIs|Tools)\b|\b(\d{2})\/(\d{2})\s*(?:UP|Services|servi)/gi;

function isHistoricalLine(line) {
  return /trust\.s5\.list|<strong>v[23]\.\d+\.\d+\s*\(202[56]-|2026-1[01]\)|2026-12-0\d/i.test(line);
}

let staleHits = 0;
for (const rel of activeCountFiles) {
  const full = path.join(root, rel);
  if (!fs.existsSync(full)) continue;
  const lines = fs.readFileSync(full, 'utf8').split(/\r?\n/);
  lines.forEach((line, idx) => {
    if (isHistoricalLine(line)) return;
    for (const m of line.matchAll(apiCountRe)) {
      const n = Number(m[1]);
      if (n >= 20 && n < canonicalServiceCount) {
        // Permite explicitamente a contagem real de endpoints pagos (total - 1)
        if (n === canonicalPaidCount && /\b(paid|pagos?|pagas?|x402-paid|billable|monetiz|recursos\s+x402)/i.test(line)) {
          continue;
        }
        staleHits++;
        errors.push(`[FAIL] Contagem antiga de APIs/servicos '${m[0]}' (esperado ${canonicalServiceCount}) em ${rel}:${idx + 1}`);
      }
    }
    for (const m of line.matchAll(toolCountRe)) {
      const n = Number(m[1]);
      if (n >= 20 && n < toolsMjsCount) {
        staleHits++;
        errors.push(`[FAIL] Contagem antiga de tools MCP '${m[0]}' (esperado ${toolsMjsCount}) em ${rel}:${idx + 1}`);
      }
    }
    for (const m of line.matchAll(badgeCountRe)) {
      const fullMatch = m[0];
      const n = Number(m[1] || m[2]);
      if (fullMatch.includes('_APIs') && n !== canonicalServiceCount && n !== canonicalPaidCount) {
        staleHits++;
        errors.push(`[FAIL] Badge antigo '${fullMatch}' em ${rel}:${idx + 1}`);
      } else if (fullMatch.includes('_Tools') && n !== toolsMjsCount) {
        staleHits++;
        errors.push(`[FAIL] Badge antigo '${fullMatch}' em ${rel}:${idx + 1}`);
      } else if (fullMatch.includes('/') && (Number(m[2]) !== canonicalServiceCount || Number(m[3]) !== canonicalServiceCount)) {
        staleHits++;
        errors.push(`[FAIL] Fracao de status antiga '${fullMatch}' (esperado ${canonicalServiceCount}/${canonicalServiceCount}) em ${rel}:${idx + 1}`);
      }
    }
  });
}
if (staleHits === 0) {
  passes.push(`[PASS] Zero contagens antigas em ${activeCountFiles.length} arquivos ativos`);
}

// 6. Paridade de cache-busting ?v= para /assets/js/i18n.js
const i18nVersions = new Map();
for (const entry of fs.readdirSync(path.join(root, 'public_html'))) {
  if (!entry.endsWith('.php')) continue;
  const text = fs.readFileSync(path.join(root, 'public_html', entry), 'utf8');
  for (const m of text.matchAll(/\/assets\/js\/i18n\.js\?v=([0-9.]+)/g)) {
    const ver = m[1];
    if (!i18nVersions.has(ver)) i18nVersions.set(ver, []);
    i18nVersions.get(ver).push(entry);
  }
}
if (i18nVersions.size === 1) {
  const [onlyVer] = i18nVersions.keys();
  passes.push(`[PASS] Cache-busting i18n.js unificado em v=${onlyVer}`);
} else {
  const summary = [...i18nVersions.entries()].map(([v, fsList]) => `v=${v} (${fsList.join(', ')})`).join(' | ');
  errors.push(`[FAIL] Versoes divergentes de i18n.js?v=: ${summary}`);
}

console.log('=== Grid402 Metadata & Parity Guard ===');
for (const line of passes) console.log(`  ${line}`);
if (errors.length > 0) {
  for (const line of errors) console.error(`  ${line}`);
  console.error(`\nRESULTADO: ${passes.length} ok, ${errors.length} falha(s)`);
  process.exit(1);
}
console.log(`\nRESULTADO: ${passes.length} ok, 0 falhas`);
