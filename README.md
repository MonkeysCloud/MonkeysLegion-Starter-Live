# MonkeysLegion Live starter (private candidate)

This project is a private review baseline, not a released starter. It carries the skeleton examples and the Phase 3 account-action integration. The latter requires the unpublished Auth candidate and its migration. Do not use this baseline with production data or interpret the sample login endpoint as a complete authentication flow.

```sh
cp .env.example .env
composer install --no-scripts
composer test
```

The browser preview adds server-rendered `/sign-in`, `/sign-in/two-factor`, `/account`, and POST `/sign-out`. It requires the matching local Auth, framework and HTTP/Session candidates. Credentials stay on the server; the browser uses the session cookie and CSRF form token. TOTP works with a pre-enrolled account; enrollment, recovery, Live component UI, and browser automation are not included in this preview.

Use [the account-action setup guide](docs/guides/starter-account-actions.md) for database and delivery prerequisites. For release, verify the final package constraints in a clean Composer install and run protected staging security, browser, mail, and queue checks. Never commit local environment or Composer overrides.
