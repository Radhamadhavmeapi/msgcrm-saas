<?php

namespace App\Console\Commands;

use App\Support\Alerts\AlertDispatcher;
use App\Support\Alerts\Watchdog;
use Illuminate\Console\Command;

/** Every minute: check the platform and alert the admin (email, WhatsApp, push), de-duplicated. */
class PlatformWatchdog extends Command
{
    protected $signature = 'platform:watchdog {--dry : print problems without notifying}';

    protected $description = 'Check sites, engine, queue, failed jobs, disk, numbers, backups and SSL; alert the admin';

    public function handle(Watchdog $watchdog, AlertDispatcher $dispatcher): int
    {
        $problems = $watchdog->run();
        if ($this->option('dry')) {
            foreach ($problems as $key => $p) {
                $this->line("[{$p['level']}] {$key}: {$p['title']} | {$p['detail']}");
            }
            $this->info(count($problems).' problem(s)');

            return self::SUCCESS;
        }
        $dispatcher->apply($problems);
        foreach ($dispatcher->sent as $s) {
            $this->line("{$s['event']}: {$s['alert']->key}");
        }

        return self::SUCCESS;
    }
}
