<?php

namespace App\Support\Stickers;

use App\Models\Media;
use App\Models\MediaFolder;
use App\Models\Sticker;
use App\Models\Workspace;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The workspace sticker library. Received stickers are saved once (same file = same sticker); "Make sticker" turns
 * a PNG / JPG / GIF / WebP into a 512×512 WebP sticker in the engine (transparency kept, animated GIF stays
 * animated when it fits, pack name = the workspace's name). Stickers live in the media library's "Stickers" folder,
 * so quick replies, flows and templates can use them; they then go out as real stickers.
 */
class Stickers
{
    public const UPLOAD_TYPES = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    public const MAX_UPLOAD_KB = 10240;

    /** Save a received sticker in the library (de-duplicated by file hash). */
    public static function remember(Media $media, string $source = 'received', bool $animated = false): ?Sticker
    {
        if ($media->mime !== 'image/webp' || ! Storage::disk($media->disk)->exists($media->path)) {
            return null;
        }
        $bytes = (string) Storage::disk($media->disk)->get($media->path);
        $hash = hash('sha256', $bytes);
        $existing = Sticker::withoutGlobalScopes()->where('workspace_id', $media->workspace_id)->where('hash', $hash)->first();
        if ($existing) {
            return $existing;
        }

        return Sticker::forceCreate([
            'workspace_id' => $media->workspace_id, 'media_id' => $media->id, 'hash' => $hash, 'source' => $source,
            'animated' => $animated || self::animated($bytes),
        ]);
    }

    /** @return array{sticker: Sticker, note: ?string} */
    public static function make(Workspace $workspace, UploadedFile $file, ?string $tag, int $userId, WhatsAppEngine $engine): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::UPLOAD_TYPES, true) || ! str_starts_with((string) $file->getMimeType(), 'image/')) {
            throw ValidationException::withMessages(['file' => __('Use a PNG, JPG, GIF or WebP picture.')]);
        }
        // The original goes to a temporary media row only so the engine can fetch it over a signed URL.
        $tmpPath = 'media/'.$workspace->id.'/stickers/src-'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($tmpPath, (string) file_get_contents($file->getRealPath()));
        $src = Media::forceCreate(['workspace_id' => $workspace->id, 'user_id' => $userId, 'disk' => 'local', 'path' => $tmpPath, 'original_name' => 'sticker-source.'.$ext, 'mime' => (string) $file->getMimeType(), 'kind' => 'image', 'size' => (int) $file->getSize()]);
        try {
            $r = $engine->makeSticker($src->engineUrl(5), $workspace->name, (string) config('app.name'));
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['file' => match ($e->getMessage()) {
                'sticker_too_large' => __('This picture is too large to make a sticker (max 10 MB, and the sticker must fit WhatsApp\'s size limit).'),
                'unsupported_image' => __('This picture could not be read. Use a PNG, JPG, GIF or WebP picture.'),
                default => __('The sticker could not be made right now. Try again.'),
            }]);
        } finally {
            Storage::disk('local')->delete($tmpPath);
            $src->forceDelete();
        }
        $bytes = base64_decode((string) ($r['data'] ?? ''), true);
        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages(['file' => __('The sticker could not be made right now. Try again.')]);
        }
        $hash = hash('sha256', $bytes);
        if ($dupe = Sticker::withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('hash', $hash)->first()) {
            return ['sticker' => $dupe, 'note' => $r['note'] ?? null];
        }
        $path = 'media/'.$workspace->id.'/stickers/'.Str::uuid().'.webp';
        Storage::disk('local')->put($path, $bytes);
        $folder = MediaFolder::withoutGlobalScopes()->firstOrCreate(['workspace_id' => $workspace->id, 'name' => 'Stickers']);
        $media = Media::forceCreate([
            'workspace_id' => $workspace->id, 'folder_id' => $folder->id, 'user_id' => $userId, 'disk' => 'local', 'path' => $path,
            'original_name' => 'sticker-'.substr($hash, 0, 8).'.webp', 'mime' => 'image/webp', 'kind' => 'image', 'size' => strlen($bytes), 'width' => 512, 'height' => 512,
        ]);
        $sticker = Sticker::forceCreate(['workspace_id' => $workspace->id, 'media_id' => $media->id, 'hash' => $hash, 'source' => 'made', 'animated' => (bool) ($r['animated'] ?? false), 'tag' => $tag ?: null]);

        return ['sticker' => $sticker, 'note' => $r['note'] ?? null];
    }

    /** An animated WebP has the VP8X animation flag. */
    public static function animated(string $webp): bool
    {
        return substr($webp, 12, 4) === 'VP8X' && (ord($webp[20] ?? "\0") & 0x02) === 0x02;
    }
}
