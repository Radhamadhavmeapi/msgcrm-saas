<?php

use App\Jobs\GenerateBrandAppIcons;
use App\Models\Reseller;
use App\Support\Branding\AppIcons;
use App\Support\Branding\Brand;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** Colour at (x, y) as [r, g, b, alpha 0-127]. */
function px(GdImage $img, int $x, int $y): array
{
    $c = imagecolorat($img, $x, $y);

    return [$c >> 16 & 0xFF, $c >> 8 & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
}

test('MsgCRM icons: the colour M on white, inside the safe zones (maskable, Android adaptive), monochrome layer', function () {
    $icon = imagecreatefrompng(public_path('icons/icon-512.png'));
    $mask = imagecreatefrompng(public_path('icons/maskable-512.png'));
    expect(px($icon, 2, 2))->toBe([255, 255, 255, 0])          // white background, not a green square
        ->and(px($icon, 256, 256)[1])->toBeGreaterThan(px($icon, 256, 256)[0] + 40); // green mark in the middle, not white

    // Maskable: nothing but white outside the 80% safe circle.
    foreach ([[40, 256], [472, 256], [256, 40], [256, 472], [90, 90], [422, 422]] as [$x, $y]) {
        expect(px($mask, $x, $y))->toBe([255, 255, 255, 0]);
    }

    // Android: adaptive foreground transparent outside the 66 dp safe circle (of 108 dp), monochrome = alpha shape only.
    $res = base_path('android-app/android/app/src/main/res');
    $fg = imagecreatefrompng("{$res}/mipmap-xxxhdpi/ic_launcher_foreground.png");
    $r = 432 * 33 / 108;
    for ($a = 0; $a < 360; $a += 15) {
        $x = (int) (216 + ($r + 4) * cos(deg2rad($a)));
        $y = (int) (216 + ($r + 4) * sin(deg2rad($a)));
        expect(px($fg, $x, $y)[3])->toBe(127);
    }
    expect(file_exists("{$res}/mipmap-xxxhdpi/ic_launcher_monochrome.png"))->toBeTrue()
        ->and(file_get_contents("{$res}/mipmap-anydpi-v26/ic_launcher.xml"))->toContain('<monochrome')->not->toContain('android:inset');
});

test('white-label brands get icons from their own upload (a white logo is recoloured, never a white mark); neutral until generated', function () {
    Storage::fake('public');
    Queue::fake();
    // A white mark on transparent (made for dark headers): would be invisible on a white icon.
    $img = imagecreatetruecolor(300, 200);
    imagesavealpha($img, true);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagefilledrectangle($img, 50, 50, 250, 150, imagecolorallocate($img, 255, 255, 255));
    ob_start();
    imagepng($img);
    Storage::disk('public')->put('branding/r1/favicon.png', ob_get_clean());
    $brand = new Brand(appName: 'Acme Chat', faviconPath: 'branding/r1/favicon.png', primaryColor: '#e4572e', reseller: Reseller::factory()->make());

    expect(AppIcons::urls($brand))->toBeNull();
    Queue::assertPushed(GenerateBrandAppIcons::class, 1);
    AppIcons::urls($brand);
    Queue::assertPushed(GenerateBrandAppIcons::class, 1); // once, not on every page view

    (new GenerateBrandAppIcons('branding/r1/favicon.png', '#e4572e'))->handle();
    $urls = AppIcons::urls($brand);
    expect(array_keys($urls))->toBe([...array_keys(AppIcons::PWA), ...array_keys(AppIcons::IOS_SPLASH)])->and($urls['icon-512.png'])->toStartWith('/storage/app-icons/');

    $out = imagecreatefrompng(Storage::disk('public')->path(substr($urls['icon-512.png'], strlen('/storage/'))));
    expect(px($out, 2, 2))->toBe([255, 255, 255, 0])->and(array_slice(px($out, 256, 256), 0, 3))->toBe([0xE4, 0x57, 0x2E]);
});
