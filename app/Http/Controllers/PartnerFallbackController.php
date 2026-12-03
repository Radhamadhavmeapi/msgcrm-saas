<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveBrand;
use App\Models\Reseller;
use Illuminate\Http\RedirectResponse;

/**
 * https://login.msgcrm.in/p/<partner-slug>: the partner's customers sign in on our domain under the partner's brand
 * (used while the partner's custom domain sleeps, or before it is set up). /p/-/clear goes back to the platform brand.
 */
class PartnerFallbackController extends Controller
{
    public function show(string $slug): RedirectResponse
    {
        $r = Reseller::where('slug', $slug)->first();
        abort_unless($r && $r->isActive(), 404);

        return redirect('/login')->withCookie(cookie(ResolveBrand::FALLBACK_COOKIE, $r->slug, 60 * 24 * 60, '/', null, true, true, false, 'lax'));
    }

    public function clear(): RedirectResponse
    {
        return redirect('/login')->withCookie(cookie()->forget(ResolveBrand::FALLBACK_COOKIE));
    }
}
