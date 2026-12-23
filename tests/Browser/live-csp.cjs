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
        await page.getByLabel('Signal gain').press('End');
        await page.waitForFunction(() => document.querySelector('#gain-readout').textContent === '100');
        assert.equal(await page.locator('.signal-bars meter').nth(6).evaluate(meter => meter.value), 100);
        await page.getByLabel('Signal label').fill('Studio feed');
        await page.waitForFunction(() => document.querySelector('.signal-label').textContent === 'Studio feed');
        await page.getByRole('radio', { name: 'B Citrus' }).check();
        await page.waitForFunction(() => document.querySelector('.monitor-citrus .channel')?.textContent === 'CH B');
        await page.getByText('Two-way binding', { exact: false }).first().click();
        assert.equal(await page.locator('details').first().getAttribute('open'), '');

        for (const [name, count] of [['Increment on the server', '1'], ['Burst +5', '6'], ['Reset', '0'], ['Increment on the server', '1']]) {
            const [response] = await Promise.all([
                page.waitForResponse(response => new URL(response.url()).pathname === '/_live' && response.request().method() === 'POST'),
                page.getByRole('button', { name, exact: true }).click(),
            ]);
            assert.equal(response.status(), 200, await response.text());
            await page.waitForFunction(value => document.querySelector('#server-count').textContent === value, count);
        }
        const denied = await page.request.post(new URL('/_live', base).href, { data: {} });
        assert.equal(denied.status(), 419);
        assert.deepEqual(await page.evaluate(() => window.cspViolations), []);
        for (const width of [1440, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `Horizontal overflow at ${width}px`);
            const monitor = await page.locator('.monitor').boundingBox();
            const controls = await page.locator('.controls').boundingBox();
            const server = await page.locator('.server-panel').boundingBox();
            if (width === 1440) assert.ok(monitor.x < controls.x && controls.x < server.x);
            if (width === 320) assert.ok(monitor.y < controls.y && controls.y < server.y);
        }
        assert.deepEqual(errors, []);
        console.log('Live CSP smoke passed: fresh nonces, interactive signal monitor, four PHP round trips, CSRF enforcement, and responsive layouts.');
    } finally {
        await browser.close();
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
