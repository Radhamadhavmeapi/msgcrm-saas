<?php

namespace App\Console\Commands;

use App\Support\Security\GeoIp;
use Illuminate\Console\Command;

class SecurityGeoUpdate extends Command
{
    protected $signature = 'security:geo-update';

    protected $description = 'Download the offline IP-to-country database (DB-IP Lite, monthly)';

    public function handle(): int
    {
        $this->info('Installed '.GeoIp::update().' → '.GeoIp::path());

        return self::SUCCESS;
    }
}
