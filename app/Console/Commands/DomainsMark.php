<?php

namespace App\Console\Commands;

use App\Models\ResellerDomain;
use Illuminate\Console\Command;

/** Called by scripts/provision-domains.sh after issuing (active) or failing (failed --error=…). */
class DomainsMark extends Command
{
    protected $signature = 'domains:mark {domain} {status : active|failed} {--error=}';

    protected $description = 'Record the SSL result for a reseller domain';

    public function handle(): int
    {
        $status = (string) $this->argument('status');
        if (! in_array($status, ['active', 'failed'], true)) {
            $this->error('status must be active or failed');

            return self::INVALID;
        }
        $d = ResellerDomain::where('domain', (string) $this->argument('domain'))->firstOrFail();
        $d->forceFill(['ssl_status' => $status, 'last_error' => $status === 'failed' ? mb_substr((string) $this->option('error'), 0, 500) : null])->save();
        if ($status === 'active') {
            \App\Support\Branding\SslChecker::check($d); // confirm the new certificate right away
        }
        $this->info("{$d->domain}: {$status}");

        return self::SUCCESS;
    }
}
