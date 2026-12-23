<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Build interactive PHP applications with MonkeysLegion Live. Start with Signal Desk, a workbench for browser state and signed server actions.">
    <title>MonkeysLegion Live — PHP-first starter</title>
    <link rel="stylesheet" href="/assets/css/live-base.css">
    <link rel="stylesheet" href="/assets/css/live-home.css">
</head>
<body>
    <a class="skip" href="#main">Skip to content</a>
    <header class="site-header shell">
        <a class="brand" href="/" aria-current="page"><img class="brand-icon" src="/assets/images/MonkeysLegion-mark.svg" alt="MonkeysLegion" width="38" height="38"><span class="brand-divider" aria-hidden="true">/</span><span class="brand-live">Live</span></a>
        <nav aria-label="Main navigation">
            <a href="/live-demo">Workbench</a>
            <a href="#start">Quick start</a>
            <a href="https://monkeyslegion.com/docs">Docs</a>
        </nav>
    </header>
    <main class="shell" id="main" tabindex="-1">
        <section class="landing-hero" aria-labelledby="landing-title">
            <div>
                <p class="label landing-kicker"><span>ML / 02</span> A PHP-FIRST STARTER</p>
                <h1 id="landing-title">Make PHP<br>feel <em>live.</em></h1>
                <p class="landing-intro">Build responsive interfaces with HTML and PHP. Keep instant feedback in the browser and send the actions that matter to your server.</p>
                <div class="landing-actions">
                    <a class="landing-cta" href="/live-demo">Open Signal Desk <span aria-hidden="true">↗</span></a>
                    <a href="#start">Get started <span aria-hidden="true">↓</span></a>
                </div>
            </div>
            <figure class="circuit" aria-labelledby="circuit-caption">
                <figcaption class="circuit-header label" id="circuit-caption"><span><i aria-hidden="true"></i> SIGNAL PATH</span><span>FIG. 01</span></figcaption>
                <div class="circuit-board">
                    <div class="circuit-row circuit-client"><span class="circuit-port" aria-hidden="true">01</span><div><span class="label">BROWSER</span><strong>MonkeysJS</strong></div><span class="circuit-tag">LOCAL STATE</span></div>
                    <div class="circuit-link"><span aria-hidden="true">↓</span><code>POST /_live</code><span aria-hidden="true">↑</span></div>
                    <div class="circuit-row circuit-server"><span class="circuit-port" aria-hidden="true">02</span><div><span class="label">SERVER</span><strong>MonkeysLegion Live</strong></div><span class="circuit-tag">SIGNED ACTION</span></div>
                </div>
                <div class="circuit-footer label"><span>SELF-HOSTED RUNTIME</span><span>STRICT CSP</span></div>
            </figure>
        </section>

        <dl class="runtime-strip" aria-label="Starter stack">
            <div><dt>PHP</dt><dd>{{ $phpVersion }} runtime</dd></div>
            <div><dt>Browser</dt><dd>MonkeysJS 2</dd></div>
            <div><dt>Server</dt><dd>MonkeysLegion Live 1.1+</dd></div>
        </dl>

        <section class="starter-section" id="start" aria-labelledby="start-title">
            <div>
                <p class="label landing-kicker"><span>01</span> / QUICK START</p>
                <h2 id="start-title">From checkout<br>to workbench.</h2>
                <p>From the starter checkout, install the PHP dependencies, build the example’s self-hosted asset, and run the app. The homepage and account screens don’t need a Node build.</p>
                <a class="starter-source" href="https://github.com/MonkeysCloud/MonkeysLegion-Starter-Live">View the starter on GitHub <span aria-hidden="true">↗</span></a>
            </div>
            <div class="starter-command"><p class="label">TERMINAL / STARTER ROOT</p><pre><code>composer install
npm ci
npm run build:live
composer serve</code></pre><p>Then open <code>/live-demo</code> on your local server.</p></div>
        </section>
    </main>
    <footer class="site-footer shell"><span>MONKEYSLEGION / LIVE STARTER</span><div><a href="/about">About</a><a href="/sign-in">Sign in</a></div></footer>
</body>
</html>
