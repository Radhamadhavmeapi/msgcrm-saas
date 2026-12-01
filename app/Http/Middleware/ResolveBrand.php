<?php

namespace App\Http\Middleware;

use App\Support\Branding\Brand;
use App\Support\Branding\BrandResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the brand from the request host. Unknown hosts get a 404 (we only answer for our own
 * domains and verified reseller domains); a suspended reseller's domains show an unavailable page.
 */
class ResolveBrand
{
    public function __construct(private BrandResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $brand = $this->resolver->resolve($request->getHost());

        abort_if($brand === null, 404);

        if ($brand->reseller && ! $brand->reseller->isActive()) {
            return response()->view('brand-unavailable', ['brand' => $brand], 503);
        }

        app()->instance(Brand::class, $brand);

        return $next($request);
    }
}
