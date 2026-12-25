#!/usr/bin/env node
/**
 * Grid402 - Metadata, Version & Tool Parity Checker (CI Guard)
 *
 * Verifica sem dependencias externas:
 * 1. Paridade de versao MCP entre mcp/package.json (fonte canonica), package.json raiz,
 *    package-lock.json raiz, server.json, mcp/smithery.yaml, mcp/index.mjs,
 *    public_html/mcp.php e public_html/.well-known/mcp.json.
 * 2. Paridade da contagem de tools MCP entre mcp/tools.mjs, public_html/mcp.php e .well-known/mcp.json.
 * 3. Ausencia do caractere '&' nos manifestos/READMEs exigidos por test_agentkit_integration.php.
 * 4. Ausencia das carteiras EVM legadas em public_html/ e mcp/ (exceto testes negativos em mcp/test_mcp.mjs).
 */

import fs from 'node:fs';
import path from 'node:path';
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

// 2. Paridade de contagem de ferramentas MCP
const toolsMjs = readText('mcp/tools.mjs');
const toolsMjsCount = (toolsMjs.match(/^\s*name:\s*['"]grid402_/gm) || []).length;
const mcpPhpCount = (mcpPhp.match(/'name'\s*=>\s*'grid402_/g) || []).length;
const wellKnownCount = Array.isArray(wellKnownMcp.tools) ? wellKnownMcp.tools.length : 0;

if (toolsMjsCount < 37) {
  errors.push(`[FAIL] mcp/tools.mjs expos apenas ${toolsMjsCount} tools (esperado >= 37)`);
} else {
  passes.push(`[PASS] mcp/tools.mjs tools: ${toolsMjsCount}`);
}
assertEq(mcpPhpCount, toolsMjsCount, 'public_html/mcp.php tool count');
assertEq(wellKnownCount, toolsMjsCount, 'public_html/.well-known/mcp.json tool count');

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

// 4. Bloqueio de carteiras EVM legadas em arquivos de codigo/manifesto
const legacyWallets = [
  '0xa31ca8fbabbdac7ab34fb045ae2fc2019ba9356c',
  '0xa31c31069c43ac1c0075a93c325b0dcd7744356c',
];
const scanExtensions = new Set(['.php', '.mjs', '.js', '.json', '.yaml', '.yml', '.txt']);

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
    if (normalized === 'mcp/test_mcp.mjs') continue; // Teste negativo intencional
    const lower = fs.readFileSync(path.join(root, rel), 'utf8').toLowerCase();
    for (const wallet of legacyWallets) {
      if (lower.includes(wallet)) {
        errors.push(`[FAIL] Carteira legada ${wallet} encontrada em ${normalized}`);
      }
    }
  }
}
walkAndCheck('public_html');
walkAndCheck('mcp');
passes.push('[PASS] Varredura de carteiras legadas concluida em public_html/ e mcp/');

console.log('=== Grid402 Metadata & Parity Guard ===');
for (const line of passes) console.log(`  ${line}`);
if (errors.length > 0) {
  for (const line of errors) console.error(`  ${line}`);
  console.error(`\nRESULTADO: ${passes.length} ok, ${errors.length} falha(s)`);
  process.exit(1);
}
console.log(`\nRESULTADO: ${passes.length} ok, 0 falhas`);
