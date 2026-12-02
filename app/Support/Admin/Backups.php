<?php

namespace App\Support\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Backups made by scripts/backup.sh (nightly cron, pre-deploy, or "Run backup now"). The backup
 * folder is outside what PHP-FPM may read, so the list is scanned by the scheduler / queue (CLI)
 * and cached; a download is staged into ~/tmp by a queued job and served once, for one hour.
 */
class Backups
{
    public const KEY = 'admin:backups';

    public static function dir(): string
    {
        return (string) config('msgsaas.backup_dir', dirname(base_path()).'/backups');
    }

    /** @return list<array{id: string, label: string, stamp: string, at: string, db_bytes: int, total_bytes: int}> */
    public static function scan(): array
    {
        $out = [];
        foreach (['nightly', 'predeploy', 'manual'] as $label) {
            $dir = self::dir().'/'.$label;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (File::directories($dir) as $d) {
                $stamp = basename($d);
                if (! preg_match('/^\d{8}-\d{6}$/', $stamp)) {
                    continue;
                }
                $files = File::files($d);
                $db = collect($files)->first(fn ($f) => str_starts_with($f->getFilename(), 'db-') && str_ends_with($f->getFilename(), '.sql.gz'));
                if (! $db) {
                    continue;
                }
                $out[] = [
                    'id' => $label.'/'.$stamp, 'label' => $label, 'stamp' => $stamp,
                    'at' => \Carbon\Carbon::createFromFormat('Ymd-His', $stamp, config('app.timezone'))->toIso8601String(),
                    'db_bytes' => (int) $db->getSize(), 'total_bytes' => (int) collect($files)->sum(fn ($f) => $f->getSize()),
                ];
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['at'], $a['at']));
        Cache::put(self::KEY, ['scanned_at' => now()->toIso8601String(), 'items' => array_slice($out, 0, 60)], now()->addDay());

        return $out;
    }

    /** @return array{scanned_at: ?string, items: list<array<string, mixed>>} */
    public static function cached(): array
    {
        return Cache::get(self::KEY, ['scanned_at' => null, 'items' => []]);
    }

    /** Runs scripts/backup.sh manual (CLI / queue only). @return array{ok: bool, output: string} */
    public static function run(): array
    {
        $r = Process::path(base_path())->timeout(1800)->env(['BACKUP_DIR' => self::dir(), 'KEEP_DAYS' => '14', 'PATH' => '/www/server/php/83/bin:/usr/local/bin:/usr/bin:/bin', 'HOME' => dirname(base_path())])
            ->run(['bash', 'scripts/backup.sh', 'manual']);
        self::scan();

        return ['ok' => $r->successful(), 'output' => Str::limit(trim($r->output()."\n".$r->errorOutput()), 500)];
    }

    /** Copies one DB dump into the download staging folder. @return string|null token */
    public static function stage(string $id): ?string
    {
        if (! preg_match('#^(nightly|predeploy|manual)/\d{8}-\d{6}$#', $id)) {
            return null;
        }
        $src = collect(File::files(self::dir().'/'.$id))->first(fn ($f) => str_starts_with($f->getFilename(), 'db-') && str_ends_with($f->getFilename(), '.sql.gz'));
        if (! $src) {
            return null;
        }
        $token = Str::random(40);
        File::ensureDirectoryExists(self::stagingDir(), 0700);
        File::copy($src->getPathname(), self::stagingDir()."/{$token}.sql.gz");
        @chmod(self::stagingDir()."/{$token}.sql.gz", 0600);
        Cache::put("backup-download:{$token}", ['id' => $id, 'name' => str_replace('/', '-', $id).'-'.$src->getFilename()], now()->addHour());

        return $token;
    }

    public static function stagingDir(): string
    {
        return (string) config('msgsaas.backup_staging_dir', dirname(base_path()).'/tmp/backup-downloads');
    }

    /** Deletes staged downloads older than an hour. */
    public static function pruneStaging(): void
    {
        foreach (glob(self::stagingDir().'/*.sql.gz') ?: [] as $f) {
            if (filemtime($f) < time() - 3600) {
                @unlink($f);
            }
        }
    }
}
