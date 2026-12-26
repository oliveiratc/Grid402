// Local only. Requires playwright-core, PHP CLI and Chrome. No live HTTP traffic.
const { chromium } = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');

async function run() {
    const temp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'pix-fixture-'));
    const root = path.join(temp, 'public_html');
    let browser;
    try {
        for (const name of execFileSync('git', ['ls-files', 'public_html'], {encoding:'utf8'}).split('\n')) {
            if (!/\.(php|js|css)$/.test(name) || name.includes('/private_data/')) continue;
            const dest = path.join(temp, name);
            fs.mkdirSync(path.dirname(dest), {recursive:true});
            fs.copyFileSync(name, dest);
        }
        fs.mkdirSync(path.join(root, 'private_data'));
        const html = execFileSync('php', ['-d','allow_url_fopen=0','-d','disable_functions=curl_init',
            '-r', "$_SERVER['REQUEST_URI']='/pass'; require 'pass.php';"],
            {cwd:root, env:{SystemRoot:process.env.SystemRoot, PATH:process.env.PATH, GRID402_MP_SANDBOX:'true'}, encoding:'utf8'});
        browser = await chromium.launch({channel:'chrome',args:['--disable-background-networking']});
        const context = await browser.newContext({viewport:{width:360,height:740}, isMobile:true, serviceWorkers:'block'});
        const page = await context.newPage();
        page.setDefaultTimeout(3500);
        const base = 'http://127.0.0.1:8765';
        let posts = 0, polls = 0, foreignPolls = 0, visibilityAttempts = 0, status = 'pending';
        const events = [], analytics = [], messages = [];
        page.on('console', msg => messages.push(msg.text()));
        page.on('pageerror', error => messages.push(error.message));
        await page.exposeFunction('auditEvent', (name, fields) => analytics.push([name,fields]));
        await page.exposeFunction('recordVisible', fields => events.push(fields));
        await page.addInitScript(() => {
            window.addEventListener('DOMContentLoaded', () => {
                window.grid402Track = (name, fields) => {
                    window.auditEvent(name,fields);
                    if (name === 'pix_qr_visible') window.recordVisible(fields);
                };
                window.grid402TrackPurchase = fields => window.auditEvent('purchase', fields);
                window.umami = {track:window.grid402Track};
            });
        });
        const measurementRef = 'a'.repeat(32);
        const fixture = {ok:true, measurement_ref:measurementRef, order_id:'synthetic-order-only', label:'Simulado',amount_brl:12, credits:400,
            email:'fixture@example.invalid', payer:'Synthetic Payer',
            qr_code:'FAKE', qr_code_base64:'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIW2P4////fwAJ+wP9KobjigAAAABJRU5ErkJggg=='};
        const key = 'g402_pending_mp_pix';
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.origin !== base) return route.abort();
            const p = url.pathname;
            if (p === '/pass') return route.fulfill({contentType:'text/html',body:html});
            if (p === '/away') return route.fulfill({contentType:'text/html',body:'away'});
            if (p === '/api/v1/pass/mp-pix') {
                posts++;
                fixture.expires_at = new Date(Date.now()+1800000).toISOString();
                return route.fulfill({json:fixture});
            }
            if (p === '/api/v1/pass/pix-measurement') {
                assert.equal(url.search, '');
                assert.equal(route.request().method(), 'POST');
                assert.deepEqual(route.request().postDataJSON(), {event:'pix_qr_visible', measurement_ref:measurementRef});
                visibilityAttempts++;
                return route.fulfill({status:visibilityAttempts === 1 ? 503 : 204});
            }
            if (p === '/api/v1/pass/mp-status') {
                if (route.request().frame().page() !== page) foreignPolls++;
                polls++;
                assert.ok(url.searchParams.get('order_id') === fixture.order_id, 'unexpected status lookup');
                return route.fulfill({json:{ok:true,status,order_id:fixture.order_id,pass_token:status==='approved'?'synthetic-pass-only':null,credits:400}});
            }
            if (/^\/assets\/.+\.(css|js)$/.test(p) && fs.existsSync(root+p)) return route.fulfill({path:root+p});
            return route.abort();
        });
        await page.goto(base+'/pass');
        await page.locator('#pass-clickwrap-consent').check({force:true});
        await page.locator('[data-tier-card="starter"] .btn-pix').click();
        const qr = page.locator('#mp-qr-img');
        await qr.waitFor();
        await qr.scrollIntoViewIfNeeded();
        await page.waitForTimeout(950);
        assert.equal(visibilityAttempts, 1, 'first delivery reached server but failed');
        await page.reload();
        await page.waitForFunction(k=>JSON.parse(sessionStorage.getItem(k))?.measurementSent === true,key);
        assert.equal(visibilityAttempts, 2, 'reload resent the observation');
        assert.equal(events.length, 1);
        console.log('PASS initial pending fixture and retry after reload');
        const original = await page.evaluate(k=>sessionStorage.getItem(k),key);
        async function assertIsolated(tab) {
            await tab.waitForLoadState();
            await tab.waitForTimeout(300);
            assert.ok(await tab.evaluate(k=>!sessionStorage.getItem(k) &&
                !document.querySelector('#mp-qr-img').getAttribute('src') &&
                !document.querySelector('#mp-pix-code').value, key), 'foreign Pix restored');
            assert.equal(foreignPolls,0);
        }
        const popupReady = page.waitForEvent('popup');
        await page.evaluate(()=>{ window.open('/pass','_blank'); });
        const popup = await popupReady;
        await assertIsolated(popup);
        await popup.close();
        const other = await context.newPage();
        await other.goto(base+'/pass');
        assert.ok(await other.evaluate(k=>!sessionStorage.getItem(k) && !localStorage.getItem(k), key));
        assert.equal(await other.locator('#mp-qr-img').isVisible(),false);
        await other.evaluate(([k,v])=>sessionStorage.setItem(k,v),[key,original]);
        await other.reload();
        await assertIsolated(other);
        // Simulate a cloned history key without the original window marker.
        await other.evaluate(([k,v])=>{
            sessionStorage.setItem(k,JSON.stringify({...JSON.parse(v),entryKey:navigation.currentEntry.key}));
        },[key,original]);
        await other.reload();
        await assertIsolated(other);
        // A copied name alone must not allow a different history entry to resume.
        await other.evaluate(([k,v])=>{
            window.name = JSON.parse(v).tabName;
            sessionStorage.setItem(k,v);
        },[key,original]);
        await other.reload();
        await assertIsolated(other);
        await other.close();
        console.log('PASS independent tab, inherited popup and copied session without opener');
        // Advance the snapshot beyond the 20-minute reuse window, retaining its original 30-minute TTL.
        const expiry = await page.evaluate(k=>{
            const pix = JSON.parse(sessionStorage.getItem(k));
            pix.ts = Date.now() - 25*60000;
            pix.expires_at = new Date(pix.ts + 30*60000).toISOString();
            sessionStorage.setItem(k,JSON.stringify(pix));
            return pix.expires_at;
        },key);
        const creationsBeforeResume = posts;
        assert.equal(creationsBeforeResume,1);
        await page.goto(base+'/away');
        await page.goBack();
        await qr.waitFor();
        assert.equal(posts-creationsBeforeResume,0);
        await page.reload();
        await qr.waitFor();
        assert.ok(await qr.evaluate(img=>img.complete && img.naturalWidth > 0));
        assert.ok((await qr.getAttribute('src')).endsWith(','+fixture.qr_code_base64));
        assert.ok(await page.locator('#mp-pix-code').inputValue() === fixture.qr_code);
        assert.ok(await page.evaluate(([k,id,end])=>{
            const pix = JSON.parse(sessionStorage.getItem(k));
            return pix.order_id===id && pix.expires_at===end && !localStorage.getItem(k)
                && !pix.email && !pix.payer;
        },[key,fixture.order_id,expiry]));
        const [,min,sec] = (await page.locator('#mp-pix-countdown').textContent()).match(/(\d+):(\d+)/);
        assert.ok(Math.abs(Number(min)*60+Number(sec)-(Date.parse(expiry)-Date.now())/1000)<2);
        const copy = page.locator('#btn-mp-copy-pix');
        const box = await copy.boundingBox();
        assert.ok(box.x >= 0 && box.x + box.width <= 360, 'copy button overflows');
        const before = polls;
        await page.waitForTimeout(2200);
        assert.ok(polls > before);
        assert.equal(posts-creationsBeforeResume,0);
        console.log('PASS 25 min elapsed, 5 min remaining, zero creation calls on return/reload');
        assert.equal(events.length,1);
        assert.equal(visibilityAttempts,2,'confirmed delivery stays deduplicated after resume');
        console.log('PASS mobile restore, remaining time, polling and visible once');
        await page.evaluate(()=>{
            Object.defineProperty(navigator,'clipboard',{value:{writeText:()=>Promise.reject()}});
            document.execCommand = () => false;
        });
        await copy.click();
        await page.waitForFunction(()=>/manual/.test(document.querySelector('#mp-verify-feedback').textContent));
        console.log('PASS manual copy instructions');
        const saved = await page.evaluate(k=>sessionStorage.getItem(k),key);
        async function restore(state, changes={}) {
            status = state;
            await page.evaluate(([k,v])=>{
                window.name = JSON.parse(v).tabName;
                sessionStorage.setItem(k,v);
            },[key,JSON.stringify({...JSON.parse(saved),...changes})]);
            await page.reload();
        }
        await restore('pending',{visible:false});
        await qr.waitFor();
        await qr.scrollIntoViewIfNeeded();
        await page.waitForTimeout(1100);
        assert.ok(events.every((fields,i)=>fields.page==='pass' && fields.display===['initial','resume'][i]
            && Object.keys(fields).length===2));
        console.log('PASS first visibility on resume');
        for (const [state,ms] of [['cancelled',60000],['rejected',60000],['expired',60000],['pending',-60000],['pending',1800],['approved',60000],['approved',-60000]]) {
            await restore(state,{expires_at:new Date(Date.now()+ms).toISOString()});
            if (state==='pending' && ms>0) await qr.waitFor();
            await page.waitForFunction(k=>!sessionStorage.getItem(k),key);
            assert.ok(await page.evaluate(([s, ord]) => {
                const baseClean = !document.querySelector('#mp-qr-img').hasAttribute('src')
                    && !document.querySelector('#mp-pix-code').value && !pendingPix && !mpCurrentOrderId;
                if (s !== 'approved') return baseClean && !window.name;
                // Commit 570cf11 intentionally retains window.name for g402_approved_mp_order recovery on reload.
                const approved = JSON.parse(sessionStorage.getItem('g402_approved_mp_order') || 'null');
                return baseClean && approved?.order_id === ord && approved?.tabName === window.name;
            }, [state, fixture.order_id]));
            assert.equal(await qr.isVisible(),false);
            if (state==='approved') assert.ok(await page.locator('#mp-success-area').isVisible());
            else if (state==='expired'||state==='pending') assert.match(await page.locator('#mp-status-pill').textContent(),/expir/i);
            const stopped = polls;
            await page.waitForTimeout(2200);
            assert.equal(polls,stopped);
            console.log('PASS terminal state and polling stopped:',state);
        }
        assert.equal(events.length,2);
        assert.ok(analytics.some(([name])=>name==='purchase'));
        const captured = JSON.stringify([messages,analytics]);
        const {tabName,entryKey} = JSON.parse(original);
        assert.ok(tabName && entryKey);
        for (const value of [tabName,entryKey,fixture.order_id,fixture.email,fixture.payer,fixture.qr_code,fixture.qr_code_base64,measurementRef,'synthetic-pass-only']) {
            assert.ok(!captured.includes(value),'sensitive fixture field in console or analytics');
        }
        console.log('PASS storage/DOM cleanup and console/analytics privacy');
        assert.equal(posts,1);
        console.log('PASS one creation, no duplicate');
    } finally {
        if (browser) await browser.close();
        fs.rmSync(temp,{recursive:true,force:true});
    }
}
run().catch(e=>{console.error(e.message.slice(0,260)); process.exitCode=1});
