<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account settings — MonkeysLegion</title>
</head>
<body>
<main>
    <a href="/account">Back to your account</a>
    @if($error !== '')
        <p role="alert">{{ $error }}</p>
    @endif
    @if($screen === 'sessions')
        <h1>Active browser sessions</h1>
        <p>These are the browsers signed in to your account. Browser descriptions are reported by each browser.</p>
        <ul>
            @foreach($devices as $device)
                <li>
                    {{ $device['user_agent'] }} — Last active {{ $device['seen'] }}
                    @if($device['current'])
                        <strong>This browser</strong>
                    @else
                        <form method="post" action="/account/sessions/revoke">
                            <input type="hidden" name="_csrf" value="{{ $csrf }}">
                            <input type="hidden" name="device" value="{{ $device['id'] }}">
                            <button type="submit">Sign out this browser</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
        <form method="post" action="/sign-out">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <button type="submit">Sign out of this browser</button>
        </form>
    @else
        <h1>Permanently delete your account</h1>
        <p>Deletion signs you out of all browsers. This cannot be undone.</p>
        <form method="post" action="/account/delete">
            <input type="hidden" name="_csrf" value="{{ $csrf }}">
            <label for="password">Current password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
            @if($requiresTotp)
                <label for="code">Fresh six-digit authenticator code (not a recovery code)</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            @endif
            <label><input type="checkbox" name="confirm" value="delete" required> I understand my account will be permanently deleted.</label>
            <button type="submit">Permanently delete my account</button>
        </form>
    @endif
</main>
</body>
</html>
