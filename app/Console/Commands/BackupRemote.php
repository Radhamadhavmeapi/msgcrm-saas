<?php

namespace App\Console\Commands;

use App\Support\Backups\RemoteBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Daily off-server backup (scheduled); also "Run now" from Admin → Backups via RunRemoteBackup. */
class BackupRemote extends Command
{
    protected $signature = 'backup:remote {--test : only check the connection} {--if-configured : do nothing when remote storage is off}';

    protected $description = 'Encrypted backup of the database, WhatsApp auth state and uploads to S3-compatible storage';

    public function handle(): int
    {
        if ($this->option('if-configured') && ! RemoteBackup::configured()) {
            return self::SUCCESS;
        }
        if (! RemoteBackup::configured()) {
            $this->error('Remote storage is not configured or not enabled (Admin → Backups → Remote storage).');

            return self::FAILURE;
        }
        if ($this->option('test')) {
            $err = RemoteBackup::test();
            $err ? $this->error($err) : $this->info('Connection OK');

            return $err ? self::FAILURE : self::SUCCESS;
        }
        if (! Cache::lock('backup:remote', 3 * 3600)->get()) {
            $this->warn('A remote backup is already running.');

            return self::FAILURE;
        }

        try {
            $run = app(RemoteBackup::class)->run('scheduled');
        } finally {
            Cache::lock('backup:remote')->forceRelease();
        }
        if ($run->status !== 'ok') {
            $this->error('Remote backup failed: '.$run->error);

            return self::FAILURE;
        }
        $this->info(sprintf('Remote backup ok: snapshot %s, db %.1f MB, media %d new of %d, %d old objects pruned', $run->snapshot, $run->db_bytes / 1048576, $run->media_uploaded, $run->media_total, $run->pruned));

        return self::SUCCESS;
    }
}
