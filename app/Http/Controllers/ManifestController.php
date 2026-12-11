<?php

namespace App\Http\Controllers;

use App\Support\Branding\AppIcons;
use App\Support\Branding\Brand;
use Illuminate\Http\JsonResponse;

/** Web app manifest (installable PWA), in the current brand's name (reseller domains get theirs). */
class ManifestController extends Controller
{
    public function __invoke(Brand $brand): JsonResponse
    {
        $name = $brand->appName;
        // The brand's colour mark on white (AppIcons); a white-label brand without an uploaded icon/logo (or until
        // its icons are generated) gets the neutral set, never the MsgCRM icons.
        $u = AppIcons::urls($brand);

        return response()->json([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => __('WhatsApp CRM: Live Chat, campaigns and automation.'),
            // id = the old start_url, so phones that installed the app before keep the same app (no duplicate icon).
            'id' => '/live-chat?source=pwa',
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $brand->isPlatform() ? '#16bf8b' : ($brand->primaryColor ?: '#0f9f6e'),
            'icons' => [
                ['src' => $u['icon-192.png'] ?? '/icons/neutral-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $u['icon-512.png'] ?? '/icons/neutral-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $u['maskable-512.png'] ?? '/icons/neutral-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('Live Chat'), 'url' => '/live-chat'],
                ['name' => __('Quick Send'), 'url' => '/quick-send'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }
}
