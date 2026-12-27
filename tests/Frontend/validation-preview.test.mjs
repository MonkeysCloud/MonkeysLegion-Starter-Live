import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createValidationPreview, sendValidationForm } from '../../public/assets/js/validation-preview.js';

const path = '/account/validation-preview-demo';
const body = { label: 'Example', quantity: 2, includeNote: false };
const success = () => new Response(null, { status: 204, headers: { 'Precognition-Success': 'true' } });

function setup(t, fetch) {
    globalThis.window = { location: new URL('https://starter.test/account') };
    t.after(() => delete globalThis.window);
    t.mock.method(globalThis, 'fetch', fetch);
    return createValidationPreview(path, 'token');
}

test('preview and submit send typed JSON and CSRF; only preview sends its opt-in header', async t => {
    const preview = setup(t, async (url, options) => {
        assert.equal(url.href, 'https://starter.test' + path);
        assert.deepEqual(JSON.parse(options.body), body);
        assert.equal(options.headers['X-CSRF-Token'], 'token');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.redirect, 'error');
        if (options.signal) {
            assert.equal(options.headers.Precognition, 'true');
            return success();
        }
        assert.equal(options.headers.Precognition, undefined);
        return Response.json({ saved: body });
    });
    assert.deepEqual(await preview.check(body), { kind: 'valid' });
    assert.deepEqual(await sendValidationForm(path, 'token', body), { kind: 'saved' });
});

test('rejects unconfirmed success and recognizes field errors', async t => {
    const errors = [{ field: 'quantity', message: 'Invalid value' }];
    const responses = [new Response(null, { status: 204 }), Response.json({ errors }, { status: 422 })];
    const preview = setup(t, async () => responses.shift());
    assert.deepEqual(await preview.check(body), { kind: 'unavailable' });
    assert.deepEqual(await preview.check(body), { kind: 'invalid', errors });
});

test('superseded previews cannot overwrite current feedback', async t => {
    let complete;
    const oldResponse = new Promise(resolve => { complete = resolve; });
    const preview = setup(t, () => fetch.mock.callCount() === 0 ? oldResponse : success());
    const old = preview.check(body);
    assert.deepEqual(await preview.check(body), { kind: 'valid' });
    complete(success());
    assert.equal(await old, undefined);
});

test('does not send off-origin requests or requests without CSRF', async t => {
    setup(t, async () => assert.fail('must not fetch'));
    assert.deepEqual(await createValidationPreview('https://other.test', 'token').check(body), { kind: 'unavailable' });
    assert.deepEqual(await createValidationPreview(path, '').check(body), { kind: 'unavailable' });
    assert.equal(fetch.mock.callCount(), 0);
});
