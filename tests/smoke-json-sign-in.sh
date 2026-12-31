#!/usr/bin/env bash
# Run from the project root with PDO SQLite, ext-redis and a disposable Redis server.
set -euo pipefail
: "${REDIS_PORT:?Set REDIS_PORT to the port of a disposable Redis server}"
fixture=$(mktemp -d)
address="127.0.0.1:${JSON_AUTH_SMOKE_PORT:-18082}"
origin="http://$address"
export APP_ENV=production APP_DEBUG=false APP_URL="$origin" DB_CONNECTION=sqlite DB_DATABASE="$fixture/users.sqlite"
export SESSION_DRIVER=file SESSION_COOKIE_SECURE=false SESSION_COOKIE_NAME=ml_json_auth_smoke
export APP_KEY="$(php -r 'echo "base64:", base64_encode(random_bytes(32));')"
export JWT_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
export REDIS_HOST="${REDIS_HOST:-127.0.0.1}" REDIS_PREFIX="json-auth-smoke:$(basename "$fixture"):"
unset PHP_CLI_SERVER_WORKERS
server_pid=''
cleanup() {
    local status=$?
    if [[ -n "$server_pid" ]]; then
        kill "$server_pid" 2>/dev/null || true
        wait "$server_pid" 2>/dev/null || true
    fi
    if [[ "$status" != 0 && -f "$fixture/server.log" ]]; then cat "$fixture/server.log" >&2; fi
    rm -rf "$fixture"
}
trap cleanup EXIT

php <<'PHP'
<?php
declare(strict_types=1);
$db = new PDO('sqlite:' . getenv('DB_DATABASE'));
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, password_hash TEXT,
    token_version INTEGER DEFAULT 1, remember_token TEXT, email_verified_at TEXT, two_factor_secret TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$db->exec(file_get_contents('database/migrations/totp-enrollment.sql'));
$insert = $db->prepare('INSERT INTO users (name, email, password_hash, two_factor_secret) VALUES (?, ?, ?, ?)');
$hash = password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]);
$insert->execute(['Fixture', 'member@example.test', $hash, null]);
$insert->execute(['MFA fixture', 'mfa@example.test', $hash, 'JBSWY3DPEHPK3PXP']);
$digest = hash('sha256', str_repeat('A', 32));
$db->prepare('INSERT INTO auth_totp_recovery_codes (user_id, digest) VALUES (2, ?)')->execute([$digest]);
PHP

php -d variables_order=EGPCS -S "$address" -t public server.php > "$fixture/server.log" 2>&1 &
server_pid=$!
for attempt in {1..50}; do
    grep -q 'Development Server .* started' "$fixture/server.log" && break
    kill -0 "$server_pid" 2>/dev/null || break
    sleep 0.1
done

request() {
    local path=$1 expected=$2 actual
    shift 2
    actual=$(curl --noproxy '*' --silent --show-error --max-time 10 \
        --header 'Accept: application/json' --dump-header "$fixture/headers" \
        --output "$fixture/body" --write-out '%{http_code}' "$@" "$origin$path")
    if [[ "$actual" != "$expected" ]]; then
        echo "Expected $expected for $path, got $actual." >&2
        return 1
    fi
}
auth() {
    local path=$1 expected=$2
    shift 2
    request "/api/v2/auth/$path" "$expected" "$@"
    tr -d '\r' < "$fixture/headers" | grep -Eiq '^cache-control: (private, )?no-store$'
    if grep -qi '^set-cookie:' "$fixture/headers"; then
        echo "JSON auth unexpectedly set a session cookie for $path." >&2
        return 1
    fi
}
json=(-H 'Content-Type: application/json')
request /sign-in 419 --data 'email=member@example.test&password=fixture-password'
request /api/v2/auth/register 419 "${json[@]}" --data '{}'
auth login 415 --data 'email=member@example.test&password=fixture-password'
auth login 422 "${json[@]}" --data '{"email":["member@example.test"],"password":"fixture-password"}'
auth login 401 "${json[@]}" --data '{"email":"member@example.test","password":"wrong-password"}'
jq -e '.error == "Invalid credentials" and (.data | not)' "$fixture/body" > /dev/null
auth login 200 "${json[@]}" --data '{"email":" Member@example.test ","password":"fixture-password"}'
jq -e '.data.user_id == 1 and .data.tokens.token_type == "Bearer" and .data.tokens.expires_in > 0' "$fixture/body" > /dev/null
access=$(jq -er '.data.tokens.access_token' "$fixture/body")
refresh=$(jq -er '.data.tokens.refresh_token' "$fixture/body")
auth me 401
auth me 200 -H "Authorization: Bearer $access"
jq -e '.data.user_id == 1' "$fixture/body" > /dev/null
auth me 401 -H "Authorization: Bearer $refresh"
auth refresh 401 "${json[@]}" --data "$(jq -nc --arg token "$access" '{refresh_token:$token}')"
auth refresh 200 "${json[@]}" --data "$(jq -nc --arg token "$refresh" '{refresh_token:$token}')"
new_access=$(jq -er '.data.tokens.access_token' "$fixture/body")
new_refresh=$(jq -er '.data.tokens.refresh_token' "$fixture/body")
test "$refresh" != "$new_refresh"
auth me 200 -H "Authorization: Bearer $new_access"
auth logout 204 -X POST -H "Authorization: Bearer $new_access"
auth me 401 -H "Authorization: Bearer $new_access"
auth refresh 401 "${json[@]}" --data "$(jq -nc --arg token "$new_refresh" '{refresh_token:$token}')"

auth login 202 "${json[@]}" --data '{"email":"mfa@example.test","password":"fixture-password"}'
jq -e '.data.requires_2fa and (.data | has("tokens") | not)' "$fixture/body" > /dev/null
challenge=$(jq -er '.data.challenge_token' "$fixture/body")
auth me 401 -H "Authorization: Bearer $challenge"
challenge_body=$(jq -nc --arg token "$challenge" '{challenge_token:$token,code:"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
auth two-factor 200 "${json[@]}" --data "$challenge_body"
jq -e '.data.user_id == 2 and .data.tokens.token_type == "Bearer"' "$fixture/body" > /dev/null
mfa_refresh=$(jq -er '.data.tokens.refresh_token' "$fixture/body")
auth two-factor 401 "${json[@]}" --data "$challenge_body"
refresh_body=$(jq -nc --arg token "$mfa_refresh" '{refresh_token:$token}')
auth refresh 200 "${json[@]}" --data "$refresh_body"
rotated_access=$(jq -er '.data.tokens.access_token' "$fixture/body")
auth refresh 401 "${json[@]}" --data "$refresh_body"
auth me 401 -H "Authorization: Bearer $rotated_access"
echo 'JSON auth passed: login, bearer access, refresh rotation and replay rejection, revocation, two-factor, and browser CSRF.'
