# Browser password recovery smoke test

Use a fresh, disposable loopback instance with the framework and its dependencies installed from Packagist, SQLite and `ext-redis`. Apply `vendor/monkeyscloud/monkeyslegion-auth/migrations/account-actions.sql` and the starter's users schema. Seed `member@example.test` with a hash of `fixture-password`, a positive token version, a non-null `email_verified_at`, and TOTP secret `GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ` (RFC fixture key only). The test changes this password; reset the fixture and use fresh Redis state for each run.

- Serve the app with `APP_ENV=testing`, `APP_DEBUG=false`, disposable random application and JWT keys, and an SQLite database file. Terminate TLS on a loopback reverse proxy at `https://127.0.0.1:19443`; a self-signed test certificate is sufficient. Set `APP_URL` to that origin, `SESSION_COOKIE_NAME=__Host-session`, and `SESSION_COOKIE_SECURE=true`. Keep the cookie domain unset.
- Use isolated Redis for both `auth.state.driver = redis` and `QUEUE_DEFAULT=redis`. Start a separate queue worker with the same application config and SQLite path. Use `php -d max_execution_time=0` for a long-running CLI worker if the local PHP configuration imposes a time limit.
- Run Mailpit with its HTTP API on `127.0.0.1:19225` and SMTP on `127.0.0.1:19125`. Set `MAIL_DRIVER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=19125`, and `MAIL_ENCRYPTION=none` for this loopback inbox only.
- With Playwright and Chromium installed, run `node tests/Browser/recovery.cjs`. Override `ML_BROWSER_URL` and `ML_MAILPIT_URL` for different loopback ports. `ML_PLAYWRIGHT_MODULE` and `ML_CHROMIUM_PATH` can point to an existing installation.

The run checks Secure/HttpOnly/SameSite and host-only cookie settings, TOTP with CSRF, actual queue-to-SMTP delivery, single-use recovery, revocation of the previous session, and continued TOTP enforcement after reset. It does not validate a hosted certificate or deployment configuration. Never use these credentials, the fixture TOTP key, or the local SMTP settings on a real deployment.

## Sign-up fixture

Use the same disposable HTTPS, SQLite, Redis worker, and Mailpit stack, with a fresh inbox and a `users.name` column. Run `node tests/Browser/signup.cjs` with the same loopback settings. It creates its own account and checks CSRF, duplicate safety, resend, one-time verification, and sign-in.

## Authenticator setup and recovery fixture

Apply `database/migrations/totp-enrollment.sql` and seed the same member with no TOTP secret and no prior recovery codes. Use shared Redis for auth state even on a disposable development server, since the script checks replay protection across requests. Mailpit and a queue worker are not required. Run `node tests/Browser/totp.cjs` against the loopback server. The script changes authenticator settings; reset the account and clear the isolated fixture's Redis state before rerunning.

## Live strict CSP fixture

On a fresh disposable checkout, run `composer install`, `npm ci`, and `npm run build`. Start a PHP server using `php -S 127.0.0.1:18636 -t public server.php` with `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=http://127.0.0.1:18636`, loopback-only `SESSION_COOKIE_SECURE=false`, and isolated Redis with `ext-redis` enabled. Use a fresh configuration cache so the server picks up those settings. No account, database fixture, or mail service is needed for this test.

Run `node tests/Browser/live-csp.cjs` with Playwright and Chromium installed. `ML_BROWSER_URL`, `ML_PLAYWRIGHT_MODULE`, and `ML_CHROMIUM_PATH` can override the defaults. The smoke checks nonce rotation, the self-hosted runtime, browser-local state, two real server round trips, CSRF enforcement, and no CSP violations.
