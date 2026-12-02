<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\DocsController;
use App\Models\WebhookEndpoint;
use App\Support\Branding\Brand;
use App\Support\Docs\HelpArticles;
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
            'articles' => HelpArticles::all($brand->appName),
            'article' => null,
            ...$this->shared($brand),
        ]);
    }

    public function article(Brand $brand, string $article): Response
    {
        $a = HelpArticles::find($article, $brand->appName);
        abort_unless($a, 404);

        return Inertia::render('public/docs', [
            'articles' => HelpArticles::all($brand->appName),
            'article' => $a,
            ...$this->shared($brand),
        ]);
    }

    public function api(Brand $brand): Response
    {
        return Inertia::render('public/api-docs', [
            'spec' => DocsController::document(),
            'apiBase' => 'https://loginapi.msgcrm.in/api/v1',
            'events' => WebhookEndpoint::EVENTS,
            'backoff' => \App\Support\Webhooks\Webhooks::BACKOFF,
            ...$this->shared($brand),
        ]);
    }

    public function sitemap(Request $request): HttpResponse
    {
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $paths = ['/docs', '/docs/api', ...array_map(fn ($a) => '/docs/'.$a['id'], HelpArticles::source())];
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

    /** @return array<string, mixed> */
    private function shared(Brand $brand): array
    {
        return ['brandName' => $brand->appName, 'loggedIn' => auth()->check()];
    }
}
