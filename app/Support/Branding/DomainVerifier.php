<?php

namespace App\Support\Branding;

use App\Models\ResellerDomain;
use App\Support\Audit;

/**
 * Ownership: TXT _domain-verify.<domain> = token (the old _msgcrm-verify.<domain> is still accepted). Routing: CNAME to the platform host, or an A record
 * with the platform's IP. Both must hold; then SSL issuing is queued for the server's provisioning job.
 */
class DomainVerifier
{
    public function __construct(private DnsLookup $dns) {}

    public function check(ResellerDomain $d): bool
    {
        $target = strtolower((string) config('msgsaas.custom_domain_cname_target'));
        $owned = in_array($d->verification_token, $this->dns->txt($d->txtRecordName()), true)
            || in_array($d->verification_token, $this->dns->txt($d->legacyTxtRecordName()), true);
        $cname = $this->dns->cname($d->domain);
        $platformIps = $this->dns->a($target);
        $routed = in_array($target, $cname, true) || ($platformIps && array_intersect($this->dns->a($d->domain), $platformIps));

        $error = match (true) {
            ! $owned => __('TXT record :name not found or has a different value.', ['name' => $d->txtRecordName()]),
            ! $routed => __(':domain must point to :target (CNAME) or its IP address (A record).', ['domain' => $d->domain, 'target' => $target]),
            default => null,
        };

        $wasVerified = $d->verified_at !== null;
        $d->forceFill([
            'last_checked_at' => now(),
            'last_error' => $error,
            'verified_at' => $error ? ($wasVerified ? $d->verified_at : null) : ($d->verified_at ?? now()),
            'ssl_status' => $error ? $d->ssl_status : ($d->ssl_status === 'active' ? 'active' : ($d->ssl_status === 'failed' ? 'failed' : 'issuing')),
        ])->save();

        if (! $error && ! $wasVerified) {
            Audit::log('reseller.domain_verified', $d, ['domain' => $d->domain], resellerId: $d->reseller_id);
        }

        return $error === null;
    }
}
