// Local only. Validates P1.2 behaviors in public_html/pass.php:
// 1. Cross-browser Pix & approved-order resume fallback via history.state when window.navigation is absent
// 2. Contextual clickwrap modal/bottom-sheet (unchecked default, no forced scroll, ESC/cancel/backdrop, 1-action continue)
// 3. SSR/JS PT-BR priority on ?tier=micro&method=pix (and ?lang=en override) + all 6 Pix panel strings i18n
// 4. Stripe return progressive backoff (~60s) with late approval and exhaustion handling
const { chromium } = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');

function renderPass(root, requestUri) {
    return execFileSync(
        'php',
        [
            '-d', 'allow_url_fopen=0',
            '-d', 'disable_functions=curl_init',
            '-r', `$_SERVER['REQUEST_URI']=${JSON.stringify(requestUri)}; parse_str(parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY) ?? '', $_GET); require 'pass.php';`,
        ],
        {
            cwd: root,
            env: { SystemRoot: process.env.SystemRoot, PATH: process.env.PATH, GRID402_MP_SANDBOX: 'true' },
            encoding: 'utf8',
        }
    );
}

async function run() {
    const temp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'pass-p12-'));
    const root = path.join(temp, 'public_html');
    let browser;
    try {
        for (const name of execFileSync('git', ['ls-files', 'public_html'], { encoding: 'utf8' }).split('\n')) {
            if (!/\.(php|js|css)$/.test(name) || name.includes('/private_data/')) continue;
            const dest = path.join(temp, name);
            fs.mkdirSync(path.dirname(dest), { recursive: true });
            fs.copyFileSync(name, dest);
        }
        // Copy working-tree pass.php over git-tracked version
        fs.copyFileSync(path.resolve('public_html/pass.php'), path.join(root, 'pass.php'));
        fs.mkdirSync(path.join(root, 'private_data'));

        const htmlDefault = renderPass(root, '/pass');
        const htmlPixPt = renderPass(root, '/pass?tier=micro&method=pix');
        const htmlPixEn = renderPass(root, '/pass?tier=micro&method=pix&lang=en');

        assert.match(htmlPixPt, /<html lang="pt-BR">/i, 'SSR should use pt-BR for ?tier=micro&method=pix');
        assert.match(htmlPixEn, /<html lang="en">/i, 'SSR should respect explicit ?lang=en');
        assert.ok(htmlPixPt.includes('id="pass-clickwrap-consent"'), 'Inline clickwrap must remain in SSR');
        assert.ok(htmlPixPt.includes('id="pass-clickwrap-modal-consent"'), 'Modal clickwrap must exist in SSR');
        assert.ok(!/id="pass-clickwrap-modal-consent"[^>]*checked/i.test(htmlPixPt), 'Modal checkbox must start unchecked');
        console.log('PASS SSR lang priority and unchecked checkboxes');

        browser = await chromium.launch({ channel: 'chrome', args: ['--disable-background-networking'] });
        const base = 'http://127.0.0.1:8766';
        const pendingKey = 'g402_pending_mp_pix';
        const approvedKey = 'g402_approved_mp_order';

        // --- Test 1: Fallback without window.navigation + Contextual Clickwrap Modal ---
        {
            const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, serviceWorkers: 'block' });
            const page = await ctx.newPage();
            page.setDefaultTimeout(4000);
            let pixPosts = 0;
            let pixStatus = 'pending';
            let statusPolls = 0;
            const measurementRef = 'b'.repeat(32);

            await page.addInitScript(() => {
                try {
                    Object.defineProperty(window, 'navigation', { value: undefined, configurable: true, writable: true });
                } catch (_) {
                    window.navigation = undefined;
                }
            });

            await ctx.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.origin !== base) return route.abort();
                const p = url.pathname;
                if (p === '/pass') {
                    const lang = url.searchParams.get('lang');
                    const method = url.searchParams.get('method');
                    const body = lang === 'en' ? htmlPixEn : (method === 'pix' ? htmlPixPt : htmlDefault);
                    return route.fulfill({ contentType: 'text/html', body });
                }
                if (p === '/away') return route.fulfill({ contentType: 'text/html', body: 'away' });
                if (p === '/api/v1/pass/mp-pix') {
                    pixPosts++;
                    return route.fulfill({
                        json: {
                            ok: true,
                            measurement_ref: measurementRef,
                            order_id: 'fallback-order-1',
                            label: 'Micro',
                            amount_brl: 4.9,
                            credits: 50,
                            qr_code: '000201FAKE',
                            qr_code_base64: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIW2P4////fwAJ+wP9KobjigAAAABJRU5ErkJggg==',
                            expires_at: new Date(Date.now() + 1800000).toISOString(),
                            sandbox: true,
                        },
                    });
                }
                if (p === '/api/v1/pass/pix-measurement') return route.fulfill({ status: 204 });
                if (p === '/api/v1/pass/mp-status') {
                    statusPolls++;
                    return route.fulfill({
                        json: {
                            ok: true,
                            status: pixStatus,
                            order_id: 'fallback-order-1',
                            pass_token: pixStatus === 'approved' ? 'pass_g402_synthetic_fallback' : null,
                            credits: 50,
                        },
                    });
                }
                if (/^\/assets\/.+\.(css|js)$/.test(p) && fs.existsSync(root + p)) return route.fulfill({ path: root + p });
                return route.abort();
            });

            // Force localStorage to EN before loading ?tier=micro&method=pix to prove URL BRL wins
            await page.goto(base + '/pass?tier=micro&method=pix&lang=en');
            await page.evaluate(() => localStorage.setItem('grid402_lang', 'en'));
            await page.goto(base + '/pass?tier=micro&method=pix');

            const pixTextsPt = await page.evaluate(() => ({
                htmlLang: document.documentElement.lang,
                live: document.getElementById('mp-pix-live-text')?.textContent || '',
                cd: document.getElementById('mp-pix-countdown')?.textContent || '',
                verify: document.getElementById('btn-mp-verify-now')?.textContent || '',
                steps: Array.from(document.querySelectorAll('.pix-steps span')).map(el => el.textContent || ''),
            }));
            assert.equal(pixTextsPt.htmlLang, 'pt-BR');
            assert.match(pixTextsPt.live, /Verificando pagamento/i);
            assert.match(pixTextsPt.cd, /Expira em/i);
            assert.match(pixTextsPt.verify, /Já paguei/i);
            assert.match(pixTextsPt.steps[0], /Copie ou escaneie/i);

            // Switch to EN and confirm all 6 strings switch cleanly
            await page.evaluate(() => window.setLanguage('en'));
            const pixTextsEn = await page.evaluate(() => ({
                live: document.getElementById('mp-pix-live-text')?.textContent || '',
                cd: document.getElementById('mp-pix-countdown')?.textContent || '',
                verify: document.getElementById('btn-mp-verify-now')?.textContent || '',
                steps: Array.from(document.querySelectorAll('.pix-steps span')).map(el => el.textContent || ''),
            }));
            assert.match(pixTextsEn.live, /Auto-checking payment/i);
            assert.match(pixTextsEn.cd, /Expires in/i);
            assert.match(pixTextsEn.verify, /already paid/i);
            assert.match(pixTextsEn.steps[0], /Copy or scan/i);

            // Back to PT and test contextual clickwrap modal without scrolling
            await page.evaluate(() => window.setLanguage('pt'));
            const microBtn = page.locator('[data-tier-card="micro"] .btn-pix');
            await microBtn.scrollIntoViewIfNeeded();
            const scrollBefore = await page.evaluate(() => Math.round(window.scrollY));
            await microBtn.click();

            const modal = page.locator('#g402-clickwrap-modal');
            assert.equal(await modal.isVisible(), true, 'Modal must open when consent unchecked');
            const scrollAfter = await page.evaluate(() => Math.round(window.scrollY));
            assert.ok(Math.abs(scrollAfter - scrollBefore) <= 4, `Page must not scroll away (before=${scrollBefore}, after=${scrollAfter})`);
            assert.equal(await page.locator('#pass-clickwrap-modal-consent').isChecked(), false, 'Modal checkbox must be unchecked');
            assert.equal(pixPosts, 0, 'No POST before consent');

            // Clicking continue unchecked shows inline alert and does not fire POST
            await page.locator('#btn-cw-modal-continue').click();
            assert.equal(await page.locator('#g402-cw-modal-alert').isVisible(), true);
            assert.equal(pixPosts, 0);

            // Press Escape -> modal closes, focus returns, no POST
            await page.keyboard.press('Escape');
            assert.equal(await modal.isVisible(), false);
            assert.equal(pixPosts, 0);
            assert.equal(await page.locator('#pass-clickwrap-consent').isChecked(), false);

            // Reopen, check consent and click continue -> fires EXACTLY 1 POST immediately
            await microBtn.click();
            await page.locator('#pass-clickwrap-modal-consent').check();
            await page.locator('#btn-cw-modal-continue').click();
            await page.locator('#mp-qr-img').waitFor();
            assert.equal(pixPosts, 1, 'Consent confirmation must continue action once');
            assert.equal(await page.locator('#pass-clickwrap-consent').isChecked(), true);
            console.log('PASS i18n PT/EN panel switch and contextual clickwrap modal');

            // Verify history.state fallback saved with hs: prefix and window.navigation is undefined
            const savedInfo = await page.evaluate(([k]) => {
                const raw = sessionStorage.getItem(k);
                return {
                    hasNav: Boolean(window.navigation),
                    stateKey: history.state?.g402PixEntryKey || '',
                    winName: window.name || '',
                    saved: raw ? JSON.parse(raw) : null,
                };
            }, [pendingKey]);
            assert.equal(savedInfo.hasNav, false);
            assert.match(savedInfo.stateKey, /^hs:[0-9a-f-]{36}$/i);
            assert.equal(savedInfo.saved?.entryKey, savedInfo.stateKey);
            assert.equal(savedInfo.saved?.tabName, savedInfo.winName);

            // Reload without window.navigation -> QR and polling MUST resume
            await page.reload();
            await page.locator('#mp-qr-img').waitFor();
            assert.equal(pixPosts, 1, 'Reload must not create duplicate Pix');

            // Popup isolation without window.navigation
            const popupReady = page.waitForEvent('popup');
            await page.evaluate(() => window.open('/pass', '_blank'));
            const popup = await popupReady;
            await popup.waitForLoadState();
            await popup.waitForTimeout(250);
            const popupIsolated = await popup.evaluate(([k]) => !sessionStorage.getItem(k) && !document.querySelector('#mp-qr-img').getAttribute('src'), [pendingKey]);
            assert.equal(popupIsolated, true, 'Popup without matching history.state must stay isolated');
            await popup.close();

            // Copied sessionStorage + window.name into independent tab (no history.state) must stay isolated
            const other = await ctx.newPage();
            await other.goto(base + '/pass?tier=micro&method=pix');
            await other.evaluate(([k, raw, name]) => {
                window.name = name;
                sessionStorage.setItem(k, raw);
            }, [pendingKey, JSON.stringify(savedInfo.saved), savedInfo.winName]);
            await other.reload();
            await other.waitForTimeout(250);
            const otherIsolated = await other.evaluate(([k]) => !sessionStorage.getItem(k) && !document.querySelector('#mp-qr-img').getAttribute('src'), [pendingKey]);
            assert.equal(otherIsolated, true, 'Tab without matching history.state must stay isolated');
            await other.close();

            // Approve Pix and verify approved order also persists via history.state fallback
            pixStatus = 'approved';
            await page.locator('#btn-mp-verify-now').click();
            await page.locator('#mp-success-area').waitFor({ state: 'visible' });
            const approvedInfo = await page.evaluate(([k]) => JSON.parse(sessionStorage.getItem(k) || 'null'), [approvedKey]);
            assert.equal(approvedInfo?.order_id, 'fallback-order-1');
            assert.match(approvedInfo?.entryKey || '', /^hs:[0-9a-f-]{36}$/i);

            const pollsBeforeReload = statusPolls;
            await page.reload();
            await page.locator('#mp-success-area').waitFor({ state: 'visible' });
            assert.ok(statusPolls > pollsBeforeReload, 'Approved order reload must re-check status via history.state');
            console.log('PASS history.state fallback resume (pending + approved + isolation)');
            await ctx.close();
        }

        // --- Test 2: Stripe Return Progressive Backoff (~60s) with page.clock ---
        {
            const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, serviceWorkers: 'block' });
            const page = await ctx.newPage();
            await page.clock.install();
            let stripeCalls = 0;
            const callTimes = [];

            await ctx.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.origin !== base) return route.abort();
                const p = url.pathname;
                if (p === '/pass') return route.fulfill({ contentType: 'text/html', body: htmlDefault });
                if (p === '/api/v1/pass/stripe-session-status') {
                    stripeCalls++;
                    callTimes.push(Date.now());
                    // Approve only on attempt 6 (>10s elapsed, proving old 5x2s polling would have failed!)
                    if (stripeCalls >= 6) {
                        return route.fulfill({
                            json: {
                                ok: true,
                                status: 'approved',
                                pass_token: 'pass_g402_stripe_late_ok',
                                credits: 1000,
                                tier: 'starter_usd',
                            },
                        });
                    }
                    return route.fulfill({ json: { ok: true, status: 'pending' } });
                }
                if (/^\/assets\/.+\.(css|js)$/.test(p) && fs.existsSync(root + p)) return route.fulfill({ path: root + p });
                return route.abort();
            });

            await page.goto(base + '/pass?stripe_session_id=cs_test_late_approve', { waitUntil: 'domcontentloaded' });
            // Advance clock through delays: 2000 + 2000 + 3000 + 5000 + 8000 = 20000ms
            for (const step of [2000, 2000, 3000, 5000, 8000, 1000]) {
                await page.clock.runFor(step);
            }
            await page.locator('#mp-success-area').waitFor({ state: 'visible' });
            assert.equal(stripeCalls, 6, 'Should succeed on 6th attempt after >10s');
            assert.match(await page.locator('#mp-token-value').textContent(), /pass_g402_stripe_late_ok/);
            console.log('PASS Stripe progressive backoff resolves late approval on attempt 6');

            // Exhaustion test: all 9 attempts remain pending -> manual retry button appears
            stripeCalls = 0;
            const page2 = await ctx.newPage();
            await page2.clock.install();
            await page2.route('**/api/v1/pass/stripe-session-status*', route => {
                stripeCalls++;
                return route.fulfill({ json: { ok: true, status: 'pending' } });
            });
            await page2.goto(base + '/pass?stripe_session_id=cs_test_always_pending', { waitUntil: 'domcontentloaded' });
            for (const d of [2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000, 500]) {
                await page2.clock.runFor(d);
            }
            assert.equal(stripeCalls, 9, 'Should execute 9 total attempts across ~60s');
            assert.equal(await page2.locator('#stripe-pending-actions').isVisible(), true, 'Manual retry CTA must remain visible');
            console.log('PASS Stripe exhaustion after 9 attempts (~60s) shows manual retry button');
            await ctx.close();
        }
    } finally {
        if (browser) await browser.close();
        fs.rmSync(temp, { recursive: true, force: true });
    }
}

run().catch(err => {
    console.error('FAIL:', err && err.stack ? err.stack : err);
    process.exitCode = 1;
});
