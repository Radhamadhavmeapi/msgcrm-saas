<?php

namespace App\Support\Links;

use App\Models\ChatLink;
use App\Models\LinkClick;
use Illuminate\Http\Request;

/** Privacy-light click analytics: device class, country (from the CDN header if present), referrer host. */
class ClickTracker
{
    public static function record(ChatLink $link, Request $request, string $source = 'link'): void
    {
        $ua = strtolower((string) $request->userAgent());
        $device = match (true) {
            (bool) preg_match('/bot|crawl|spider|preview|facebookexternalhit|whatsapp/', $ua) => 'bot',
            str_contains($ua, 'ipad') || str_contains($ua, 'tablet') => 'tablet',
            (bool) preg_match('/mobi|android|iphone/', $ua) => 'mobile',
            default => 'desktop',
        };
        $country = strtoupper((string) ($request->header('CF-IPCountry') ?: $request->header('X-Country-Code')));
        $ref = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        LinkClick::create([
            'chat_link_id' => $link->id,
            'device' => $device,
            'country' => preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX' ? $country : null,
            'referrer' => $ref && $ref !== $request->getHost() ? mb_substr($ref, 0, 120) : null,
            'source' => in_array($source, ['link', 'widget', 'qr', 'form'], true) ? $source : 'link',
        ]);

        if ($device !== 'bot') {
            ChatLink::withoutGlobalScopes()->whereKey($link->id)->increment('clicks');
        }
    }
}
