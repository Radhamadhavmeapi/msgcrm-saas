<?php

namespace App\Http\Middleware;

use App\Models\Reseller;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reseller panel: only the reseller's owner account, and only while the reseller is active.
 * The reseller is bound in the container so controllers can only ever touch their own data.
 */
class EnsureReseller
{
    public function handle(Request $request, Closure $next): Response
    {
        $reseller = $request->user()?->ownedReseller;

        abort_unless($reseller, 403);
        abort_unless($reseller->isActive(), 403, __('This reseller account is suspended.'));

        app()->instance(Reseller::class, $reseller);

        // Partners accept the current partner agreement before using the panel (version in Settings → partners.agreement_version).
        if ($reseller->isPartner() && $reseller->agreement_version !== Settings::get('partners.agreement_version') && ! $request->is('reseller/agreement')) {
            return redirect()->route('reseller.agreement');
        }

        return $next($request);
    }
}
