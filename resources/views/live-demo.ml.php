<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ $csrf }}">
    <title>Live starter example</title>
    {!! $liveStyles !!}
</head>
<body>
    <main>
        <h1>Live starter example</h1>
        <div m-data="{ local: 0 }">
            <p>Browser count: <output id="browser-count" m-text="local" aria-live="polite">0</output></p>
            <button type="button" m-on:click="local++">Increment in the browser</button>
        </div>
        {!! $component !!}
        <p><a href="/">Back to the welcome page</a></p>
    </main>
    <script src="/assets/monkeysjs.min.js" nonce="{{ $nonce ?? '' }}"></script>
    <script nonce="{{ $nonce ?? '' }}">window.MLLive?.boot();</script>
</body>
</html>
