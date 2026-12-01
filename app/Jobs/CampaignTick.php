<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\Campaigns\CampaignRunner;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * Runs one tick and schedules the next. Carries the campaign's tick token: pausing, cancelling
 * or restarting changes the token, so stale chained jobs exit without sending.
 */
class CampaignTick implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 55;

    public int $tries = 1;

    public function __construct(public int $campaignId, public string $token) {}

    public function handle(CampaignRunner $runner, CurrentWorkspace $current): void
    {
        $lock = Cache::lock('campaign-tick:'.$this->campaignId, 50);

        if (! $lock->get()) {
            return; // another tick is running; it will schedule the next one
        }

        try {
            $c = Campaign::withoutGlobalScopes()->with('workspace')->find($this->campaignId);

            if (! $c || $c->tick_token !== $this->token) {
                return;
            }

            $wait = $current->runAs($c->workspace, fn () => $runner->tick($c));
            Campaign::withoutGlobalScopes()->whereKey($c->id)->update(['last_tick_at' => now()]);
        } finally {
            $lock->release();
        }

        // The sync driver (tests) runs immediately; chaining there would loop.
        if ($wait !== null && config('queue.default') !== 'sync') {
            self::dispatch($this->campaignId, $this->token)->delay(now()->addSeconds($wait));
        }
    }
}
