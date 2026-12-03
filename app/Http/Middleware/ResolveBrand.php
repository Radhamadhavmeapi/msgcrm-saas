<?php

namespace App\Http\Middleware;

use App\Models\Reseller;
use App\Support\Branding\Brand;
use App\Support\Branding\BrandResolver;
use App\Support\Partners\Partners;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the brand from the request host. Unknown hosts get a 404 (we only answer for our own
 * domains and verified reseller domains); a suspended reseller's domains show an unavailable page.
 */
class ResolveBrand
{
    /** Plain cookie (not encrypted, not secret): the partner slug chosen via /p/<slug>. */
    public const FALLBACK_COOKIE = 'partner_brand';

    public function __construct(private BrandResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $brand = $this->resolver->resolve($request->getHost());

        abort_if($brand === null, 404);

        // Partner custom domain sleeping (or a free white-label not live yet): neutral page, link to the fallback login.
        if ($brand->reseller && $this->resolver->matchedVia === 'domain' && $brand->reseller->domainSleeping()) {
            return response()->view('domain-sleeping', ['loginUrl' => Partners::fallbackUrl($brand->reseller)], 503);
        }

        // Fallback on the platform host: /p/<partner-slug> sets a cookie so the partner's customers sign in under its brand.
        $slug = $request->cookies->get(self::FALLBACK_COOKIE);
        if ($brand->isPlatform() && is_string($slug) && preg_match('/^[a-z0-9-]{1,63}$/', $slug) && ! $request->is('admin', 'admin/*', 'reseller', 'reseller/*', 'p/*', 'docs', 'docs/*', 'api/*')) {
            $r = Reseller::with('branding')->where('slug', $slug)->first();
            if ($r && $r->isActive()) {
                $brand = Brand::forReseller($r, fallback: true);
            }
        }

        // Suspended reseller: their domain stays up only if the admin chose "customers keep working".
        if ($brand->reseller && ! $brand->reseller->isActive() && ! $brand->reseller->customers_keep_working) {
            return response()->view('brand-unavailable', ['brand' => $brand], 503);
        }

        app()->instance(Brand::class, $brand);

        return $next($request);
    }
}
