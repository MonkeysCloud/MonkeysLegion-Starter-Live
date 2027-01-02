# MonkeysLegion Live Starter

[![Packagist](https://img.shields.io/packagist/v/monkeyscloud/monkeyslegion-starter-live.svg)](https://packagist.org/packages/monkeyscloud/monkeyslegion-starter-live)

A PHP-first starter with the MonkeysLegion Live package installed. The included account screens use server-rendered templates and standard forms rather than Live components. They do not require a Node.js build. Built on [MonkeysLegion](https://github.com/MonkeysCloud/MonkeysLegion).

## Quick start

### Create the project

Requires PHP 8.4+, Composer 2, and the required PHP extensions (including DOM and SimpleXML). This starter declares Framework `^2.5` in [`composer.json`](composer.json). For an existing project, use the upgrade steps below instead of `create-project`.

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

Open [the Live demo](http://localhost:8000/live-demo). The Node service builds the MonkeysJS bundle before Vite starts; on a first build, check `docker compose logs -f node` before opening the demo. If `/assets/monkeysjs.min.js` returns 404, run `docker compose exec node npm run build:live` and reload the page.

If the app is still starting, run `docker compose logs -f app`. Use `docker compose down` to stop the stack without deleting data. See the [Docker guide](docker/README.md) for the service URLs and troubleshooting.

For features that use the database, prepare your schema using the [database guide](docs/guides/database.md). The account screens require an existing user.

## Try Live under strict CSP

When running without Docker, use Node.js 22.12+ (or 20.19+ on the Node 20 line) and run `npm ci && npm run build`, then open `/live-demo`. The example includes a browser counter and a server counter that sends a session CSRF token and signed state to `POST /_live`. The account screens do not depend on the Node build.

The build copies the pinned MonkeysJS browser bundle to `public/assets/monkeysjs.min.js`. Deploy that file with the rest of `public/`; use `npm run build:live` if you only need the Live asset. No CDN or `unsafe-eval` is required. In production, set `APP_URL` to the public origin, serve the starter over HTTPS, and keep the default nonce-based CSP enforced. Do not cache the nonce-bearing page across requests. The public demo endpoint allows only `StarterCounter`; use your own authorized routes for app components.

## Where to start in the code

Start with [`resources/views/`](resources/views/) for account pages and [`app/Controller/LiveDemoController.php`](app/Controller/LiveDemoController.php) for the Live example. Read the [agent instructions](AGENTS.md) before adapting the demo to an authenticated route.

## What’s included

- Open `http://localhost:8000/sign-in`. The sign-in, two-factor, and account screens use session cookies and CSRF-protected forms. Sign-out is a POST to `/sign-out`.
- TOTP sign-in works with a pre-enrolled account. This starter does not include a TOTP enrollment UI.
- The [optional Playwright smoke tests](tests/Browser/README.md) use a disposable loopback installation.

For email verification or password reset, see the [account-action setup guide](docs/guides/starter-account-actions.md). Test signed-out access, code delivery, and the deployment's security settings before enabling recovery in production.

## JSON sign-in from Next.js or another API client

For a separate frontend, call Live from a Next.js Route Handler or other server-only code over HTTPS. Do not forward the browser's cookies to Live or send access or refresh tokens back to client-side JavaScript. Keep them in the Next.js server-side session and protect its browser-facing mutations with CSRF checks. This server-to-server flow does not require enabling CORS.

```ts
// Server-only; LIVE_API_URL is the Live server origin, not a NEXT_PUBLIC variable.
const response = await fetch(`${process.env.LIVE_API_URL}/api/v2/auth/login`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  body: JSON.stringify({ email, password }),
  cache: 'no-store',
});
const result = await response.json();
// Handle 202 as a two-factor challenge, not a successful sign-in.
// On 200, store result.data.tokens in your server-side session.
```

| Endpoint | Request and result |
| --- | --- |
| `POST /api/v2/auth/login` | JSON `email` and `password`. Returns `200` with `data.user_id` and `data.tokens`, or `202` with `data.requires_2fa` and `data.challenge_token` (no tokens). |
| `POST /api/v2/auth/two-factor` | JSON `challenge_token` and `code` (TOTP or recovery code). A successful challenge returns the same `200` shape as login. |
| `GET /api/v2/auth/me` | `Authorization: Bearer <access_token>` returns `data.user_id`. A refresh or challenge token is not an access token. |
| `POST /api/v2/auth/refresh` | JSON `refresh_token`. Returns a replacement pair in `data.tokens`. Serialize refreshes for each session and replace both tokens together. |
| `POST /api/v2/auth/logout` | `Authorization: Bearer <access_token>`. Returns `204` and revokes **all** sessions for that account, including other clients. |

`data.tokens` contains `access_token`, `refresh_token`, `token_type` (`Bearer`), `expires_in` (seconds), `expires_at`, and `refresh_expires_at` (Unix timestamps). Credentials or tokens that are not accepted return `401`, invalid fields return `422`, non-JSON login/two-factor/refresh returns `415`, and throttled attempts may return `429`. These API routes neither read nor establish a browser session. `/sign-in`, `/sign-out`, and other browser mutations still use normal session CSRF protection. Token issuance does not imply email verification; enforce that separately on routes that require it.

Set a unique `JWT_SECRET` and configure shared Redis auth state (`ext-redis`, `REDIS_HOST`, and `REDIS_PORT`) for deployments. The `local` and `testing` environments use process-local state, which is not suitable for checking replay and refresh rotation across HTTP requests. To test the full flow, use the production-mode HTTP smoke test with a disposable Redis instance.

## Upgrade an existing app

Work on a branch, back up persistent data, and keep your app source and configuration. Do not install a new project over an existing app. When adopting JSON sign-in, merge the exact session and CSRF exceptions from `config/session.mlc` and `config/security.mlc`, then rebuild any deployment config and route caches.

With MonkeysLegion CLI 2.10 or newer, run `php vendor/bin/ml upgrade:check --json` for a read-only compatibility checklist. `php vendor/bin/ml about` shows the installed framework and an offline support baseline. Use the [versioned documentation index](https://monkeyscloud.github.io/MonkeysLegion-Skeleton/llms.txt) to find the 2.x upgrade guide and support windows. The starter and its framework dependency have independent versions.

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

Run `bash tests/smoke-runtime.sh` from a configured install to verify CLI startup and the first HTTP request. Run `composer check` with PDO SQLite enabled for PSR-12 style checks, PHPStan level 9, and the PHPUnit suite. Run `composer cs-fix` to apply style fixes. CI checks the lowest and highest compatible Composer dependencies on PHP 8.4 and 8.5 and audits each resolved set.

The automated runtime, JSON auth, and browser checks run on disposable installations. Before deploying, verify HTTPS, session and Redis configuration, Live asset delivery, and account email delivery on your own environment.

See the [agent instructions](AGENTS.md), [local guides](docs/index.md), [versioned docs and `llms.txt`](https://monkeyscloud.github.io/MonkeysLegion-Skeleton/llms.txt) and [security reporting policy](SECURITY.md). This project is [MIT licensed](LICENSE).

## CSV, SQS, SMS, and push

- **SQS:** Install `aws/aws-sdk-php`, set `QUEUE_DEFAULT=sqs`, and configure `queue.stores.sqs` in `config/queue.mlc`. Prefer IAM role credentials. Create one standard SQS queue per application queue and one for failed jobs (by default `ml_queue-default` and `ml_queue-failed`). Set `QUEUE_VISIBILITY_TIMEOUT` higher than the worker timeout. See the [Queue guide](https://github.com/MonkeysCloud/MonkeysLegion-Queue#amazon-sqs).
- **CSV:** Inject `MonkeysLegion\Serializer\Serializer` and call `toCsv()` or `fromCsv()`. Configure the delimiter, BOM, and formula escaping in `config/serializer.mlc`. Formula escaping is enabled in this template; any apostrophe it adds remains when the CSV is read back.
- **SMS and push:** Add `"sms"` or `"push"` to `notifications.channels` in `config/notifications.mlc`. Leave credential fields `null` to read your provider’s credentials from the environment. Enable `ext-curl` (with HTTP/2 for APNs) and `ext-openssl` for push, and define `routeNotificationForSms()` or `routeNotificationForPush()` on the recipient. See the [Notifications guide](https://github.com/MonkeysCloud/MonkeysLegion-Notifications).

The queue defaults to the null store and notifications default to mail. Framework 2.5.1 also preserves raw values in explicit notification credential environment references. Never commit provider credentials.
