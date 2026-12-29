// Real PHP router, payment ledger and CNPJ normalization. Providers are local fixtures.
const assert = require('node:assert/strict');
const { execFile, spawn } = require('node:child_process');
const { randomUUID } = require('node:crypto');
const { mkdtemp, readFile, rm, writeFile } = require('node:fs/promises');
const { createServer } = require('node:net');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { performance } = require('node:perf_hooks');
const { once } = require('node:events');
const { setTimeout: delay } = require('node:timers/promises');
const { test } = require('node:test');
const { promisify } = require('node:util');

const php = process.env.GRID402_TEST_PHP || 'php';
const phpOptions = JSON.parse(process.env.GRID402_TEST_PHP_ARGS || '[]');
const scripts = join(__dirname, 'fixtures', 'lote_cnpj_http.php');
const execPhp = promisify(execFile);
const batchKey = (now = Date.now()) => 'lote-v2-' + Math.floor(now / 1000) + '-' + randomUUID();

function cnpjFor(n) {
    const base = String(n).padStart(8, '0') + '0001';
    const digit = (value, weights) => {
        const sum = Array.from(value, (char, i) => Number(char) * weights[i]).reduce((a, b) => a + b, 0);
        return sum % 11 < 2 ? 0 : 11 - sum % 11;
    };
    const first = base + digit(base, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    return first + digit(first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
}

async function startServer(t, web) {
    const storage = await mkdtemp(join(tmpdir(), 'grid402-lote-test-'));
    const env = {
        ...process.env, GRID402_STORAGE_DIR: storage, GRID402_TESTING: '1',
        GRID402_DISABLE_TELEGRAM: '1', GRID402_ENV: 'development',
        GRID402_LOTE_TEST_WEB_ROOT: web || join(__dirname, '../public_html'),
        GRID402_CGU_API_KEY: 'fixture', GRID402_FILE_REQUEST_LOGS: join(storage, 'requests.jsonl'),
        GRID402_FILE_PAYMENT_FAILURES: join(storage, 'payment_failures.jsonl'),
        GRID402_FILE_IDEMPOTENCY: join(storage, 'idempotency_cache.json'),
        GRID402_FILE_PASS_STATEMENTS: join(storage, 'pass_statements.json')
    };
    const args = [...phpOptions, '-d', 'display_errors=0', '-d', 'log_errors=1'];
    const seed = await execPhp(php, [...args, scripts], { env });
    const passes = JSON.parse(seed.stdout);

    const socket = createServer().listen(0, '127.0.0.1');
    await once(socket, 'listening');
    const port = socket.address().port;
    await new Promise((resolve, reject) => socket.close((err) => err ? reject(err) : resolve()));
    const base = 'http://127.0.0.1:' + port;
    const server = spawn(php, [...args, '-S', '127.0.0.1:' + port, '-t', env.GRID402_LOTE_TEST_WEB_ROOT, scripts], { env, stdio: ['ignore', 'ignore', 'pipe'] });
    let errors = '';
    server.stderr.on('data', (chunk) => {
        if (errors.length < 2000) errors += chunk;
    });
    const closed = once(server, 'close');
    t.after(async () => {
        server.kill();
        await closed;
        await rm(storage, { recursive: true, force: true });
    });
    for (let i = 0; i < 100; i++) {
        if (server.exitCode !== null) assert.fail(errors);
        try {
            const ready = await fetch(base + '/lote-cnpj');
            assert.equal(ready.status, 200);
            assert.match(await ready.text(), /id="btn-free-preview"/);
            break;
        } catch (err) {
            if (i === 99) throw err;
            await delay(25);
        }
    }

    async function request(path, { token, key, json, pdf = false, headers = {} } = {}) {
        const response = await fetch(base + path, {
            method: json === undefined ? 'GET' : 'POST',
            headers: {
                ...headers,
                ...(token ? { 'X-Payment': token } : {}),
                ...(key ? { 'Idempotency-Key': key } : {}),
                ...(json === undefined ? {} : { 'Content-Type': 'application/json' })
            },
            body: json === undefined ? undefined : JSON.stringify(json)
        });
        if (pdf && response.ok) {
            assert.match(response.headers.get('Content-Type'), /^application\/pdf/);
            const bytes = Buffer.from(await response.arrayBuffer());
            assert.ok(bytes.subarray(0, 5).equals(Buffer.from('%PDF-')));
            return { status: response.status };
        }
        const text = await response.text();
        let body;
        try { body = JSON.parse(text); } catch { assert.fail('HTTP ' + response.status + ' sem JSON em ' + path); }
        return { status: response.status, headers: response.headers, body };
    }

    return {
        passes, storage, request,
        preview: (cnpj, token) => request('/api/v1/tools/cnpj-preview', { token, json: { cnpj } }),
        paid: (n, token, key, mode = 'cnpj') => request('/api/v1/' + mode + '?cnpj=' + cnpjFor(n), { token, key }),
        async balance(token) {
            const res = await request('/api/v1/pass/balance', { token });
            assert.equal(res.status, 200);
            assert.ok(res.body.ok);
            return res.body.credits_remaining;
        },
        async concurrentDebit(token, context) {
            const child = spawn(php, [...args, scripts, 'debit'], { env, stdio: ['pipe', 'pipe', 'pipe'] });
            const output = [];
            child.stdout.on('data', (chunk) => output.push(chunk));
            child.stderr.resume();
            child.stdin.end(JSON.stringify({ token, context }));
            const [status] = await once(child, 'close');
            assert.equal(status, 0);
            return JSON.parse(Buffer.concat(output));
        },
        failures: (items) => writeFile(join(storage, 'fixture_failure.json'), JSON.stringify(items))
    };
}

async function volume(app, numbers, token, key) {
    const results = [];
    let index = 0;
    async function worker() {
        while (index < numbers.length) {
            const n = numbers[index++];
            results.push(await app.paid(n, token, key));
        }
    }
    const first = performance.now();
    await Promise.all(Array.from({ length: Math.min(3, numbers.length) }, worker));
    const ms = performance.now() - first;
    assert.equal(results.length, numbers.length);
    for (const row of results) {
        assert.equal(row.status, 200);
        assert.equal(row.headers.get('X-Idempotent-Replay'), 'false');
        assert.equal(row.body._billing.credits_debited, 1);
        assert.equal(row.body.endereco.municipio, 'São José');
        assert.equal(row.body.endereco.uf, 'SC');
    }
    return { ms, results };
}

test('passe de teste debita créditos sem entrar nas consultas pagas do admin', { timeout: 20000 }, async (t) => {
    const app = await startServer(t);
    const { partner, commercial, promotion, unknown } = app.passes;
    const historicalDay = '2026-12-14';
    const historical = { requests: 100, paid: 100, usdc: 0.5 };
    const current = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(new Date());
    const past = current === historicalDay ? '2026-12-13' : historicalDay;
    await writeFile(join(app.storage, 'metrics.json'), JSON.stringify({
        total_paid_requests: 100, total_revenue_usdc: 0.5, daily: { [past]: historical }
    }));
    const promoKey = batchKey();
    const promo = await app.request('/api/v1/cnpj?cnpj=' + cnpjFor(1), {
        token: partner, key: promoKey, headers: { 'X-Grid402-Channel': 'mcp' }
    });
    assert.equal(promo.status, 200);
    assert.equal(promo.body._billing.payment_source, 'pass');
    assert.equal(promo.body._billing.credits_debited, 1);
    assert.equal(await app.balance(partner), 199);
    const replay = await app.paid(1, partner, promoKey);
    assert.equal(replay.headers.get('X-Idempotent-Replay'), 'true');
    assert.equal(replay.headers.get('X-Pass-Credits-Debited'), '0');
    assert.equal(await app.balance(partner), 199);
    const paid = await app.paid(2, commercial, batchKey());
    assert.equal(paid.status, 200);
    assert.equal(paid.body._billing.credits_debited, 1);
    for (const token of [promotion, unknown]) {
        const query = await app.paid(3, token, batchKey());
        assert.equal(query.status, 200);
        assert.equal(query.body._billing.payment_source, 'pass');
        assert.equal(query.body._billing.credits_debited, 1);
        assert.equal(await app.balance(token), 19);
    }

    const metrics = JSON.parse(await readFile(join(app.storage, 'metrics.json'), 'utf8'));
    assert.equal(metrics.total_paid_requests, 101);
    assert.equal(metrics.service_paid_counts.cnpj, 1);
    assert.equal(metrics.daily[past].paid, 100);
    assert.equal(metrics.daily[past].classified_commercial_queries, undefined);
    assert.deepEqual(Object.keys(metrics.daily[current].query_coverage_v2.entries), ['api']);
    assert.equal(metrics.daily[current].query_coverage_v2.start, undefined);
    assert.equal(metrics.total_revenue_usdc, 0.5);
    assert.equal(metrics.payment_sources.qa_pass, 1);
    assert.equal(metrics.payment_sources.promo_pass, 1);
    assert.equal(metrics.payment_sources.unclassified_pass, 1);
    assert.deepEqual(metrics.recent_events.slice(0, 4).map((event) => event.query_activity_class),
        ['unknown', 'promotion', 'commercial', 'qa']);
    const qaEvent = metrics.recent_events.find((event) => event.payment_source === 'qa_pass');
    assert.equal(qaEvent.is_paid, false);
    assert.equal(qaEvent.query_activity_class, 'qa');
    const statement = await app.request('/api/v1/pass/statement', { token: partner });
    assert.equal(statement.status, 200);
    const debits = JSON.stringify(statement.body);
    assert.match(debits, /"credits_debited":1/);
    const log = (await readFile(join(app.storage, 'requests.jsonl'), 'utf8')).trim().split('\n').map(JSON.parse);
    assert.equal(log.filter((event) => event.service === 'cnpj' && event.payment_source === 'qa_pass').length, 1);
    assert.equal(log.filter((event) => event.service === 'cnpj' && event.payment_source === 'promo_pass').length, 1);
    assert.equal(log.filter((event) => event.service === 'cnpj' && event.payment_source === 'unclassified_pass').length, 1);
    assert.equal(log.filter((event) => event.service === 'cnpj' && event.payment_source === 'pass' && !event.idempotent_replay).length, 1);
    assert.equal(log.filter((event) => event.service === 'cnpj' && event.query_activity_class === 'replay').length, 1);
    assert.equal(log.find((event) => event.service === 'cnpj' && event.query_activity_class === 'commercial').price_usdc, 0);
    for (const token of [commercial, partner, promotion, unknown]) {
        assert.ok(!JSON.stringify(metrics.recent_events).includes(token));
        assert.ok(!JSON.stringify(log).includes(token));
    }
});

test('MCP também separa passe de teste de passe comercial', { timeout: 20000 }, async (t) => {
    const app = await startServer(t);
    for (const [n, token] of [[1, app.passes.partner], [2, app.passes.commercial]]) {
        const res = await app.request('/mcp', { token, json: {
            jsonrpc: '2.0', id: n, method: 'tools/call',
            params: { name: 'grid402_cnpj', arguments: { cnpj: cnpjFor(n) } }
        } });
        assert.equal(res.status, 200);
        assert.ok(res.body.result && !res.body.result.isError, JSON.stringify(res.body));
    }
    assert.equal(await app.balance(app.passes.partner), 199);
    const metrics = JSON.parse(await readFile(join(app.storage, 'metrics.json'), 'utf8'));
    assert.equal(metrics.total_paid_requests, 1);
    assert.equal(metrics.service_paid_counts.cnpj, 1);
    assert.equal(metrics.payment_sources.qa_pass, 1);
    assert.equal(metrics.payment_sources.mcp, 1);
    const current = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(new Date());
    assert.deepEqual(Object.keys(metrics.daily[current].query_coverage_v2.entries), ['mcp']);
    assert.equal(metrics.daily[current].query_coverage_v2.start, undefined);
    const growth = JSON.parse(await readFile(join(app.storage, 'growth.json'), 'utf8'));
    assert.equal(Object.values(growth.profiles).reduce((sum, profile) => sum + profile.paid_requests, 0), 1);
});

test('a cobertura conjunta aguarda API e MCP e limita a contagem à última confirmação comum', { timeout: 20000 }, async (t) => {
    const app = await startServer(t);
    const { partner, commercial } = app.passes;
    const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(new Date());
    const storage = async () => JSON.parse(await readFile(join(app.storage, 'metrics.json'), 'utf8'));
    const api = (token) => app.paid(1, token, batchKey());
    const mcp = () => app.request('/mcp', { token: partner, json: {
        jsonrpc: '2.0', id: 1, method: 'tools/call',
        params: { name: 'grid402_cnpj', arguments: { cnpj: cnpjFor(1) } }
    } });
    const first = await api(partner);
    assert.equal(first.status, 200);
    assert.equal((await storage()).daily[day].query_coverage_v2.start, undefined);

    for (const submit of [mcp, () => api(partner), mcp]) {
        const result = await submit();
        assert.equal(result.status, 200);
        assert.ok(!result.body.result?.isError);
    }
    let dayState = (await storage()).daily[day].query_coverage_v2;
    assert.ok(dayState.entries.api.position > dayState.start.position);
    assert.ok(dayState.entries.mcp.position > dayState.start.position);
    assert.equal(dayState.entries.api.counts.commercial, 0);

    assert.equal((await api(commercial)).status, 200);
    dayState = (await storage()).daily[day].query_coverage_v2;
    assert.equal(dayState.entries.api.counts.commercial, 1);
    assert.equal(dayState.entries.mcp.counts.commercial, 0);
    assert.equal((await mcp()).status, 200);
    const metrics = await storage();
    dayState = metrics.daily[day].query_coverage_v2;
    assert.ok(dayState.entries.api.position < dayState.entries.mcp.position);
    assert.equal(dayState.entries.api.counts.commercial, 1);
    assert.equal(metrics.total_paid_requests, 1);
    assert.equal(metrics.total_revenue_usdc, 0);
    assert.equal(await app.balance(partner), 195);
    assert.equal(await app.balance(commercial), 399);
});

test('rotas PHP protegem a prévia e conciliam créditos nos passes comercial e parceiro', { timeout: 180000 }, async (t) => {
    const app = await startServer(t);
    const { commercial, partner, load, limited } = app.passes;

    assert.equal(await app.balance(partner), 200);
    assert.equal((await app.request('/api/v1/tools/cnpj-preview')).status, 405);
    assert.equal((await app.preview('00000000000000')).status, 400);
    assert.equal((await app.preview(cnpjFor(1) + 'abc')).status, 400);
    const challenge = await app.paid(1);
    assert.equal(challenge.status, 402);
    assert.ok(challenge.body.preview.razao_social.includes('[LOCKED'));
    assert.equal(challenge.body.endereco, undefined);

    await app.failures({ [cnpjFor(2)]: 0 });
    const first = await app.preview(cnpjFor(1));
    const timeout = await app.preview(cnpjFor(2));
    const third = await app.preview(cnpjFor(3), partner);
    assert.equal(first.status, 200);
    assert.equal(third.status, 200);
    assert.deepEqual(Object.keys(first.body).sort(), ['cnpj', 'razao_social', 'situacao_cadastral']);
    assert.equal(timeout.status, 503);
    assert.equal(timeout.body.error, 'unavailable');
    assert.equal((await app.preview(cnpjFor(4))).status, 429);
    await app.failures({});
    const recovered = await app.preview(cnpjFor(2));
    assert.equal(recovered.body.situacao_cadastral, 'INAPTA');
    assert.equal((await app.preview(cnpjFor(2))).status, 200);
    assert.equal((await app.preview(cnpjFor(2))).status, 429);
    assert.equal(await app.balance(partner), 200);
    assert.equal((await app.paid(1, partner, batchKey(), 'dossier')).status, 403);

    const partnerKey = batchKey();
    const hundreds = await volume(app, Array.from({ length: 100 }, (_, i) => i + 1), partner, partnerKey);
    assert.equal(hundreds.results.filter((x) => x.body.situacao_cadastral === 'ATIVA').length, 98);
    assert.equal(hundreds.results.filter((x) => x.body.situacao_cadastral === 'INAPTA').length, 1);
    assert.equal(hundreds.results.filter((x) => x.body.situacao_cadastral === 'BAIXADA').length, 1);
    assert.equal(hundreds.results.reduce((sum, x) => sum + x.body._billing.credits_debited, 0), 100);
    assert.equal(await app.balance(partner), 100);
    const replay = await app.paid(2, partner, partnerKey);
    assert.equal(replay.status, 200);
    assert.equal(replay.headers.get('X-Idempotent-Replay'), 'true');
    assert.equal(replay.headers.get('X-Pass-Credits-Debited'), '0');
    assert.equal(replay.body._billing.credits_debited, 1);
    assert.equal(await app.balance(partner), 100);
    const statement = await app.request('/api/v1/pass/statement?limit=200', { token: partner });
    assert.equal(statement.status, 200);
    assert.equal(statement.body.entries.filter((event) => event.outcome === 'consumed').length, 100);
    assert.equal(statement.body.entries.reduce((sum, event) => sum + event.credits_debited, 0), 100);

    const commercialStart = await app.balance(commercial);
    const one = await volume(app, [101], commercial, batchKey());
    const ten = await volume(app, Array.from({ length: 10 }, (_, i) => i + 102), commercial, batchKey());
    assert.equal(await app.balance(commercial), commercialStart - 11);
    const dossier = await app.paid(1, commercial, batchKey(), 'dossier');
    assert.equal(dossier.status, 200);
    assert.equal(dossier.body._billing.credits_debited, 10);
    assert.equal(dossier.body.company.municipio, 'São José');
    assert.equal(dossier.body.company.uf, 'SC');
    assert.equal(await app.balance(commercial), commercialStart - 21);
    const pdf = await app.request('/api/v1/dossier/pdf', { pdf: true, json: { dossier: dossier.body } });
    assert.equal(pdf.status, 200);

    const retryKey = batchKey();
    await app.failures({ [cnpjFor(120)]: 0, [cnpjFor(121)]: 404 });
    const failure = await app.paid(120, limited, retryKey);
    assert.equal(failure.status, 502);
    assert.equal(failure.headers.get('X-Pass-Credits-Debited'), '0');
    assert.equal((await app.paid(121, limited, retryKey)).status, 404);
    assert.equal(await app.balance(limited), 4);
    await app.failures({});
    assert.equal((await app.paid(120, limited, retryKey)).status, 200);
    assert.equal((await app.paid(121, limited, retryKey)).status, 200);
    assert.equal(await app.balance(limited), 2);
    assert.equal((await app.paid(122, limited, retryKey)).status, 200);

    const fiveHundred = await volume(app, Array.from({ length: 500 }, (_, i) => i + 1), load, batchKey());
    assert.equal(await app.balance(load), 500);
    t.diagnostic('HTTP local com transporte simulado, 1/10/100/500: ' +
        [one, ten, hundreds, fiveHundred].map((sample) => sample.ms.toFixed(1) + ' ms').join(', '));

    // Simula perda da resposta assinada após o débito, inclusive expiração do cache.
    await writeFile(join(app.storage, 'idempotency_cache.json'), '{}');
    const guarded = await app.paid(2, partner, partnerKey);
    assert.equal(guarded.status, 409);
    assert.equal(guarded.body.error, 'BatchOperationAlreadyDebited');
    assert.equal(guarded.body.tx_hash, null);
    assert.equal(await app.balance(partner), 100);
    const expired = await app.paid(2, partner, batchKey(Date.now() - 90000000));
    assert.equal(expired.status, 409);
    assert.equal(expired.body.error, 'BatchRetryWindowExpired');

    const balanceBeforeRace = await app.balance(commercial);
    const context = { lote_operation: 'concurrency-fixture', lote_expires_at: Math.floor(Date.now() / 1000) + 3600 };
    const race = await Promise.all(Array.from({ length: 6 }, () => app.concurrentDebit(commercial, context)));
    assert.equal(race.filter((res) => res.valid).length, 1);
    assert.equal(race.filter((res) => res.code === 409).length, 5);
    assert.equal(await app.balance(commercial), balanceBeforeRace - 2);

    // Simula armazenamento de cota ilegível. A rota precisa falhar antes de abrir dados.
    await writeFile(join(app.storage, 'cnpj_preview_rates.json'), '{');
    assert.equal((await app.preview(cnpjFor(1))).status, 503);
});

test('benchmark pareado da API com fixtures e a mesma sequência de 100 consultas', {
    skip: !process.env.GRID402_LOTE_BASELINE_ROOT, timeout: 120000
}, async (t) => {
    const numbers = Array.from({ length: 100 }, (_, i) => i + 1);
    const baseline = await startServer(t, process.env.GRID402_LOTE_BASELINE_ROOT);
    const updated = await startServer(t);
    const before = await volume(baseline, numbers, baseline.passes.partner, batchKey());
    const after = await volume(updated, numbers, updated.passes.partner, batchKey());
    t.diagnostic('100 consultas com 3 workers. Antes: ' + before.ms.toFixed(1) + ' ms. Depois: ' + after.ms.toFixed(1) + ' ms.');
});
