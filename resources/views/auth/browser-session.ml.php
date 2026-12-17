<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account — MonkeysLegion</title>
</head>
<body>
<main>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($screen === 'account')
        <h1>Your account</h1>
        <form method="post" action="/sign-out">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <button type="submit">Sign out</button>
        </form>
    @elseif($screen === 'two-factor')
        <h1>Authenticator verification</h1>
        <form method="post" action="/sign-in/two-factor">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="code">Authenticator code</label>
            <input id="code" name="code" autocomplete="one-time-code" maxlength="128" required>
            <button type="submit">Verify code</button>
        </form>
        <a href="/sign-in">Start over</a>
    @else
        <h1>Sign in</h1>
        @if($passwordUpdated)
            <p role="status">Password updated. Sign in with your new password.</p>
        @endif
        <form method="post" action="/sign-in">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="username" maxlength="254" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
            <button type="submit">Sign in</button>
        </form>
        <a href="/forgot-password">Forgot password?</a>
    @endif
</main>
</body>
</html>
