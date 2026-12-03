<?php

namespace App\Jobs;

use App\Support\Followups\FollowupSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends queued follow-ups (FollowupSender); the scheduler runs it every minute, manual sends dispatch it at once. */
class ProcessFollowups implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 110;

    public int $uniqueFor = 60;

    public function handle(FollowupSender $sender): void
    {
        $sender->run();
    }
}
