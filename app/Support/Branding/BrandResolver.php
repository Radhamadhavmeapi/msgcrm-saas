<?php

namespace App\Support\Branding;

use App\Models\Reseller;
use App\Models\ResellerDomain;
use Illuminate\Support\Str;

class BrandResolver
{
    /** How the last resellerForHost() matched: "domain" (custom domain) | "subdomain" | null. */
    public ?string $matchedVia = null;

    /**
     * Platform hosts serve the platform brand. Otherwise: a verified reseller custom domain,
     * or "<slug>.<RESELLER_SUBDOMAIN_BASE>". Returns null for hosts we do not serve.
     */
    public function resolve(string $host): ?Brand
    {
        $this->matchedVia = null; // the resolver is shared: never carry the previous request's match over
        $host = Str::lower($host);

        if (in_array($host, $this->platformHosts(), true)) {
            return Brand::platform();
        }

        $reseller = $this->resellerForHost($host);

        return $reseller ? Brand::forReseller($reseller) : null;
    }

    public function resellerForHost(string $host): ?Reseller
    {
        $this->matchedVia = null;
        $domain = ResellerDomain::query()
            ->where('domain', $host)
            ->whereNotNull('verified_at')
            ->with('reseller.branding')
            ->first();

        if ($domain) {
            $this->matchedVia = 'domain';

            return $domain->reseller;
        }

        $base = config('msgsaas.reseller_subdomain_base');

        if ($base && Str::endsWith($host, '.'.$base)) {
            $slug = Str::beforeLast($host, '.'.$base);

            if (! str_contains($slug, '.') && ! in_array($slug, config('msgsaas.reserved_subdomains'), true)) {
                $this->matchedVia = 'subdomain';

                return Reseller::with('branding')->where('slug', $slug)->first();
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function platformHosts(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($h) => $h ? Str::lower($h) : null,
            [
                config('msgsaas.platform_host'),
                config('msgsaas.api_host'),
                parse_url((string) config('app.url'), PHP_URL_HOST),
            ],
        ))));
    }
}
