<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy (nonce-based) and related headers for HTML pages. Scripts may only come
 * from this origin, from inline scripts carrying the per-request nonce, from Razorpay Checkout or Cloudflare Turnstile.
 * Responses that already set their own CSP (file downloads) keep it. nginx adds HSTS,
 * X-Content-Type-Options, X-Frame-Options and Referrer-Policy for every response.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        if ($response->headers->has('Content-Security-Policy') || Vite::isRunningHot()) {
            return $response;
        }
        if (! str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return $response;
        }

        // Live updates (Reverb / Pusher protocol) from the browser.
        $o = (array) config('reverb.apps.apps.0.options', []);
        $ws = '';
        if (! empty($o['host'])) {
            $tls = ($o['scheme'] ?? 'https') === 'https';
            $port = (int) ($o['port'] ?? ($tls ? 443 : 80));
            $ws = sprintf('%s://%s:%d %s://%s', $tls ? 'wss' : 'ws', $o['host'], $port, $tls ? 'wss' : 'ws', $o['host']);
        }

        $policy = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' https://checkout.razorpay.com https://challenges.cloudflare.com",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self' {$ws} https://*.razorpay.com https://challenges.cloudflare.com",
            "media-src 'self' data: blob:",
            "worker-src 'self' blob:",
            'frame-src https://api.razorpay.com https://checkout.razorpay.com https://challenges.cloudflare.com',
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https://wa.me https://api.whatsapp.com https://*.razorpay.com",
        ];
        $response->headers->set('Content-Security-Policy', implode('; ', $policy));
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self "https://checkout.razorpay.com" "https://api.razorpay.com")');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        return $response;
    }
}
