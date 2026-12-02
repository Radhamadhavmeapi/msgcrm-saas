<?php

namespace App\Http\Controllers;

use App\Support\Branding\Brand;
use Illuminate\Http\JsonResponse;

/** Web app manifest (installable PWA), in the current brand's name (reseller domains get theirs). */
class ManifestController extends Controller
{
    public function __invoke(Brand $brand): JsonResponse
    {
        $name = $brand->appName;
        $p = $brand->isPlatform() ? '' : 'neutral-'; // white-label domains never get the MsgCRM icons

        return response()->json([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => __('WhatsApp CRM: Live Chat, campaigns and automation.'),
            'start_url' => '/live-chat?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#0a1f1a',
            'theme_color' => $brand->isPlatform() ? '#16bf8b' : ($brand->primaryColor ?: '#0f9f6e'),
            'icons' => [
                ['src' => '/icons/'.$p.'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icons/'.$p.'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/icons/'.$p.'maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('Live Chat'), 'url' => '/live-chat'],
                ['name' => __('Quick Send'), 'url' => '/quick-send'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }
}
