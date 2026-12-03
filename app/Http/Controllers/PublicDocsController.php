<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\DocsController;
use App\Models\HelpFeedback;
use App\Models\WebhookEndpoint;
use App\Support\Branding\Brand;
use App\Support\Docs\HelpCentre;
use App\Support\Settings\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Public docs (no login): help centre (/docs, /docs/{article}) and API reference (/docs/api), EN + HI. */
class PublicDocsController extends Controller
{
    public function index(Brand $brand): Response
    {
        return Inertia::render('public/docs', [
            ...self::listing(app()->getLocale(), $brand->appName),
            'article' => null,
            ...$this->shared($brand),
        ]);
    }

    public function article(Brand $brand, string $article): Response
    {
        $locale = app()->getLocale();
        $a = HelpCentre::article($article, $locale, $brand->appName, 'docs');
        abort_unless($a, 404);

        return Inertia::render('public/docs', [
            ...self::listing($locale, $brand->appName),
            'article' => $a,
            ...$this->shared($brand),
        ])->withViewData(['seoHtml' => '<h1>'.e($a['title']).'</h1>'.$a['html']]);
    }

    /** JSON search for the docs search box (public and in-app). */
    public function search(Request $request, Brand $brand): JsonResponse
    {
        $q = mb_substr((string) $request->query('q', ''), 0, 100);
        $locale = in_array($request->query('lang'), HelpCentre::LOCALES, true) ? $request->query('lang') : app()->getLocale();

        return response()->json(['results' => HelpCentre::search($q, $locale, $brand->appName)]);
    }

    /** "Was this helpful?" vote. One per visitor and guide; a second vote (or a comment) updates it. */
    public function feedback(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:60'],
            'locale' => ['required', 'in:'.implode(',', HelpCentre::LOCALES)],
            'helpful' => ['required', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'source' => ['nullable', 'in:public,app'],
        ]);
        abort_unless(isset(HelpCentre::files()[$data['slug']]), 404);
        $user = $request->user();
        $fp = hash('sha256', $user ? 'u:'.$user->id : 'v:'.$request->ip().'|'.$request->userAgent().'|'.config('app.key'));
        HelpFeedback::updateOrCreate(['slug' => $data['slug'], 'fingerprint' => $fp], [
            'locale' => $data['locale'], 'helpful' => $data['helpful'], 'user_id' => $user?->id,
            'source' => $data['source'] ?? 'public',
            ...(array_key_exists('comment', $data) ? ['comment' => $data['comment'] ? trim($data['comment']) : null] : []),
        ]);

        return response()->json(['ok' => true]);
    }

    /** Sections + guide index for the sidebar. @return array<string, mixed> */
    public static function listing(string $locale, string $appName): array
    {
        return ['sections' => HelpCentre::sections($locale), 'articles' => HelpCentre::index($locale, $appName)];
    }

    public function api(Brand $brand): Response
    {
        return Inertia::render('public/api-docs', [
            'spec' => DocsController::document(),
            'apiBase' => 'https://loginapi.msgcrm.in/api/v1',
            'events' => WebhookEndpoint::EVENTS,
            'backoff' => Webhooks::BACKOFF,
            ...$this->shared($brand),
        ]);
    }

    public function sitemap(Request $request): HttpResponse
    {
        abort_unless((bool) (Settings::get('general.search_indexing') ?? true), 404);
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $paths = ['/docs', '/docs/api', ...array_map(fn ($a) => '/docs/'.$a['slug'], HelpCentre::index('en', 'x'))];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ($paths as $p) {
            foreach (['en', 'hi'] as $lang) {
                $xml .= '  <url><loc>'.e($base.$p.($lang === 'hi' ? '?lang=hi' : '')).'</loc>'
                    .'<xhtml:link rel="alternate" hreflang="en" href="'.e($base.$p).'"/>'
                    .'<xhtml:link rel="alternate" hreflang="hi" href="'.e($base.$p.'?lang=hi').'"/>'
                    .'<changefreq>weekly</changefreq><priority>'.($p === '/docs' ? '0.8' : '0.6').'</priority></url>'."\n";
            }
        }

        return response($xml."</urlset>\n", 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * robots.txt for the domain being visited: platform and reseller domains list their own sitemap;
     * the API host and "indexing off" block everything. Extra rules come from Admin → Settings.
     */
    public function robots(Request $request): HttpResponse
    {
        $host = $request->getHost();
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $api = $host === strtolower((string) config('msgsaas.api_host'));
        $indexing = (bool) (Settings::get('general.search_indexing') ?? true);
        if ($api || ! $indexing) {
            $txt = "User-agent: *\nDisallow: /\n";
        } else {
            $txt = "User-agent: *\nAllow: /docs\nAllow: /login\nAllow: /register\nDisallow: /admin\nDisallow: /reseller\nDisallow: /api/\nDisallow: /internal/\nDisallow: /exports\nDisallow: /settings\nDisallow: /support\n\nSitemap: {$base}/sitemap.xml\n";
            $extra = trim((string) Settings::get('general.robots_extra'));
            if ($extra !== '') {
                $txt .= "\n".$extra."\n";
            }
        }

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** @return array<string, mixed> */
    private function shared(Brand $brand): array
    {
        return ['brandName' => $brand->appName, 'loggedIn' => auth()->check(), 'support' => ['email' => $brand->supportEmail, 'whatsapp' => $brand->supportWhatsapp ?: $brand->supportPhone]];
    }
}
