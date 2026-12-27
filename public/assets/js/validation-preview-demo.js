import { createValidationPreview, sendValidationForm } from './validation-preview.js';

for (const form of document.querySelectorAll('[data-validation-preview-demo]')) {
    const csrf = form.elements.namedItem('_csrf').value;
    const endpoint = form.action;
    const preview = createValidationPreview(endpoint, csrf);
    const label = form.elements.namedItem('label');
    const quantity = form.elements.namedItem('quantity');
    const note = form.elements.namedItem('includeNote');
    const status = form.querySelector('[role="status"]');
    const check = form.querySelector('[data-check]');
    const fields = form.querySelector('fieldset');
    const errors = [...form.querySelectorAll('[data-error]')];
    const body = () => ({
        label: label.value,
        quantity: Number.isFinite(quantity.valueAsNumber) ? quantity.valueAsNumber : null,
        includeNote: note.checked,
    });
    function clear() {
        preview.cancel();
        status.textContent = '';
        for (const error of errors) {
            error.textContent = '';
            form.elements.namedItem(error.dataset.error).removeAttribute('aria-invalid');
        }
    }
    function show(result) {
        if (!result) return;
        if (result.kind === 'invalid') {
            for (const error of errors) {
                error.textContent = result.errors.filter(item => item.field === error.dataset.error)
                    .map(item => item.message).join(' ');
                if (error.textContent) form.elements.namedItem(error.dataset.error).setAttribute('aria-invalid', 'true');
            }
        }
        status.textContent = {
            valid: 'Validation passed. Nothing was saved.',
            invalid: 'Check the highlighted fields. Nothing was saved.',
            saved: 'Saved in this browser session.',
            unavailable: 'Could not confirm the request. Refresh the page before trying again.',
        }[result.kind];
    }
    form.addEventListener('input', clear);
    check.addEventListener('click', async () => {
        clear();
        status.textContent = 'Checking…';
        show(await preview.check(body()));
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (fields.disabled) return;
        clear();
        fields.disabled = true;
        try {
            show(await sendValidationForm(endpoint, csrf, body()));
        } catch {
            show({ kind: 'unavailable' });
        } finally {
            fields.disabled = false;
        }
    });
    window.addEventListener('pagehide', clear);
    form.hidden = false;
}
