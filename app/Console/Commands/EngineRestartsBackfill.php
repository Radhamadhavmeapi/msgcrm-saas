<?php

namespace App\Console\Commands;

use App\Support\Platform\EngineRestarts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** One-off: engine starts of the last N days from the engine's own logs ("engine listening"), for Admin → System. */
class EngineRestartsBackfill extends Command
{
    protected $signature = 'engine:restarts-backfill {--days=7}';

    protected $description = 'Add past WhatsApp engine restarts (planned or not) from storage/logs/engine.out*.log';

    public function handle(): int
    {
        $since = CarbonImmutable::now()->subDays((int) $this->option('days'));
        $added = 0;
        foreach (glob(storage_path('logs/engine.out*.log')) ?: [] as $file) {
            foreach (new \SplFileObject($file) as $line) {
                if (! is_string($line) || ! str_contains($line, '"engine listening"')) {
                    continue;
                }
                $at = json_decode($line, true)['time'] ?? null;
                if ($at && ($t = CarbonImmutable::parse($at)->startOfSecond())->gte($since) && EngineRestarts::record($t, null, 'backfill')) {
                    $added++;
                }
            }
        }
        $this->info("{$added} engine start(s) added.");

        return self::SUCCESS;
    }
}
