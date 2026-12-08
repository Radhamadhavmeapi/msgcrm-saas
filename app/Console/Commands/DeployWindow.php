<?php

namespace App\Console\Commands;

use App\Support\Platform\DeployWindows;
use Illuminate\Console\Command;

/** deploy.sh: `deploy:window start` before the engine restarts, `deploy:window end` after the health check. */
class DeployWindow extends Command
{
    protected $signature = 'deploy:window {action : start, end or backfill} {--commit=} {--logs=} {--days=8}';

    protected $description = 'Mark a planned engine restart (deploy) so its reconnects are not counted as drops';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'start' => $this->done('Deploy window #'.DeployWindows::start($this->option('commit') ?: null).' started.'),
            'end' => $this->done(tap('Deploy window ended.', fn () => DeployWindows::end())),
            'backfill' => $this->done(DeployWindows::backfill($this->option('logs') ?: (getenv('HOME') ?: '/home/msgsaas').'/logs', (int) $this->option('days')).' past deploy window(s) added.'),
            default => $this->fail('Use start, end or backfill.'),
        };
    }

    private function done(string $msg): int
    {
        $this->info($msg);

        return self::SUCCESS;
    }
}
