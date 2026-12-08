<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\WaNumber;
use App\Support\Platform\DeployWindows;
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
        $drops = DeployWindows::outside(AuditLog::where('action', 'number.disconnected')->where('subject_type', 'WaNumber')->whereIn('subject_id', $ids)
            ->where('created_at', '>=', $week))->selectRaw('subject_id, count(*) as c')->groupBy('subject_id')->pluck('c', 'subject_id');

        $out = [];

        foreach ($numbers as $n) {
            $s = $stats[$n->id] ?? null;
            $f = self::factors($n->status, (int) ($drops[$n->id] ?? 0), (int) ($s->sent ?? 0), (int) ($s->failed ?? 0), (int) ($s->received ?? 0));

            $out[$n->id] = [
                'health' => $f['score'],
                'sent_today' => (int) ($todayStats[$n->id]->sent ?? 0),
                'received_today' => (int) ($todayStats[$n->id]->received ?? 0),
            ];
        }

        return $out;
    }

    /**
     * The score and what moved it (7 days). Each factor carries its points so the page can show
     * exactly why a number scores what it does, and a tip when the factor costs points.
     *
     * @return array{score: int, factors: list<array{key: string, points: int, value: int|float, tip: ?string}>}
     */
    public static function factors(string $status, int $drops, int $sent, int $failed, int $received): array
    {
        $failRate = $sent > 0 ? $failed / $sent : 0;
        $replyRate = $sent > 0 ? min(1, $received / $sent) : 0;
        $down = in_array($status, ['disconnected', 'logged_out'], true);

        $factors = [
            ['key' => 'disconnects', 'points' => -min(40, 10 * $drops), 'value' => $drops, 'tip' => $drops > 0 ? 'tip.disconnects' : null],
            ['key' => 'failures', 'points' => -(int) round($failRate * 50), 'value' => round($failRate * 100, 1), 'tip' => $failRate >= 0.05 ? 'tip.failures' : null],
            ['key' => 'replies', 'points' => (int) round($replyRate * 10), 'value' => round($replyRate * 100, 1), 'tip' => $sent >= 20 && $replyRate < 0.05 ? 'tip.replies' : null],
            ['key' => 'connection', 'points' => $down ? -30 : 0, 'value' => $down ? 0 : 1, 'tip' => $down ? 'tip.connection' : null],
        ];

        $score = 100 + array_sum(array_column($factors, 'points'));

        return ['score' => max(0, min(100, $score)), 'factors' => $factors];
    }
}
