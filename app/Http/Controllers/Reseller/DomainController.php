<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
use App\Models\ResellerDomain;
use App\Support\Audit;
use App\Support\Branding\BrandResolver;
use App\Support\Branding\DomainVerifier;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Custom domains: add, DNS verification (TXT ownership + CNAME/A routing), SSL status. Certificates
 * and nginx server blocks are issued by scripts/provision-domains.sh (root) for verified domains.
 */
class DomainController extends Controller
{
    public function index(Reseller $reseller): Response
    {
        return Inertia::render('reseller/domains', [
            'domains' => $reseller->domains()->latest()->get()->map(fn (ResellerDomain $d) => [
                'id' => $d->id,
                'domain' => $d->domain,
                'verified' => $d->verified_at !== null,
                'ssl_status' => $d->ssl_status,
                'txt_name' => $d->txtRecordName(),
                'txt_value' => $d->verification_token,
                'last_error' => $d->last_error,
                'last_checked_at' => $d->last_checked_at?->toIso8601String(),
                'created_at' => $d->created_at->toIso8601String(),
            ]),
            'cnameTarget' => config('msgsaas.custom_domain_cname_target'),
            'fallbackHost' => config('msgsaas.reseller_subdomain_base')
                ? $reseller->slug.'.'.config('msgsaas.reseller_subdomain_base')
                : null,
        ]);
    }

    public function store(Request $request, Reseller $reseller, BrandResolver $resolver): RedirectResponse
    {
        $request->merge(['domain' => Str::lower(trim((string) $request->input('domain'), " \t\n\r\0\x0B./"))]);

        $data = $request->validate([
            'domain' => [
                'required', 'string', 'max:253',
                // A hostname with at least one dot: labels of letters, digits and hyphens.
                'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::unique(ResellerDomain::class, 'domain'),
                function (string $attribute, string $value, Closure $fail) use ($resolver) {
                    $reserved = [...$resolver->platformHosts(), ...config('msgsaas.reserved_domain_suffixes')];

                    foreach ($reserved as $suffix) {
                        if ($value === $suffix || Str::endsWith($value, '.'.$suffix)) {
                            $fail(__('This domain cannot be used.'));
                        }
                    }
                },
            ],
        ]);

        $domain = $reseller->domains()->create(['domain' => $data['domain']]);
        Audit::log('reseller.domain_added', $domain, ['domain' => $domain->domain], resellerId: $reseller->id);

        $this->toast(__('Domain added. Add the DNS records below to verify it.'));

        return back();
    }

    public function verify(Reseller $reseller, DomainVerifier $verifier, int $domain): RedirectResponse
    {
        $row = $reseller->domains()->findOrFail($domain);
        $ok = $verifier->check($row);
        $this->toast($ok ? __('Domain verified. SSL is being set up; this can take a few minutes.') : ($row->last_error ?? __('Not verified yet.')), $ok ? 'success' : 'error');

        return back();
    }

    public function destroy(Reseller $reseller, int $domain): RedirectResponse
    {
        $row = $reseller->domains()->findOrFail($domain);
        Audit::log('reseller.domain_removed', $row, ['domain' => $row->domain], resellerId: $reseller->id);
        $row->delete();

        $this->toast(__('Domain removed.'));

        return back();
    }
}
