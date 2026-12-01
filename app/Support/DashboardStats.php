<?php

namespace App\Support;

use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Dashboard KPIs for a workspace: last 14 days vs the 14 before, plus a daily series.
 * Message counts are filled from the messages table as modules land (M2 incoming, M4/M5 outgoing).
 */
class DashboardStats
{
    public const DAYS = 14;

    /**
     * @return array<string, mixed>
     */
    public static function for(Workspace $workspace): array
    {
        $today = CarbonImmutable::now($workspace->timezone)->startOfDay();
        $days = collect(range(self::DAYS - 1, 0))->map(fn (int $i) => $today->subDays($i)->toDateString());

        $series = $days->map(fn (string $d) => [
            'date' => $d,
            'sent' => 0,
            'delivered' => 0,
            'read' => 0,
            'replies' => 0,
        ])->values()->all();

        $sum = fn (string $key) => array_sum(array_column($series, $key));
        $sent = $sum('sent');

        return [
            'kpis' => [
                'sent' => ['value' => $sent, 'change' => null, 'trend' => array_column($series, 'sent')],
                'delivered_rate' => ['value' => $sent ? round($sum('delivered') / $sent * 100, 1) : null, 'change' => null, 'trend' => array_column($series, 'delivered')],
                'read_rate' => ['value' => $sent ? round($sum('read') / $sent * 100, 1) : null, 'change' => null, 'trend' => array_column($series, 'read')],
                'replies' => ['value' => $sum('replies'), 'change' => null, 'trend' => array_column($series, 'replies')],
                'active_numbers' => ['value' => 0, 'change' => null, 'trend' => array_fill(0, self::DAYS, 0)],
            ],
            'series' => $series,
            'numbers' => [],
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
