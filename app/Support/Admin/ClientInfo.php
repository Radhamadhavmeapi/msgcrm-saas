<?php

namespace App\Support\Admin;

use Illuminate\Http\Request;

/** Device and rough location of a request, for login history and active sessions. */
class ClientInfo
{
    /** "Chrome on Windows", "Safari on iPhone", "WhatsApp-style app" … */
    public static function device(?string $ua): string
    {
        $ua = (string) $ua;
        if ($ua === '') {
            return 'Unknown device';
        }
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            (bool) preg_match('/curl|python|okhttp|Go-http|axios|node-fetch/i', $ua) => 'Script',
            default => 'Browser',
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }

    /**
     * Country / city when a proxy or CDN in front adds them (Cloudflare, nginx GeoIP module).
     * No external lookups: IPs never leave the server.
     */
    public static function location(Request $request): ?string
    {
        $city = $request->header('CF-IPCity') ?? $request->header('X-Geo-City');
        $country = $request->header('CF-IPCountry') ?? $request->header('X-Geo-Country');
        $out = trim(implode(', ', array_filter([$city, $country])));

        return $out !== '' && $out !== 'XX' ? mb_substr($out, 0, 100) : null;
    }
}
