<?php

namespace App\Support\Branding;

use App\Models\Reseller;
use App\Models\Workspace;
use Illuminate\Support\Facades\URL;

/**
 * Runs code (usually sending an email) under a workspace's brand: a reseller customer gets the
 * reseller's name, support email and links on the reseller's own domain. Restores afterwards.
 */
class BrandContext
{
    public static function forWorkspace(Workspace $ws, callable $fn): mixed
    {
        $reseller = $ws->reseller_id ? Reseller::with('branding', 'domains')->find($ws->reseller_id) : null;

        if (! $reseller) {
            return $fn();
        }

        $previous = app()->bound(Brand::class) ? app(Brand::class) : null;
        app()->instance(Brand::class, Brand::forReseller($reseller));
        $host = self::host($reseller);
        $host && URL::forceRootUrl('https://'.$host);

        try {
            return $fn();
        } finally {
            $previous ? app()->instance(Brand::class, $previous) : app()->forgetInstance(Brand::class);
            $host && URL::forceRootUrl(null); // back to the request's own root
        }
    }

    /** Verified custom domain with SSL, else the fallback subdomain, else null (platform host). */
    public static function host(Reseller $r): ?string
    {
        $d = $r->domains->first(fn ($d) => $d->verified_at && $d->ssl_status === 'active');
        if ($d) {
            return $d->domain;
        }
        $base = config('msgsaas.reseller_subdomain_base');

        return $base ? $r->slug.'.'.$base : null;
    }
}
