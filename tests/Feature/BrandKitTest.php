<?php

use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Branding\AppIcons;
use App\Support\Branding\Brand;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('the platform uses the MsgCRM brand kit: wordmark, icon, stacked logo, favicon, og image, manifest', function () {
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('brand.app_name', 'MsgCRM')
        ->where('brand.logo_url', Brand::DEFAULT_LOGO)->where('brand.logo_dark_url', Brand::DEFAULT_LOGO_DARK)
        ->where('brand.logo_is_wordmark', true)->where('brand.icon_url', Brand::DEFAULT_ICON)->where('brand.stacked_url', Brand::DEFAULT_STACKED));
    $html = $this->get('/login')->getContent();
    expect($html)->toContain('href="/favicon.svg"')->toContain('href="/favicon.ico"')->toContain('/brand/png/msgcrm-og-1200x630.png')->toContain('<meta name="theme-color" content="#16bf8b">');
    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'MsgCRM')->assertJsonPath('icons.0.src', '/icons/icon-192.png?v='.AppIcons::VERSION);
    foreach (['brand/msgcrm-logo.svg', 'brand/msgcrm-logo-dark.svg', 'brand/msgcrm-icon.svg', 'brand/png/msgcrm-logo-1600w.png', 'favicon.svg', 'favicon.ico', 'icons/maskable-512.png'] as $f) {
        expect(file_exists(public_path($f)))->toBeTrue($f);
    }
});

test('admin uploads replace the defaults; removing them falls back to the kit', function () {
    Settings::set(['general.logo_light' => 'branding/platform/logo.png']);
    $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('brand.logo_url', '/storage/branding/platform/logo.png')->where('brand.logo_dark_url', '/storage/branding/platform/logo.png'));
    Settings::set(['general.logo_light' => null]);
    $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('brand.logo_url', Brand::DEFAULT_LOGO));
});

test('emails carry the PNG logo (SVG is not safe in email clients)', function () {
    $user = User::factory()->create();
    $html = (string) (new AppNotification('payment', 'Payment received', 'Thanks!', '/billing'))->toMail($user)->render();
    expect($html)->toContain('/brand/png/msgcrm-logo-1600w.png')->toContain('alt="MsgCRM"');
});

test('the stored "MsgCrm" names are renamed to "MsgCRM"', function () {
    DB::table('settings')->insert(['key' => 'mail.from_name', 'value' => 'MsgCrm', 'is_encrypted' => false, 'created_at' => now(), 'updated_at' => now()]);
    (require database_path('migrations/2026_12_05_000100_rename_msgcrm.php'))->up();
    expect(Settings::get('mail.from_name'))->toBe('MsgCRM');
});
