<?php

namespace App\Support\Platform;

use App\Models\WaNumberEvent;
use App\Support\Alerts\Watchdog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp engine starts, seen by the watchdog every minute through /health (uptime_s). A start within 10 minutes of a
 * deploy start is planned (never alerts). Any other start is unplanned: the reason comes from PM2's own log (memory limit,
 * crash, manual restart) and the alert carries it with the engine's last memory reading and its last error lines.
 */
class EngineRestarts
{
    /** A restart this close to a deploy start is the deploy's own (planned). */
    public const DEPLOY_MINUTES = 10;

    /** An unplanned restart stays an open incident this long (then "✅ back to normal" if the engine is healthy). */
    public const INCIDENT_MINUTES = 5;

    public const REASONS = ['deploy', 'memory', 'crash', 'manual', 'unknown'];

    /** Record a new start if /health shows one; returns the new row id (null = same process as before, or no data). */
    public static function detect(array $health, ?CarbonImmutable $now = null): ?int
    {
        $now ??= CarbonImmutable::now();
        if (! isset($health['uptime_s']) || ! Schema::hasTable('engine_restarts')) {
            return null;
        }
        $started = $now->subSeconds((int) $health['uptime_s'])->startOfSecond();
        $prev = Cache::get('engine:started_at');
        $lastMemory = Cache::get('engine:memory_mb');
        Cache::forever('engine:memory_mb', $health['memory_mb'] ?? null);
        Cache::forever('engine:started_at', $started->toIso8601String());
        // Same process (uptime drifts by a second or two between checks), or the first reading ever.
        if ($prev === null || abs(CarbonImmutable::parse($prev)->diffInSeconds($started, false)) <= 90) {
            return null;
        }

        return self::record($started, $lastMemory !== null ? (int) $lastMemory : null);
    }

    public static function record(CarbonImmutable $started, ?int $memoryMb = null, string $source = 'watchdog'): ?int
    {
        if (DB::table('engine_restarts')->whereBetween('started_at', [$started->subSeconds(90), $started->addSeconds(90)])->exists()) {
            return null;
        }
        $planned = self::deployNear($started);
        [$reason, $detail] = $planned ? ['deploy', null] : self::reasonFromPm2($started);

        return (int) DB::table('engine_restarts')->insertGetId([
            'started_at' => $started, 'planned' => $planned, 'reason' => $reason, 'memory_mb' => $memoryMb,
            'detail' => $planned ? null : (mb_substr(trim(($detail ? $detail."\n" : '').self::lastErrors()), 0, 2000) ?: null),
            'source' => $source, 'created_at' => now(),
        ]);
    }

    /** A deploy started up to 10 min before this engine start (or within a minute after: the window is marked just before PM2 reloads). */
    public static function deployNear(CarbonImmutable $t): bool
    {
        return Schema::hasTable('deploy_windows') && DB::table('deploy_windows')
            ->whereBetween('started_at', [$t->subMinutes(self::DEPLOY_MINUTES), $t->addMinute()])->exists();
    }

    /** A deploy started in the last 10 minutes: planned restarts and their reconnects never alert. */
    public static function deployInProgress(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return Schema::hasTable('deploy_windows') && DB::table('deploy_windows')->where('started_at', '>=', $now->subMinutes(self::DEPLOY_MINUTES))->where('started_at', '<=', $now)->exists();
    }

    /**
     * Why PM2 restarted the engine, from ~/.pm2/pm2.log lines in the 3 minutes before it started (server time = UTC):
     * "exceeds --max-memory-restart" = memory, a non-zero exit or a kill signal = crash, a clean SIGINT = manual restart.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function reasonFromPm2(CarbonImmutable $started, ?string $logFile = null): array
    {
        $lines = self::tail($logFile ?? self::pm2Log(), 400);
        $from = $started->subMinutes(3);
        $hits = [];
        foreach ($lines as $line) {
            if (! preg_match('/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d): (.*)$/', $line, $m) || ! str_contains($line, 'msgsaas-engine') && ! str_contains($line, 'max-memory-restart')) {
                continue;
            }
            $at = CarbonImmutable::parse($m[1], 'UTC');
            if ($at->betweenIncluded($from, $started->addSeconds(30))) {
                $hits[] = $m[2];
            }
        }
        foreach ($hits as $h) {
            if (str_contains($h, 'max-memory-restart')) {
                return ['memory', 'PM2: '.$h];
            }
        }
        foreach ($hits as $h) {
            if (preg_match('/exited with code \[(\d+)\](?: via signal \[(\w+)\])?/', $h, $m) && ($m[1] !== '0' || in_array($m[2] ?? '', ['SIGKILL', 'SIGABRT', 'SIGSEGV', 'SIGBUS'], true))) {
                return ['crash', 'PM2: '.$h];
            }
        }
        foreach ($hits as $h) {
            if (str_contains($h, 'exited with code')) {
                return ['manual', 'PM2: '.$h.' (pm2 restart / reload outside a deploy)'];
            }
        }

        return ['unknown', $hits ? 'PM2: '.end($hits) : 'No PM2 restart line found (server reboot?).'];
    }

    /** The engine's last error lines: its stderr log, then error-level lines of its stdout log (message content is never logged). */
    public static function lastErrors(int $n = 5): string
    {
        $err = array_slice(array_filter(self::tail(storage_path('logs/engine.err.log'), 20), fn ($l) => trim($l) !== ''), -$n);
        $out = [];
        foreach (self::tail(storage_path('logs/engine.out.log'), 400) as $l) {
            $d = json_decode($l, true);
            if (is_array($d) && ($d['level'] ?? null) === 'error') {
                $out[] = substr((string) ($d['time'] ?? ''), 11, 8).' '.($d['msg'] ?? '').(isset($d['err']['message']) ? ': '.$d['err']['message'] : '');
            }
        }
        $lines = array_merge($err, array_slice($out, -$n));

        return $lines ? "Last errors:\n".implode("\n", array_map(fn ($l) => mb_substr(trim($l), 0, 200), $lines)) : '';
    }

    public static function pm2Log(): string
    {
        return (string) (getenv('PM2_HOME') ?: (($_SERVER['HOME'] ?? getenv('HOME') ?: '/home/msgsaas').'/.pm2')).'/pm2.log';
    }

    /** @return list<string> the last $n lines of a file (reads at most 256 KB) */
    public static function tail(string $file, int $n): array
    {
        if (! is_readable($file) || ($size = filesize($file)) === false) {
            return [];
        }
        $h = fopen($file, 'r');
        fseek($h, max(0, $size - 262144));
        $data = (string) stream_get_contents($h);
        fclose($h);

        return array_slice(preg_split('/\r?\n/', rtrim($data)) ?: [], -$n);
    }

    public static function reasonText(string $reason): string
    {
        return match ($reason) {
            'memory' => 'hit the PM2 memory limit',
            'crash' => 'crashed',
            'manual' => 'was restarted by hand (not a deploy)',
            'deploy' => 'deploy',
            default => 'restarted (reason unknown)',
        };
    }

    /**
     * Admin → System: last 7 days, per day (IST): planned / unplanned engine restarts and unplanned number drops
     * (not on purpose, outside deploy windows), plus the unplanned restarts themselves.
     */
    public static function week(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tz = 'Asia/Kolkata';
        $from = $now->setTimezone($tz)->startOfDay()->subDays(6)->utc();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $from->setTimezone($tz)->addDays($i)->toDateString();
            $days[$d] = ['date' => $d, 'planned' => 0, 'unplanned' => 0, 'drops' => 0, 'numbers' => 0];
        }
        $restarts = Schema::hasTable('engine_restarts') ? DB::table('engine_restarts')->where('started_at', '>=', $from)->orderByDesc('started_at')->get() : collect();
        foreach ($restarts as $r) {
            $d = CarbonImmutable::parse($r->started_at, 'UTC')->setTimezone($tz)->toDateString();
            if (isset($days[$d])) {
                $days[$d][$r->planned ? 'planned' : 'unplanned']++;
            }
        }
        $drops = DeployWindows::outside(WaNumberEvent::withoutGlobalScopes()->whereIn('type', WaNumberEvent::DOWN)->where('created_at', '>=', $from)
            ->where(fn ($q) => $q->whereNull('reason')->orWhereNotIn('reason', Watchdog::INTENTIONAL)))->get(['wa_number_id', 'created_at']);
        $numbers = [];
        foreach ($drops as $e) {
            $d = $e->created_at->copy()->setTimezone($tz)->toDateString();
            if (isset($days[$d])) {
                $days[$d]['drops']++;
                $numbers[$d][$e->wa_number_id] = true;
            }
        }
        foreach ($numbers as $d => $ids) {
            $days[$d]['numbers'] = count($ids);
        }

        return [
            'days' => array_values($days),
            'unplanned' => $restarts->where('planned', false)->take(10)->map(fn ($r) => [
                'at' => CarbonImmutable::parse($r->started_at, 'UTC')->toIso8601String(), 'reason' => $r->reason, 'memory_mb' => $r->memory_mb, 'detail' => $r->detail,
            ])->values()->all(),
        ];
    }
}
