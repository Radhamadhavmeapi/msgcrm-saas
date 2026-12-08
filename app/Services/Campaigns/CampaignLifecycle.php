<?php

namespace App\Services\Campaigns;

use App\Jobs\CampaignTick;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Start / pause / resume / cancel / retry. Every transition rotates the tick token. */
class CampaignLifecycle
{
    public function __construct(private readonly CampaignRunner $runner) {}

    public function start(Campaign $c): void
    {
        $scheduled = $c->scheduled_at && $c->scheduled_at->isFuture();
        $c->forceFill([
            'status' => $scheduled ? 'scheduled' : 'running',
            'started_at' => $scheduled ? null : ($c->started_at ?? now()),
            'tick_token' => $token = Str::random(24),
            'paused_until' => null,
            'status_reason' => null,
        ])->save();

        $job = CampaignTick::dispatch($c->id, $token);
        if ($scheduled) {
            $job->delay($c->scheduled_at);
        }
        $this->runner->broadcast($c, force: true);
    }

    /** Scheduled -> running (called by the first tick or the watchdog). */
    public function begin(Campaign $c): void
    {
        $c->forceFill(['status' => 'running', 'started_at' => $c->started_at ?? now()])->save();
    }

    public function pause(Campaign $c, string $reason = 'paused_by_user'): void
    {
        $c->forceFill(['status' => 'paused', 'status_reason' => $reason, 'tick_token' => null])->save();
        CampaignRecipient::where('campaign_id', $c->id)->where('status', 'sending')->update(['status' => 'pending']);
        $this->runner->broadcast($c, force: true);
    }

    public function resume(Campaign $c): void
    {
        $c->forceFill(['status' => 'running', 'scheduled_at' => null])->save();
        $this->start($c);
    }

    public function cancel(Campaign $c): void
    {
        $c->forceFill(['status' => 'cancelled', 'status_reason' => null, 'tick_token' => null, 'completed_at' => now()])->save();
        CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', ['pending', 'sending', 'waiting'])->update(['status' => 'skipped', 'error' => 'cancelled']);
        $this->runner->broadcast($c, force: true);
    }

    public function retryFailed(Campaign $c): int
    {
        $n = CampaignRecipient::where('campaign_id', $c->id)->where('status', 'failed')->update(['status' => 'pending', 'error' => null, 'next_at' => null]);

        if ($n > 0) {
            Campaign::whereKey($c->id)->update(['failed' => DB::raw('failed - '.$n)]);
            $c->refresh();
            $c->forceFill(['status' => 'running', 'completed_at' => null, 'scheduled_at' => null])->save();
            $this->start($c);
        }

        return $n;
    }
}
