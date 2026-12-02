<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Admin\Backups;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Copies one DB dump where the web server may read it, for one hour, for the admin who asked. */
class StageBackupDownload implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $userId, public string $backupId) {}

    public function handle(): void
    {
        $token = Backups::stage($this->backupId);
        if (! $token) {
            User::find($this->userId)?->notify(new AppNotification('export_ready', __('Backup download failed'), __('That backup could not be found.'), '/admin/backups'));

            return;
        }
        Cache::put("backup-download:{$token}", [...Cache::get("backup-download:{$token}"), 'user_id' => $this->userId], now()->addHour());
        User::find($this->userId)?->notify(new AppNotification('export_ready', __('Backup ready to download'), __('The database dump is available for one hour.'), "/admin/backups/file/{$token}"));
    }
}
