<?php

namespace App\Console\Commands;

use App\Support\Branding\AppIcons;
use Illuminate\Console\Command;

/**
 * MsgCRM's own home-screen icons from the master mark (resources/brand/msgcrm-mark-1024.png): the PWA set in public/
 * and, with --android, the APK's launcher icons, adaptive + monochrome layers and splash screens. Output is committed.
 */
class BrandAppIcons extends Command
{
    protected $signature = 'brand:app-icons {--android : Also write android-app/android/app/src/main/res}';

    protected $description = 'Generate the MsgCRM app / home-screen icons from the colour M mark';

    public function handle(): int
    {
        $mark = AppIcons::loadMark(base_path(AppIcons::MASTER));
        $tmp = storage_path('app/app-icons-platform');
        AppIcons::writePwa($mark, $tmp);
        foreach (['icon-192.png', 'icon-512.png', 'maskable-512.png', ...array_keys(AppIcons::IOS_SPLASH)] as $f) {
            rename("{$tmp}/{$f}", public_path("icons/{$f}"));
        }
        rename("{$tmp}/apple-touch-icon.png", public_path('apple-touch-icon.png'));
        @rmdir($tmp);
        $this->info('PWA icons written to public/icons (with iPhone launch screens) and public/apple-touch-icon.png');

        if ($this->option('android')) {
            AppIcons::writeAndroid($mark, base_path('android-app/android/app/src/main/res'));
            $this->info('Android icons and splash screens written');
        }

        return self::SUCCESS;
    }
}
