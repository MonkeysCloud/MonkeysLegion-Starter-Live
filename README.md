# MonkeysLegion Live Starter

[![Packagist](https://img.shields.io/packagist/v/monkeyscloud/monkeyslegion-starter-live.svg)](https://packagist.org/packages/monkeyscloud/monkeyslegion-starter-live)

A PHP-first starter with the MonkeysLegion Live package installed. The included account screens use server-rendered templates and standard forms rather than Live components. They do not require a Node.js build. Built on [MonkeysLegion](https://github.com/MonkeysCloud/MonkeysLegion).

## Quick start

### Create the project

Requires PHP 8.4+ and Composer 2. Start here for either local PHP or Docker.

```sh
composer create-project monkeyscloud/monkeyslegion-starter-live my-app
cd my-app
```

Composer creates `.env` from `.env.example` if needed and generates separate random values for missing or blank `APP_KEY` and `JWT_SECRET`. Existing non-empty values are kept. If you installed with `--no-scripts` or copied an older `.env`, run `php bin/bootstrap-env.php` before starting the server.

For deployed environments, manage both secrets separately in your deployment configuration. Never commit `.env`.

### Run locally without Docker

Configure `.env` for your database if you want to use features that need persistence.

```sh
composer serve
```

Open [http://localhost:8000](http://localhost:8000).

### Run with Docker Compose

After `composer create-project` and `cd my-app` above, start Docker Desktop (or Docker Engine with Compose v2), then run:

```sh
php bin/bootstrap-env.php --docker && docker compose up -d --build
```

The bootstrap fills in missing secrets, preserves existing keys, and switches untouched host service defaults to Docker defaults. It is safe to rerun. Review customized database or cache settings in `.env` before starting the stack. Do not commit `.env`.

Open [the Live demo](http://localhost:8000/live-demo). The Node service builds the MonkeysJS bundle before Vite starts; on a first build, check `docker compose logs -f node` before opening the demo. If `/assets/monkeysjs.min.js` returns 404 on an older install, run `docker compose exec node npm run build:live` and reload the page.

If the app is still starting, run `docker compose logs -f app`. Use `docker compose down` to stop the stack without deleting data. See the [Docker guide](docker/README.md) for the service URLs and troubleshooting.

For features that use the database, prepare your schema using the [database guide](docs/guides/database.md). The account screens require an existing user.

## Try Live under strict CSP

When running without Docker, use Node.js 22.12+ (or 20.19+ on the Node 20 line) and run `npm ci && npm run build`, then open `/live-demo`. The example includes a browser counter and a server counter that sends a session CSRF token and signed state to `POST /_live`. The account screens do not depend on the Node build.

The build copies the pinned MonkeysJS browser bundle to `public/assets/monkeysjs.min.js`. Deploy that file with the rest of `public/`; use `npm run build:live` if you only need the Live asset. No CDN or `unsafe-eval` is required. In production, set `APP_URL` to the public origin, serve the starter over HTTPS, and keep the default nonce-based CSP enforced. Do not cache the nonce-bearing page across requests. The public demo endpoint allows only `StarterCounter`; use your own authorized routes for app components.

## What’s included

- Open `http://localhost:8000/sign-in`. The sign-in, two-factor, and account screens use session cookies and CSRF-protected forms. Sign-out is a POST to `/sign-out`.
- TOTP sign-in works with a pre-enrolled account. This starter does not include a TOTP enrollment UI.
- The [optional Playwright smoke tests](tests/Browser/README.md) use a disposable loopback installation.

For email verification or password reset, see the [account-action setup guide](docs/guides/starter-account-actions.md). Test signed-out access, code delivery, and the deployment's security settings before enabling recovery in production.

## Upgrade an existing app

Work on a branch, back up persistent data, and keep your app source and configuration. Do not install a new project over an existing app.

With MonkeysLegion CLI 2.10 or newer, run `php vendor/bin/ml upgrade:check --json` for a read-only compatibility checklist. `php vendor/bin/ml about` shows the installed framework and an offline support baseline. See the [2.x upgrade guide](https://monkeyscloud.github.io/MonkeysLegion-Skeleton/2.5.4/guides/upgrading-2x.md) and [support windows](https://monkeyscloud.github.io/MonkeysLegion-Skeleton/2.5.4/guides/support-windows.md).

For optional source rewrites, install [MonkeysLegion Rector 1.x](https://packagist.org/packages/monkeyscloud/monkeyslegion-rector) as a development dependency (`composer require --dev monkeyscloud/monkeyslegion-rector:^1.0`). Use the `rector.php` example in the [2.x set documentation](https://github.com/MonkeysCloud/MonkeysLegion-Rector/tree/1.0.0#try-the-local-candidate) for app-owned PHP, then run `vendor/bin/rector process --dry-run` and review the proposed changes. Run your application tests before deploying.

### Move from Live 1.x to Live 2

Live 2 uses a different snapshot format. Update both dependencies in the same deployment:

```bash
composer require 'monkeyscloud/monkeyslegion-live:^2.0'
npm install --save-exact monkeysjs@2.0.1
npm run build:live
```

Deploy the rebuilt `public/assets/monkeysjs.min.js` with the PHP package. If you use a CDN, update the script pin to MonkeysJS `2.0.1` instead. Invalidate stale assets and rendered pages, then reload open tabs to obtain new snapshots. If you roll back, roll back both dependencies together. See the [Live upgrade guide](https://github.com/MonkeysCloud/MonkeysLegion-Live/blob/2.0.0/README.md#upgrade-from-live-1x).

## Tests and documentation

Run `composer check` with PDO SQLite enabled for PSR-12 style checks, PHPStan level 9, and the PHPUnit suite. Run `composer cs-fix` to apply style fixes. CI checks the lowest and highest compatible Composer dependencies on PHP 8.4 and 8.5 and audits each resolved set.

The runtime and browser checks run on disposable local or CI installations. This starter has not been tested in production. Hosted HTTPS verification, production mail delivery, and end-to-end testing in a production environment are deferred; validate them on your deployment before relying on account recovery.

See the [local guides](docs/index.md), [versioned docs and `llms.txt`](https://monkeyscloud.github.io/MonkeysLegion-Skeleton/llms.txt) and [security reporting policy](SECURITY.md). This project is [MIT licensed](LICENSE).
