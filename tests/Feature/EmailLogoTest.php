<?php

use App\Jobs\GenerateEmailLogos;
use App\Mail\TestMail;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Billing\InvoicePdf;
use App\Support\Branding\Brand;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const LOGO_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 40"><rect width="200" height="40" rx="8" fill="#16bf8b"/><circle cx="20" cy="20" r="10" fill="#0a1f1a"/></svg>';

beforeEach(function () {
    Storage::fake(config('msgsaas.branding_disk'));
    config(['app.url' => 'https://login.msgcrm.test']);
});

function pngSize(string $bytes): array
{
    expect(substr($bytes, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
    $img = imagecreatefromstring($bytes);

    return [imagesx($img), imagesy($img)];
}

test('platform emails and PDFs use the brand-kit PNGs from a public absolute URL', function () {
    $brand = Brand::platform();
    expect($brand->emailLogoUrl())->toBe('https://login.msgcrm.test/brand/png/msgcrm-logo-1600w.png')
        ->and($brand->emailLogoUrl(dark: true))->toBe('https://login.msgcrm.test/brand/png/msgcrm-logo-dark-1600w.png');
    foreach (['msgcrm-logo-1600w.png', 'msgcrm-logo-dark-1600w.png'] as $f) {
        expect(is_file(public_path("brand/png/{$f}")))->toBeTrue();
    }

    $html = (new TestMail)->render();
    expect($html)->toContain('src="https://login.msgcrm.test/brand/png/msgcrm-logo-1600w.png"')->not->toMatch('/<img[^>]+\.svg/');
    expect(InvoicePdf::platformLogo())->toBe('data:image/png;base64,'.base64_encode(file_get_contents(public_path('brand/png/msgcrm-logo-1600w.png'))));

    // The kit PNG is a static public file (no auth, no PHP).
    expect(file_exists(public_path('brand/png/msgcrm-logo-1600w.png')))->toBeTrue();
});

test('an uploaded platform SVG logo gets a PNG copy for emails and PDFs; a PNG upload is used as is', function () {
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk(config('msgsaas.branding_disk'));

    $this->actingAs($admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__logo_light' => UploadedFile::fake()->createWithContent('logo.svg', LOGO_SVG)])
        ->assertSessionHasNoErrors();
    $copy = Settings::get('general.logo_light_png');
    expect($copy)->toStartWith('branding/platform/logo_light-email-')->toEndWith('.png');
    [$w, $h] = pngSize($disk->get($copy));
    expect($h)->toBe(GenerateEmailLogos::HEIGHT)->and($w)->toBe(800);
    expect(Brand::platform()->emailLogoUrl())->toBe('https://login.msgcrm.test/storage/'.$copy)
        ->and(Brand::platform()->pdfLogoDataUri())->toBe('data:image/png;base64,'.base64_encode($disk->get($copy)));

    $this->actingAs($admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__logo_light' => UploadedFile::fake()->image('logo.png', 400, 100)]);
    expect(Settings::get('general.logo_light_png'))->toBeNull();
    $disk->assertMissing($copy); // the old copy is cleaned up
    expect(Brand::platform()->emailLogoUrl())->toBe('https://login.msgcrm.test/storage/'.Settings::get('general.logo_light'));

    // Removing the logo falls back to the brand kit.
    $this->actingAs($admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'remove_general__logo_light' => '1']);
    expect(Brand::platform()->emailLogoUrl())->toBe('https://login.msgcrm.test/brand/png/msgcrm-logo-1600w.png');
});

test('a reseller who uploads only an SVG (or WebP) logo gets a PNG copy in their emails', function () {
    $reseller = Reseller::factory()->create();
    $reseller->branding()->updateOrCreate([], ['app_name' => 'Connectly', 'logo_path' => null]);
    $disk = Storage::disk(config('msgsaas.branding_disk'));

    $this->actingAs($reseller->owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'logo' => UploadedFile::fake()->createWithContent('logo.svg', LOGO_SVG)])->assertSessionHasNoErrors();
    $b = $reseller->branding->fresh();
    expect($b->logo_path)->toEndWith('.svg')->and($b->logo_png_path)->toStartWith("branding/{$reseller->id}/logo-email-")->toEndWith('.png');
    pngSize($disk->get($b->logo_png_path));

    $brand = Brand::forReseller($reseller->fresh());
    expect($brand->emailLogoUrl())->toBe('https://login.msgcrm.test/storage/'.$b->logo_png_path);
    app()->instance(Brand::class, $brand);
    expect((new TestMail)->render())->toContain('src="https://login.msgcrm.test/storage/'.$b->logo_png_path.'"')->toContain('alt="Connectly"');

    // WebP (Outlook desktop does not show it) is converted too.
    $img = imagecreatetruecolor(120, 40);
    ob_start();
    imagewebp($img);
    $webp = ob_get_clean();
    $this->actingAs($reseller->owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'logo' => UploadedFile::fake()->createWithContent('logo.webp', $webp)])->assertSessionHasNoErrors();
    $b2 = $reseller->branding->fresh();
    expect(pngSize($disk->get($b2->logo_png_path)))->toBe([120, 40]);
    $disk->assertMissing($b->logo_png_path);

    // Removing the logo removes the copy; emails show the name as text.
    $this->actingAs($reseller->owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'remove_logo' => '1']);
    expect($reseller->branding->fresh()->logo_png_path)->toBeNull()->and(Brand::forReseller($reseller->fresh())->emailLogoUrl())->toBeNull();
    $disk->assertMissing($b2->logo_png_path);
});

test('if the PNG cannot be generated the upload still works and emails fall back to the name', function () {
    config(['msgsaas.node_bin' => '/nonexistent/node']);
    $reseller = Reseller::factory()->create();
    $this->actingAs($reseller->owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'logo' => UploadedFile::fake()->createWithContent('logo.svg', LOGO_SVG)])->assertSessionHasNoErrors();
    expect($reseller->branding->fresh()->logo_path)->toEndWith('.svg')->and($reseller->branding->fresh()->logo_png_path)->toBeNull()
        ->and(Brand::forReseller($reseller->fresh())->emailLogoUrl())->toBeNull();
});
