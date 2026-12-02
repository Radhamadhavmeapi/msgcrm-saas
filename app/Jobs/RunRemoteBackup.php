<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Audit;
use App\Support\Backups\RemoteBackup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** "Run now" for the off-server backup (CLI worker: may run mysqldump and openssl). */
class RunRemoteBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $userId) {}

    public function handle(): void
    {
        if (! Cache::lock('backup:remote', 3 * 3600)->get()) {
            Cache::forget('admin:remote-backup-queued');

            return;
        }
        try {
            $run = app(RemoteBackup::class)->run('manual');
            $run->forceFill(['user_id' => $this->userId])->save();
        } finally {
            Cache::lock('backup:remote')->forceRelease();
            Cache::forget('admin:remote-backup-queued');
        }
        $user = User::find($this->userId);
        $ok = $run->status === 'ok';
        Audit::log($ok ? 'admin.remote_backup_completed' : 'admin.remote_backup_failed', null, ['snapshot' => $run->snapshot, 'error' => $run->error], actor: $user);
        $user?->notify(new AppNotification('export_ready', $ok ? __('Remote backup finished') : __('Remote backup failed'), $ok ? __('Snapshot :s is stored off the server.', ['s' => $run->snapshot]) : (string) $run->error, '/admin/backups'));
    }
}
