<?php

namespace App\Console\Commands;

use App\Jobs\CampaignTick;
use App\Models\Campaign;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Safety net for campaign ticks lost to a queue restart: re-arms running campaigns that have not
 * ticked for 3 minutes, and scheduled ones that are due. Runs every minute.
 */
class CampaignWatchdog extends Command
{
    protected $signature = 'campaigns:watchdog';

    protected $description = 'Re-arm stalled or due campaigns';

    public function handle(): int
    {
        $stale = Campaign::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('status', 'running')->where(fn ($w) => $w->whereNull('last_tick_at')->orWhere('last_tick_at', '<', now()->subMinutes(3)))
                ->where(fn ($w) => $w->whereNull('paused_until')->orWhere('paused_until', '<', now())))
            ->orWhere(fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '<=', now())->where(fn ($w) => $w->whereNull('last_tick_at')->orWhere('last_tick_at', '<', now()->subMinutes(3))))
            ->get();

        foreach ($stale as $c) {
            $c->forceFill(['tick_token' => $token = Str::random(24), 'last_tick_at' => now()])->save();
            CampaignTick::dispatch($c->id, $token);
        }

        if ($stale->isNotEmpty()) {
            $this->info('Re-armed '.$stale->count().' campaign(s).');
        }

        return self::SUCCESS;
    }
}
