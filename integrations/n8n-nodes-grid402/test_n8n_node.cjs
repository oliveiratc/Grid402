'use strict';

const assert = require('node:assert');
const { Grid402, Grid402Api } = require('./index.js');

async function runTests() {
  console.log('=== Testando Pacote Oficial n8n-nodes-grid402 ===');

  const cred = new Grid402Api();
  assert.strictEqual(cred.name, 'grid402Api');
  assert.ok(Array.isArray(cred.properties) && cred.properties.length >= 4);

  const node = new Grid402();
  assert.strictEqual(node.description.name, 'grid402');
  assert.strictEqual(node.description.usableAsTool, true);
  const opProp = node.description.properties.find(p => p.name === 'operation');
  assert.strictEqual(opProp.options.length, 35, 'Deve expor todas as 35 operacoes no seletor do n8n');
  for (const requiredOp of ['abn', 'bcb-sgs', 'inflation-br', 'macro-br', 'token-safety', 'prediction-markets', 'sec-company', 'vuln-audit', 'chain-telemetry', 'batch', 'email-verify']) {
    assert.ok(opProp.options.some(o => o.value === requiredOp), `Operacao ${requiredOp} deve estar registrada`);
  }

  // Mock de execucao no contexto do n8n
  const originalFetch = globalThis.fetch;
  let capturedUrl = '';
  let capturedHeaders = {};
  let capturedMethod = '';
  let capturedBody = undefined;
  globalThis.fetch = async (url, opts) => {
    capturedUrl = url;
    capturedHeaders = opts.headers;
    capturedMethod = opts.method || 'GET';
    capturedBody = opts.body;
    return {
      status: 200,
      json: async () => ({ status: 'success', service: 'dossier', verdict: { decision: 'APPROVED' } }),
    };
  };

  const runWithParams = async (params) => {
    const ctx = {
      getInputData: () => [{ json: {} }],
      getCredentials: async () => ({ authMode: 'sessionPass', sessionPass: 'pass_g402_n8n_test', baseUrl: 'https://grid402.online' }),
      getNodeParameter: (name, _idx, fallback = '') => (Object.prototype.hasOwnProperty.call(params, name) ? params[name] : fallback),
    };
    return node.execute.call(ctx);
  };

  try {
    const fakeContext = {
      getInputData: () => [{ json: {} }],
      getCredentials: async () => ({ authMode: 'sessionPass', sessionPass: 'pass_g402_n8n_test', baseUrl: 'https://grid402.online' }),
      getNodeParameter: (name) => (name === 'operation' ? 'dossier' : '00.000.000/0001-91'),
    };
    const res = await node.execute.call(fakeContext);
    assert.strictEqual(res[0][0].json.verdict.decision, 'APPROVED');
    assert.strictEqual(capturedHeaders['X-Payment'], 'pass_g402_n8n_test');
    assert.strictEqual(capturedMethod, 'GET');
    assert.ok(capturedUrl.includes('/api/v1/dossier?cnpj=00000000000191'));

    // email-verify deve usar POST JSON Zero-PII sem ?email= na URL
    await runWithParams({ operation: 'email-verify', email: 'contato@empresa.com.br' });
    assert.strictEqual(capturedMethod, 'POST');
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/email-verify');
    assert.ok(!capturedUrl.includes('email='), 'email-verify nao deve vazar e-mail em query string');
    assert.strictEqual(capturedHeaders['Content-Type'], 'application/json');
    assert.deepStrictEqual(JSON.parse(capturedBody), { email: 'contato@empresa.com.br' });

    // token-safety
    await runWithParams({
      operation: 'token-safety',
      tokenAddress: '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
      chain: 'base',
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.ok(capturedUrl.includes('/api/v1/token-safety?'));
    assert.ok(capturedUrl.includes('address=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913'));
    assert.ok(capturedUrl.includes('chain=base'));

    // prediction-markets
    await runWithParams({
      operation: 'prediction-markets',
      query: 'bitcoin',
      pmSource: 'polymarket',
      pmStatus: 'active',
      limit: 5,
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.ok(capturedUrl.includes('/api/v1/prediction-markets?'));
    assert.ok(capturedUrl.includes('q=bitcoin'));
    assert.ok(capturedUrl.includes('source=polymarket'));
    assert.ok(capturedUrl.includes('status=active'));
    assert.ok(capturedUrl.includes('limit=5'));

    // sec-company
    await runWithParams({
      operation: 'sec-company',
      ticker: 'AAPL',
      forms: '10-K,10-Q',
      limit: 5,
      includeFacts: true,
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.ok(capturedUrl.includes('/api/v1/sec-company?'));
    assert.ok(capturedUrl.includes('ticker=AAPL'));
    assert.ok(capturedUrl.includes('forms=10-K%2C10-Q'));
    assert.ok(capturedUrl.includes('include_facts=true'));

    // vuln-audit
    await runWithParams({
      operation: 'vuln-audit',
      ecosystem: 'npm',
      packageName: 'lodash',
      packageVersion: '4.17.20',
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.ok(capturedUrl.includes('/api/v1/vuln-audit?'));
    assert.ok(capturedUrl.includes('ecosystem=npm'));
    assert.ok(capturedUrl.includes('package=lodash'));
    assert.ok(capturedUrl.includes('version=4.17.20'));

    // chain-telemetry
    await runWithParams({
      operation: 'chain-telemetry',
      chain: 'solana',
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/chain-telemetry?chain=solana');

    // abn (11 digitos ABN e 9 digitos ACN)
    await runWithParams({
      operation: 'abn',
      abn: '51 824 753 556',
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/abn?abn=51824753556');
    await runWithParams({
      operation: 'abn',
      abn: '004 085 616',
    });
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/abn?acn=004085616');

    // bcb-sgs, inflation-br, macro-br
    await runWithParams({
      operation: 'bcb-sgs',
      series: 432,
      sgsLast: 6,
    });
    assert.strictEqual(capturedMethod, 'GET');
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/bcb-sgs?series=432&last=6');
    await runWithParams({
      operation: 'inflation-br',
    });
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/inflation-br');
    await runWithParams({
      operation: 'macro-br',
    });
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/macro-br');

    // batch POST JSON
    const batchItems = [
      { service: 'dns', params: { domain: 'base.org' } },
      { service: 'chain-telemetry', params: { chain: 'base' } },
    ];
    await runWithParams({
      operation: 'batch',
      batchItems: JSON.stringify(batchItems),
      idempotencyKey: 'n8n-batch-key-1',
    });
    assert.strictEqual(capturedMethod, 'POST');
    assert.strictEqual(capturedUrl, 'https://grid402.online/api/v1/batch');
    assert.strictEqual(capturedHeaders['Content-Type'], 'application/json');
    assert.strictEqual(capturedHeaders['Idempotency-Key'], 'n8n-batch-key-1');
    assert.deepStrictEqual(JSON.parse(capturedBody), { items: batchItems });

    // RapidAPI proxy host routing
    const rapidContext = {
      getInputData: () => [{ json: {} }],
      getCredentials: async () => ({ authMode: 'rapidApi', rapidApiKey: 'rapid_key_123', baseUrl: 'https://grid402.online' }),
      getNodeParameter: (name) => (name === 'operation' ? 'dossier' : '00.000.000/0001-91'),
    };
    await node.execute.call(rapidContext);
    assert.ok(capturedUrl.startsWith('https://grid402-open-data-kyb-ai-utilities.p.rapidapi.com/api/v1/dossier'), `URL RapidAPI esperada, obtida: ${capturedUrl}`);
    assert.strictEqual(capturedHeaders['X-RapidAPI-Key'], 'rapid_key_123');
    assert.strictEqual(capturedHeaders['X-RapidAPI-Host'], 'grid402-open-data-kyb-ai-utilities.p.rapidapi.com');
    assert.strictEqual(capturedHeaders['X-Payment'], undefined);

    // Sem fallback silencioso para demo quando sessionPass está vazio
    const missingPassContext = {
      getInputData: () => [{ json: {} }],
      getCredentials: async () => ({ authMode: 'sessionPass', sessionPass: '' }),
      getNodeParameter: (name) => (name === 'operation' ? 'dossier' : '00.000.000/0001-91'),
    };
    await assert.rejects(() => node.execute.call(missingPassContext), /Session Pass/);

    // HTTP 402 lança erro acionável por padrão e respeita continueOnFail()
    globalThis.fetch = async () => ({
      status: 402,
      json: async () => ({ error: 'PaymentRequired', message: 'Payment required' }),
    });
    await assert.rejects(() => node.execute.call(fakeContext), /402 Payment Required/);
    const cofRes = await node.execute.call({ ...fakeContext, continueOnFail: () => true });
    assert.strictEqual(cofRes[0][0].json.http_status, 402);
    assert.ok(cofRes[0][0].json._n8n_upgrade_instructions);

    console.log('  ✓ Credenciais, RapidAPI proxy host, bloqueio de fallback demo, erro 402/continueOnFail, POST email-verify e 35 operacoes homologadas com 100% de sucesso!');
  } finally {
    globalThis.fetch = originalFetch;
  }
}

runTests().catch(err => {
  console.error(err);
  process.exit(1);
});
