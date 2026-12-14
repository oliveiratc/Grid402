// Runs the page's own script with local DOM and fetch fixtures. No HTTP traffic.
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { setImmediate: flush } = require('node:timers/promises');
const { runInNewContext } = require('node:vm');
const { test } = require('node:test');

const page = readFileSync(require('node:path').join(__dirname, '../public_html/lote_cnpj.php'), 'utf8');
const script = page.match(/<script>\s*(\(function \(\) \{[\s\S]*?)\}\)\(\);\s*<\/script>/)[1];
const cnpjs = ['00000000000191', '11111111000111', '22222222000122', '33333333000133'];
const success = { company: { razao_social: 'Empresa sintética', situacao_cadastral: 'ATIVA' } };

function fixture() {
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
        '    start(cnpjs) { validCnpjs = cnpjs; currentMode = "dossier"; return processQueue(cnpjs); },\n' +
        '    resultsMap\n' +
        '});\n})();', {
        hooks,
        location,
        window: { location },
        document: { getElementById: element, querySelectorAll: () => [] },
        fetch(url, options) {
            assert.match(url, /^\/api\/v1\/dossier\?cnpj=\d{14}$/);
            assert.equal(options.headers['X-Payment'], 'fixture-pass');
            return new Promise((resolve, reject) => calls.push({ url, options, resolve, reject }));
        }
    });
    element('lote-pass-token').value = 'fixture-pass';
    return { calls, element, ...hooks };
}

function ok(replay = false) {
    return Response.json(success, {
        headers: replay ? { 'X-Idempotent-Replay': 'true' } : { 'X-Pass-Credits-Debited': '10' }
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
            assert.equal(resultsMap.get(cnpjs[0]).error, payload?.message ?? 'Erro HTTP ' + status);
            assert.match(element('lote-alert').textContent, new RegExp('HTTP ' + status));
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
            assert.equal(element('res-credits-used').textContent, '20 cr');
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

    assert.equal(resultsMap.get(cnpjs[0]).error, 'Erro de conexão');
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
