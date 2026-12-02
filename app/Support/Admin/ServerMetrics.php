<?php

namespace App\Support\Admin;

use App\Http\Controllers\Admin\OverviewController;
use Illuminate\Support\Facades\Cache;

/**
 * CPU load, memory and disk. Collected every minute by the scheduler (CLI can read /proc; PHP-FPM
 * cannot because of open_basedir) and read from the cache by the admin pages. Keeps 60 samples.
 */
class ServerMetrics
{
    public const KEY = 'admin:server-metrics';

    public static function collect(): array
    {
        $mem = self::meminfo();
        $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: [0, 0, 0]) : [0, 0, 0];
        $cpus = (int) (@file_get_contents('/proc/cpuinfo') ? substr_count((string) @file_get_contents('/proc/cpuinfo'), "\nprocessor") + 1 : 1);
        $disk = OverviewController::disk(base_path());
        $sample = [
            'at' => now()->toIso8601String(),
            'load' => array_map(fn ($l) => round((float) $l, 2), $load),
            'cpus' => max(1, $cpus),
            'cpu_pct' => (int) min(100, round(((float) $load[0]) / max(1, $cpus) * 100)),
            'mem_total' => $mem['MemTotal'] ?? null,
            'mem_available' => $mem['MemAvailable'] ?? null,
            'mem_pct' => isset($mem['MemTotal'], $mem['MemAvailable']) && $mem['MemTotal'] > 0 ? (int) round(100 - $mem['MemAvailable'] / $mem['MemTotal'] * 100) : null,
            'disk_total' => $disk['total'] ?? null,
            'disk_free' => $disk['free'] ?? null,
            'disk_pct' => $disk ? (int) round(100 - $disk['free'] / $disk['total'] * 100) : null,
        ];
        $history = Cache::get(self::KEY.':history', []);
        $history[] = ['at' => $sample['at'], 'cpu' => $sample['cpu_pct'], 'mem' => $sample['mem_pct']];
        Cache::put(self::KEY, $sample, now()->addMinutes(10));
        Cache::put(self::KEY.':history', array_slice($history, -60), now()->addHours(2));

        return $sample;
    }

    /** @return array{latest: ?array<string, mixed>, history: list<array{at: string, cpu: int, mem: ?int}>} */
    public static function read(): array
    {
        return ['latest' => Cache::get(self::KEY), 'history' => Cache::get(self::KEY.':history', [])];
    }

    /** @return array<string, int> bytes */
    private static function meminfo(): array
    {
        $raw = @file_get_contents('/proc/meminfo');
        if (! $raw) {
            return [];
        }
        preg_match_all('/^(\w+):\s+(\d+) kB/m', $raw, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn ($x) => [$x[1] => (int) $x[2] * 1024])->all();
    }
}
