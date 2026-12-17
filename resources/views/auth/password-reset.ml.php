<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password reset — MonkeysLegion</title>
</head>
<body>
<main>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($reset)
        <h1>Reset password</h1>
        @if($codeRequested)
            <p role="status">If the account is eligible, a code will be sent.</p>
        @endif
        <p>Enter the code from your email and choose a new password (at least 8 characters).</p>
        <form method="post" action="/reset-password">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="token">Reset code</label>
            <input id="token" name="token" autocomplete="one-time-code" maxlength="64" required>
            <label for="password">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
            <button type="submit">Reset password</button>
        </form>
        <p><a href="/forgot-password">Request a new code</a></p>
    @else
        <h1>Forgot password</h1>
        <form method="post" action="/forgot-password">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <button type="submit">Send reset code</button>
        </form>
        <p><a href="/reset-password">I already have a reset code</a></p>
    @endif
    <a href="/sign-in">Back to sign in</a>
</main>
</body>
</html>
