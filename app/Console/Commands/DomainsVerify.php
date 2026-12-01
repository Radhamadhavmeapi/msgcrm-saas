<?php

namespace App\Console\Commands;

use App\Models\ResellerDomain;
use App\Support\Branding\DomainVerifier;
use Illuminate\Console\Command;

/** DNS checks for reseller domains not verified yet (scheduled every 10 minutes). */
class DomainsVerify extends Command
{
    protected $signature = 'domains:verify';

    protected $description = 'Verify DNS of pending reseller custom domains';

    public function handle(DomainVerifier $verifier): int
    {
        $n = 0;
        ResellerDomain::whereNull('verified_at')->where('created_at', '>', now()->subDays(14))->each(function ($d) use ($verifier, &$n) {
            $n += (int) $verifier->check($d);
        });
        $this->info("Verified: {$n}");

        return self::SUCCESS;
    }
}
