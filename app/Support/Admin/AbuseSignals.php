<?php

namespace App\Support\Admin;

use App\Models\Contact;
use App\Models\Message;
use App\Models\Workspace;

/**
 * Workspaces that look abusive in the last 24 hours: high failure rate, many opt-outs, or a sudden
 * volume spike against their own 7-day average. Reviewed workspaces stay hidden until the date set.
 */
class AbuseSignals
{
    public const FAILURE_RATE = 20.0;   // % of outgoing messages failed (min 50 sent)

    public const OPTOUTS = 10;          // opt-outs in 24 h (or 3% of messages sent)

    public const SPIKE = 5.0;           // × the 7-day daily average (min 300 sent)

    /** @return list<array<string, mixed>> */
    public static function flagged(): array
    {
        $since = now()->subDay();
        $out = Message::withoutGlobalScopes()->where('direction', 'out')->where('created_at', '>=', $since)
            ->selectRaw("workspace_id, count(*) as sent, sum(case when status = 'failed' then 1 else 0 end) as failed")->groupBy('workspace_id')->get()->keyBy('workspace_id');
        $avg = Message::withoutGlobalScopes()->where('direction', 'out')->whereBetween('created_at', [now()->subDays(8), $since])
            ->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');
        $optouts = Contact::withoutGlobalScopes()->where('opted_out_at', '>=', $since)->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');

        $ids = $out->keys()->merge($optouts->keys())->unique();
        $workspaces = Workspace::with('owner:id,name,email', 'plan:id,name')->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('abuse_reviewed_until')->orWhere('abuse_reviewed_until', '<', now()))->get();

        $rows = [];
        foreach ($workspaces as $ws) {
            $sent = (int) ($out[$ws->id]->sent ?? 0);
            $failed = (int) ($out[$ws->id]->failed ?? 0);
            $opt = (int) ($optouts[$ws->id] ?? 0);
            $daily = ((int) ($avg[$ws->id] ?? 0)) / 7;
            $rate = $sent ? round($failed / $sent * 100, 1) : 0.0;
            $signals = array_values(array_filter([
                $sent >= 50 && $rate >= self::FAILURE_RATE ? 'failures' : null,
                $opt >= self::OPTOUTS || ($sent >= 100 && $opt / max(1, $sent) * 100 >= 3) ? 'optouts' : null,
                $sent >= 300 && $sent >= max(1, $daily) * self::SPIKE ? 'spike' : null,
            ]));
            if (! $signals) {
                continue;
            }
            $rows[] = [
                'workspace' => ['id' => $ws->id, 'name' => $ws->name, 'owner' => $ws->owner?->only(['id', 'name', 'email']), 'plan' => $ws->plan?->name],
                'signals' => $signals, 'sent' => $sent, 'failed' => $failed, 'failure_rate' => $rate, 'optouts' => $opt, 'daily_avg' => (int) round($daily),
                'state' => ['paused' => $ws->sending_suspended_at !== null, 'throttle' => $ws->throttle_per_hour],
                'score' => count($signals) * 10 + min(30, (int) $rate) + min(20, $opt),
            ];
        }
        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $rows;
    }
}
