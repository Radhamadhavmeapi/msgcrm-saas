<?php

namespace App\Jobs;

use App\Models\Reseller;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Email clients (Gmail, Outlook) do not show SVG, and Outlook desktop does not show WebP. When a
 * logo is uploaded in one of those formats, keep a PNG copy next to it for emails and PDFs.
 * Runs on the queue: PHP-FPM cannot start processes, the queue worker (CLI) can.
 * resellerId null = the platform's own logos (Admin → Settings → General).
 */
class GenerateEmailLogos implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    /** Rendered height: the email header shows 36 px, so this is sharp on 4× screens. */
    public const HEIGHT = 160;

    public function __construct(public ?int $resellerId = null)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        if ($this->resellerId === null) {
            foreach (['general.logo_light' => 'general.logo_light_png', 'general.logo_dark' => 'general.logo_dark_png'] as $sourceKey => $pngKey) {
                $source = Settings::get($sourceKey);
                $png = self::pngFor($source, 'branding/platform', Str::afterLast($sourceKey, '.'));
                if (Settings::get($sourceKey) !== $source) { // replaced while we were converting
                    self::delete($png);

                    continue;
                }
                $old = Settings::get($pngKey);
                Settings::set([$pngKey => $png]);
                if ($old !== $png) {
                    self::delete($old);
                }
            }

            return;
        }

        $branding = Reseller::find($this->resellerId)?->branding;
        if (! $branding) {
            return;
        }
        $source = $branding->logo_path;
        $png = self::pngFor($source, "branding/{$this->resellerId}", 'logo');
        if ($branding->fresh()?->logo_path !== $source) {
            self::delete($png);

            return;
        }
        $old = $branding->logo_png_path;
        $branding->forceFill(['logo_png_path' => $png])->saveQuietly();
        if ($old !== $png) {
            self::delete($old);
        }
    }

    /** PNG copy path for an uploaded SVG/WebP logo; null when no copy is needed (PNG/JPG, brand kit, none). */
    public static function pngFor(?string $source, string $dir, string $name): ?string
    {
        $ext = strtolower(pathinfo((string) $source, PATHINFO_EXTENSION));
        if (! $source || str_starts_with($source, '/') || ! in_array($ext, ['svg', 'webp'], true)) {
            return null;
        }

        $disk = Storage::disk(config('msgsaas.branding_disk'));
        $tmp = tempnam(sys_get_temp_dir(), 'logo');
        $in = $tmp.'.'.$ext;
        $out = $tmp.'.png';

        try {
            file_put_contents($in, $disk->get($source));
            if ($ext === 'svg') {
                $r = Process::path(base_path())->timeout(60)
                    ->run([config('msgsaas.node_bin'), base_path('scripts/svg-to-png.mjs'), $in, $out, (string) self::HEIGHT]);
                if (! $r->successful() || ! is_file($out)) {
                    throw new \RuntimeException(trim($r->errorOutput()) ?: 'svg-to-png failed');
                }
            } else {
                $img = imagecreatefromwebp($in) ?: throw new \RuntimeException('unreadable WebP');
                imagealphablending($img, false);
                imagesavealpha($img, true);
                imagepng($img, $out, 9);
                imagedestroy($img);
            }

            $path = trim($dir, '/').'/'.$name.'-email-'.Str::lower(Str::random(10)).'.png';
            $disk->put($path, (string) file_get_contents($out), ['visibility' => 'public', 'ContentType' => 'image/png']);

            return $path;
        } catch (Throwable $e) {
            // Emails then show the name as text; the upload itself is fine.
            Log::warning('Email logo PNG could not be generated', ['source' => $source, 'error' => $e->getMessage()]);

            return null;
        } finally {
            foreach ([$tmp, $in, $out] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }

    private static function delete(?string $path): void
    {
        if ($path && ! str_starts_with($path, '/')) {
            Storage::disk(config('msgsaas.branding_disk'))->delete($path);
        }
    }
}
