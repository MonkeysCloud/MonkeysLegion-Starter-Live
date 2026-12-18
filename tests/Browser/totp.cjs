// Disposable loopback instance with shared Redis and a password-only fixture user.
const assert = require('node:assert/strict');
const { createHmac } = require('node:crypto');
const { chromium } = require(process.env.ML_PLAYWRIGHT_MODULE || 'playwright');

function totp(secret, offset = 0) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret].map(char => alphabet.indexOf(char).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map(byte => parseInt(byte, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + offset));
    const digest = createHmac('sha1', key).update(counter).digest();
    return String((digest.readUInt32BE(digest[19] & 15) & 0x7fffffff) % 1000000).padStart(6, '0');
}

(async () => {
    const base = new URL(process.env.ML_BROWSER_URL || 'https://127.0.0.1:19443');
    assert.equal(base.hostname, '127.0.0.1');
    const browser = await chromium.launch({ executablePath: process.env.ML_CHROMIUM_PATH || undefined });
    try {
        const context = await browser.newContext({ ignoreHTTPSErrors: true }); // loopback fixture only
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const login = async path => {
            await page.goto(new URL('/sign-in', base).href);
            await page.getByLabel('Email', { exact: true }).fill('member@example.test');
            await page.getByLabel('Password', { exact: true }).fill('fixture-password');
            await page.getByRole('button', { name: 'Sign in', exact: true }).click();
            assert.equal(new URL(page.url()).pathname, path);
        };
        const settings = async () => page.getByRole('link', { name: 'Authenticator settings' }).click();
        const codeField = () => page.getByLabel('Authenticator code', { exact: true });
        const readCodes = async () => {
            const codes = await page.locator('#recovery-codes code').allTextContents();
            assert.equal(codes.length, 8, 'expected eight recovery codes');
            return codes;
        };
        const verify = async code => {
            await codeField().fill(code);
            await page.getByRole('button', { name: 'Verify code' }).click();
        };
        const manage = async (action, code) => {
            await page.getByLabel('Current password').fill('fixture-password');
            await codeField().fill(code);
            await page.getByRole('button', { name: action }).click();
        };
        await login('/account');
        await settings();
        const begin = new URL('/account/two-factor/begin', base).href;
        assert.equal((await context.request.post(begin, { form: { password: 'fixture-password' }, headers: { Origin: base.origin } })).status(), 419);
        await page.getByLabel('Current password').fill('fixture-password');
        await page.getByRole('button', { name: 'Start authenticator setup' }).click();
        const secret = await page.locator('#setup-key').textContent();
        if (Date.now() % 30000 >= 22000) {
            await new Promise(resolve => setTimeout(resolve, 30000 - Date.now() % 30000));
        }
        const [setup, replace, disable] = [-1, 0, 1].map(offset => totp(secret, offset));
        await codeField().fill(setup);
        await page.getByRole('button', { name: 'Enable authenticator' }).click();
        const codes = await readCodes();
        await login('/sign-in/two-factor');
        await verify(codes[0]);
        assert.equal(new URL(page.url()).pathname, '/account');
        await login('/sign-in/two-factor');
        await verify(codes[0]);
        await page.getByRole('alert').getByText(/code was not accepted/).waitFor();
        await verify(codes[1]);
        assert.equal(new URL(page.url()).pathname, '/account');
        await settings();
        await manage('Replace recovery codes', replace);
        const replacements = await readCodes();
        await login('/sign-in/two-factor');
        await verify(codes[2]);
        await page.getByRole('alert').getByText(/code was not accepted/).waitFor();
        await verify(replacements[0]);
        assert.equal(new URL(page.url()).pathname, '/account');
        await settings();
        await manage('Disable authenticator', replace);
        await page.getByRole('alert').getByText(/action was not accepted/).waitFor();
        await manage('Disable authenticator', disable);
        await page.getByText(/Authenticator protection is disabled/).waitFor();
        await login('/account');
        console.log('Browser TOTP enrollment, recovery use and replacement, and disable passed.');
    } finally {
        await browser.close();
    }
})().catch(() => { console.error('Browser TOTP smoke test failed; inspect the disposable fixture.'); process.exitCode = 1; });
