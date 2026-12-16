<?php

namespace App\Support\Episodes;

use App\Models\Episode;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Episode files. An uploaded video (MP4 / MOV ≤ 100 MB, judged by its content) waits on the private disk
 * (episodes-incoming/) until `episodes:work` compresses it with ffmpeg: 720×1280 (other shapes get black bars),
 * H.264 veryfast + AAC 96 kb/s, faststart. The bitrate aims at about 4 MB (3–5 MB for a 13–67 s video) within
 * 400 kb/s – 2.5 Mb/s, so a longer video may go past 5 MB: a target, never forced. The original is deleted only once
 * the compressed file is stored; a failed job keeps it for "Retry". Covers: JPG / PNG / WebP ≤ 10 MB, saved as a JPG
 * at most 720 px wide; with no cover, a frame of the video. Media lives on the episodes disk under episodes/
 * (storage/app/public/episodes by default, served by nginx at /storage/episodes/ with a one-year cache: names are random).
 */
class EpisodeMedia
{
    public const MAX_VIDEO = 100 * 1024 * 1024;

    public const MAX_COVER = 10 * 1024 * 1024;

    public const TARGET_BYTES = 4 * 1024 * 1024;

    public const AUDIO_BPS = 96000;

    public const DIR = 'episodes';

    public const INCOMING = 'episodes-incoming';

    /** Minutes after which a "compressing" job counts as stuck (worker killed). */
    public const STALE_MINUTES = 30;

    /** What a file really is, from its first bytes: ['kind' => video|image, 'ext' => mp4|mov|jpg|png|webp] or null. */
    public static function sniff(string $path): ?array
    {
        $h = @fopen($path, 'rb');
        $b = $h ? (string) fread($h, 16) : '';
        if ($h) {
            fclose($h);
        }
        if (strlen($b) < 12) {
            return null;
        }
        if (str_starts_with($b, "\x89PNG")) {
            return ['kind' => 'image', 'ext' => 'png'];
        }
        if (str_starts_with($b, "\xFF\xD8\xFF")) {
            return ['kind' => 'image', 'ext' => 'jpg'];
        }
        if (substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP') {
            return ['kind' => 'image', 'ext' => 'webp'];
        }
        if (substr($b, 4, 4) === 'ftyp') {
            $brand = substr($b, 8, 4);
            if ($brand === 'qt  ') {
                return ['kind' => 'video', 'ext' => 'mov'];
            }
            if (in_array($brand, ['isom', 'iso2', 'iso4', 'iso5', 'iso6', 'mp41', 'mp42', 'avc1', 'dash', 'mmp4', 'MSNV', 'M4V '], true)) {
                return ['kind' => 'video', 'ext' => 'mp4'];
            }
        }

        return null;
    }

    /** Video bitrate that lands the file near TARGET_BYTES (400 kb/s – 2.5 Mb/s). */
    public static function videoBitrate(?float $seconds): int
    {
        if (! $seconds) {
            return 1200000;
        }

        return (int) max(400000, min(2500000, round(self::TARGET_BYTES * 8 / $seconds - self::AUDIO_BPS)));
    }

    private static function disk(): Filesystem
    {
        return Storage::disk(Episode::disk());
    }

    private static function name(Episode $e, string $ext): string
    {
        return self::DIR.'/'.$e->filePrefix().'-'.Str::lower(Str::random(10)).'.'.$ext;
    }

    private static function workDir(): string
    {
        $dir = storage_path('app/private/episodes-work');
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    /** A video for an episode: checked by content, kept on the private disk, compression queued. $tmp is moved. */
    public static function attachVideo(Episode $e, string $tmp): Episode
    {
        $size = (int) @filesize($tmp);
        if ($size > self::MAX_VIDEO) {
            @unlink($tmp);
            throw ValidationException::withMessages(['video' => __('This video is :mb MB: at most 100 MB.', ['mb' => round($size / 1048576)])]);
        }
        $kind = self::sniff($tmp);
        if (! $kind || $kind['kind'] !== 'video') {
            @unlink($tmp);
            throw ValidationException::withMessages(['video' => __('Upload an MP4 video (this file is not one).')]);
        }
        $name = self::INCOMING.'/'.$e->filePrefix().'-'.Str::lower(Str::random(10)).'.'.$kind['ext'];
        $local = Storage::disk('local');
        File::ensureDirectoryExists(dirname($local->path($name)), 0700);
        File::move($tmp, $local->path($name));
        if ($e->video_original && $e->video_original !== $name) {
            $local->delete($e->video_original);
        }
        $e->update(['video_original' => $name, 'original_bytes' => $size, 'video_status' => 'queued', 'video_error' => null, 'video_attempts' => 0, 'video_started_at' => null]);

        return $e;
    }

    /** A cover image: resized to at most 720 px wide, saved as JPG. $tmp is removed. */
    public static function attachCover(Episode $e, string $tmp): Episode
    {
        try {
            if ((int) @filesize($tmp) > self::MAX_COVER) {
                throw ValidationException::withMessages(['cover' => __('A cover image: at most 10 MB.')]);
            }
            $kind = self::sniff($tmp);
            if (! $kind || $kind['kind'] !== 'image') {
                throw ValidationException::withMessages(['cover' => __('Upload a JPG, PNG or WebP image.')]);
            }
            $out = self::workDir().'/'.Str::random(16).'.jpg';
            try {
                self::ffmpeg(['-i', $tmp, '-vf', "scale='min(720,iw)':-2", '-frames:v', '1', '-q:v', '3', $out], 60);
            } catch (RuntimeException $ex) {
                throw ValidationException::withMessages(['cover' => __('This image could not be read.')]);
            }
            $name = self::store($e, $out, 'jpg');
        } finally {
            @unlink($tmp);
        }
        $old = $e->cover_file;
        $e->update(['cover_file' => $name, 'cover_auto' => false]);
        if ($old) {
            self::disk()->delete($old);
        }
        Episodes::changed($e->isLive() ? $e->label().' new cover' : null);

        return $e;
    }

    /** Back to a frame of the video (or nothing until there is one). */
    public static function removeCover(Episode $e): Episode
    {
        if ($e->cover_file) {
            self::disk()->delete($e->cover_file);
        }
        $e->update(['cover_file' => null, 'cover_auto' => false]);
        if ($e->video_file) {
            $local = self::localCopy($e->video_file);
            try {
                self::frameCover($e, $local['path']);
            } catch (RuntimeException) {
                // no frame: the website shows the YouTube thumbnail or nothing
            } finally {
                if ($local['temp']) {
                    @unlink($local['path']);
                }
            }
        }
        Episodes::changed($e->isLive() ? $e->label().' cover removed' : null);

        return $e;
    }

    public static function retry(Episode $e): Episode
    {
        if (! $e->video_original || ! Storage::disk('local')->exists($e->video_original)) {
            throw ValidationException::withMessages(['video' => __('No uploaded video is waiting: upload it again.')]);
        }
        $e->update(['video_status' => 'queued', 'video_error' => null, 'video_attempts' => 0, 'video_started_at' => null]);

        return $e;
    }

    public static function deleteFiles(Episode $e): void
    {
        foreach ([$e->video_file, $e->cover_file] as $f) {
            if ($f) {
                self::disk()->delete($f);
            }
        }
        if ($e->video_original) {
            Storage::disk('local')->delete($e->video_original);
        }
    }

    /** Total size of the episode media folder (and uploads waiting), in bytes. */
    public static function storageBytes(): int
    {
        $sum = fn ($disk, string $dir) => array_sum(array_map(fn ($f) => (int) $disk->size($f), $disk->files($dir)));

        return $sum(self::disk(), self::DIR) + $sum(Storage::disk('local'), self::INCOMING);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // The worker (`episodes:work`, every minute, one video at a time)

    /** Stuck "compressing" jobs go back to the queue once, then fail. */
    public static function recoverStale(): void
    {
        foreach (Episode::where('video_status', 'compressing')->where('video_started_at', '<', now()->subMinutes(self::STALE_MINUTES))->get() as $e) {
            $e->update($e->video_attempts >= 2
                ? ['video_status' => 'failed', 'video_error' => __('Compression stopped twice: try a smaller video.')]
                : ['video_status' => 'queued']);
        }
    }

    /** Compress the oldest queued video. Null when there is none, else a short note. */
    public static function compressNext(): ?string
    {
        $e = Episode::where('video_status', 'queued')->orderBy('updated_at')->orderBy('id')->first();
        if (! $e || ! Episode::whereKey($e->id)->where('video_status', 'queued')->update(['video_status' => 'compressing', 'video_started_at' => now(), 'video_attempts' => $e->video_attempts + 1])) {
            return null;
        }
        $e->refresh();
        try {
            return self::compress($e);
        } catch (\Throwable $ex) {
            Episode::whereKey($e->id)->where('video_original', $e->video_original)
                ->update(['video_status' => 'failed', 'video_error' => Str::limit($ex->getMessage(), 490)]);
            report($ex);

            return 'failed: '.$ex->getMessage();
        }
    }

    public static function compress(Episode $e): string
    {
        $src = $e->video_original ? Storage::disk('local')->path($e->video_original) : null;
        if (! $src || ! is_file($src)) {
            throw new RuntimeException(__('The uploaded video is missing: upload it again.'));
        }
        $seconds = self::probeSeconds($src);
        $v = self::videoBitrate($seconds);
        $out = self::workDir().'/'.Str::random(16).'.mp4';
        try {
            self::ffmpeg(['-i', $src,
                '-vf', 'scale=720:1280:force_original_aspect_ratio=decrease,pad=720:1280:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1',
                '-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'high', '-pix_fmt', 'yuv420p',
                '-b:v', (string) $v, '-maxrate', (string) round($v * 1.5), '-bufsize', (string) ($v * 2),
                '-c:a', 'aac', '-b:a', (string) self::AUDIO_BPS, '-ac', '2', '-movflags', '+faststart', '-threads', '2', $out], 15 * 60);
            $bytes = (int) filesize($out);
            // A newer upload arrived meanwhile: this result is stale
            if (Episode::whereKey($e->id)->value('video_original') !== $e->video_original) {
                return 'a newer video was uploaded meanwhile';
            }
            $name = self::store($e, $out, 'mp4', keep: true);
            $old = $e->video_file;
            $e->update(['video_file' => $name, 'video_bytes' => $bytes, 'duration_sec' => $seconds, 'video_status' => 'ready', 'video_error' => null, 'video_original' => null, 'video_started_at' => null]);
            @unlink($src);
            if ($old && $old !== $name) {
                self::disk()->delete($old);
            }
            if (! $e->cover_file || $e->cover_auto) {
                try {
                    self::frameCover($e, $out);
                } catch (RuntimeException) {
                    // keep going without a frame
                }
            }
        } finally {
            @unlink($out);
        }
        Episodes::changed($e->isLive() ? $e->label().' new video' : null);

        return sprintf('%s KB → %s KB%s', round(($e->original_bytes ?? 0) / 1024), round($bytes / 1024), $seconds ? sprintf(', %.1f s', $seconds) : '');
    }

    private static function frameCover(Episode $e, string $video): void
    {
        $at = number_format(min(1, max(0, ($e->duration_sec ?: 3) / 3)), 2, '.', '');
        $out = self::workDir().'/'.Str::random(16).'.jpg';
        try {
            self::ffmpeg(['-ss', $at, '-i', $video, '-frames:v', '1', '-q:v', '3', $out], 60);
            $name = self::store($e, $out, 'jpg');
        } finally {
            @unlink($out);
        }
        $old = $e->cover_auto ? $e->cover_file : null;
        $e->update(['cover_file' => $name, 'cover_auto' => true]);
        if ($old) {
            self::disk()->delete($old);
        }
    }

    /** Put a local file on the episodes disk under a fresh random name. */
    private static function store(Episode $e, string $local, string $ext, bool $keep = false): string
    {
        $name = self::name($e, $ext);
        $h = fopen($local, 'rb');
        try {
            if (! self::disk()->put($name, $h, ['visibility' => 'public'])) {
                throw new RuntimeException('Could not store '.$name);
            }
        } finally {
            if (is_resource($h)) {
                fclose($h);
            }
        }
        if (! $keep) {
            @unlink($local);
        }

        return $name;
    }

    /** A local path for a file on the episodes disk (a temp copy when the disk is remote). @return array{path: string, temp: bool} */
    private static function localCopy(string $file): array
    {
        $disk = self::disk();
        if (config('filesystems.disks.'.Episode::disk().'.driver') === 'local') {
            return ['path' => $disk->path($file), 'temp' => false];
        }
        $tmp = self::workDir().'/'.Str::random(16).'-'.basename($file);
        file_put_contents($tmp, $disk->readStream($file));

        return ['path' => $tmp, 'temp' => true];
    }

    private static function probeSeconds(string $file): ?float
    {
        $r = Process::timeout(60)->run([(string) config('msgsaas.episodes.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $file]);
        $s = (float) trim((string) last(explode("\n", trim($r->output()))));

        return $r->successful() && $s > 0 ? round($s, 2) : null;
    }

    /** @param list<string> $args */
    private static function ffmpeg(array $args, int $timeout): void
    {
        $r = Process::timeout($timeout)->run(['nice', '-n', '15', (string) config('msgsaas.episodes.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y', ...$args]);
        if (! $r->successful()) {
            throw new RuntimeException('ffmpeg: '.Str::limit(trim($r->errorOutput() ?: $r->output()), 300));
        }
    }
}
