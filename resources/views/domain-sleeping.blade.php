<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Temporarily unavailable</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f6f7f9; color: #1f2933; }
        main { max-width: 26rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.4rem; margin: 0 0 .5rem; }
        p { color: #52606d; line-height: 1.6; }
        a { display: inline-block; margin-top: 1rem; padding: .6rem 1.2rem; border-radius: .6rem; background: #1f2933; color: #fff; text-decoration: none; }
    </style>
</head>
<body>
<main>
    {{-- Neutral on purpose: no brand name, no platform name. --}}
    <h1>This page is temporarily unavailable</h1>
    <p>Existing customers can still sign in and use their account.</p>
    <a href="{{ $loginUrl }}">Customer sign-in</a>
</main>
</body>
</html>
