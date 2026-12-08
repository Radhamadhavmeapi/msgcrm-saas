<?php

namespace App\Support\Platform;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planned engine restarts (deploy.sh marks the start and end). Number drops inside a window, plus a short
 * grace while sessions restore, are not counted as disconnects and don't lower uptime or health.
 */
class DeployWindows
{
    public const GRACE_BEFORE = 60;   // seconds

    public const GRACE_AFTER = 300;   // sessions restore staggered after the engine is up

    public const OPEN_MAX = 1800;     // a deploy that never marked its end counts for 30 min at most

    /** @var list<array{0: Carbon, 1: Carbon}>|null */
    private static ?array $cache = null;

    public static function start(?string $commit = null): int
    {
        self::$cache = null;

        return (int) DB::table('deploy_windows')->insertGetId(['started_at' => now(), 'commit' => $commit, 'source' => 'deploy']);
    }

    public static function end(): void
    {
        self::$cache = null;
        DB::table('deploy_windows')->whereNull('ended_at')->where('started_at', '>=', now()->subSeconds(self::OPEN_MAX))->update(['ended_at' => now()]);
    }

    /** @return list<array{0: Carbon, 1: Carbon}> windows of the last 35 days, with grace */
    public static function ranges(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        if (! Schema::hasTable('deploy_windows')) {
            return self::$cache = [];
        }

        return self::$cache = DB::table('deploy_windows')->where('started_at', '>=', now()->subDays(35))->orderBy('started_at')->get()
            ->map(function ($w) {
                $from = Carbon::parse($w->started_at);
                $to = $w->ended_at ? Carbon::parse($w->ended_at) : $from->copy()->addSeconds(self::OPEN_MAX);

                return [$from->copy()->subSeconds(self::GRACE_BEFORE), $to->copy()->addSeconds(self::GRACE_AFTER)];
            })->all();
    }

    public static function covers(?CarbonInterface $t): bool
    {
        if (! $t) {
            return false;
        }
        foreach (self::ranges() as [$from, $to]) {
            if ($t->between($from, $to)) {
                return true;
            }
        }

        return false;
    }

    /** Leaves out rows whose $column falls in a deploy window. */
    public static function outside($query, string $column = 'created_at')
    {
        foreach (self::ranges() as [$from, $to]) {
            $query->whereNotBetween($column, [$from, $to]);
        }

        return $query;
    }

    /**
     * Past deploys before windows were recorded: each successful deploy log ("==> Deployed <sha> in <n>s")
     * ends right after the engine restart, so its window is the last 5 minutes before the log was written.
     */
    public static function backfill(string $logDir, int $days = 8): int
    {
        $added = 0;
        foreach (glob(rtrim($logDir, '/').'/deploy*.log') ?: [] as $file) {
            $at = Carbon::createFromTimestamp((int) filemtime($file));
            if ($at->lt(now()->subDays($days)) || ! preg_match('/Deployed ([0-9a-f]{7,40}) in (\d+)s/', (string) file_get_contents($file), $m)) {
                continue;
            }
            $from = $at->copy()->subMinutes(5);
            if (DB::table('deploy_windows')->where('started_at', '<=', $at)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->exists()) {
                continue; // already known
            }
            DB::table('deploy_windows')->insert(['started_at' => $from, 'ended_at' => $at, 'commit' => $m[1], 'source' => 'backfill']);
            $added++;
        }
        self::$cache = null;

        return $added;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
