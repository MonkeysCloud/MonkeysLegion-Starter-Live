# MonkeysLegion Live Starter

A PHP-first starter with the MonkeysLegion Live package installed. The included account screens use server-rendered templates and standard forms rather than Live components. They do not require a Node.js build. Built on [MonkeysLegion](https://github.com/MonkeysCloud/MonkeysLegion).

## Quick start

Requires PHP 8.4+, Composer 2, and a supported database for persistence. The project requires MonkeysLegion `^2.3` and installs dependencies from Packagist.

```sh
git clone https://github.com/MonkeysCloud/MonkeysLegion-Starter-Live.git
cd MonkeysLegion-Starter-Live
composer install
```

Composer creates `.env` from `.env.example` if needed and generates separate random values for missing or blank `APP_KEY` and `JWT_SECRET`. Existing non-empty values are kept. If you installed with `--no-scripts` or copied an older `.env`, run `php bin/bootstrap-env.php` before starting the server.

For deployed environments, manage both secrets separately in your deployment configuration. Never commit `.env`.

Set your database credentials in `.env` and prepare your application's schema using the [database guide](docs/guides/database.md). Browser sign-in requires an existing account in that database. Run `composer serve` to start the local server on port 8000.

## Try Live under strict CSP

With Node.js 22.12+ (or 20.19+ on the Node 20 line), run `npm ci && npm run build`, then open `/live-demo`. The example includes a browser counter and a server counter that sends a session CSRF token and signed state to `POST /_live`. The account screens do not depend on the Node build.

The build copies the pinned MonkeysJS browser bundle to `public/assets/monkeysjs.min.js`. Deploy that file with the rest of `public/`; use `npm run build:live` if you only need the Live asset. No CDN or `unsafe-eval` is required. In production, set `APP_URL` to the public origin, serve the starter over HTTPS, and keep the default nonce-based CSP enforced. Do not cache the nonce-bearing page across requests. The public demo endpoint allows only `StarterCounter`; use your own authorized routes for app components.

## What’s included

- Open `http://localhost:8000/sign-in`. The sign-in, two-factor, and account screens use session cookies and CSRF-protected forms. Sign-out is a POST to `/sign-out`.
- TOTP sign-in works with a pre-enrolled account. This starter does not include a TOTP enrollment UI.
- The [optional Playwright smoke tests](tests/Browser/README.md) use a disposable loopback installation.

For email verification or password reset, see the [account-action setup guide](docs/guides/starter-account-actions.md). Test signed-out access, code delivery, and the deployment's security settings before enabling recovery in production.

## Tests and documentation

Run `composer test` with PDO SQLite enabled for SQLite tests. See the [framework guides](docs/index.md) and [security reporting policy](SECURITY.md). This project is [MIT licensed](LICENSE).
