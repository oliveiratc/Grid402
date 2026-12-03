/**
 * Grid402 - DeFi Pre-Swap Guardrails (token-safety + chain-telemetry + ofac)
 *
 * Fluxo deterministico de protecao pre-swap antes de assinar ou rotear uma ordem:
 *   1. /api/v1/token-safety     (0.0150 USDC / 3 creditos) -> risco do contrato, honeypot, taxas e liquidez DEX
 *   2. /api/v1/chain-telemetry  (0.0050 USDC / 1 credito)  -> saude do RPC, bloco/slot, gas/priority fee e TVL
 *   3. /api/v1/ofac             (0.0200 USDC / 4 creditos) -> triagem OFAC SDN / ONU / UE / UK OFSI / AU DFAT
 *
 * Modos de pagamento suportados:
 *   - Session Pass (recomendado para baixa latencia <15ms): GRID402_SESSION_PASS="pass_g402_..."
 *   - Auto-liquidacao x402 na Base Mainnet:                  AGENT_PRIVATE_KEY="0x..."
 *   - Sandbox gratuito (ate 3 req/dia por IP):               GRID402_PAYMENT_PROOF="demo" ou --demo
 *   - Dry-run (sem gastar creditos, apenas exibe desafios):  node examples/defi_guardrails.mjs
 */

const GRID402_ENDPOINT = (process.env.GRID402_ENDPOINT || 'https://grid402.online').replace(/\/+$/, '');
const TOKEN_CHAIN = process.env.DEFI_CHAIN || 'base';
const TOKEN_ADDRESS = process.env.DEFI_TOKEN_ADDRESS || '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';
const COUNTERPARTY_ADDRESS = process.env.DEFI_COUNTERPARTY || '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';

const MIN_SAFETY_SCORE = Number(process.env.DEFI_MIN_SAFETY_SCORE || 70);
const MIN_LIQUIDITY_USD = Number(process.env.DEFI_MIN_LIQUIDITY_USD || 10000);
const MAX_GAS_GWEI = Number(process.env.DEFI_MAX_GAS_GWEI || 25);

const SESSION_PASS = (process.env.GRID402_SESSION_PASS || '').trim();
const AGENT_PRIVATE_KEY = (process.env.AGENT_PRIVATE_KEY || '').trim();
const CLI_DEMO = process.argv.includes('--demo');
const PAYMENT_PROOF = SESSION_PASS || (process.env.GRID402_PAYMENT_PROOF || '').trim() || (CLI_DEMO ? 'demo' : '');

const BASE_RPC_URL = process.env.GRID402_BASE_RPC_URL || 'https://base-rpc.publicnode.com';
const ERC20_ABI = ['function transfer(address to, uint256 amount) returns (bool)'];

async function loadEthers() {
  try {
    const m = await import('ethers');
    return m.ethers || m;
  } catch {
    try {
      const m = await import('../mcp/node_modules/ethers/lib.esm/index.js');
      return m.ethers || m;
    } catch {
      return null;
    }
  }
}

async function payWithBaseUsdc(challenge) {
  const ethers = await loadEthers();
  if (!ethers) {
    throw new Error('Biblioteca "ethers" nao encontrada. Instale com "npm install ethers" ou use GRID402_SESSION_PASS.');
  }
  const provider = new ethers.JsonRpcProvider(BASE_RPC_URL, 8453);
  const wallet = new ethers.Wallet(AGENT_PRIVATE_KEY, provider);
  const usdc = new ethers.Contract(challenge.token_contract, ERC20_ABI, wallet);
  const rawUnits = BigInt(challenge.price_raw_units || 5000);
  const tx = await usdc.transfer(challenge.recipient_wallet, rawUnits);
  console.log(`  -> Tx enviada na Base: ${tx.hash} (aguardando 1 confirmacao...)`);
  await tx.wait(1);
  return tx.hash;
}

async function callGrid402(path, queryParams) {
  const url = new URL(path, GRID402_ENDPOINT);
  for (const [k, v] of Object.entries(queryParams)) {
    if (v !== undefined && v !== null && String(v) !== '') {
      url.searchParams.set(k, String(v));
    }
  }

  const headers = { Accept: 'application/json' };
  if (PAYMENT_PROOF) {
    headers['X-Payment'] = PAYMENT_PROOF;
  }

  const res = await fetch(url.toString(), { headers });
  const body = await res.json().catch(() => ({}));

  if (res.status === 200) {
    return { status: 200, data: body };
  }

  if (res.status === 402) {
    if (!PAYMENT_PROOF && AGENT_PRIVATE_KEY) {
      const txHash = await payWithBaseUsdc(body);
      const retry = await fetch(url.toString(), {
        headers: { Accept: 'application/json', 'X-Payment': txHash },
      });
      const retryBody = await retry.json().catch(() => ({}));
      if (retry.status === 200) {
        return { status: 200, data: retryBody };
      }
      throw new Error(`Falha apos pagamento x402 em ${path}: HTTP ${retry.status} - ${JSON.stringify(retryBody)}`);
    }
    return { status: 402, challenge: body };
  }

  throw new Error(`Erro inesperado em ${path}: HTTP ${res.status} - ${JSON.stringify(body)}`);
}

function evaluateGuardrails(tokenSafety, chainTelemetry, ofacResult) {
  const reasons = [];

  const safetyScore = Number(tokenSafety?.safety_score ?? 0);
  const safetyVerdict = String(tokenSafety?.verdict || 'UNKNOWN');
  const isHoneypot = Boolean(tokenSafety?.flags?.is_honeypot);
  const cannotSellAll = Boolean(tokenSafety?.flags?.cannot_sell_all);
  const liquidityUsd = tokenSafety?.market?.liquidity_usd;

  if (isHoneypot || cannotSellAll) {
    reasons.push('token-safety detectou honeypot ou restricao de venda');
  }
  if (['CRITICAL', 'HIGH_RISK'].includes(safetyVerdict) || safetyScore < MIN_SAFETY_SCORE) {
    reasons.push(`safety_score=${safetyScore} (verdict=${safetyVerdict}) abaixo do minimo ${MIN_SAFETY_SCORE}`);
  }
  if (typeof liquidityUsd === 'number' && liquidityUsd < MIN_LIQUIDITY_USD) {
    reasons.push(`liquidez DEX ($${liquidityUsd}) abaixo do minimo ($${MIN_LIQUIDITY_USD})`);
  }

  const gasGwei = chainTelemetry?.gas_gwei;
  if (String(chainTelemetry?.status || '') !== 'UP') {
    reasons.push('chain-telemetry indisponivel ou degradada');
  }
  if (typeof gasGwei === 'number' && gasGwei > MAX_GAS_GWEI) {
    reasons.push(`gas atual (${gasGwei} gwei) acima do teto (${MAX_GAS_GWEI} gwei)`);
  }

  const sanctioned = Boolean(ofacResult?.sanctioned);
  const decision = String(ofacResult?.compliance_decision || '');
  if (sanctioned || decision === 'BLOCK_TRANSACTION') {
    reasons.push(`ofac sinalizou risco/sancao (decision=${decision || 'BLOCK'})`);
  }

  return {
    decision: reasons.length === 0 ? 'SWAP_ALLOWED' : 'SWAP_BLOCKED',
    reasons,
  };
}

async function main() {
  console.log('==========================================================');
  console.log('  Grid402 - DeFi Pre-Swap Guardrails (x402 / Session Pass)');
  console.log('==========================================================');
  console.log(`Endpoint:     ${GRID402_ENDPOINT}`);
  console.log(`Chain/Token:  ${TOKEN_CHAIN} / ${TOKEN_ADDRESS}`);
  console.log(`Contraparte:  ${COUNTERPARTY_ADDRESS}`);
  console.log(`Auth Mode:    ${SESSION_PASS ? 'Session Pass' : (AGENT_PRIVATE_KEY ? 'x402 On-Chain Base' : (PAYMENT_PROOF ? `Proof (${PAYMENT_PROOF})` : 'Dry-Run (402 Challenge)'))}`);

  const [safetyRes, telemetryRes, ofacRes] = await Promise.all([
    callGrid402('/api/v1/token-safety', { chain: TOKEN_CHAIN, address: TOKEN_ADDRESS }),
    callGrid402('/api/v1/chain-telemetry', { chain: TOKEN_CHAIN }),
    callGrid402('/api/v1/ofac', { address: COUNTERPARTY_ADDRESS }),
  ]);

  if (safetyRes.status === 402 || telemetryRes.status === 402 || ofacRes.status === 402) {
    console.log('\n[DRY-RUN] Desafios HTTP 402 recebidos (nenhum credito consumido):');
    console.log(`  1) token-safety:    ${safetyRes.challenge?.price_usdc ?? '0.0150'} USDC`);
    console.log(`  2) chain-telemetry: ${telemetryRes.challenge?.price_usdc ?? '0.0050'} USDC`);
    console.log(`  3) ofac:            ${ofacRes.challenge?.price_usdc ?? '0.0200'} USDC`);
    console.log('\nPara executar as 3 checagens completas:');
    console.log('  - Producao (<15ms): export GRID402_SESSION_PASS="pass_g402_..." && node examples/defi_guardrails.mjs');
    console.log('  - Sandbox gratuito: node examples/defi_guardrails.mjs --demo');
    return;
  }

  const verdict = evaluateGuardrails(safetyRes.data, telemetryRes.data, ofacRes.data);

  console.log('\nResultados:');
  console.log(`  1) token-safety:    score=${safetyRes.data.safety_score} verdict=${safetyRes.data.verdict} honeypot=${Boolean(safetyRes.data.flags?.is_honeypot)} liq=$${safetyRes.data.market?.liquidity_usd ?? 'n/a'}`);
  console.log(`  2) chain-telemetry: chain=${telemetryRes.data.chain} block=${telemetryRes.data.block_number ?? telemetryRes.data.slot ?? 'n/a'} gas_gwei=${telemetryRes.data.gas_gwei ?? 'n/a'} tvl=$${telemetryRes.data.tvl_usd ?? 'n/a'}`);
  console.log(`  3) ofac:            sanctioned=${Boolean(ofacRes.data.sanctioned)} decision=${ofacRes.data.compliance_decision} risk=${ofacRes.data.risk_level}`);
  console.log(`\nVeredito Pre-Swap: ${verdict.decision}`);

  if (verdict.reasons.length > 0) {
    console.error('Motivos de bloqueio:', verdict.reasons.join('; '));
    process.exitCode = 1;
  }
}

main().catch((err) => {
  console.error('Erro nos guardrails DeFi:', err.message);
  process.exitCode = 1;
});
