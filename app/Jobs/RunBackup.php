<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Admin\Backups;
use App\Support\Audit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** "Run backup now" (CLI worker: can reach the backup folder and mysqldump). */
class RunBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $userId) {}

    public function handle(): void
    {
        try {
            $r = Backups::run();
        } finally {
            Cache::forget('admin:backup-running');
        }
        Audit::log($r['ok'] ? 'admin.backup_completed' : 'admin.backup_failed', null, ['output' => $r['output']], actor: User::find($this->userId));
        User::find($this->userId)?->notify(new AppNotification('export_ready', $r['ok'] ? __('Backup finished') : __('Backup failed'), $r['ok'] ? __('A new manual backup is listed under Admin → Backups.') : $r['output'], '/admin/backups'));
    }
}
