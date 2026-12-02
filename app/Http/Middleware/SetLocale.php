<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale order: signed-in user's preference, then the "locale" cookie, then the app default (English).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('msgsaas.locales'));

        $locale = $request->user()?->locale ?? $request->cookie('locale');
        // Public docs: ?lang=hi links (shareable, crawlable) win for that page.
        if ($request->is('docs', 'docs/*') && in_array($request->query('lang'), $supported, true)) {
            $locale = $request->query('lang');
        }

        App::setLocale(in_array($locale, $supported, true) ? $locale : config('app.locale'));

        return $next($request);
    }
}
