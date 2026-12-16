<?php

namespace App\Support\Episodes;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Large uploads in pieces (the web server takes at most 50 MB per request; videos may be 100 MB): the browser sends
 * 8 MB chunks in order with one random upload id; the last one returns the assembled file's path. Pieces older than a
 * day are removed by `episodes:work`.
 */
class ChunkedUpload
{
    public const CHUNK = 8 * 1024 * 1024;

    public static function dir(): string
    {
        $dir = storage_path('app/private/episodes-uploads');
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    /** Append one chunk. Returns the complete file's path after the last chunk, else null. */
    public static function receive(string $uploadId, int $index, int $total, UploadedFile $chunk, int $max): ?string
    {
        if (! preg_match('/^[A-Za-z0-9]{16,40}$/', $uploadId) || $index < 0 || $total < 1 || $index >= $total || $total > (int) ceil($max / self::CHUNK) + 1) {
            throw ValidationException::withMessages(['file' => __('This upload is not valid: start again.')]);
        }
        $path = self::dir().'/'.$uploadId.'.part';
        $size = is_file($path) ? filesize($path) : 0;
        if ($index === 0 && $size) {
            @unlink($path);
            $size = 0;
        }
        if ($size !== $index * self::CHUNK) {
            throw ValidationException::withMessages(['file' => __('A piece of the upload went missing: start again.')]);
        }
        if ($size + $chunk->getSize() > $max) {
            @unlink($path);
            throw ValidationException::withMessages(['file' => __('This file is over :mb MB.', ['mb' => round($max / 1048576)])]);
        }
        $in = fopen($chunk->getRealPath(), 'rb');
        $out = fopen($path, 'ab');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $index === $total - 1 ? $path : null;
    }

    public static function prune(): void
    {
        foreach (glob(self::dir().'/*.part') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
