const assert = require('node:assert/strict');
const { chromium } = require(process.env.ML_PLAYWRIGHT_MODULE || 'playwright');

async function main() {
    const base = new URL(process.env.ML_BROWSER_URL || 'http://127.0.0.1:18636');
    assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a disposable loopback starter.');
    const browser = await chromium.launch({ executablePath: process.env.ML_CHROMIUM_PATH || undefined });
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(() => {
            window.cspViolations = [];
            document.addEventListener('securitypolicyviolation', event => window.cspViolations.push(event.effectiveDirective));
        });

        const first = await page.goto(new URL('/live-demo', base).href);
        const second = await page.reload();
        for (const response of [first, second]) assert.equal(response.status(), 200);
        const policy = second.headers()['content-security-policy'];
        assert.match(policy, /'strict-dynamic'/);
        assert.doesNotMatch(policy, /'unsafe-(?:eval|inline)'/);
        const nonce = policy.match(/'nonce-([^']+)'/)[1];
        assert.ok(!first.headers()['content-security-policy'].includes(nonce));
        assert.match(second.headers()['cache-control'], /no-store/);
        assert.deepEqual(await page.locator('script, style').evaluateAll(nodes => nodes.map(node => node.nonce)), [nonce, nonce, nonce]);

        await page.getByRole('button', { name: 'Increment in the browser' }).click();
        await page.waitForFunction(() => document.querySelector('#browser-count').textContent === '1');
        for (const count of ['1', '2']) {
            const [response] = await Promise.all([
                page.waitForResponse(response => new URL(response.url()).pathname === '/_live' && response.request().method() === 'POST'),
                page.getByRole('button', { name: 'Increment on the server' }).click(),
            ]);
            assert.equal(response.status(), 200, await response.text());
            await page.waitForFunction(value => document.querySelector('#server-count').textContent === value, count);
        }
        const denied = await page.request.post(new URL('/_live', base).href, { data: {} });
        assert.equal(denied.status(), 419);
        assert.deepEqual(await page.evaluate(() => window.cspViolations), []);
        assert.deepEqual(errors, []);
        console.log('Live CSP smoke passed: fresh nonces, browser state, two real server round trips, and CSRF enforcement.');
    } finally {
        await browser.close();
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
