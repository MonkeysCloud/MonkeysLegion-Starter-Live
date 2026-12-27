<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account — MonkeysLegion</title>
    @if($previewEnabled)
        <script type="module" nonce="{{ $nonce }}" src="/assets/js/validation-preview-demo.js"></script>
    @endif
</head>
<body>
<main>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($notice !== '')
        <p role="status">{{ $notice }}</p>
    @endif
    @if($screen === 'account')
        <h1>Your account</h1>
        <a href="/account/two-factor">Authenticator settings</a>
        <a href="/account/sessions">Active browser sessions</a>
        @if($passkeysEnabled)
            <a href="/account/passkeys">Manage passkeys</a>
        @endif
        <a href="/account/delete">Delete account</a>
        @if($previewEnabled)
            <section aria-labelledby="preview-title">
                <h2 id="preview-title">Validation preview demo</h2>
                @if($previewSaved !== null)
                    <p>Saved in this session: {{ $previewSaved['label'] }} ({{ $previewSaved['quantity'] }})</p>
                @endif
                <form data-validation-preview-demo action="/account/validation-preview-demo" method="post" hidden novalidate>
                    <input type="hidden" name="_csrf" value="{{ $csrf }}">
                    <fieldset>
                        <legend>Example values</legend>
                        <label>Label <input name="label" value="{{ $previewSaved['label'] ?? '' }}" aria-describedby="preview-label-error"></label>
                        <p id="preview-label-error" data-error="label"></p>
                        <label>Quantity <input name="quantity" type="number" value="{{ $previewSaved['quantity'] ?? 1 }}" aria-describedby="preview-quantity-error"></label>
                        <p id="preview-quantity-error" data-error="quantity"></p>
                        <label><input name="includeNote" type="checkbox" aria-describedby="preview-note-error" @if($previewSaved['includeNote'] ?? false) checked @endif> Include a note</label>
                        <p id="preview-note-error" data-error="includeNote"></p>
                        <button type="button" data-check>Check values</button>
                        <button type="submit">Save example values</button>
                    </fieldset>
                    <p role="status"></p>
                </form>
            </section>
        @endif
        <form method="post" action="/sign-out">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <button type="submit">Sign out</button>
        </form>
    @elseif($screen === 'two-factor')
        <h1>Authenticator verification</h1>
        <p>You can enter a saved recovery code instead of an authenticator code.</p>
        <form method="post" action="/sign-in/two-factor">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="code">Authenticator code</label>
            <input id="code" name="code" autocomplete="one-time-code" maxlength="128" required>
            <button type="submit">Verify code</button>
        </form>
        <a href="/sign-in">Start over</a>
    @elseif($screen === 'sign-up')
        <h1>Create an account</h1>
        <form method="post" action="/sign-up">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="name">Name</label>
            <input id="name" name="name" autocomplete="name" minlength="2" maxlength="100" required>
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
            <label for="password-confirmation">Confirm password</label>
            <input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            <button type="submit">Create account</button>
        </form>
        <a href="/sign-in">Already have an account?</a>
    @elseif($screen === 'verify-email')
        <h1>Verify your email</h1>
        <form method="post" action="/verify-email">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="token">Verification code</label>
            <input id="token" name="token" autocomplete="one-time-code" minlength="64" maxlength="64" required>
            <button type="submit">Verify email</button>
        </form>
        <form method="post" action="/verify-email/request">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <button type="submit">Send verification code</button>
        </form>
        <a href="/sign-in">Back to sign in</a>
    @else
        <h1>Sign in</h1>
        @if($accountDeleted)
            <p role="status">Your account was permanently deleted.</p>
        @endif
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
        <a href="/sign-up">Create an account</a>
        <a href="/verify-email">Verify your email</a>
        <a href="/forgot-password">Forgot password?</a>
        @if($passkeysEnabled)
            <a href="/sign-in/passkey">Sign in with a passkey</a>
        @endif
    @endif
</main>
</body>
</html>
