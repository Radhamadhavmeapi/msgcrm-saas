<?php

namespace App\Jobs;

use App\Support\AdminAlerts\AlertWhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Works through the admin-alert WhatsApp queue (AlertWhatsApp). Dispatched a few seconds after an alert so a
 * burst can be bundled; the scheduler also runs it every minute (quiet hours, retries, backlog).
 */
class ProcessAdminAlertWhatsApp implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 110;

    public int $uniqueFor = 60;

    public static function dispatchSoon(): void
    {
        self::dispatch()->delay(now()->addSeconds(15))->afterCommit();
    }

    public function handle(AlertWhatsApp $wa): void
    {
        $wa->process();
    }
}
