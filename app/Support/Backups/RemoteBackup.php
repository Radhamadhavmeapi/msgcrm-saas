<?php

namespace App\Support\Backups;

use App\Models\RemoteBackupRun;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Off-server backups to S3-compatible storage (Admin → Backups → Remote storage).
 *
 * Every file is encrypted before it leaves the server: AES-256-CBC (openssl enc, PBKDF2-SHA256,
 * 200k iterations, random salt) with the key in .env (BACKUP_ENCRYPTION_KEY). Plain SHA-256 of
 * every file sits in an encrypted manifest, so a restore detects any tampering or corruption.
 *
 * Layout under <prefix>/:
 *   snapshots/<YYYYMMDD-HHMMSS>/  db.sql.gz.enc           full DB dump (includes the engine auth state)
 *                                 auth-state.sql.gz.enc   wa_sessions + wa_session_keys + wa_numbers only
 *                                 secrets.tar.gz.enc      .env + engine/.env (needed to read the auth state)
 *                                 manifest.json.enc       versions, row counts, SHA-256 of every file
 *   media/<path under storage/app>.enc                    uploads, incremental (new/changed files only)
 *
 * Retention: newest 7 daily + newest per ISO week for 4 weeks + newest per month for 3 months.
 * Media removed from the server is removed remotely after 30 days.
 * Runs in the CLI (scheduler / Horizon); PHP-FPM cannot start mysqldump or openssl.
 */
class RemoteBackup
{
    public const CIPHER_ARGS = ['-aes-256-cbc', '-pbkdf2', '-md', 'sha256', '-iter', '200000', '-salt'];

    public const AUTH_TABLES = ['wa_numbers', 'wa_sessions', 'wa_session_keys'];

    /** Directories under storage/app that are temporary and never backed up. */
    public const MEDIA_SKIP = ['backup-remote-tmp', 'exports', 'tmp', 'backup-staging', 'livewire-tmp'];

    public static function configured(): bool
    {
        return (bool) Settings::get('backup.remote_enabled')
            && Settings::get('backup.s3_endpoint') && Settings::get('backup.s3_bucket')
            && Settings::get('backup.s3_key') && Settings::get('backup.s3_secret');
    }

    public static function key(): ?string
    {
        $k = (string) config('msgsaas.backup.key');

        return strlen($k) >= 32 ? $k : null;
    }

    /** Short public fingerprint of the key (to check you saved the right one; reveals nothing). */
    public static function fingerprint(): ?string
    {
        $k = self::key();

        return $k ? substr(hash('sha256', 'msgcrm-backup-key:'.$k), 0, 12) : null;
    }

    public static function client(?array $override = null): S3Client
    {
        $s = $override ?? [
            'endpoint' => Settings::get('backup.s3_endpoint'), 'region' => Settings::get('backup.s3_region') ?: 'auto',
            'bucket' => Settings::get('backup.s3_bucket'), 'key' => Settings::get('backup.s3_key'), 'secret' => Settings::get('backup.s3_secret'),
        ];

        return new S3Client(rtrim((string) $s['endpoint'], '/'), (string) ($s['region'] ?: 'auto'), (string) $s['bucket'], (string) $s['key'], (string) $s['secret']);
    }

    public static function prefix(): string
    {
        $p = trim((string) (Settings::get('backup.s3_prefix') ?: 'msgcrm'), '/');

        return preg_match('#^[A-Za-z0-9._/-]{1,100}$#', $p) ? $p : 'msgcrm';
    }

    /** Write, read back and delete a small object. Returns null when it works, else the error. */
    public static function test(?S3Client $client = null): ?string
    {
        try {
            $c = $client ?? self::client();
            $key = self::prefix().'/.connection-test-'.Str::lower(Str::random(10));
            $payload = 'msgcrm '.now()->toIso8601String();
            $c->putString($key, $payload);
            $ok = $c->getString($key) === $payload;
            $c->list(self::prefix().'/.connection-test-');
            $c->delete($key);

            return $ok ? null : 'The object read back did not match what was written.';
        } catch (Throwable $e) {
            return mb_substr($e->getMessage(), 0, 300);
        }
    }

    public function __construct(private readonly ?S3Client $client = null) {}

    /** Full run: snapshot + media + retention. Always records a run row. */
    public function run(string $trigger = 'scheduled'): RemoteBackupRun
    {
        $run = RemoteBackupRun::create(['trigger' => $trigger, 'status' => 'running', 'started_at' => now()]);
        $tmp = storage_path('app/backup-remote-tmp/'.$run->id);

        try {
            if (! self::key()) {
                throw new RuntimeException('BACKUP_ENCRYPTION_KEY is missing in .env (run: php artisan backup:key).');
            }
            $c = $this->client ?? self::client();
            File::ensureDirectoryExists($tmp, 0700);
            $stamp = now()->utc()->format('Ymd-His');
            $base = self::prefix()."/snapshots/{$stamp}";

            $manifest = $this->snapshot($c, $tmp, $base);
            $media = $this->media($c, $tmp);
            $deleted = $this->retention($c);

            $run->forceFill([
                'status' => 'ok', 'finished_at' => now(), 'snapshot' => $stamp,
                'db_bytes' => $manifest['files']['db.sql.gz']['enc_bytes'] ?? 0,
                'media_uploaded' => $media['uploaded'], 'media_bytes' => $media['bytes'], 'media_total' => $media['total'],
                'pruned' => $deleted, 'error' => null,
            ])->save();
        } catch (Throwable $e) {
            report($e);
            $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
        } finally {
            File::deleteDirectory($tmp);
        }

        return $run;
    }

    /** @return array<string, mixed> manifest */
    private function snapshot(S3Client $c, string $tmp, string $base): array
    {
        $db = (string) config('database.connections.mysql.database');
        $cnf = $this->mysqlDefaultsFile($tmp);

        $this->sh(['bash', '-c', 'set -o pipefail; nice -n 19 mysqldump --defaults-extra-file="$1" --single-transaction --routines --triggers --no-tablespaces --hex-blob "$2" | gzip -6 > "$3"', '_', $cnf, $db, "{$tmp}/db.sql.gz"], 3600);
        $tail = $this->sh(['bash', '-c', 'zcat "$1" | tail -n 1', '_', "{$tmp}/db.sql.gz"]);
        if (! str_starts_with(trim($tail), '-- Dump completed')) {
            throw new RuntimeException('The database dump is incomplete.');
        }
        $this->sh(['bash', '-c', 'set -o pipefail; mysqldump --defaults-extra-file="$1" --single-transaction --no-tablespaces --hex-blob "$2" '.implode(' ', self::AUTH_TABLES).' | gzip -6 > "$3"', '_', $cnf, $db, "{$tmp}/auth-state.sql.gz"], 900);
        @unlink($cnf);

        // .env files (the engine's key is needed to decrypt the archived WhatsApp sessions).
        $envs = ['.env' => base_path('.env'), 'engine.env' => base_path('engine/.env')];
        $list = [];
        foreach ($envs as $name => $path) {
            if (is_file($path)) {
                copy($path, "{$tmp}/{$name}");
                $list[] = $name;
            }
        }
        $this->sh(['tar', '-czf', "{$tmp}/secrets.tar.gz", '-C', $tmp, ...$list]);
        foreach ($list as $name) {
            @unlink("{$tmp}/{$name}");
        }

        $manifest = [
            'format' => 1, 'app' => 'msgcrm', 'created_at' => now()->toIso8601String(), 'database' => $db,
            'app_url' => config('app.url'), 'commit' => (json_decode((string) @file_get_contents(storage_path('app/deploy.json')), true) ?: [])['commit'] ?? null,
            'cipher' => 'openssl enc '.implode(' ', self::CIPHER_ARGS), 'key_fingerprint' => self::fingerprint(),
            'row_counts' => $this->rowCounts(), 'files' => [],
        ];
        foreach (['db.sql.gz', 'auth-state.sql.gz', 'secrets.tar.gz'] as $name) {
            $plain = "{$tmp}/{$name}";
            $enc = "{$plain}.enc";
            $this->encrypt($plain, $enc);
            $manifest['files'][$name] = ['sha256' => hash_file('sha256', $plain), 'bytes' => filesize($plain), 'enc_sha256' => hash_file('sha256', $enc), 'enc_bytes' => filesize($enc)];
            $c->putFile("{$base}/{$name}.enc", $enc);
            @unlink($plain);
            @unlink($enc);
        }
        file_put_contents("{$tmp}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->encrypt("{$tmp}/manifest.json", "{$tmp}/manifest.json.enc");
        $c->putFile("{$base}/manifest.json.enc", "{$tmp}/manifest.json.enc");

        return $manifest;
    }

    /**
     * Incremental upload of storage/app (public + private). A file is uploaded when it is new or
     * its size / modified time changed since the last upload.
     *
     * @return array{uploaded: int, bytes: int, total: int}
     */
    private function media(S3Client $c, string $tmp): array
    {
        $root = storage_path('app');
        $known = DB::table('remote_backup_files')->get()->keyBy('path');
        $seen = [];
        $uploaded = 0;
        $bytes = 0;

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if (! $f->isFile() || $f->isLink()) {
                continue;
            }
            $rel = ltrim(substr($f->getPathname(), strlen($root)), '/');
            $top = explode('/', $rel)[0];
            $second = explode('/', $rel)[1] ?? '';
            if (in_array($top, self::MEDIA_SKIP, true) || in_array($second, self::MEDIA_SKIP, true) || $rel === 'deploy.json' || str_starts_with(basename($rel), '.')) {
                continue;
            }
            $seen[$rel] = true;
            $row = $known[$rel] ?? null;
            if ($row && (int) $row->size === $f->getSize() && (int) $row->mtime === $f->getMTime()) {
                if ($row->missing_since) {
                    DB::table('remote_backup_files')->where('path', $rel)->update(['missing_since' => null]);
                }

                continue;
            }
            $enc = "{$tmp}/media.enc";
            $this->encrypt($f->getPathname(), $enc);
            $c->putFile(self::prefix().'/media/'.$rel.'.enc', $enc);
            $bytes += filesize($enc);
            @unlink($enc);
            DB::table('remote_backup_files')->upsert([[
                'path' => $rel, 'size' => $f->getSize(), 'mtime' => $f->getMTime(), 'sha256' => hash_file('sha256', $f->getPathname()),
                'uploaded_at' => now(), 'missing_since' => null,
            ]], ['path'], ['size', 'mtime', 'sha256', 'uploaded_at', 'missing_since']);
            $uploaded++;
        }

        // Files gone from the server: remember since when; remove remotely after 30 days.
        foreach ($known as $path => $row) {
            if (isset($seen[$path])) {
                continue;
            }
            if (! $row->missing_since) {
                DB::table('remote_backup_files')->where('path', $path)->update(['missing_since' => now()]);
            } elseif (CarbonImmutable::parse($row->missing_since)->lt(now()->subDays(30))) {
                $c->delete(self::prefix().'/media/'.$path.'.enc');
                DB::table('remote_backup_files')->where('path', $path)->delete();
            }
        }

        return ['uploaded' => $uploaded, 'bytes' => $bytes, 'total' => count($seen)];
    }

    /**
     * Snapshots to keep: newest 7 days, newest of each of the last 4 ISO weeks, newest of each of
     * the last 3 months (by snapshot date, UTC). Everything else is deleted.
     *
     * @param  list<string>  $stamps  Ymd-His
     * @return list<string>
     */
    public static function keep(array $stamps, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        rsort($stamps);
        $keep = [];
        $days = $weeks = $months = [];
        foreach ($stamps as $s) {
            $d = CarbonImmutable::createFromFormat('Ymd-His', $s, 'UTC');
            $day = $d->format('Y-m-d');
            $week = $d->format('o-W');
            $month = $d->format('Y-m');
            if (! isset($days[$day]) && count($days) < 7) {
                $days[$day] = $s;
                $keep[$s] = true;
            }
            if (! isset($weeks[$week]) && count($weeks) < 4 && $d->gte($now->subWeeks(5))) {
                $weeks[$week] = $s;
                $keep[$s] = true;
            }
            if (! isset($months[$month]) && count($months) < 3 && $d->gte($now->subMonths(4))) {
                $months[$month] = $s;
                $keep[$s] = true;
            }
        }

        return array_keys($keep);
    }

    /** @return list<string> snapshot stamps, newest first */
    public static function snapshots(S3Client $c): array
    {
        $stamps = [];
        foreach ($c->list(self::prefix().'/snapshots/') as $o) {
            if (preg_match('#/snapshots/(\d{8}-\d{6})/manifest\.json\.enc$#', $o['key'], $m)) {
                $stamps[] = $m[1];
            }
        }
        rsort($stamps);

        return $stamps;
    }

    private function retention(S3Client $c): int
    {
        $objects = $c->list(self::prefix().'/snapshots/');
        $complete = self::snapshots($c);
        $keep = array_flip(self::keep($complete));
        $deleted = 0;
        $newest = $complete[0] ?? null;
        foreach ($objects as $o) {
            if (! preg_match('#/snapshots/(\d{8}-\d{6})/#', $o['key'], $m)) {
                continue;
            }
            // Incomplete snapshots (no manifest) older than a day are leftovers of failed runs.
            $isComplete = in_array($m[1], $complete, true);
            $old = CarbonImmutable::createFromFormat('Ymd-His', $m[1], 'UTC')->lt(now()->subDay());
            if (($isComplete && ! isset($keep[$m[1]]) && $m[1] !== $newest) || (! $isComplete && $old)) {
                $c->delete($o['key']);
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        $out = [];
        foreach (['users', 'workspaces', 'wa_numbers', 'wa_sessions', 'wa_session_keys', 'contacts', 'messages', 'campaigns', 'payments', 'invoices'] as $t) {
            try {
                $out[$t] = (int) DB::table($t)->count();
            } catch (Throwable) {
                // table absent in this version
            }
        }

        return $out;
    }

    public function encrypt(string $in, string $out): void
    {
        $this->sh(['openssl', 'enc', ...self::CIPHER_ARGS, '-pass', 'env:MSGCRM_BACKUP_KEY', '-in', $in, '-out', $out], 3600, ['MSGCRM_BACKUP_KEY' => self::key()]);
    }

    public function decrypt(string $in, string $out): void
    {
        $this->sh(['openssl', 'enc', '-d', ...self::CIPHER_ARGS, '-pass', 'env:MSGCRM_BACKUP_KEY', '-in', $in, '-out', $out], 3600, ['MSGCRM_BACKUP_KEY' => self::key()]);
    }

    /** Credentials go in a 0600 file, never on the command line (visible in ps). */
    private function mysqlDefaultsFile(string $dir): string
    {
        $c = config('database.connections.mysql');
        $path = "{$dir}/my.cnf";
        $q = fn ($v) => '"'.addcslashes((string) $v, '\\"').'"';
        file_put_contents($path, "[client]\nuser={$q($c['username'])}\npassword={$q($c['password'])}\nhost={$q($c['host'] ?: '127.0.0.1')}\nport=".((int) ($c['port'] ?: 3306))."\n");
        chmod($path, 0600);

        return $path;
    }

    /** @param list<string> $cmd */
    private function sh(array $cmd, int $timeout = 600, array $env = []): string
    {
        $r = Process::timeout($timeout)->env($env)->run($cmd);
        if (! $r->successful()) {
            throw new RuntimeException(basename($cmd[0]).' failed: '.mb_substr(trim($r->errorOutput()) ?: 'exit '.$r->exitCode(), 0, 200));
        }

        return $r->output();
    }
}
