<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\WaNumber;
use Illuminate\Support\Collection;

/**
 * Number health (0-100) over the last 7 days: disconnects and failed sends lower it, replies
 * raise it a little. Also today's sent / received counts for the number cards.
 */
class NumberHealth
{
    /**
     * @param  Collection<int, WaNumber>  $numbers
     * @return array<int, array{health: int, sent_today: int, received_today: int}>
     */
    public static function for(Collection $numbers): array
    {
        $ids = $numbers->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        $week = now()->subDays(7);
        $today = now()->startOfDay();
        $msgs = fn () => Message::withoutGlobalScopes()->whereIn('wa_number_id', $ids);

        $stats = $msgs()->where('created_at', '>=', $week)
            ->selectRaw("wa_number_id, sum(direction = 'out') as sent, sum(direction = 'out' and status = 'failed') as failed, sum(direction = 'in') as received")
            ->groupBy('wa_number_id')->get()->keyBy('wa_number_id');
        $todayStats = $msgs()->where('created_at', '>=', $today)
            ->selectRaw("wa_number_id, sum(direction = 'out') as sent, sum(direction = 'in') as received")
            ->groupBy('wa_number_id')->get()->keyBy('wa_number_id');
        $drops = AuditLog::where('action', 'number.disconnected')->where('subject_type', 'WaNumber')->whereIn('subject_id', $ids)
            ->where('created_at', '>=', $week)->selectRaw('subject_id, count(*) as c')->groupBy('subject_id')->pluck('c', 'subject_id');

        $out = [];

        foreach ($numbers as $n) {
            $s = $stats[$n->id] ?? null;
            $sent = (int) ($s->sent ?? 0);
            $failRate = $sent > 0 ? (int) ($s->failed ?? 0) / $sent : 0;
            $replyRate = $sent > 0 ? min(1, (int) ($s->received ?? 0) / $sent) : 0;

            $score = 100 - min(40, 10 * (int) ($drops[$n->id] ?? 0)) - (int) round($failRate * 50) + (int) round($replyRate * 10);

            if (in_array($n->status, ['disconnected', 'logged_out'], true)) {
                $score -= 30;
            }

            $out[$n->id] = [
                'health' => max(0, min(100, $score)),
                'sent_today' => (int) ($todayStats[$n->id]->sent ?? 0),
                'received_today' => (int) ($todayStats[$n->id]->received ?? 0),
            ];
        }

        return $out;
    }
}
