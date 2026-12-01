<?php

namespace App\Support;

use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Dashboard KPIs for a workspace: last 14 days vs the 14 before, plus a daily series.
 */
class DashboardStats
{
    public const DAYS = 14;

    /**
     * @return array<string, mixed>
     */
    public static function for(Workspace $workspace): array
    {
        $tz = $workspace->timezone;
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays(self::DAYS - 1);
        $prevFrom = $from->subDays(self::DAYS);

        $base = fn () => Message::withoutGlobalScopes()->where('workspace_id', $workspace->id);

        // Daily counts in the workspace's time zone (dates computed in PHP to stay DB-agnostic).
        $rows = $base()->where('created_at', '>=', $prevFrom->utc())->get(['direction', 'status', 'created_at']);

        $series = [];

        for ($d = $from; $d <= $today; $d = $d->addDay()) {
            $series[$d->toDateString()] = ['date' => $d->toDateString(), 'sent' => 0, 'delivered' => 0, 'read' => 0, 'replies' => 0];
        }

        $prev = ['sent' => 0, 'delivered' => 0, 'read' => 0, 'replies' => 0];

        foreach ($rows as $m) {
            $local = $m->created_at->clone()->setTimezone($tz);
            $day = $local->toDateString();
            $bucket = null;

            if (isset($series[$day])) {
                $bucket = &$series[$day];
            } elseif ($local->greaterThanOrEqualTo($prevFrom)) {
                $bucket = &$prev;
            }

            if ($bucket === null) {
                unset($bucket);

                continue;
            }

            if ($m->direction === 'in') {
                $bucket['replies']++;
            } else {
                $bucket['sent']++;
                $bucket['delivered'] += in_array($m->status, ['delivered', 'read'], true) ? 1 : 0;
                $bucket['read'] += $m->status === 'read' ? 1 : 0;
            }

            unset($bucket);
        }

        $series = array_values($series);
        $sum = fn (string $key) => array_sum(array_column($series, $key));
        $sent = $sum('sent');
        $rate = fn (int $part, int $total) => $total > 0 ? round($part / $total * 100, 1) : null;

        $numbers = WaNumber::withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('deleted_at')->orderByRaw("status = 'connected' desc")->latest()->limit(5)->get();
        $connected = WaNumber::withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('deleted_at')->where('status', 'connected')->count();

        $prevDeliveredRate = $rate($prev['delivered'], $prev['sent']);
        $prevReadRate = $rate($prev['read'], $prev['sent']);
        $deliveredRate = $rate($sum('delivered'), $sent);
        $readRate = $rate($sum('read'), $sent);

        return [
            'kpis' => [
                'sent' => ['value' => $sent, 'change' => self::change($sent, $prev['sent']), 'trend' => array_column($series, 'sent')],
                'delivered_rate' => ['value' => $deliveredRate, 'change' => $deliveredRate !== null && $prevDeliveredRate ? self::change($deliveredRate, $prevDeliveredRate) : null, 'trend' => array_column($series, 'delivered')],
                'read_rate' => ['value' => $readRate, 'change' => $readRate !== null && $prevReadRate ? self::change($readRate, $prevReadRate) : null, 'trend' => array_column($series, 'read')],
                'replies' => ['value' => $sum('replies'), 'change' => self::change($sum('replies'), $prev['replies']), 'trend' => array_column($series, 'replies')],
                'active_numbers' => ['value' => $connected, 'change' => null, 'trend' => array_fill(0, self::DAYS, $connected)],
            ],
            'series' => $series,
            'numbers' => $numbers->map(fn (WaNumber $n) => [
                'id' => $n->id,
                'name' => $n->name,
                'phone' => $n->phone,
                'status' => $n->status,
                'last_seen' => $n->last_seen_at?->toIso8601String(),
            ])->all(),
            'campaigns' => [],
        ];
    }

    /**
     * Percentage change between two periods; null when there is no base to compare with.
     */
    public static function change(int|float $current, int|float $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }
}
