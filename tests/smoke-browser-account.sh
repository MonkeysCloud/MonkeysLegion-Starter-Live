#!/usr/bin/env bash
# Exercise the real front controller, DI, routing, file sessions and global CSRF.
set -euo pipefail
fixture=$(mktemp -d)
address="127.0.0.1:${ACCOUNT_SMOKE_PORT:-18081}"
origin="http://$address"
export APP_ENV=testing APP_DEBUG=false APP_URL="$origin" DB_CONNECTION=sqlite DB_DATABASE="$fixture/users.sqlite"
export SESSION_DRIVER=file SESSION_COOKIE_SECURE=false SESSION_COOKIE_NAME=ml_account_smoke
unset APP_KEY JWT_SECRET PHP_CLI_SERVER_WORKERS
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
foreach (['database/migrations/browser-sessions.sql', 'database/migrations/totp-enrollment.sql',
    'vendor/monkeyscloud/monkeyslegion-auth/migrations/account-actions.sql'] as $path) {
    $db->exec(file_get_contents($path));
}
$db->prepare('INSERT INTO users (name, email, password_hash, email_verified_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
    ->execute(['Fixture', 'member@example.test', password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4])]);
PHP

php -S "$address" -t public server.php > "$fixture/server.log" 2>&1 &
server_pid=$!
for attempt in {1..50}; do
    grep -q 'Development Server .* started' "$fixture/server.log" && break
    kill -0 "$server_pid" 2>/dev/null || break
    sleep 0.1
done

touch "$fixture/first" "$fixture/second"
request() {
    local jar=$1 path=$2 expected=$3 actual
    shift 3
    actual=$(curl --noproxy '*' --silent --show-error --max-time 10 \
        --cookie "$fixture/$jar" --cookie-jar "$fixture/$jar" --header "Origin: $origin" \
        --dump-header "$fixture/headers" --output "$fixture/body" --write-out '%{http_code}' "$@" "$origin$path")
    if [[ "$actual" != "$expected" ]]; then
        echo "Expected $expected for $path, got $actual." >&2
        return 1
    fi
}
csrf() { sed -nE 's/.*name="_csrf" value="([a-f0-9]+)".*/\1/p' "$fixture/body" | sed -n '1p'; }
location() { tr -d '\r' < "$fixture/headers" | grep -Fxiq "location: $1"; }
for browser in first second; do
    request "$browser" /sign-in 200
    token=$(csrf)
    test -n "$token"
    request "$browser" /sign-in 303 --user-agent "$browser test browser" \
        --data "_csrf=$token&email=member%40example.test&password=fixture-password"
    location /account
done
request first /account/sessions 200
grep -q 'This browser' "$fixture/body"
grep -q 'second test browser' "$fixture/body"
token=$(csrf)
device=$(sed -nE 's/.*name="device" value="([a-f0-9]{32})".*/\1/p' "$fixture/body")
test -n "$device"
request first /account/sessions/revoke 419 --data "device=$device"
request first /account/sessions/revoke 303 --data "device=$device&_csrf=$token"
location /account/sessions
request second /account 303
location /sign-in
request first /account/delete 200
token=$(csrf)
request first /account/delete 419 --data 'password=fixture-password&confirm=delete'
request first /account/delete 422 --data "password=not-the-password&confirm=delete&_csrf=$token"
request first /account/delete 303 --data "password=fixture-password&confirm=delete&_csrf=$token"
location /sign-in
request first /sign-in 200
grep -q 'Your account was permanently deleted.' "$fixture/body"
php -r '$db = new PDO("sqlite:" . getenv("DB_DATABASE")); foreach (["users", "auth_browser_sessions"] as $table) {
    if ((int) $db->query("SELECT COUNT(*) FROM " . $table)->fetchColumn() !== 0) exit(1);
}'
echo 'Browser account lifecycle passed over HTTP.'
