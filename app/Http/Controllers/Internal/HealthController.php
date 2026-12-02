<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Public health check for external uptime monitors (UptimeRobot / Better Stack): 200 when the
 * database, Redis and the WhatsApp engine answer, 503 otherwise. No versions or details that would
 * help an attacker; results are cached for 15 s so monitors can't load the server.
 */
class HealthController extends Controller
{
    public function __invoke(WhatsAppEngine $engine): JsonResponse
    {
        $run = fn () => [
            'database' => rescue(fn () => DB::select('select 1') ? 'ok' : 'fail', 'fail', false),
            'redis' => rescue(function () {
                $k = 'health:probe:'.Str::random(6);
                Cache::put($k, 'ok', 5);

                return Cache::pull($k) === 'ok' ? 'ok' : 'fail';
            }, 'fail', false),
            'engine' => rescue(fn () => ! empty($engine->health()['ok']) ? 'ok' : 'fail', 'fail', false),
        ];
        try {
            $checks = Cache::remember('health:checks', 15, $run);
        } catch (Throwable) {
            $checks = $run(); // Redis down: check without the cache (redis reports "fail")
        }
        $ok = ! in_array('fail', $checks, true);

        return response()->json(['status' => $ok ? 'ok' : 'fail', 'checks' => $checks], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
