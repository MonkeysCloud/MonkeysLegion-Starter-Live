// Use only with an explicitly opted-in write route, never an arbitrary form action.
export function createValidationPreview(url, csrfToken) {
    let active;
    function cancel() {
        active?.abort();
        active = undefined;
    }
    async function check(body) {
        cancel();
        const request = new AbortController();
        active = request;
        let result;
        try {
            result = await sendValidationForm(url, csrfToken, body, request.signal);
        } catch {
            result = { kind: 'unavailable' };
        } finally {
            if (active === request) active = undefined;
        }
        return request.signal.aborted ? undefined : result;
    }
    return { check, cancel };
}

export async function sendValidationForm(url, csrfToken, body, previewSignal) {
    const endpoint = new URL(url, window.location.href);
    if (endpoint.origin !== window.location.origin || !csrfToken) return { kind: 'unavailable' };
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
    };
    if (previewSignal) headers.Precognition = 'true';
    const response = await fetch(endpoint, {
        method: 'POST', credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
        headers, body: JSON.stringify(body), signal: previewSignal,
    });
    if (previewSignal && response.status === 204 && response.headers.get('Precognition-Success') === 'true') {
        return { kind: 'valid' };
    }
    if (!previewSignal && response.status === 200 && (await response.json())?.saved) return { kind: 'saved' };
    if (response.status === 422) {
        const errors = (await response.json())?.errors;
        if (Array.isArray(errors) && errors.length && errors.every(error =>
            typeof error?.field === 'string' && typeof error?.message === 'string')) {
            return { kind: 'invalid', errors };
        }
    }
    return { kind: 'unavailable' };
}
