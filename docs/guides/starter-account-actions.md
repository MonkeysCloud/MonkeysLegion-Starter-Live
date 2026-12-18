# Starter account actions

Apply `vendor/monkeyscloud/monkeyslegion-auth/migrations/account-actions.sql` alongside your users schema. Configure a real database or Redis queue, a queue worker, and a private mail transport. The default null queue or mail driver does not deliver codes. Production needs shared Auth rate limiting and normal CSRF protection for browser clients; do not exempt cookie-authenticated routes. Test delivery with disposable accounts before enabling the feature.

From `/sign-in`, choose **Forgot password?** to open `/forgot-password`. The form always shows the same acknowledgement for accepted requests, regardless of whether an account exists. Enter the emailed code and new password on `/reset-password`. Both forms submit to their own URL and require the active session's CSRF token. Successful reset returns to sign-in without signing the user in.

The API endpoints are POST under `/api/v2/account-actions`:

| Path | Body | Result |
| --- | --- | --- |
| `/email/request` | `email` | Generic 202, whether or not the account exists |
| `/password/request` | `email` | Generic 202, whether or not the account exists |
| `/email/confirm` | `token` | 200 on success, 422 for an invalid or expired code |
| `/password/confirm` | `token`, `password` | 200 on success, 422 for invalid input |

Rate limits apply to requests and confirmations. The queue carries the address and purpose, never the token. The worker looks up the recipient, issues a code, and sends it directly through the configured transport. Do not log confirmation bodies or email contents. Schedule pruning of expired account-action records.

Password reset increments the credential version and clears the stored `remember_token` digest in the same transaction. Ensure existing databases add the nullable `remember_token` column (64 characters) before enabling reset; the starter's entity mapping declares it for new schemas. A local SQLite guard test covers existing session and remember-me revocation. Other authentication guards and deployed starter kits still need verification. Check HTTP routing and CSRF with the real deployment configuration.

## Browser sign-up

`/sign-up` creates an account and requests a verification code through the real queue and mail transport. `/verify-email` accepts that one-time code and allows resends. These forms require session CSRF tokens and do not sign the user in automatically. Configure the queue, mail, account-action schema and the users schema first. For an existing database without a `name` column, add a nullable `users.name` column using your database's migration tooling.

## Browser authenticator and recovery codes

Apply `database/migrations/totp-enrollment.sql` alongside the users schema. Existing users need nullable `two_factor_secret` (up to 255 characters), nullable `remember_token` (64 characters), and a positive `token_version`. Configure a stable, random `APP_KEY` for secret encryption and use HTTPS with secure session cookies. Keep `auth.state.driver` on shared Redis in production (the framework default outside local/testing); in-memory state is for local/test fixtures and cannot guarantee replay protection or throttling across PHP requests or workers.

From **Your account**, open **Authenticator settings**. Setup requires your current password and confirmation from the authenticator within ten minutes. Copy the setup key into your app; do not send the key or provisioning URI to an external QR service. After confirmation, save the eight one-time recovery codes. They are displayed only in the success response and can be entered on the sign-in verification screen instead of an authenticator code. Replacing codes or disabling the authenticator requires the password and a fresh six-digit authenticator code, not a recovery code. Wait for your authenticator to show a new code if you just used one.

Enabling, replacing codes, and disabling all revoke existing sessions and versioned credentials, including the current browser session. Password reset does not disable TOTP or reset the recovery-code set. Do not log form bodies, setup responses, or recovery codes. Schedule deletion of expired `auth_totp_enrollments` rows (`expires_at` is a Unix timestamp); the expired rows are never accepted. The sample Live JSON sign-in endpoint is not a token-issuing auth pipeline and is unchanged.

### Browser verification policy

Browser sign-in only starts a session after successful credentials (including TOTP where configured) and a verified email address. Account and authenticator pages also check current verification status. Existing users with a null `email_verified_at` must verify their address before they can sign in again. Resend and password recovery remain available to signed-out users. This policy does not change the API starter or automatically protect additional application routes.
