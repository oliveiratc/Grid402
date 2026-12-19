/**
 * Teste de compatibilidade CommonJS para Grid402 SDK (require)
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');

const {
  Grid402Client,
  Grid402ActionProvider,
  Grid402Error,
  PaymentRequiredError,
  DEFAULT_GRID402_URL,
  GRID402_ORACLE_WALLET,
  computeDataHash,
  verifyOracleProof,
} = require('./grid402.cjs');

const TEST_ORACLE_PRIVKEY = `-----BEGIN PRIVATE KEY-----
MIGEAgEAMBAGByqGSM49AgEGBSuBBAAKBG0wawIBAQQgbx7yBcDIEAJOTpIxrSji
FuMG+zevhna+MX1NMJ1+yZ+hRANCAARmHsUjjU6W0zb8/uaJbQv8PQ4ToXMRBGTZ
gmgw8Rc7+YqJnqhKLmX0wIi9L9bsigil7fPURX2thUSwAM6AceQn
-----END PRIVATE KEY-----`;

const TEST_ORACLE_PUBKEY = `-----BEGIN PUBLIC KEY-----
MFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEZh7FI41OltM2/P7miW0L/D0OE6FzEQRk
2YJoMPEXO/mKiZ6oSi5l9MCIvS/W7IoIpe3z1EV9rYVEsADOgHHkJw==
-----END PUBLIC KEY-----`;

function generateMockSignedResponse(data, isSandbox = false) {
  const hash = computeDataHash(data);
  const timestamp = Math.floor(Date.now() / 1000);
  const msg = `${hash}:${timestamp}:${isSandbox ? 'sandbox' : 'mainnet'}`;
  const signer = crypto.createSign('sha256');
  signer.update(msg);
  const signature = '0x' + signer.sign(TEST_ORACLE_PRIVKEY, 'hex');

  return {
    ...data,
    _oracle_proof: {
      oracle_address: GRID402_ORACLE_WALLET,
      timestamp,
      data_hash: hash,
      signature,
      algorithm: 'secp256k1-sha256',
      sandbox: isSandbox,
    },
  };
}

test('CJS - Grid402Client carregado via require()', () => {
  const client = new Grid402Client({ sandbox: true });
  assert.equal(client.baseUrl, DEFAULT_GRID402_URL);
  assert.equal(client.sandbox, true);
  assert.equal(typeof client.getCnpj, 'function');
  assert.equal(typeof client.getCep, 'function');
  assert.equal(typeof client.getForex, 'function');
  assert.equal(typeof client.getCrypto, 'function');
  assert.equal(typeof client.getIndicators, 'function');
  assert.equal(typeof client.getHolidays, 'function');
  assert.equal(typeof client.getWorkdays, 'function');
  assert.equal(typeof client.getSanctions, 'function');
  assert.equal(typeof client.getSimples, 'function');
  assert.equal(typeof client.getCompliance, 'function');
  assert.equal(typeof client.tokenSafety, 'function');
  assert.equal(typeof client.predictionMarkets, 'function');
  assert.equal(typeof client.secCompany, 'function');
  assert.equal(typeof client.vulnAudit, 'function');
  assert.equal(typeof client.chainTelemetry, 'function');
  assert.equal(typeof client.batch, 'function');
  assert.equal(typeof client.emailVerify, 'function');
  assert.equal(typeof client.verifyProof, 'function');
});

test('CJS - Grid402ActionProvider carregado via require()', () => {
  const provider = new Grid402ActionProvider({ sandbox: true });
  assert.equal(provider.sandbox, true);
  assert.equal(typeof provider.queryCnpj, 'function');
  assert.equal(typeof provider.queryCep, 'function');
  assert.equal(typeof provider.queryForex, 'function');
  assert.equal(typeof provider.queryIndicators, 'function');
  assert.equal(typeof provider.queryHolidays, 'function');
  assert.equal(typeof provider.queryWorkdays, 'function');
  assert.equal(typeof provider.querySanctions, 'function');
  assert.equal(typeof provider.querySimples, 'function');
  assert.equal(typeof provider.queryCompliance, 'function');
  assert.equal(typeof provider.queryTokenSafety, 'function');
  assert.equal(typeof provider.queryPredictionMarkets, 'function');
  assert.equal(typeof provider.querySecCompany, 'function');
  assert.equal(typeof provider.queryVulnAudit, 'function');
  assert.equal(typeof provider.queryChainTelemetry, 'function');
  assert.equal(typeof provider.queryBatch, 'function');
  assert.equal(typeof provider.queryEmailVerify, 'function');
});

test('CJS - Classes de Erro disponiveis via require()', () => {
  assert(new PaymentRequiredError({}) instanceof Grid402Error);
});

test('CJS - Validacao de prova criptografica e deteccao de adulteracao', () => {
  const client = new Grid402Client();
  const sample = { status: 'success', service: 'workdays', workdays: 5 };
  const signed = generateMockSignedResponse(sample, false);

  const validRes = client.verifyProof(signed, null, TEST_ORACLE_PUBKEY);
  assert.equal(validRes.valid, true);

  signed.workdays = 99;
  const tamperedRes = client.verifyProof(signed, null, TEST_ORACLE_PUBKEY);
  assert.equal(tamperedRes.valid, false);
  assert.equal(tamperedRes.error, 'DataHashMismatch');
});

test('CJS - 6 novos servicos v2.11.0, User-Agent e emailVerify Zero-PII POST', async () => {
  const client = new Grid402Client({ sandbox: true });
  const originalFetch = globalThis.fetch;
  const calls = [];

  globalThis.fetch = async (url, options) => {
    calls.push({
      url,
      method: options.method,
      headers: options.headers,
      body: options.body,
    });
    return {
      status: 200,
      ok: true,
      text: async () => JSON.stringify({ status: 'success' }),
    };
  };

  try {
    await client.tokenSafety('base', '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913');
    await client.predictionMarkets({ q: 'ethereum', limit: 3 });
    await client.secCompany({ ticker: 'AAPL', cik: '0000320193' });
    await client.vulnAudit('lodash', 'npm', '4.17.20');
    await client.chainTelemetry({ protocol: 'aave', chain: 'base' });
    await client.batch([{ service: 'dns', params: { domain: 'base.org' } }]);
    await client.emailVerify('dev@empresa.com');

    assert.equal(calls.length, 7);
    for (const c of calls) {
      assert.equal(c.headers['User-Agent'], 'Grid402-Node-SDK/2.11.0');
      assert.equal(c.headers['X-Payment'], 'demo');
    }

    assert.equal(calls[0].method, 'GET');
    assert.equal(calls[0].url, 'https://grid402.online/api/v1/token-safety?chain=base&address=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913');

    assert.equal(calls[1].method, 'GET');
    assert.equal(calls[1].url, 'https://grid402.online/api/v1/prediction-markets?q=ethereum&limit=3');

    assert.equal(calls[2].method, 'GET');
    assert.equal(calls[2].url, 'https://grid402.online/api/v1/sec-company?ticker=AAPL&cik=0000320193');

    assert.equal(calls[3].method, 'GET');
    assert.equal(calls[3].url, 'https://grid402.online/api/v1/vuln-audit?ecosystem=npm&package=lodash&version=4.17.20');

    assert.equal(calls[4].method, 'GET');
    assert.equal(calls[4].url, 'https://grid402.online/api/v1/chain-telemetry?protocol=aave&chain=base');

    assert.equal(calls[5].method, 'POST');
    assert.equal(calls[5].url, 'https://grid402.online/api/v1/batch');
    assert.deepEqual(JSON.parse(calls[5].body), {
      items: [{ service: 'dns', params: { domain: 'base.org' } }],
    });

    assert.equal(calls[6].method, 'POST');
    assert.equal(calls[6].url, 'https://grid402.online/api/v1/email-verify');
    assert(!calls[6].url.includes('email='));
    assert.deepEqual(JSON.parse(calls[6].body), { email: 'dev@empresa.com' });
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test('CJS - 4 novos servicos v2.11.0 (abn, bcbSgs, inflationBr, macroBr) e paridade no ActionProvider', async () => {
  const client = new Grid402Client({ sessionPass: 'pass_g402_v211' });
  const originalFetch = globalThis.fetch;
  const calls = [];

  globalThis.fetch = async (url, options) => {
    calls.push({ url, method: options.method, headers: options.headers });
    return { status: 200, ok: true, text: async () => JSON.stringify({ status: 'success' }) };
  };

  try {
    await client.abn('53004085616');
    await client.abn('004085616');
    await client.abn({ abn: '53 004 085 616' });
    await client.bcbSgs(432, 12);
    await client.bcbSgs({ series: 189, start: '2024-01-01', end: '2024-06-30' });
    await client.inflationBr();
    await client.macroBr();

    assert.equal(calls.length, 7);
    for (const c of calls) {
      assert.equal(c.method, 'GET');
      assert.equal(c.headers['User-Agent'], 'Grid402-Node-SDK/2.11.0');
      assert.equal(c.headers['X-Payment'], 'pass_g402_v211');
    }
    assert.equal(calls[0].url, 'https://grid402.online/api/v1/abn?abn=53004085616');
    assert.equal(calls[1].url, 'https://grid402.online/api/v1/abn?acn=004085616');
    assert.equal(calls[2].url, 'https://grid402.online/api/v1/abn?abn=53004085616');
    assert.equal(calls[3].url, 'https://grid402.online/api/v1/bcb-sgs?series=432&last=12');
    assert.equal(calls[4].url, 'https://grid402.online/api/v1/bcb-sgs?series=189&start=2024-01-01&end=2024-06-30');
    assert.equal(calls[5].url, 'https://grid402.online/api/v1/inflation-br');
    assert.equal(calls[6].url, 'https://grid402.online/api/v1/macro-br');

    const provider = new Grid402ActionProvider({ sandbox: true });
    for (const name of ['queryAbn', 'queryBcbSgs', 'queryInflationBr', 'queryMacroBr', 'abn', 'bcbSgs', 'inflationBr', 'macroBr']) {
      assert.equal(typeof provider[name], 'function', `ActionProvider deve expor ${name}`);
    }
  } finally {
    globalThis.fetch = originalFetch;
  }
});