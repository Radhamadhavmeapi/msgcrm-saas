<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InteractiveSend;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Platform\EngineRestarts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/** Admin -> System: Horizon, queues, engine, disk, database and Redis at a glance. */
class SystemController extends Controller
{
    public function __invoke(WhatsAppEngine $engine): Response
    {
        $safe = function (callable $fn, mixed $fallback = null) {
            try {
                return $fn();
            } catch (Throwable) {
                return $fallback;
            }
        };

        // Measured on app paths (open_basedir blocks "/" under PHP-FPM).
        $disk = fn (string $path) => ($d = OverviewController::disk($path)) ? ['path' => $path, ...$d] : null;

        return Inertia::render('admin/system', [
            'horizon' => $safe(function () {
                $masters = app(MasterSupervisorRepository::class)->all();

                return ['status' => $masters === [] ? 'inactive' : (collect($masters)->every(fn ($m) => $m->status === 'paused') ? 'paused' : 'running'), 'masters' => count($masters)];
            }, ['status' => 'unknown', 'masters' => 0]),
            'queues' => collect(['default'])->map(fn ($q) => ['name' => $q, 'size' => $safe(fn () => Queue::size($q), null)])->all(),
            'failedJobs' => $safe(fn () => DB::table('failed_jobs')->count(), null),
            'failedList' => $safe(fn () => DB::table('failed_jobs')->latest('failed_at')->limit(15)->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])->map(fn ($j) => [
                'uuid' => $j->uuid,
                'queue' => $j->queue,
                'job' => json_decode($j->payload, true)['displayName'] ?? 'job',
                'error' => Str::limit(strtok((string) $j->exception, "\n"), 400),
                'failed_at' => $j->failed_at,
            ])->all(), []),
            'engine' => $safe(fn () => $engine->health(), null),
            'disks' => array_values(array_filter([$disk(base_path()), $disk(storage_path())])),
            'database' => $safe(fn () => [
                'driver' => DB::getDriverName(),
                'size_mb' => DB::getDriverName() === 'sqlite' ? null : round((float) DB::selectOne('select sum(data_length + index_length) / 1048576 as mb from information_schema.tables where table_schema = database()')->mb, 1),
            ]),
            'redis' => $safe(fn () => ['used_memory' => Redis::connection()->info('memory')['used_memory_human'] ?? null]),
            'versions' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'commit' => $safe(fn () => trim((string) @file_get_contents(base_path('.git/refs/heads/main'))) ?: null),
            ],
            'interactive' => $safe(fn () => self::interactiveStats(), null),
            'stability' => $safe(fn () => EngineRestarts::week(), null),
        ]);
    }

    /**
     * Interactive messages (buttons / list / CTA), last 30 days: how many went out natively vs as the text menu, per
     * type. Native success rate = native / (native + fallback + failed); "text" sends (text mode) are not attempts.
     *
     * @return array<string, mixed>
     */
    public static function interactiveStats(): array
    {
        $rows = InteractiveSend::where('created_at', '>=', now()->subDays(30))->selectRaw('kind, result, count(*) as n')->groupBy('kind', 'result')->get();
        $kinds = collect(['buttons', 'list', 'cta'])->map(function ($k) use ($rows) {
            $c = fn ($r) => (int) ($rows->where('kind', $k)->where('result', $r)->first()->n ?? 0);
            $tried = $c('native') + $c('fallback') + $c('failed');

            return ['kind' => $k, 'native' => $c('native'), 'fallback' => $c('fallback'), 'failed' => $c('failed'), 'text' => $c('text'), 'rate' => $tried ? round($c('native') / $tried * 100) : null];
        })->values();

        return [
            'kinds' => $kinds,
            'text_mode_numbers' => WaNumber::withoutGlobalScopes()->where('interactive_text_until', '>', now())->get(['id', 'phone', 'interactive_text_until'])
                ->map(fn (WaNumber $n) => ['id' => $n->id, 'phone' => $n->phone, 'until' => $n->interactive_text_until->toIso8601String()])->values(),
        ];
    }
}
