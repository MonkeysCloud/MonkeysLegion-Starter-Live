<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password reset — MonkeysLegion</title>
    @if($reset && $error === '')
        <script nonce="{{ $nonce }}" src="/assets/js/password-reset.js" defer></script>
    @endif
</head>
<body>
<main>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($reset)
        <h1>Reset password</h1>
        @if($error === '')
            <p id="reset-link-instructions">Open the link from your reset email in a browser with JavaScript enabled.</p>
            <form id="password-reset-form" method="post" action="/reset-password" hidden>
                <input type="hidden" name="_csrf" value="{{ $csrf }}">
                <input type="hidden" name="token" value="">
                <label for="password">New password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                <button type="submit">Reset password</button>
            </form>
        @endif
        <p><a href="/forgot-password">Request a new link</a></p>
    @else
        <h1>Forgot password</h1>
        @if($linkRequested)
            <p role="status">If the account is eligible, a reset link will be sent.</p>
        @endif
        <form method="post" action="/forgot-password">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <button type="submit">Send reset link</button>
        </form>
    @endif
    <a href="/sign-in">Back to sign in</a>
</main>
</body>
</html>
