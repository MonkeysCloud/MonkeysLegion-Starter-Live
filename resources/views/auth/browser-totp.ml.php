<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authenticator settings — MonkeysLegion</title>
</head>
<body>
<main>
    <h1>Authenticator settings</h1>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($screen === 'setup')
        @if($secret !== '')
            <p>Add a time-based account in your authenticator app. This setup expires in 10 minutes.</p>
            <p>Setup key: <code id="setup-key">{{ $secret }}</code></p>
            <p>Provisioning URI: <code id="provisioning-uri">{{ $uri }}</code></p>
        @endif
        <form method="post" action="/account/two-factor/confirm">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="confirm-code">Authenticator code</label>
            <input id="confirm-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            <button type="submit">Enable authenticator</button>
        </form>
        <a href="/account/two-factor">Back to settings</a>
    @elseif($screen === 'enabled')
        <p>Authenticator protection is enabled. Enter your password and a fresh authenticator code to make changes. Recovery codes cannot be used here.</p>
        <form method="post" action="/account/two-factor/recovery-codes">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="manage-password">Current password</label>
            <input id="manage-password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
            <label for="manage-code">Authenticator code</label>
            <input id="manage-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            <button type="submit">Replace recovery codes</button>
            <button type="submit" formaction="/account/two-factor/disable">Disable authenticator</button>
        </form>
        <a href="/account">Back to account</a>
    @elseif($screen === 'recovery')
        <h2>Save your recovery codes</h2>
        <p>Store these codes somewhere safe. Each works once instead of an authenticator code at sign-in. They will not be shown again.</p>
        <ul id="recovery-codes">
        @foreach($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
        </ul>
        <p>You have been signed out. Use a fresh authenticator code or a recovery code when signing in again.</p>
        <a href="/sign-in">Sign in again</a>
    @elseif($screen === 'removed')
        <p>Authenticator protection is disabled and previous recovery codes are invalid. You have been signed out.</p>
        <a href="/sign-in">Sign in again</a>
    @else
        <p>Authenticator protection is not enabled.</p>
        <form method="post" action="/account/two-factor/begin">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="setup-password">Current password</label>
            <input id="setup-password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
            <button type="submit">Start authenticator setup</button>
        </form>
        <a href="/account">Back to account</a>
    @endif
</main>
</body>
</html>
