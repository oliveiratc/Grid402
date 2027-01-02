// Set GRID402_TEST_PHP to a PHP CLI path when php is not on PATH.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { dirname, join, resolve } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const publicDir = resolve(__dirname, '../public_html');
const page = readFileSync(join(publicDir, 'lote_cnpj.php'), 'utf8');
const [, pageScript] = page.match(/<script>\s*(\(function \(\) \{[\s\S]*?)\}\)\(\);\s*<\/script>/);
const cnpj = '00000000000191';
const completeSources = ['CEIS', 'CNEP'];

function tableCells(dossier) {
    const elements = new Map();
    const document = {
        getElementById(id) {
            if (!elements.has(id)) elements.set(id, { style: {}, addEventListener() {} });
            return elements.get(id);
        },
        querySelectorAll: () => []
    };
    runInNewContext(pageScript + '\nvalidCnpjs = [dossier.cnpj_raw];\n' +
        'currentMode = "dossier";\nresultsMap.set(dossier.cnpj_raw, { ok: true, payload: dossier });\n' +
        'renderResultsTable();\n})();', { document, dossier, window: {} });
    const html = elements.get('results-tbody').innerHTML;
    return [...html.matchAll(/<td>([^<]*)<\/td>/g)].slice(1, 4).map(match => match[1]);
}

function pdfFields(dossier, fixtureDir) {
    const pdf = execFileSync(process.env.GRID402_TEST_PHP || 'php', [
        '-n', '-d', 'allow_url_fopen=0', '-d', 'disable_functions=curl_init,fsockopen,stream_socket_client',
        '-r', "require 'services/dossier_pdf.php'; echo grid402_dossier_pdf_render(json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR));"
    ], { cwd: fixtureDir, input: JSON.stringify(dossier) });

    assert.match(pdf.toString('ascii', 0, 9), /^%PDF-1\.4/);
    // The PDF renderer emits uncompressed WinAnsi text operators.
    const decoder = new TextDecoder('windows-1252');
    const text = [...pdf.toString('latin1').matchAll(/^\((.*)\) Tj\r?$/gm)].map(([, value]) => {
        const unescaped = value.replace(/\\([0-7]{3}|.)/g, (_, token) =>
            token.length === 3 ? String.fromCharCode(parseInt(token, 8)) : token);
        return decoder.decode(Buffer.from(unescaped, 'latin1')).replace(/\x97/g, '—');
    });
    const read = (label) => {
        const index = text.indexOf(label + ':');
        return index === -1 ? undefined : text[index + 1];
    };
    return {
        situation: read('Situacao Cadastral'),
        simples: read('Simples Nacional'),
        mei: read('MEI (SIMEI)'),
        regimeSummary: read('Regime Resumido'),
        sanctions: read('Status CEIS / CNEP'),
        total: read('Total de Ocorrencias'),
        sources: read('Bases Consultadas')
    };
}

test('tabela e PDF apresentam o mesmo resultado a partir do Dossiê sintético', async (t) => {
    const fixtureDir = mkdtempSync(join(tmpdir(), 'grid402-dossier-presentation-'));
    t.after(() => rmSync(fixtureDir, { recursive: true, force: true }));
    for (const file of ['config.php', 'services/dossier_pdf.php', 'services/oracle_signer.php']) {
        const dest = join(fixtureDir, file);
        mkdirSync(dirname(dest), { recursive: true });
        copyFileSync(join(publicDir, file), dest);
    }

    const cases = [
        {
            name: 'consulta concluída sem ocorrências',
            tax: { opcao_pelo_simples: false, opcao_pelo_mei: false, verificacao: { simples: 'informado', mei: 'informado' } },
            sanctions: { has_sanctions: false, total_sanctions: 0, cadastros_consultados: completeSources, records: [] },
            tableTax: 'MEI: Não · Simples: Não', pdfSimples: 'Não', pdfMei: 'Não',
            status: 'Nada consta nas fontes consultadas', total: '0', sources: 'CEIS, CNEP'
        },
        {
            name: 'possível ocorrência e regime MEI',
            tax: { opcao_pelo_simples: true, opcao_pelo_mei: true, verificacao: { simples: 'informado', mei: 'informado' } },
            sanctions: { has_sanctions: true, total_sanctions: 1, cadastros_consultados: completeSources, records: [{ cadastro: 'CEIS' }] },
            tableTax: 'MEI: Sim · Simples: Sim', pdfSimples: 'Sim', pdfMei: 'Sim',
            status: 'Possível ocorrência (1)', total: '1', sources: 'CEIS, CNEP'
        },
        {
            name: 'dados ausentes',
            tableTax: 'MEI: Não informado · Simples: Não informado', pdfSimples: 'Não informado', pdfMei: 'Não informado',
            status: 'Não verificado', total: '—', situation: ''
        },
        {
            name: 'fonte indisponível e só um campo de tributos preenchido',
            tax: { opcao_pelo_simples: false, regime_resumido: 'NAO_OPTANTE', verificacao: { simples: 'informado', mei: 'nao_informado' } },
            sanctions: { error: 'UpstreamUnavailable', failed_registry: 'CNEP', has_sanctions: false, total_sanctions: 0, cadastros_consultados: ['CEIS'] },
            tableTax: 'MEI: Não informado · Simples: Não', pdfSimples: 'Não', pdfMei: 'Não informado',
            status: 'Indisponível', total: '—', sources: 'CEIS'
        },
        {
            name: 'zero ocorrências com apenas uma base consultada',
            sanctions: { has_sanctions: false, total_sanctions: 0, cadastros_consultados: ['CEIS'] },
            tableTax: 'MEI: Não informado · Simples: Não informado', pdfSimples: 'Não informado', pdfMei: 'Não informado',
            status: 'Não verificado', total: '—', sources: 'CEIS'
        },
        {
            name: 'ocorrência indicada sem quantidade informada',
            sanctions: { has_sanctions: true },
            tableTax: 'MEI: Não informado · Simples: Não informado', pdfSimples: 'Não informado', pdfMei: 'Não informado',
            status: 'Possível ocorrência', total: '—'
        }
    ];

    for (const entry of cases) {
        await t.test(entry.name, () => {
            const situation = entry.situation ?? 'ATIVA';
            const dossier = {
                cnpj_raw: cnpj,
                company: { razao_social: 'Empresa sintética', situacao_cadastral: situation },
                verdict: { status: 'FLAGGED', score: 70 },
                tax_regime: entry.tax,
                sanctions: entry.sanctions
            };
            assert.deepEqual(tableCells(dossier), [situation || '—', entry.tableTax, entry.status]);
            assert.deepEqual(pdfFields(dossier, fixtureDir), {
                situation: situation || '—', simples: entry.pdfSimples, mei: entry.pdfMei,
                regimeSummary: undefined, sanctions: entry.status, total: entry.total, sources: entry.sources
            });
        });
    }
});

test('origem de Simples e MEI preservada do provedor até a tabela e o PDF', async (t) => {
    const root = mkdtempSync(join(tmpdir(), 'grid402-dossier-tax-'));
    t.after(() => rmSync(root, { recursive: true, force: true }));

    const explicit = { simples: 'informado', mei: 'informado' };
    const unknown = { simples: 'nao_informado', mei: 'nao_informado' };
    const unavailable = { simples: 'indisponivel', mei: 'indisponivel' };
    const partial = { simples: 'nao_informado', mei: 'informado' };

    function run(name, fixture) {
        const workdir = join(root, name);
        const sources = ['config.php', 'services/cnpj.php', 'services/compliance.php', 'services/cgu_index.php', 'services/mte_lista_suja_index.php',
            'services/tcu_inidoneos.php', 'services/cvm_participants.php', 'services/bcb_proibidos.php',
            'services/dossier.php', 'services/dossier_pdf.php', 'services/oracle_signer.php'];
        for (const file of sources) {
            const dest = join(workdir, file);
            mkdirSync(dirname(dest), { recursive: true });
            copyFileSync(join(publicDir, file), dest);
        }
        const result = execFileSync(process.env.GRID402_TEST_PHP || 'php', [
            '-n', '-d', 'allow_url_fopen=0', '-d', 'disable_functions=curl_init,curl_multi_init,fsockopen,stream_socket_client',
            join(__dirname, 'fixtures/dossier_tax.php')
        ], { cwd: workdir, input: JSON.stringify(fixture), encoding: 'utf8' });
        return { workdir, ...JSON.parse(result) };
    }

    function check(dossier, workdir, verification, flags, labels) {
        assert.equal(dossier.success, true);
        const tax = dossier.tax_regime;
        assert.deepEqual(tax.verificacao, verification);
        assert.deepEqual([tax.opcao_pelo_simples, tax.opcao_pelo_mei], flags);
        const [simples, mei] = labels;
        assert.equal(tableCells(dossier)[1], 'MEI: ' + mei + ' · Simples: ' + simples);
        const pdf = pdfFields(dossier, workdir);
        assert.equal(pdf.simples, simples);
        assert.equal(pdf.mei, mei);
        if (verification.simples !== 'informado' || verification.mei !== 'informado') {
            assert.equal(pdf.regimeSummary, undefined);
        }
    }

    for (const provider of ['brasilapi.com.br', 'minhareceita.org', 'publica.cnpj.ws']) {
        await t.test(provider + ' preserva dois negativos explícitos', () => {
            const payload = provider === 'publica.cnpj.ws' ? { simples: { simples: 'Não', mei: 'N' } }
                : { opcao_pelo_simples: false, opcao_pelo_mei: false };
            const { initial, workdir, saved } = run(provider + '-negative', { provider, payload });
            assert.match(saved.cnpj.source, new RegExp({
                'brasilapi.com.br': 'BrasilAPI', 'minhareceita.org': 'MinhaReceita', 'publica.cnpj.ws': 'CNPJ\\.ws'
            }[provider]));
            check(initial, workdir, explicit, [false, false], ['Não', 'Não']);
        });

        await t.test(provider + ' separa dado ausente ou nulo de MEI confirmado', () => {
            const payload = {
                'brasilapi.com.br': { opcao_pelo_mei: true },
                'minhareceita.org': { opcao_pelo_simples: null, opcao_pelo_mei: true },
                'publica.cnpj.ws': { simples: { simples: null, mei: 'SIM' } }
            }[provider];
            const { initial, workdir } = run(provider + '-partial', { provider, payload });
            check(initial, workdir, partial, [false, true], ['Não informado', 'Sim']);
        });
    }

    for (const service of ['cnpj', 'simples', 'dossier']) {
        await t.test('cache antigo de ' + service + ' mantém booleanos sem presumir origem', () => {
            const { initial, workdir } = run('legacy-' + service, { mode: 'legacy_' + service });
            check(initial, workdir, unknown, [false, false], ['Não informado', 'Não informado']);
        });
    }

    await t.test('cache novo persiste a verificação nos três níveis', () => {
        const { initial, cached, saved, retry_hosts, workdir } = run('new-cache', {
            mode: 'new_cache', payload: { opcao_pelo_mei: true }
        });
        assert.deepEqual(saved.cnpj.verificacao_tributaria, partial);
        assert.deepEqual(saved.simples.verificacao, partial);
        assert.deepEqual(saved.dossier.tax_regime.verificacao, partial);
        check(initial, workdir, partial, [false, true], ['Não informado', 'Sim']);
        check(cached, workdir, partial, [false, true], ['Não informado', 'Sim']);
        assert.equal(cached.cached, true);
        assert.deepEqual(retry_hosts, []);
    });

    await t.test('falha sobre cache vencido aparece como indisponível e permite recuperação', () => {
        const { initial, outage, recovered, stored_during_failure, retry_hosts, workdir } =
            run('recovery', { mode: 'recover' });
        check(initial, workdir, explicit, [false, false], ['Não', 'Não']);
        check(outage, workdir, unavailable, [false, false], ['Indisponível', 'Indisponível']);
        assert.deepEqual(stored_during_failure, [false, false]);
        assert.deepEqual(retry_hosts, ['brasilapi.com.br']);
        check(recovered, workdir, { simples: 'informado', mei: 'nao_informado' },
            [true, false], ['Sim', 'Não informado']);
    });

    await t.test('contingência sandbox não dá origem a negativos legados', () => {
        const { initial, workdir } = run('sandbox', { mode: 'sandbox' });
        check(initial, workdir, unavailable, [false, false], ['Indisponível', 'Indisponível']);
    });

    await t.test('indisponibilidade total sem cache mantém o erro cadastral', () => {
        const { initial } = run('unavailable', { mode: 'unavailable' });
        assert.equal(initial.success, false);
        assert.equal(initial.code, 502);
        assert.equal(initial.error, 'UpstreamError');
        assert.equal(initial.tax_regime, undefined);
    });
});
