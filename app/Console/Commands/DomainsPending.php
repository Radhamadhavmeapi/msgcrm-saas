<?php

namespace App\Console\Commands;

use App\Models\ResellerDomain;
use Illuminate\Console\Command;

/** JSON list of verified domains waiting for SSL; read by scripts/provision-domains.sh. */
class DomainsPending extends Command
{
    protected $signature = 'domains:pending';

    protected $description = 'List verified reseller domains waiting for SSL (JSON)';

    public function handle(): int
    {
        $this->line(json_encode(ResellerDomain::whereNotNull('verified_at')->where('ssl_status', 'issuing')->whereHas('reseller', fn ($q) => $q->where('status', 'active'))->pluck('domain')->all()));

        return self::SUCCESS;
    }
}
