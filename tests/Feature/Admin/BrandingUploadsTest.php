<?php

use App\Models\Reseller;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const MALICIOUS_SVG = <<<'SVG'
<?xml version="1.0"?>
<?xml-stylesheet href="https://evil.test/x.css"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" onload="alert(1)">
  <script>alert(document.cookie)</script>
  <style>@import url(https://evil.test/a.css);</style>
  <foreignObject><iframe src="https://evil.test"></iframe></foreignObject>
  <a href="javascript:alert(2)"><rect width="1" height="1"/></a>
  <image href="https://evil.test/track.png" width="1" height="1"/>
  <use xlink:href="https://evil.test/sprite.svg#x"/>
  <rect width="10" height="10" fill="url(https://evil.test/p)" onclick="alert(3)" style="background:url(https://evil.test/b)"/>
  <defs><linearGradient id="g"><stop offset="0" stop-color="#16bf8b"/></linearGradient></defs>
  <path d="M0 0h10v10z" fill="url(#g)"/>
  <use href="#g"/>
</svg>
SVG;

const XXE_SVG = <<<'SVG'
<?xml version="1.0"?>
<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>
SVG;

beforeEach(function () {
    Storage::fake(config('msgsaas.branding_disk'));
    $this->admin = User::factory()->superAdmin()->create();
    Settings::set(['general.logo_light' => 'branding/platform/logo_light-keep.png', 'general.favicon' => 'branding/platform/favicon-keep.png']);
});

function svgFile(string $content, string $name = 'logo.svg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

test('saving a section without files keeps the logos; the form may still post their current URLs', function () {
    // What the old form sent: the stored logo URLs as plain strings in the file fields.
    $this->actingAs($this->admin)->post('/admin/settings/general', [
        'section' => 'support',
        'general__support_email' => 'help@msgcrm.in',
        'general__support_phone' => '022 1234 5678',
        'general__support_whatsapp' => '+91 98765-43210',
        'general__terms_url' => 'https://msgcrm.in/terms',
        'general__privacy_url' => '',
        'general__logo_light' => '/storage/branding/platform/logo_light-keep.png',
        'general__favicon' => '/storage/branding/platform/favicon-keep.png',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Settings::get('general.support_email'))->toBe('help@msgcrm.in')
        ->and(Settings::get('general.support_whatsapp'))->toBe('+919876543210')
        ->and(Settings::get('general.logo_light'))->toBe('branding/platform/logo_light-keep.png')
        ->and(Settings::get('general.favicon'))->toBe('branding/platform/favicon-keep.png');

    // Regional alone: no platform name (another card) is needed.
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'regional', 'general__timezone' => 'Asia/Dubai', 'general__default_locale' => 'hi'])
        ->assertSessionHasNoErrors();
    expect(Settings::get('general.timezone'))->toBe('Asia/Dubai')->and(Settings::get('general.support_email'))->toBe('help@msgcrm.in');

    // Search engines card persists (it had no rules before).
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'seo', 'general__search_indexing' => '0', 'general__robots_extra' => "User-agent: GPTBot\nDisallow: /"])
        ->assertSessionHasNoErrors();
    expect(Settings::get('general.search_indexing'))->toBeFalse()->and(Settings::get('general.robots_extra'))->toContain('GPTBot');

    // A section only validates its own fields: a bad URL in Support does not block Brand.
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__privacy_url' => 'not a url', 'general__logo_dark' => ''])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'nope'])->assertStatus(422);

    // Payments cards are separate too: saving UPI ignores an invalid IFSC in the bank card.
    $this->actingAs($this->admin)->post('/admin/settings/payments', ['section' => 'upi', 'payments__upi__enabled' => '1', 'payments__upi__vpa' => 'shop@okhdfc', 'payments__bank__ifsc' => 'bad'])
        ->assertSessionHasNoErrors();
    expect(Settings::get('payments.upi.vpa'))->toBe('shop@okhdfc');
});

test('Support WhatsApp must be a phone number with country code, not a URL', function (string $value) {
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'support', 'general__support_whatsapp' => $value])
        ->assertSessionHasErrors(['general__support_whatsapp' => 'Enter the WhatsApp number with its country code, e.g. +91 98765 43210 (10–15 digits, no leading 0).']);
})->with(['https://wa.me/919876543210', '98765', '09876543210', 'call me']);

test('logos accept PNG, JPG, WebP and SVG; the favicon PNG, ICO and SVG', function () {
    $disk = Storage::disk(config('msgsaas.branding_disk'));

    $this->actingAs($this->admin)->post('/admin/settings/general', [
        'section' => 'brand', 'general__platform_name' => 'MsgCRM',
        'general__logo_light' => UploadedFile::fake()->image('logo.png', 400, 120),
        'general__logo_dark' => svgFile('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#fff"/></svg>'),
        'general__favicon' => UploadedFile::fake()->createWithContent('favicon.ico', "\x00\x00\x01\x00\x01\x00\x10\x10".str_repeat("\x00", 64)),
    ])->assertSessionHasNoErrors();

    expect(Settings::get('general.logo_light'))->toEndWith('.png')->and(Settings::get('general.logo_dark'))->toEndWith('.svg')->and(Settings::get('general.favicon'))->toEndWith('.ico');
    $disk->assertExists(Settings::get('general.logo_dark'));
    $disk->assertMissing('branding/platform/favicon-keep.png'); // the replaced file is removed

    // SVG favicon; the type is read from the bytes, not the file name.
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__favicon' => svgFile('<svg xmlns="http://www.w3.org/2000/svg"/>', 'icon.png')])
        ->assertSessionHasNoErrors();
    expect(Settings::get('general.favicon'))->toEndWith('.svg');

    // WebP is a logo format, not a favicon one; a text file is not an image at all.
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__favicon' => UploadedFile::fake()->createWithContent('f.webp', 'RIFF0000WEBPVP8 ')])
        ->assertSessionHasErrors(['general__favicon' => 'Upload a PNG, ICO or SVG file.']);
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__logo_light' => UploadedFile::fake()->createWithContent('logo.svg', 'hello')])
        ->assertSessionHasErrors(['general__logo_light' => 'Upload a PNG, JPG, WebP or SVG file.']);
});

test('a malicious SVG is sanitized: no scripts, handlers or external references survive', function () {
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__logo_light' => svgFile(MALICIOUS_SVG)])
        ->assertSessionHasNoErrors();

    $stored = Storage::disk(config('msgsaas.branding_disk'))->get(Settings::get('general.logo_light'));
    foreach (['<script', 'onload', 'onclick', 'alert', 'evil.test', 'javascript:', 'foreignObject', 'iframe', '@import', 'xml-stylesheet'] as $bad) {
        expect(stripos($stored, $bad))->toBeFalse("'{$bad}' survived");
    }
    // Harmless content and same-document references are kept.
    expect($stored)->toContain('<path')->toContain('fill="url(#g)"')->toContain('href="#g"')->toContain('stop-color="#16bf8b"');
});

test('an SVG with a DOCTYPE / entities (XXE) or broken XML is rejected', function (string $svg, string $message) {
    $this->actingAs($this->admin)->post('/admin/settings/general', ['section' => 'brand', 'general__platform_name' => 'MsgCRM', 'general__logo_light' => svgFile($svg)])
        ->assertSessionHasErrors(['general__logo_light' => $message]);
    expect(Settings::get('general.logo_light'))->toBe('branding/platform/logo_light-keep.png');
})->with([
    'xxe' => [XXE_SVG, 'SVG files with a DOCTYPE or entity declarations are not allowed. Export a plain SVG and try again.'],
    'broken' => ['<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>', 'This file is not a valid SVG image.'],
]);

test('reseller branding: saving without files keeps logos; SVG/ICO accepted and sanitized; XXE rejected', function () {
    $reseller = Reseller::factory()->create();
    $reseller->branding()->updateOrCreate([], ['app_name' => 'Connectly', 'logo_path' => "branding/{$reseller->id}/logo-keep.png"]);
    $owner = $reseller->owner;

    $this->actingAs($owner)->post('/reseller/branding', ['app_name' => 'Connectly 2', 'logo' => '', 'favicon' => ''])->assertSessionHasNoErrors();
    expect($reseller->branding->fresh()->logo_path)->toBe("branding/{$reseller->id}/logo-keep.png")->and($reseller->branding->fresh()->app_name)->toBe('Connectly 2');

    $this->actingAs($owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'logo' => svgFile(MALICIOUS_SVG), 'favicon' => UploadedFile::fake()->createWithContent('f.ico', "\x00\x00\x01\x00".str_repeat("\x00", 40))])
        ->assertSessionHasNoErrors();
    $b = $reseller->branding->fresh();
    expect($b->logo_path)->toEndWith('.svg')->and($b->favicon_path)->toEndWith('.ico');
    expect(Storage::disk(config('msgsaas.branding_disk'))->get($b->logo_path))->not->toContain('script')->not->toContain('evil.test');
    expect(\App\Support\Branding\Brand::forReseller($reseller->fresh())->emailLogoUrl())->toEndWith('.png'); // emails get the PNG copy, never the SVG

    $this->actingAs($owner)->post('/reseller/branding', ['app_name' => 'Connectly', 'logo' => svgFile(XXE_SVG)])->assertSessionHasErrors('logo');
});

test('an uploaded favicon is linked with its own type (PNG/ICO no longer declared as SVG)', function (string $path, string $type) {
    Settings::set(['general.favicon' => $path]);
    expect($this->get('/login')->getContent())->toContain('href="/storage/'.$path.'" type="'.$type.'"')->not->toContain('href="/favicon.ico"');
})->with([['branding/platform/favicon-a.png', 'image/png'], ['branding/platform/favicon-b.ico', 'image/x-icon'], ['branding/platform/favicon-c.svg', 'image/svg+xml']]);
