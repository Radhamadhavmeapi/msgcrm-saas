<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brand->appName }}</title>
    <style>
        body { font-family: system-ui, sans-serif; display: grid; place-items: center; min-height: 100vh; margin: 0; background: #f8fafc; color: #0f172a; }
        main { text-align: center; padding: 2rem; max-width: 28rem; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { color: #64748b; margin: 0; }
    </style>
</head>
<body>
<main>
    <h1>{{ $brand->appName }}</h1>
    <p>{{ __('This service is temporarily unavailable.') }}</p>
</main>
</body>
</html>
