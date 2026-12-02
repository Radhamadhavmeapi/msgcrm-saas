<?php

namespace App\Support\Uploads;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Logo / favicon uploads (admin platform branding and reseller branding).
 * - Validated only when a new file is actually uploaded; anything else in the field (the current
 *   URL, an empty string) is excluded, so saving a form never touches the stored image.
 * - The type comes from the file's bytes, not its name. SVGs are sanitized before they are stored.
 */
class BrandImage
{
    public const LOGO = ['png', 'jpg', 'webp', 'svg'];

    public const FAVICON = ['png', 'ico', 'svg'];

    public const LABELS = ['png' => 'PNG', 'jpg' => 'JPG', 'webp' => 'WebP', 'svg' => 'SVG', 'ico' => 'ICO'];

    /** @param list<string> $types */
    public static function rules(Request $request, string $field, array $types, int $maxKb): array
    {
        if (! $request->hasFile($field)) {
            return ['exclude'];
        }

        return ['file', 'max:'.$maxKb, function (string $attribute, mixed $file, Closure $fail) use ($types) {
            $type = $file instanceof UploadedFile ? self::detect($file) : null;
            if (! in_array($type, $types, true)) {
                $fail(__('Upload a :types file.', ['types' => self::describe($types)]));

                return;
            }
            if ($type === 'svg') {
                try {
                    SvgSanitizer::clean((string) file_get_contents($file->getRealPath()));
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }

                return;
            }
            if ($type !== 'ico' && ([$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0]) && ($w > 4000 || $h > 4000)) {
                $fail(__('The image can be at most 4000 × 4000 pixels.'));
            }
        }];
    }

    /** @param list<string> $types "PNG, JPG, WebP or SVG" */
    public static function describe(array $types): string
    {
        $names = array_map(fn ($t) => self::LABELS[$t] ?? strtoupper($t), $types);
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' '.__('or').' '.$last;
    }

    public static function detect(UploadedFile $file): ?string
    {
        $head = (string) @file_get_contents($file->getRealPath(), false, null, 0, 4096);

        return match (true) {
            str_starts_with($head, "\x89PNG\r\n\x1a\n") => 'png',
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
            str_starts_with($head, "\x00\x00\x01\x00") => 'ico',
            // Text (no NUL bytes) mentioning <svg: the sanitizer decides whether it is a usable SVG.
            ! str_contains($head, "\x00") && (bool) preg_match('/<svg[\s>\/]/i', $head) => 'svg',
            default => null,
        };
    }

    /** Store a validated upload under $dir on the branding disk; SVGs are written sanitized. */
    public static function store(UploadedFile $file, string $dir, string $name): string
    {
        $type = self::detect($file) ?? 'png';
        $path = trim($dir, '/').'/'.$name.'-'.Str::lower(Str::random(10)).'.'.$type;
        $disk = Storage::disk(config('msgsaas.branding_disk'));

        if ($type === 'svg') {
            [$clean] = SvgSanitizer::clean((string) file_get_contents($file->getRealPath()));
            $disk->put($path, $clean, ['visibility' => 'public', 'ContentType' => 'image/svg+xml']);
        } else {
            $disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'public']);
        }

        return $path;
    }
}
