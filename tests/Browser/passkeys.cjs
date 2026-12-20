// Disposable verifier integration, not a Live starter login route.
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { mkdtempSync, rmSync } = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require(process.env.ML_PLAYWRIGHT_MODULE || 'playwright');

async function loopbackPort() {
    const socket = net.createServer();
    await new Promise((resolve, reject) => socket.once('error', reject).listen(0, '127.0.0.1', resolve));
    const { port } = socket.address();
    await new Promise((resolve, reject) => socket.close(error => error ? reject(error) : resolve()));
    return port;
}

async function main() {
    const port = await loopbackPort();
    // Chromium treats localhost as a secure context. The fixture pins this exact origin.
    const origin = `http://localhost:${port}`;
    const root = mkdtempSync(path.join(os.tmpdir(), 'ml-passkey-browser-'));
    const key = randomBytes(32).toString('hex');
    const php = spawn('php', ['-d', `session.save_path=${root}`, '-S', `127.0.0.1:${port}`, '-t', root,
        path.join(__dirname, 'passkeys-fixture.php')], { env: { ...process.env, ML_PASSKEY_FIXTURE: root,
        ML_PASSKEY_FIXTURE_ORIGIN: origin, ML_PASSKEY_FIXTURE_KEY: key }, stdio: ['ignore', 'ignore', 'inherit'] });
    const stopped = new Promise(resolve => { php.once('exit', resolve); php.once('error', resolve); });
    let browser;
    try {
        let ready = false;
        for (let attempt = 0; attempt < 50 && !ready; attempt++) {
            try { ready = (await fetch(origin, { signal: AbortSignal.timeout(500) })).ok; } catch {}
            if (!ready) await new Promise(resolve => setTimeout(resolve, 100));
        }
        assert.ok(ready, 'Local PHP fixture did not start');
        browser = await chromium.launch({ executablePath: process.env.ML_CHROMIUM_PATH || undefined });
        const context = await browser.newContext();
        const page = await context.newPage();
        const cdp = await context.newCDPSession(page);
        await cdp.send('WebAuthn.enable');
        const { authenticatorId } = await cdp.send('WebAuthn.addVirtualAuthenticator', { options: {
            protocol: 'ctap2', transport: 'internal', hasUserVerification: true, isUserVerified: true,
            automaticPresenceSimulation: true } });
        await page.goto(origin);
        await page.evaluate(async key => {
            if (!window.isSecureContext) throw new Error('WebAuthn fixture is not a secure context');
            const decode = text => Uint8Array.from(atob(text), char => char.charCodeAt(0));
            const encode = bytes => btoa(String.fromCharCode(...new Uint8Array(bytes)))
                .replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
            async function call(action, body = {}) {
                const response = await fetch(`/${action}`, { method: 'POST', headers: {
                    'Content-Type': 'application/json', 'X-Fixture-Key': key }, body: JSON.stringify(body) });
                if (!response.ok) throw new Error(`${action}: HTTP ${response.status}`);
                return response.json();
            }
            async function register() {
                const options = await call('register-options');
                options.challenge = decode(options.challenge);
                options.user.id = decode(options.user.id);
                options.excludeCredentials?.forEach(item => { item.id = decode(item.id); });
                const credential = await navigator.credentials.create({ publicKey: options });
                await call('register', { id: credential.id, clientDataJSON: encode(credential.response.clientDataJSON),
                    attestationObject: encode(credential.response.attestationObject) });
                return credential.id;
            }
            async function verify(id) {
                const options = await call('verify-options');
                options.challenge = decode(options.challenge);
                options.allowCredentials = options.allowCredentials.filter(item => encode(decode(item.id)) === id);
                if (options.allowCredentials.length !== 1) throw new Error('Selected passkey missing from options');
                options.allowCredentials[0].id = decode(options.allowCredentials[0].id);
                const credential = await navigator.credentials.get({ publicKey: options });
                const { clientDataJSON, authenticatorData, signature, userHandle } = credential.response;
                const result = await call('verify', { id: credential.id, clientDataJSON: encode(clientDataJSON),
                    authenticatorData: encode(authenticatorData), signature: encode(signature),
                    ...(userHandle ? { userHandle: encode(userHandle) } : {}) });
                if (result.id !== id) throw new Error('Verified the wrong passkey');
            }
            window.fixture = { register, verify, call };
        }, key);
        const removed = await page.evaluate(async () => {
            const id = await window.fixture.register();
            await window.fixture.verify(id);
            return id;
        });
        // Switch to an empty authenticator state: the RP excludes previously enrolled credentials.
        await cdp.send('WebAuthn.clearCredentials', { authenticatorId });
        await page.evaluate(async removed => {
            const { register, verify, call } = window.fixture;
            const retained = await register();
            if (removed === retained) throw new Error('Expected two distinct credentials');
            await call('remove', { id: removed });
            const credentials = await call('list');
            if (credentials.length !== 1 || credentials[0] !== retained) throw new Error('Deletion changed the wrong credentials');
            await verify(retained);
        }, removed);
        console.log('Browser passkey verifier: enrolled two credentials, verified assertions, removed one, and verified the retained credential.');
    } finally {
        try { await browser?.close(); } finally {
            php.kill();
            await stopped;
            rmSync(root, { recursive: true, force: true });
        }
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
