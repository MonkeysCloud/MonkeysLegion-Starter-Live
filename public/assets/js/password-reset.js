(() => {
    const fragment = window.location.hash;
    if (!fragment) return;
    history.replaceState(history.state, '', window.location.pathname + window.location.search);

    // Copy only the canonical credential into the form; never navigate or auto-submit.
    const match = /^#token=(v1\.[1-9][0-9]{0,11}\.[a-f0-9]{64}\.[a-f0-9]{64})$/.exec(fragment);
    if (!match) return;
    const form = document.getElementById('password-reset-form');
    form.elements.namedItem('token').value = match[1];
    document.getElementById('reset-link-instructions').hidden = true;
    form.hidden = false;
})();
