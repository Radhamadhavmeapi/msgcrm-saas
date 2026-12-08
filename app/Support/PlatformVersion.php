<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * "v2026.12.08 · a172389": the deployed commit's date + short hash, shown in the footer and Settings → About.
 * Read from the checkout's .git (no shell on every request: cached per commit).
 */
class PlatformVersion
{
    public static function get(): array
    {
        $hash = self::head();
        if (! $hash) {
            return ['version' => 'dev', 'commit' => null, 'label' => 'dev'];
        }

        return Cache::rememberForever('platform-version:'.$hash, function () use ($hash) {
            $date = null;
            try {
                $r = Process::path(base_path())->timeout(5)->run(['git', 'show', '-s', '--format=%cs', $hash]);
                $date = $r->successful() ? trim($r->output()) : null;
            } catch (Throwable) {
            }
            $v = 'v'.str_replace('-', '.', $date ?: now()->toDateString());
            $short = substr($hash, 0, 7);

            return ['version' => $v, 'commit' => $short, 'label' => $v.' · '.$short];
        });
    }

    /** Full commit hash of HEAD, from .git without running git. */
    public static function head(): ?string
    {
        $git = base_path('.git');
        $head = @file_get_contents($git.'/HEAD');
        if ($head === false) {
            return null;
        }
        $head = trim($head);
        if (! str_starts_with($head, 'ref: ')) {
            return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : null;
        }
        $ref = substr($head, 5);
        if (is_file($git.'/'.$ref)) {
            return trim((string) file_get_contents($git.'/'.$ref)) ?: null;
        }
        foreach (@file($git.'/packed-refs') ?: [] as $line) {
            if (str_ends_with(trim($line), ' '.$ref)) {
                return substr(trim($line), 0, 40);
            }
        }

        return null;
    }
}
