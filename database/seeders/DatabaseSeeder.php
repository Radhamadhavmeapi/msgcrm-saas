<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the super admin and demo reseller/workspace (see App\Console\Commands\DemoAccounts).
     * Logins go to $HOME/.secrets, never to the console.
     */
    public function run(): void
    {
        Artisan::call('msgsaas:demo-accounts');
        $this->command?->info(trim(Artisan::output()));
    }
}
