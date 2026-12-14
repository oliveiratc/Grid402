import assert from 'node:assert/strict';
import { once } from 'node:events';
import { createServer } from 'node:http';

const summary = {
  protocol: 'x402',
  hub: 'Grid402',
  services: { dns: { status: 'UP', endpoint: '/api/v1/dns' } },
};

const challenge = {
  x402Version: 2,
  price_raw_units: 5000,
  recipient_wallet: '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90',
  accepts: [{
    scheme: 'exact',
    network: 'eip155:8453',
    amount: '5000',
    asset: '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
    payTo: '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90',
    maxTimeoutSeconds: 60,
  }],
};

const workdays = {
  status: 'success',
  service: 'workdays',
  _oracle_proof: {
    signature: '0x' + 'a1'.repeat(64), // Synthetic proof returned by the fixture server.
    sandbox: true,
    algorithm: 'secp256k1-sha256',
    oracle_address: challenge.recipient_wallet,
  },
};

const scenarios = [
  { url: '/status', status: 200, response: summary },
  ...[
    '/api/v1/dns?domain=example.invalid',
    '/api/v1/cnpj?cnpj=00000000000191',
    '/api/v1/indicators',
    '/api/v1/holidays?year=2026',
    '/api/v1/workdays?start_date=2026-11-06&days=5',
    '/api/v1/pass',
  ].map(url => ({ url, status: 402, response: challenge })),
  { url: '/api/v1/workdays?start_date=2026-11-06&days=5', payment: 'demo', status: 200, response: workdays },
  {
    url: '/api/v1/verify', method: 'POST', body: workdays, status: 200,
    response: { valid: true, status: 'AUTHENTIC_ORACLE_DATA', oracle_address: challenge.recipient_wallet },
  },
  {
    url: '/api/v1/workdays?start_date=2026-11-06&days=5', payment: 'demo', status: 429,
    response: { error: 'SandboxRateLimitExceeded', upgrade_to_production: { message: 'Fixture quota reached' } },
  },
  {
    url: '/api/v1/verify', method: 'POST', body: { test: true }, status: 200,
    response: { valid: false, error: 'MissingOracleProof' },
  },
  { url: '/status', status: 200, response: summary },
];

export function restrictFetch(endpoint) {
  const origin = new URL(endpoint);
  assert.equal(origin.protocol, 'http:');
  assert.equal(origin.hostname, '127.0.0.1');
  const fetch = globalThis.fetch;
  const blocked = [];
  globalThis.fetch = async (input, init) => {
    const url = new URL(input instanceof Request ? input.url : input);
    if (url.origin !== origin.origin) {
      blocked.push(url.origin);
      throw new Error('MCP fixture rejected outbound HTTP: ' + url.origin);
    }
    return fetch(input, { signal: AbortSignal.timeout(5000), ...init, redirect: 'error' });
  };
  return {
    assertNoOutboundRequests: () => assert.deepEqual(blocked, []),
    restore: () => { globalThis.fetch = fetch; },
  };
}

// The stdio child preloads this module so it uses the same loopback-only policy.
if (process.env.GRID402_TEST_FIXTURE_ORIGIN) {
  restrictFetch(process.env.GRID402_TEST_FIXTURE_ORIGIN);
}

export async function startFixture() {
  const failures = [];
  let requests = 0;
  const server = createServer(async (request, response) => {
    try {
      const scenario = scenarios[requests++];
      assert.ok(scenario, 'Unexpected HTTP request: ' + request.url);
      assert.equal(request.url, scenario.url);
      assert.equal(request.method, scenario.method ?? 'GET');
      assert.equal(request.headers.accept, 'application/json');
      assert.equal(request.headers['x-payment'], scenario.payment);
      assert.equal(request.headers['payment-signature'], undefined);
      assert.equal(request.headers['x-session-pass'], undefined);
      assert.equal(request.headers.authorization, undefined);
      const chunks = [];
      for await (const chunk of request) chunks.push(chunk);
      const body = Buffer.concat(chunks).toString('utf8');
      if (scenario.body) {
        assert.equal(request.headers['content-type'], 'application/json');
        assert.deepEqual(JSON.parse(body), scenario.body);
      } else {
        assert.equal(body, '');
      }
      response.writeHead(scenario.status, { 'Content-Type': 'application/json' });
      response.end(JSON.stringify(scenario.response));
    } catch (error) {
      failures.push(error.message);
      response.writeHead(500, { 'Content-Type': 'application/json' });
      response.end(JSON.stringify({ error: 'UnexpectedFixtureRequest', message: error.message }));
    }
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  return {
    endpoint: 'http://127.0.0.1:' + server.address().port,
    assertComplete() {
      assert.deepEqual(failures, []);
      assert.equal(requests, scenarios.length, 'Every HTTP fixture must be requested exactly once');
    },
    close: () => new Promise((resolve, reject) => {
      server.close(error => error ? reject(error) : resolve());
      server.closeAllConnections();
    }),
  };
}
