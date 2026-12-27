// Runs the page's own script with local DOM and fetch fixtures. No HTTP traffic.
const assert = require('node:assert/strict');
const { webcrypto } = require('node:crypto');
const { performance } = require('node:perf_hooks');
const { readFileSync } = require('node:fs');
const { setImmediate: flush } = require('node:timers/promises');
const { runInNewContext } = require('node:vm');
const { test } = require('node:test');

const page = readFileSync(require('node:path').join(__dirname, '../public_html/lote_cnpj.php'), 'utf8');
const script = page.match(/<script>\s*(\(function \(\) \{[\s\S]*?)\}\)\(\);\s*<\/script>/)[1];
const cnpjs = ['00000000000191', '11111111000111', '22222222000122', '33333333000133'];
const success = { company: { razao_social: 'Empresa sintética', situacao_cadastral: 'ATIVA' } };

function fixture({ fetchFixture, withPass = true } = {}) {
    const calls = [];
    const elements = new Map();
    const element = (id) => {
        if (!elements.has(id)) {
            elements.set(id, {
                style: {},
                handlers: {},
                addEventListener(event, handler) { this.handlers[event] = handler; }
            });
        }
        return elements.get(id);
    };
    const hooks = {};
    const location = { reload() { assert.fail('recarregou a página'); } };
    runInNewContext(script + '\nObject.assign(hooks, {\n' +
        '    start(cnpjs, mode = "dossier") { validCnpjs = cnpjs; currentMode = mode; return processQueue(cnpjs); },\n' +
        '    refreshBalance, exportCsv, resultsMap\n' +
        '});\n})();', {
        hooks,
        location,
        crypto: webcrypto,
        requestAnimationFrame: setImmediate,
        AbortSignal,
        Blob,
        URL: { createObjectURL(blob) { hooks.csv = blob; return 'blob:fixture'; }, revokeObjectURL() {} },
        setTimeout: setImmediate,
        window: { location },
        document: {
            getElementById: element, querySelectorAll: () => [], body: { appendChild() {} },
            createElement: () => ({ click() {}, remove() {} })
        },
        fetch(url, options) {
            if (fetchFixture) return fetchFixture(url, options);
            if (url === '/api/v1/pass/balance') {
                assert.equal(options.headers['X-Payment'], 'fixture-pass');
                return Promise.resolve(Response.json({ ok: true, credits_remaining: 0 }));
            }
            assert.match(url, /^\/api\/v1\/dossier\?cnpj=\d{14}$/);
            assert.equal(options.headers['X-Payment'], 'fixture-pass');
            return new Promise((resolve, reject) => calls.push({ url, options, resolve, reject }));
        }
    });
    if (withPass) element('lote-pass-token').value = 'fixture-pass';
    return { calls, element, hooks, ...hooks };
}

function ok(replay = false) {
    return Response.json({ ...success, _billing: { payment_source: 'pass', credits_debited: 10 } }, {
        headers: { 'X-Idempotent-Replay': String(replay), 'X-Pass-Credits-Debited': replay ? '0' : '10' }
    });
}

const timeout = () => new DOMException('Timeout da fixture', 'TimeoutError');

for (const status of [402, 429]) {
    for (const [bodyName, payload] of [
        ['JSON', { message: 'Mensagem da fixture' }],
        ['corpo vazio', null],
        ['HTML', '<html>Resposta do gateway</html>']
    ]) {
        test('HTTP ' + status + ' com ' + bodyName + ' pausa ao receber os cabeçalhos', async () => {
            const { calls, element, start, resultsMap } = fixture();
            const batch = start(cnpjs);
            assert.equal(calls.length, 3);

            // Hold the body open while the other workers finish.
            const { readable, writable } = new TransformStream();
            const response = new Response(readable, { status });
            calls[0].resolve(response);
            await flush();
            calls[1].resolve(ok());
            calls[2].reject(timeout());
            await flush();

            assert.equal(calls.length, 3, 'um worker iniciou outro item durante a leitura do corpo');
            assert.equal(resultsMap.get(cnpjs[1]).ok, true);
            assert.equal(resultsMap.get(cnpjs[2]).status, 0);
            assert.equal(resultsMap.has(cnpjs[3]), false);

            const writer = writable.getWriter();
            if (payload !== null) {
                const body = typeof payload === 'string' ? payload : JSON.stringify(payload);
                await writer.write(new TextEncoder().encode(body));
            }
            await writer.close();
            await batch;

            assert.equal(calls.length, 3);
            assert.equal(resultsMap.get(cnpjs[0]).status, status);
            assert.match(resultsMap.get(cnpjs[0]).error, status === 402 ? /Saldo insuficiente/ : /Limite de consultas/);
            assert.match(element('lote-alert').textContent, /Lote pausado/);
            assert.equal(element('btn-pause-batch').textContent, '▶ Retomar');

            element('btn-pause-batch').handlers.click();
            assert.equal(calls.length, 6);
            for (const [attempt, previous] of [[calls[3], calls[0]], [calls[4], calls[2]]]) {
                assert.equal(attempt.url, previous.url);
                assert.equal(attempt.options.headers['Idempotency-Key'], previous.options.headers['Idempotency-Key']);
                attempt.resolve(ok(true));
            }
            assert.match(calls[5].url, new RegExp(cnpjs[3] + '$'));
            calls[5].resolve(ok());
            await flush();
            assert.equal(element('res-ok-count').textContent, '4');
            assert.equal(element('res-credits-used').textContent, '40 cr');
        });
    }
}

test('sucesso e timeout isolado permitem iniciar o próximo item', async () => {
    const { calls, element, start, resultsMap } = fixture();
    const batch = start(cnpjs);
    assert.equal(calls.length, 3);

    calls[0].reject(timeout());
    await flush();
    assert.equal(calls.length, 4);
    for (const call of calls.slice(1)) call.resolve(ok());
    await batch;

    assert.match(resultsMap.get(cnpjs[0]).error, /não respondeu a tempo/);
    assert.equal(element('res-ok-count').textContent, '3');
    assert.equal(element('btn-pause-batch').style.display, 'none');
});

test('o CSV aceita o controle numérico e rejeita o CNPJ alfanumérico', () => {
    const { element } = fixture();
    const input = element('cnpj-list-input');
    input.handlers.input({ target: { value: '00.000.000/0001-91\n12.ABC.345/01DE-35' } });
    assert.equal(element('stat-valid').textContent, '1');
    assert.equal(element('stat-invalid').textContent, '1');
});


test('prévia sem passe usa os três primeiros únicos e repete só a indisponível', async () => {
    const requests = [];
    const { element } = fixture({ withPass: false, async fetchFixture(url, options) {
        assert.equal(url, '/api/v1/tools/cnpj-preview');
        assert.equal(options.credentials, 'omit');
        assert.equal(options.headers['X-Payment'], undefined);
        const { cnpj } = JSON.parse(options.body);
        requests.push(cnpj);
        if (cnpj === '33000167000101' && requests.length < 4) throw timeout();
        return Response.json({
            cnpj: cnpj.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5'),
            razao_social: 'Empresa & Cia.', situacao_cadastral: 'ATIVA'
        });
    } });
    element('cnpj-list-input').handlers.input({ target: {
        value: '00.000.000/0001-91;00000000000191\n33.000.167/0001-01\n00.000.000/0000-00\n60.701.190/0001-04\n11.222.333/0001-81'
    } });
    assert.equal(element('stat-dups').textContent, '1');
    assert.equal(element('stat-invalid').textContent, '1');
    await element('btn-free-preview').handlers.click();
    assert.match(element('preview-tbody').innerHTML, /temporariamente indisponível/);
    await element('btn-free-preview').handlers.click();
    assert.deepEqual(requests, ['00000000000191', '33000167000101', '60701190000104', '33000167000101']);
    assert.equal(element('preview-tbody').innerHTML.match(/Empresa &amp; Cia\./g).length, 3);
    assert.doesNotMatch(element('preview-tbody').innerHTML, /LOCKED|indisponível/);
});

for (const size of [1, 10, 100, 500]) {
    test('lote de ' + size + ' com confirmação financeira do backend', async (t) => {
        let paidRequests = 0;
        let inflight = 0;
        let maxInflight = 0;
        let releaseFirst;
        const firstGate = size > 1 ? new Promise((resolve) => { releaseFirst = resolve; }) : null;
        const identifiers = Array.from({ length: size }, (_, i) => String(i).padStart(14, '0'));
        const order = [];
        const { element, start } = fixture({ async fetchFixture(url, options) {
            assert.equal(options.headers['X-Payment'], 'fixture-pass');
            if (url === '/api/v1/pass/balance') {
                assert.equal(inflight, 0);
                return Response.json({ ok: true, credits_remaining: 0 });
            }
            const n = Number(url.split('=')[1]);
            const snapshot = size * 2 - ++paidRequests * 2;
            maxInflight = Math.max(maxInflight, ++inflight);
            // Sincronização determinística (sem timers): o item 0 aguarda a conclusão do item 1.
            if (size > 1 && n === 0) {
                await firstGate;
            } else {
                await flush();
            }
            inflight--;
            order.push(n);
            if (size > 1 && n === 1 && releaseFirst) {
                releaseFirst();
                releaseFirst = null;
            }
            return Response.json({ success: true, _billing: { payment_source: 'pass', credits_debited: 2 } }, {
                headers: { 'X-Idempotent-Replay': 'false', 'X-Grid402-Credits-Remaining': String(snapshot) }
            });
        } });
        const begin = performance.now();
        await start(identifiers, 'cnpj');
        t.diagnostic((performance.now() - begin).toFixed(1) + ' ms (fornecedor simulado)');
        assert.equal(maxInflight, Math.min(size, 3));
        assert.equal(order.length, size);
        if (size > 1) assert.notEqual(order[0], 0);
        assert.equal(element('res-ok-count').textContent, String(size));
        assert.equal(element('res-err-count').textContent, '0');
        assert.equal(element('res-credits-used').textContent, size * 2 + ' cr');
        assert.equal(element('res-credits-left').textContent, '0 cr');
    });
}

test('a leitura manual antiga não sobrescreve o saldo conciliado nem atribui ao lote outro consumo', async () => {
    let finishOldBalance;
    let reads = 0;
    const { start, refreshBalance, element } = fixture({ async fetchFixture(url) {
        if (url === '/api/v1/pass/balance') {
            if (++reads === 1) return new Promise((resolve) => { finishOldBalance = resolve; });
            return Response.json({ ok: true, credits_remaining: 7 });
        }
        return Response.json({ success: true, _billing: { payment_source: 'pass', credits_debited: 2 } }, {
            headers: { 'X-Idempotent-Replay': 'false', 'X-Grid402-Credits-Remaining': '10' }
        });
    } });
    const old = refreshBalance();
    await start([cnpjs[0]], 'cnpj');
    finishOldBalance(Response.json({ ok: true, credits_remaining: 12 }));
    await old;
    assert.equal(element('res-credits-left').textContent, '7 cr');
    assert.equal(element('res-credits-used').textContent, '2 cr');
});

test('uma pausa manual mantém a operação e concilia o saldo antes da retomada', async () => {
    const { calls, start, element } = fixture();
    const batch = start(cnpjs);
    element('btn-pause-batch').handlers.click();
    for (const call of calls) call.resolve(ok());
    await batch;
    assert.equal(calls.length, 3);
    assert.equal(element('res-credits-used').textContent, '30 cr');
    element('btn-pause-batch').handlers.click();
    assert.equal(calls.length, 4);
    assert.equal(calls[3].options.headers['Idempotency-Key'], calls[0].options.headers['Idempotency-Key']);
    calls[3].resolve(ok());
    await flush();
    assert.equal(element('res-credits-used').textContent, '40 cr');
});

test('retry recupera o débito original após perda da resposta e exporta o CSV real', async () => {
    let attempts = 0;
    const { element, start, exportCsv, hooks } = fixture({ async fetchFixture(url) {
        if (url === '/api/v1/pass/balance') return Response.json({ ok: true, credits_remaining: 0 });
        if (++attempts === 1) throw timeout();
        return Response.json({
            razao_social: '  =Empresa; "São José"', nome_fantasia: '@Nome',
            cnae_fiscal_descricao: 'Produção', situacao_cadastral: 'ATIVA',
            endereco: { municipio: 'São José', uf: 'SC' },
            _billing: { payment_source: 'pass', credits_debited: 2 }
        }, { headers: { 'X-Idempotent-Replay': 'true', 'X-Pass-Credits-Debited': '0' } });
    } });
    await start([cnpjs[0]], 'cnpj');
    await element('btn-retry-failed').handlers.click();
    await flush();
    assert.equal(element('res-credits-used').textContent, '2 cr');
    exportCsv();
    const bytes = Buffer.from(await hooks.csv.arrayBuffer());
    assert.deepEqual([...bytes.subarray(0, 3)], [0xEF, 0xBB, 0xBF]);
    assert.ok(bytes.toString().includes(
        "\"00.000.000/0001-91\";\"'  =Empresa; \"\"São José\"\"\";\"'@Nome\";\"ATIVA\";\"Produção\";\"SC\";\"São José\""
    ));
});
