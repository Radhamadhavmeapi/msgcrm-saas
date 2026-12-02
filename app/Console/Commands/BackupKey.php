<?php

namespace App\Console\Commands;

use App\Support\Backups\RemoteBackup;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;

/**
 * Creates BACKUP_ENCRYPTION_KEY in .env (once). The key is never printed here: a super admin
 * sees it once in Admin → Backups (password re-check) to save it offline.
 */
class BackupKey extends Command
{
    protected $signature = 'backup:key {--rotate : replace an existing key (older remote backups keep needing the old one)}';

    protected $description = 'Create the AES-256 key for off-server backups in .env';

    public function handle(): int
    {
        $env = base_path('.env');
        $text = (string) file_get_contents($env);
        $has = preg_match('/^BACKUP_ENCRYPTION_KEY=.+$/m', $text);
        if ($has && ! $this->option('rotate')) {
            $this->info('BACKUP_ENCRYPTION_KEY already exists (fingerprint '.RemoteBackup::fingerprint().'). Use --rotate to replace it.');

            return self::SUCCESS;
        }
        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $line = 'BACKUP_ENCRYPTION_KEY='.$key;
        $text = $has ? preg_replace('/^BACKUP_ENCRYPTION_KEY=.*$/m', $line, $text) : rtrim($text)."\n\n# Off-server backups (AES-256). Save a copy offline: without it remote backups cannot be read.\n{$line}\n";
        file_put_contents($env, $text);
        @chmod($env, 0600);
        Settings::set(['backup.key_revealed_at' => null]);
        $this->info('Key written to .env. Rebuild the config cache (php artisan config:cache), then reveal it once in Admin → Backups and store it offline.');

        return self::SUCCESS;
    }
}
