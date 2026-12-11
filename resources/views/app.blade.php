<!DOCTYPE html>
@php($brand = app(\App\Support\Branding\Brand::class))
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'dark') == 'dark']) @if($brand->primaryColor) data-brand style="--brand-primary: {{ $brand->primaryColor }}; --brand-primary-foreground: {{ $brand->primaryForeground() }}" @endif>
    <head>
        <meta charset="utf-8">
        @php($inAndroidApp = \App\Support\AppVersion::fromRequest(request()) !== null)
        {{-- viewport-fit=cover: on iPhone the page runs edge to edge and pads itself with env(safe-area-inset-*) (notch, home bar).
             Not inside the Android app: its WebView already sits between the system bars. --}}
        <meta name="viewport" content="width=device-width, initial-scale=1{{ $inAndroidApp ? '' : ', viewport-fit=cover' }}">
        <meta name="application-name" content="{{ $brand->appName }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "dark" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html { background-color: #eef5f1; }
            html.dark { background-color: #0a1f1a; }
        </style>

        @if($brand->isPlatform())
            {{-- MsgCRM brand kit (or an icon uploaded in Admin -> Settings -> General) --}}
            @if(! $brand->faviconPath || $brand->faviconPath === \App\Support\Branding\Brand::DEFAULT_ICON)
                <link rel="icon" href="/favicon.svg" type="image/svg+xml">
                <link rel="icon" href="/favicon.ico" sizes="48x48">
            @else
                {{-- Uploaded icon only (PNG, ICO or SVG): the type comes from the file, so browsers never skip it --}}
                <link rel="icon" href="{{ \App\Support\Branding\Brand::assetUrl($brand->faviconPath) }}" type="{{ ['svg' => 'image/svg+xml', 'ico' => 'image/x-icon'][strtolower(pathinfo($brand->faviconPath, PATHINFO_EXTENSION))] ?? 'image/png' }}">
            @endif
            <link rel="apple-touch-icon" href="{{ \App\Support\Branding\AppIcons::urls($brand)['apple-touch-icon.png'] }}">
            <meta property="og:site_name" content="{{ $brand->appName }}">
            <meta property="og:title" content="{{ $brand->appName }} — WhatsApp CRM">
            <meta property="og:description" content="Live Chat, campaigns, pipeline and automation for WhatsApp.">
            <meta property="og:image" content="{{ url(\App\Support\Branding\Brand::DEFAULT_OG_IMAGE) }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta name="twitter:card" content="summary_large_image">
        @else
            {{-- White-label: the reseller's icon, or a neutral one (never the MsgCRM brand) --}}
            <link rel="icon" href="{{ $brand->faviconPath ? \App\Support\Branding\Brand::assetUrl($brand->faviconPath) : '/favicon-neutral.svg' }}">
            <link rel="apple-touch-icon" href="{{ \App\Support\Branding\AppIcons::urls($brand)['apple-touch-icon.png'] ?? '/apple-touch-icon-neutral.png' }}">
        @endif
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="{{ $brand->isPlatform() ? '#16bf8b' : ($brand->primaryColor ?: '#0f9f6e') }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ $brand->appName }}">
        {{-- Home-screen app on iPhone: the page draws under the status bar; app.css paints a dark strip behind it (white text). --}}
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        @foreach(\App\Support\Branding\AppIcons::splashLinks($brand) as $splash)
            <link rel="apple-touch-startup-image" media="{{ $splash['media'] }}" href="{{ $splash['href'] }}">
        @endforeach

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $brand->appName }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-primary-foreground">{{ __('Skip to content') }}</a>
        <x-inertia::app />
        @isset($seoHtml)<noscript><article>{!! $seoHtml !!}</article></noscript>@endisset
    </body>
</html>
