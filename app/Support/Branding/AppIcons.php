<?php

namespace App\Support\Branding;

use App\Jobs\GenerateBrandAppIcons;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Home-screen / app icons generated from a brand's own colour logo mark, always on a WHITE background
 * (never a white mark, never a mark on a coloured square):
 *  - PWA: icon-192 / icon-512 (any), maskable-512 (mark inside the 80% safe circle), apple-touch-icon (180),
 *    iPhone launch screens (mark centred on white);
 *  - Android (APK): adaptive foreground (mark inside the 66 dp safe circle of the 108 dp layer, so no launcher mask
 *    cuts it) + white background colour + monochrome layer (themed icons), legacy square/round icons, splash screens.
 *
 * MsgCRM's own set is generated once from resources/brand/msgcrm-mark-1024.png (php artisan brand:app-icons) and
 * committed. White-label brands get theirs from their uploaded icon (else logo) the first time it is needed
 * (GenerateBrandAppIcons), stored under app-icons/<hash of the source>/ on the public disk.
 */
class AppIcons
{
    public const MASTER = 'resources/brand/msgcrm-mark-1024.png';

    /** Bump when MsgCRM's committed icons change. */
    public const VERSION = '2';

    /** PWA files: name => [size, layout]. */
    public const PWA = [
        'icon-192.png' => [192, 'any'],
        'icon-512.png' => [512, 'any'],
        'maskable-512.png' => [512, 'maskable'],
        'apple-touch-icon.png' => [180, 'apple'],
    ];

    /**
     * iPhone launch screens (apple-touch-startup-image), portrait: file => [css width, css height, pixel ratio].
     * iOS shows one only when the media query matches the device exactly, so every current size is listed.
     */
    public const IOS_SPLASH = [
        'splash-1320x2868.png' => [440, 956, 3], 'splash-1206x2622.png' => [402, 874, 3],
        'splash-1290x2796.png' => [430, 932, 3], 'splash-1179x2556.png' => [393, 852, 3],
        'splash-1284x2778.png' => [428, 926, 3], 'splash-1170x2532.png' => [390, 844, 3],
        'splash-1080x2340.png' => [360, 780, 3], 'splash-1125x2436.png' => [375, 812, 3],
        'splash-1242x2688.png' => [414, 896, 3], 'splash-828x1792.png' => [414, 896, 2],
        'splash-1242x2208.png' => [414, 736, 3], 'splash-750x1334.png' => [375, 667, 2],
    ];

    /** Mark size as a share of the canvas: "circle" = the mark's diagonal (fits a round mask), "box" = its longer side. */
    private const LAYOUT = [
        'any' => ['circle', 0.84],
        'maskable' => ['circle', 0.76],   // W3C maskable safe zone: circle of 80%
        'apple' => ['box', 0.70],         // iOS rounds the corners only
        'foreground' => ['circle', 0.60], // adaptive icon: safe circle 66 dp of 108 dp = 61%
        'legacy' => ['circle', 0.74],
        'splash' => ['box', 0.28],
    ];

    /** Android densities: launcher icon px (48 dp) and adaptive layer px (108 dp). */
    public const DENSITIES = ['mdpi' => [48, 108], 'hdpi' => [72, 162], 'xhdpi' => [96, 216], 'xxhdpi' => [144, 324], 'xxxhdpi' => [192, 432]];

    public const SPLASH_DARK_BG = [10, 31, 26]; // #0A1F1A

    /**
     * The mark as a trimmed GD image with alpha. Raster files are read directly; SVG is rendered first (resvg).
     * A mark that is (almost) all white would vanish on white: it is recoloured in $tint (the brand colour).
     */
    public static function loadMark(string $path, ?string $tint = null): GdImage
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            $png = tempnam(sys_get_temp_dir(), 'icon').'.png';
            $p = new Process([config('msgsaas.node_bin', 'node'), base_path('scripts/render-svg.mjs'), $path, $png, '1024'], base_path());
            $p->setTimeout(30)->run();
            if (! $p->isSuccessful() || ! is_file($png)) {
                throw new RuntimeException('SVG render failed: '.mb_substr($p->getErrorOutput(), 0, 200));
            }
            $data = (string) file_get_contents($png);
            @unlink($png);
        } else {
            $data = (string) file_get_contents($path);
        }

        $img = @imagecreatefromstring($data);
        if (! $img) {
            throw new RuntimeException('Unsupported image');
        }
        $img = self::toAlpha($img);
        $img = self::trim($img);

        if (self::isLight($img)) {
            self::recolour($img, $tint ?: '#0f9f6e');
        }

        return $img;
    }

    /** Write the PWA set into $dir (absolute). */
    public static function writePwa(GdImage $mark, string $dir): void
    {
        @mkdir($dir, 0775, true);
        foreach (self::PWA as $file => [$size, $layout]) {
            imagepng(self::compose($mark, $size, $layout, [255, 255, 255]), "{$dir}/{$file}", 9);
        }
        foreach (self::IOS_SPLASH as $file => [$w, $h, $r]) {
            imagepng(self::compose($mark, [$w * $r, $h * $r], 'splash', [255, 255, 255]), "{$dir}/{$file}", 9);
        }
    }

    /**
     * <link rel="apple-touch-startup-image"> entries for a brand: [href, media]. Empty until its files exist.
     *
     * @return list<array{href: string, media: string}>
     */
    public static function splashLinks(Brand $brand): array
    {
        $urls = self::urls($brand) ?? [];
        $out = [];
        foreach (self::IOS_SPLASH as $file => [$w, $h, $r]) {
            if (isset($urls[$file])) {
                $out[] = ['href' => $urls[$file], 'media' => "(device-width: {$w}px) and (device-height: {$h}px) and (-webkit-device-pixel-ratio: {$r}) and (orientation: portrait)"];
            }
        }

        return $out;
    }

    /** Write the Android launcher icons, adaptive layers and splash screens into an android/app/src/main/res folder. */
    public static function writeAndroid(GdImage $mark, string $res): void
    {
        foreach (self::DENSITIES as $density => [$icon, $layer]) {
            $d = "{$res}/mipmap-{$density}";
            @mkdir($d, 0775, true);
            imagepng(self::compose($mark, $layer, 'foreground', null), "{$d}/ic_launcher_foreground.png", 9);
            imagepng(self::monochrome(self::compose($mark, $layer, 'foreground', null)), "{$d}/ic_launcher_monochrome.png", 9);
            imagepng(self::compose($mark, $icon, 'legacy', [255, 255, 255], 'rounded'), "{$d}/ic_launcher.png", 9);
            imagepng(self::compose($mark, $icon, 'legacy', [255, 255, 255], 'round'), "{$d}/ic_launcher_round.png", 9);
        }

        // Capacitor splash screens: every existing splash.png keeps its size; light = white, night = dark.
        foreach (glob("{$res}/drawable*/splash.png") ?: [] as $file) {
            [$w, $h] = getimagesize($file) ?: [0, 0];
            if ($w && $h) {
                $bg = str_contains(basename(dirname($file)), 'night') ? self::SPLASH_DARK_BG : [255, 255, 255];
                imagepng(self::compose($mark, [$w, $h], 'splash', $bg), $file, 9);
            }
        }
    }

    /**
     * URLs of a brand's generated PWA icons, or null while they don't exist yet (the job is queued; callers show the
     * neutral set meanwhile). MsgCRM uses the committed /icons set.
     *
     * @return array<string, string>|null file => URL
     */
    public static function urls(Brand $brand): ?array
    {
        if ($brand->isPlatform()) {
            // ?v= changes with the files, so installed apps (PWA) notice the new icon.
            $v = self::VERSION;
            $splash = collect(self::IOS_SPLASH)->keys()->filter(fn (string $f) => is_file(public_path("icons/{$f}")))->mapWithKeys(fn (string $f) => [$f => "/icons/{$f}?v={$v}"])->all();

            return ['icon-192.png' => "/icons/icon-192.png?v={$v}", 'icon-512.png' => "/icons/icon-512.png?v={$v}", 'maskable-512.png' => "/icons/maskable-512.png?v={$v}", 'apple-touch-icon.png' => "/apple-touch-icon.png?v={$v}", ...$splash];
        }
        $source = self::source($brand);
        if (! $source) {
            return null;
        }
        $dir = self::dirFor($source);
        $disk = Storage::disk('public');
        if (! $disk->exists("{$dir}/icon-512.png")) {
            GenerateBrandAppIcons::dispatchOnce($source, $brand->primaryColor);

            return null;
        }
        $files = array_keys(self::PWA);
        if ($disk->exists("{$dir}/".array_key_last(self::IOS_SPLASH))) {
            $files = [...$files, ...array_keys(self::IOS_SPLASH)];
        } else {
            GenerateBrandAppIcons::dispatchOnce($source, $brand->primaryColor); // icons made before launch screens existed
        }

        return collect($files)->mapWithKeys(fn (string $file) => [$file => '/storage/'.$dir.'/'.$file])->all();
    }

    /** A white-label brand's icon source on the public disk: the uploaded icon (raster or SVG), else the logo. ICO is skipped. */
    public static function source(Brand $brand): ?string
    {
        foreach ([$brand->faviconPath, $brand->logoPath] as $path) {
            if (! $path || str_starts_with($path, '/') || str_starts_with($path, 'http')) {
                continue; // built-in MsgCRM assets or external URLs: never for a white-label brand
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true) && Storage::disk('public')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Folder for one source file's icons: changes whenever the uploaded file changes (new URL = phones refresh it). */
    public static function dirFor(string $source): string
    {
        $disk = Storage::disk('public');
        $stamp = $disk->exists($source) ? $disk->lastModified($source).':'.$disk->size($source) : '';

        return 'app-icons/'.substr(sha1($source.'|'.$stamp), 0, 16);
    }

    /** Generate a white-label brand's PWA set (called by the job). */
    public static function generateFor(string $source, ?string $tint): bool
    {
        try {
            $mark = self::loadMark(Storage::disk('public')->path($source), $tint);
            self::writePwa($mark, Storage::disk('public')->path(self::dirFor($source)));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * The mark centred on a canvas. $size: square px or [w, h]. $bg: RGB or null (transparent). $shape: square, rounded, round.
     *
     * @param  int|array{0: int, 1: int}  $size
     * @param  array{0: int, 1: int, 2: int}|null  $bg
     */
    public static function compose(GdImage $mark, int|array $size, string $layout, ?array $bg, string $shape = 'square'): GdImage
    {
        [$w, $h] = is_array($size) ? $size : [$size, $size];
        $c = imagecreatetruecolor($w, $h);
        imagealphablending($c, false);
        imagesavealpha($c, true);
        imagefill($c, 0, 0, imagecolorallocatealpha($c, 0, 0, 0, 127));
        imagealphablending($c, true);

        if ($bg) {
            $fill = imagecolorallocate($c, ...$bg);
            match ($shape) {
                'round' => imagefilledellipse($c, intdiv($w, 2), intdiv($h, 2), $w - 1, $h - 1, $fill),
                'rounded' => self::roundedRect($c, $w, $h, (int) round(min($w, $h) * 0.18), $fill),
                default => imagefilledrectangle($c, 0, 0, $w, $h, $fill),
            };
        }

        [$mode, $share] = self::LAYOUT[$layout];
        $mw = imagesx($mark);
        $mh = imagesy($mark);
        $limit = $share * min($w, $h);
        $scale = $mode === 'circle' ? $limit / sqrt($mw * $mw + $mh * $mh) : $limit / max($mw, $mh);
        $tw = max(1, (int) round($mw * $scale));
        $th = max(1, (int) round($mh * $scale));
        imagecopyresampled($c, $mark, intdiv($w - $tw, 2), intdiv($h - $th, 2), 0, 0, $tw, $th, $mw, $mh);

        return $c;
    }

    /** Android monochrome layer: the mark's shape only (the system tints it for themed icons). */
    public static function monochrome(GdImage $img): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $a = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
                imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, 0, 0, 0, $a));
            }
        }

        return $out;
    }

    private static function toAlpha(GdImage $img): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopy($out, $img, 0, 0, 0, 0, $w, $h);

        // An opaque white background (JPG / flattened PNG) becomes transparent, so the mark can be placed freely.
        $white = 0;
        $opaque = 0;
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) {
            $c = imagecolorat($out, $x, $y);
            $opaque += ((($c >> 24) & 0x7F) < 10) ? 1 : 0;
            $white += (($c >> 16 & 0xFF) > 245 && ($c >> 8 & 0xFF) > 245 && ($c & 0xFF) > 245) ? 1 : 0;
        }
        if ($opaque === 4 && $white === 4) {
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($out, $x, $y);
                    if (($c >> 16 & 0xFF) > 245 && ($c >> 8 & 0xFF) > 245 && ($c & 0xFF) > 245) {
                        imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, 255, 255, 255, 127));
                    }
                }
            }
        }

        return $out;
    }

    /** Crop to the visible pixels. */
    private static function trim(GdImage $img): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 110) {
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                }
            }
        }
        if ($maxX < 0) {
            throw new RuntimeException('Empty image');
        }
        $out = imagecreatetruecolor($maxX - $minX + 1, $maxY - $minY + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopy($out, $img, 0, 0, $minX, $minY, $maxX - $minX + 1, $maxY - $minY + 1);

        return $out;
    }

    /** Mostly white / very light visible pixels: would disappear on a white icon. */
    public static function isLight(GdImage $img): bool
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $step = max(1, intdiv(max($w, $h), 200));
        $sum = 0.0;
        $n = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($img, $x, $y);
                if ((($c >> 24) & 0x7F) < 64) {
                    $sum += (0.2126 * ($c >> 16 & 0xFF) + 0.7152 * ($c >> 8 & 0xFF) + 0.0722 * ($c & 0xFF)) / 255;
                    $n++;
                }
            }
        }

        return $n > 0 && $sum / $n > 0.85;
    }

    private static function recolour(GdImage $img, string $hex): void
    {
        $hex = ltrim($hex, '#');
        [$r, $g, $b] = strlen($hex) === 6 ? array_map('hexdec', str_split($hex, 2)) : [15, 159, 110];
        imagealphablending($img, false);
        for ($y = 0; $y < imagesy($img); $y++) {
            for ($x = 0; $x < imagesx($img); $x++) {
                $a = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
                imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, $r, $g, $b, $a));
            }
        }
    }

    private static function roundedRect(GdImage $c, int $w, int $h, int $r, int $fill): void
    {
        imagefilledrectangle($c, $r, 0, $w - $r - 1, $h - 1, $fill);
        imagefilledrectangle($c, 0, $r, $w - 1, $h - $r - 1, $fill);
        foreach ([[$r, $r], [$w - $r - 1, $r], [$r, $h - $r - 1], [$w - $r - 1, $h - $r - 1]] as [$x, $y]) {
            imagefilledellipse($c, $x, $y, $r * 2, $r * 2, $fill);
        }
    }
}
