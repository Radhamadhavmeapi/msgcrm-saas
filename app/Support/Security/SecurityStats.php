<?php

namespace App\Support\Security;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Per-minute security counters (table security_counters) behind Admin → System → Security, the "Attack in progress"
 * pattern alert and the daily summary. Recording never breaks the request that triggers it.
 */
class SecurityStats
{
    /** metric => label (the page's hourly chart and tables). */
    public const METRICS = [
        'login_ok' => 'Sign-ins', 'login_failed' => 'Failed sign-ins', 'lockout' => 'Locked-out sign-ins',
        'reset_request' => 'Password-reset requests', 'reset_blocked' => 'Reset requests refused',
        'signup_attempt' => 'Sign-up attempts', 'signup_ok' => 'Sign-ups', 'signup_blocked' => 'Sign-ups refused',
        'turnstile_failed' => 'Turnstile failures', 'api_refused' => 'API calls refused (401/403)',
        'nginx_blocked' => 'Blocklisted IP hits (nginx)', 'ip_banned' => 'IPs banned (fail2ban)',
    ];

    /** What counts as a blocked (refused) attempt for the attack detector and the summary. */
    public const BLOCKED = ['login_failed', 'lockout', 'reset_blocked', 'signup_blocked', 'turnstile_failed', 'api_refused', 'nginx_blocked'];

    public static function hit(string $metric, int $n = 1): void
    {
        rescue(fn () => DB::table('security_counters')->upsert(
            [['minute' => now()->startOfMinute(), 'metric' => $metric, 'hits' => $n]],
            ['minute', 'metric'],
            ['hits' => DB::raw('hits + '.max(1, $n))],
        ), report: false);
    }

    /** Sets a minute's count (idempotent ingestion of the root exporter's numbers). */
    public static function set(string $metric, CarbonInterface $minute, int $count): void
    {
        DB::table('security_counters')->upsert(
            [['minute' => $minute->copy()->startOfMinute(), 'metric' => $metric, 'hits' => $count]],
            ['minute', 'metric'],
            ['hits'],
        );
    }

    /** @param  list<string>  $metrics */
    public static function sum(array $metrics, CarbonInterface $from, ?CarbonInterface $to = null): int
    {
        return (int) DB::table('security_counters')->whereIn('metric', $metrics)
            ->where('minute', '>=', $from)->when($to, fn ($q) => $q->where('minute', '<', $to))->sum('hits');
    }

    public static function blockedSince(CarbonInterface $from, ?CarbonInterface $to = null): int
    {
        return self::sum(self::BLOCKED, $from, $to);
    }

    /** @return array<string, int> metric => total in the window */
    public static function totals(CarbonInterface $from, ?CarbonInterface $to = null): array
    {
        $rows = DB::table('security_counters')->where('minute', '>=', $from)->when($to, fn ($q) => $q->where('minute', '<', $to))
            ->groupBy('metric')->selectRaw('metric, SUM(hits) as n')->pluck('n', 'metric');

        return collect(self::METRICS)->map(fn ($l, $m) => (int) ($rows[$m] ?? 0))->all();
    }

    /**
     * Hourly series for the chart, oldest first.
     *
     * @return list<array<string, int|string>>
     */
    public static function hourly(int $hours): array
    {
        $from = now()->subHours($hours - 1)->startOfHour();
        $rows = DB::table('security_counters')->where('minute', '>=', $from)->get(['minute', 'metric', 'hits']);
        $out = [];
        for ($i = 0; $i < $hours; $i++) {
            $h = $from->copy()->addHours($i);
            $out[$h->format('Y-m-d H:00')] = ['hour' => $h->toIso8601String()] + array_fill_keys(array_keys(self::METRICS), 0);
        }
        foreach ($rows as $r) {
            $k = Carbon::parse($r->minute)->format('Y-m-d H:00');
            if (isset($out[$k][$r->metric])) {
                $out[$k][$r->metric] += (int) $r->hits;
            }
        }

        return array_values($out);
    }

    public static function prune(int $days = 35): int
    {
        return DB::table('security_counters')->where('minute', '<', now()->subDays($days))->delete();
    }
}
