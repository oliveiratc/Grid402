const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { setImmediate: flush } = require('node:timers/promises');
const { runInNewContext } = require('node:vm');

function firstRowCells(html) {
    const row = html.match(/<tr>([\s\S]*?)<\/tr>/)?.[1] ?? '';
    return Array.from(row.matchAll(/<td\b[^>]*>([\s\S]*?)<\/td>/g),
        ([, cell]) => cell.replace(/<[^>]+>/g, '').trim());
}

async function check() {
    const { html, comparison } = JSON.parse(readFileSync(0, 'utf8'));
    const initial = html.match(/<tbody id="tvsy-tbody">([\s\S]*?)<\/tbody>/)?.[1];
    assert.ok(initial, 'Tabela do comparativo no HTML inicial');
    const before = firstRowCells(initial);
    assert.equal(before[0], 'Registros pagos (legado)');

    let rendered;
    const tbody = { set innerHTML(value) { rendered = value; } };
    const asset = readFileSync(join(__dirname, '../../public_html/assets/js/admin_cockpit.js'), 'utf8');
    runInNewContext(asset, {
        document: {
            addEventListener() {},
            getElementById: (id) => id === 'tvsy-tbody' ? tbody : null,
            querySelectorAll: () => [],
        },
        window: { addEventListener() {}, location: { hash: '' } },
        setTimeout() {},
        fetch: async (url) => ({
            ok: true,
            json: async () => url.startsWith('/admin?api=stats&')
                ? { status: 'success', cockpit_metrics_v1: { today_vs_yesterday: comparison } }
                : {},
        }),
    });
    await flush();
    assert.ok(rendered, 'O polling atualizou a tabela');
    assert.deepEqual(firstRowCells(rendered), before);
}

check().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
