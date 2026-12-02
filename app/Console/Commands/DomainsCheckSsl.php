<?php

namespace App\Console\Commands;

use App\Models\ResellerDomain;
use App\Support\Branding\SslChecker;
use Illuminate\Console\Command;

/** Hourly: real TLS check of every verified reseller domain (expiry, chain, host name). */
class DomainsCheckSsl extends Command
{
    protected $signature = 'domains:check-ssl {domain? : Only this domain}';

    protected $description = 'Check the SSL certificate of verified reseller domains';

    public function handle(): int
    {
        $q = ResellerDomain::whereNotNull('verified_at');
        if ($this->argument('domain')) {
            $q->where('domain', strtolower((string) $this->argument('domain')));
        }
        $q->each(function (ResellerDomain $d) {
            SslChecker::check($d);
            $this->line($d->domain.': '.($d->ssl_check_error ? 'INVALID ('.$d->ssl_check_error.')' : 'valid until '.$d->ssl_valid_until?->toDateString()));
        });

        return self::SUCCESS;
    }
}
