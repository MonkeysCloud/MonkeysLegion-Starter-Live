<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ $csrf }}">
    <meta name="description" content="An interactive workbench for MonkeysJS and MonkeysLegion Live.">
    <title>Signal Desk — MonkeysLegion Live</title>
    <link rel="stylesheet" href="/assets/css/live-base.css">
    <link rel="stylesheet" href="/assets/css/live-demo.css">
    {!! $liveStyles !!}
</head>
<body>
    <a class="skip" href="#workbench">Skip to workbench</a>
    <header class="site-header shell">
        <a class="brand" href="/"><img class="brand-icon" src="/assets/images/MonkeysLegion-mark.svg" alt="MonkeysLegion" width="38" height="38"><span class="brand-divider" aria-hidden="true">/</span><span class="brand-live">Live</span></a>
        <nav aria-label="Main navigation"><a href="#workbench">Workbench</a><a href="#under-the-hood">How it works</a></nav>
    </header>
    <main class="shell">
        <section class="hero" aria-labelledby="page-title">
            <div>
                <p class="label hero-label"><span>01</span> / THE LIVE WORKBENCH</p>
                <h1 id="page-title">Signal<span> Desk<span class="period">.</span></span></h1>
                <p class="intro">Turn a dial. Send a pulse. See what runs in your browser and what goes all the way to PHP.</p>
            </div>
            <dl class="hero-spec">
                <div><dt>01 / CLIENT</dt><dd>MonkeysJS 2.0</dd></div>
                <div><dt>02 / SERVER</dt><dd>MonkeysLegion Live</dd></div>
                <div><dt>POLICY</dt><dd><span class="status-dot"></span> Strict CSP</dd></div>
            </dl>
        </section>

        <section class="desk" id="workbench" aria-label="Interactive signal workbench" m-data="{ gain: 48, channel: 'violet', label: '', local: 0 }">
            <header class="desk-header"><span class="label"><span class="status-dot"></span> SIGNAL BUS</span><span class="label desk-subtitle">INPUT / OUTPUT <span>•</span> 01</span></header>
            <div class="desk-grid">
                <section class="monitor" aria-labelledby="monitor-title" m-class="{ 'monitor-citrus': channel === 'citrus' }">
                    <div class="monitor-title"><span id="monitor-title" class="label">01 / BROWSER MONITOR</span><span class="label channel" m-text="channel === 'violet' ? 'CH A' : 'CH B'">CH A</span></div>
                    <div class="readout"><output id="gain-readout" m-text="gain">48</output><span>%</span></div>
                    <div class="signal-chart" aria-hidden="true">
                        <div class="signal-ruler"><span>100</span><span>50</span><span>00</span></div>
                        <div class="signal-bars">
                            <meter min="0" max="100" value="12" m-bind:value="gain * 0.25"></meter><meter min="0" max="100" value="23" m-bind:value="gain * 0.48"></meter><meter min="0" max="100" value="17" m-bind:value="gain * 0.35"></meter><meter min="0" max="100" value="35" m-bind:value="gain * 0.73"></meter><meter min="0" max="100" value="45" m-bind:value="gain * 0.94"></meter><meter min="0" max="100" value="28" m-bind:value="gain * 0.58"></meter><meter min="0" max="100" value="48" m-bind:value="gain"></meter><meter min="0" max="100" value="38" m-bind:value="gain * 0.79"></meter><meter min="0" max="100" value="20" m-bind:value="gain * 0.42"></meter><meter min="0" max="100" value="31" m-bind:value="gain * 0.65"></meter><meter min="0" max="100" value="16" m-bind:value="gain * 0.33"></meter><meter min="0" max="100" value="10" m-bind:value="gain * 0.21"></meter>
                        </div>
                    </div>
                    <div class="monitor-footer"><span class="signal-label" m-text="label || 'Untitled signal'">Untitled signal</span><span class="label">LOCAL OUTPUT</span></div>
                </section>

                <section class="controls" aria-labelledby="controls-title">
                    <p class="label accent">CLIENT / NO NETWORK</p>
                    <h2 id="controls-title">Tune the signal</h2>
                    <div class="field"><label for="signal-gain">Signal gain</label><input id="signal-gain" type="range" min="0" max="100" value="48" m-model="gain"></div>
                    <div class="field"><label for="signal-name">Signal label</label><input id="signal-name" type="text" maxlength="36" placeholder="e.g. Studio feed" m-model="label"></div>
                    <fieldset class="channels"><legend>Channel</legend>
                        <label><input type="radio" name="channel" value="violet" checked m-model="channel"> A <span>Violet</span></label>
                        <label><input type="radio" name="channel" value="citrus" m-model="channel"> B <span>Citrus</span></label>
                    </fieldset>
                    <div class="pulse-row"><button class="button button-quiet" type="button" m-on:click="local++">Increment in the browser</button><output id="browser-count" m-text="local" aria-label="Browser pulses" aria-live="polite">0</output></div>
                </section>

                {!! $component !!}
            </div>
        </section>

        <section class="notes" id="under-the-hood" aria-labelledby="notes-title">
            <div><p class="label accent">02 / INSPECT THE WIRING</p><h2 id="notes-title">Follow the signal.</h2><p>Same page, two runtimes. Open a note to see what each control does.</p></div>
            <div class="note-list">
                <details><summary><span>01</span> Two-way binding</summary><p><code>m-model</code> binds the gain slider, label, and channel to browser state. <code>m-text</code> updates the readout, and <code>m-bind:value</code> updates each meter. No request leaves the page.</p></details>
                <details><summary><span>02</span> Signed server actions</summary><p><code>ml:click</code> posts a signed snapshot with the session’s CSRF token. PHP validates it, applies the selected action, and sends the updated readout back.</p></details>
                <details><summary><span>03</span> Strict CSP</summary><p>Scripts use a fresh response nonce. MonkeysJS interprets scoped bindings without <code>unsafe-eval</code>, and the runtime is served from this application.</p></details>
            </div>
        </section>
    </main>
    <footer class="site-footer shell"><span>MONKEYSLEGION / SIGNAL DESK</span><a href="/">Back to the welcome page <span aria-hidden="true">↗</span></a></footer>
    <script src="/assets/monkeysjs.min.js" nonce="{{ $nonce ?? '' }}"></script>
    <script nonce="{{ $nonce ?? '' }}">
        const serverPanel = document.querySelector('.server-panel');
        const serverStatus = document.querySelector('#server-status');
        let pending = false;
        serverPanel.addEventListener('click', event => {
            if (!event.target.closest('button')) return;
            if (pending) {
                event.stopPropagation();
                return;
            }
            pending = true;
            for (const button of serverPanel.querySelectorAll('button')) button.setAttribute('aria-disabled', 'true');
            serverStatus.textContent = 'SENDING TO PHP…';
        }, true);
        document.addEventListener('ml:loading', ({ detail }) => {
            if (detail.componentId !== serverPanel.dataset.mlId || detail.loading) return;
            pending = false;
            for (const button of serverPanel.querySelectorAll('button')) button.removeAttribute('aria-disabled');
        });
        document.addEventListener('ml:wire-error', ({ detail }) => {
            if (detail.componentId === serverPanel.dataset.mlId) serverStatus.textContent = 'REQUEST FAILED · TRY AGAIN';
        });
        // Renderless actions keep the controls and focus in place.
        serverPanel.addEventListener('ml:updated', () => {
            const { state } = JSON.parse(serverPanel.dataset.mlSnapshot);
            serverPanel.querySelector('#server-count').textContent = state.count;
            serverStatus.textContent = 'CONFIRMED BY PHP';
        });
        window.MLLive?.boot();
    </script>
</body>
</html>
