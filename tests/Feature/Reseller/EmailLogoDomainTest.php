<?php

use App\Mail\TestMail;
use App\Models\Reseller;
use App\Models\ResellerDomain;
use App\Support\Branding\Brand;
use App\Support\Branding\SslChecker;
use Illuminate\Support\Carbon;

beforeEach(function () {
    config(['app.url' => 'https://login.msgcrm.test', 'msgsaas.branding_disk' => 'public']);
    $this->reseller = Reseller::factory()->create();
    $this->reseller->branding()->updateOrCreate([], ['app_name' => 'Connectly', 'logo_path' => 'branding/9/logo-a.svg', 'logo_png_path' => 'branding/9/logo-email-a.png']);
    $this->png = '/storage/branding/9/logo-email-a.png';
});

afterEach(fn () => SslChecker::fake(null));

function domainFor(Reseller $r, array $attrs = []): ResellerDomain
{
    return ResellerDomain::create(['reseller_id' => $r->id, 'domain' => 'app.connectly.in', 'verified_at' => now(), 'ssl_status' => 'active', 'ssl_valid_until' => now()->addDays(60), 'ssl_checked_at' => now(), ...$attrs]);
}

function logoUrl(Reseller $r): ?string
{
    return Brand::forReseller($r->fresh())->emailLogoUrl();
}

test('verified domain with a valid, checked certificate: the logo loads from the reseller domain', function () {
    domainFor($this->reseller);
    expect(logoUrl($this->reseller))->toBe('https://app.connectly.in'.$this->png);

    app()->instance(Brand::class, Brand::forReseller($this->reseller->fresh()));
    preg_match('/<img[^>]+class="logo"[^>]*>/', (new TestMail)->render(), $img);
    expect($img[0] ?? '')->toContain('src="https://app.connectly.in'.$this->png.'"')->toContain('alt="Connectly"');
});

test('no custom domain: the logo loads from the platform host', function () {
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
});

test('DNS not verified (even with a valid certificate): platform host', function () {
    domainFor($this->reseller, ['verified_at' => null]);
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
});

test('verified but the certificate is not provisioned (pending / issuing / failed): platform host', function (string $status) {
    domainFor($this->reseller, ['ssl_status' => $status]);
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
})->with(['pending', 'issuing', 'failed']);

test('provisioned but never confirmed by a real certificate check: platform host', function () {
    domainFor($this->reseller, ['ssl_valid_until' => null, 'ssl_checked_at' => null]);
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
});

test('certificate expired, or expiring within 7 days (renewal failing): platform host', function (int $days) {
    domainFor($this->reseller, ['ssl_valid_until' => now()->addDays($days)]);
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
})->with([-1, 3, 7]);

test('the last check failed (certificate invalid for the host name): platform host', function () {
    SslChecker::fake(fn () => ['valid_until' => null, 'error' => 'certificate verify failed (host name mismatch)']);
    $d = domainFor($this->reseller);
    SslChecker::check($d);
    expect($d->fresh()->ssl_valid_until)->toBeNull()->and($d->fresh()->ssl_check_error)->toContain('host name mismatch');
    expect(logoUrl($this->reseller))->toBe('https://login.msgcrm.test'.$this->png);
});

test('with several domains, a valid one is used even if another is not', function () {
    domainFor($this->reseller, ['domain' => 'old.connectly.in', 'ssl_valid_until' => now()->subDay()]);
    domainFor($this->reseller, ['domain' => 'crm.connectly.in']);
    expect(logoUrl($this->reseller))->toBe('https://crm.connectly.in'.$this->png);
});

test('no logo: no image at all, the email shows the reseller name as text', function () {
    domainFor($this->reseller);
    $this->reseller->branding->forceFill(['logo_path' => null, 'logo_png_path' => null])->save();
    expect(logoUrl($this->reseller))->toBeNull();

    app()->instance(Brand::class, Brand::forReseller($this->reseller->fresh()));
    $html = (new TestMail)->render();
    expect($html)->not->toContain('class="logo"')->toMatch('/<td class="header"[^>]*>\s*<a [^>]*>\s*Connectly\s*<\/a>/');
});

test('domains:check-ssl records a real check for verified domains only; domains:mark active checks at once', function () {
    $until = Carbon::parse('2027-03-01 00:00:00');
    SslChecker::fake(fn (string $domain) => ['valid_until' => $until, 'error' => null]);
    $verified = domainFor($this->reseller, ['ssl_valid_until' => null, 'ssl_checked_at' => null]);
    $unverified = domainFor($this->reseller, ['domain' => 'new.connectly.in', 'verified_at' => null, 'ssl_valid_until' => null, 'ssl_checked_at' => null]);

    $this->artisan('domains:check-ssl')->assertSuccessful();
    expect($verified->fresh()->ssl_valid_until->equalTo($until))->toBeTrue()->and($verified->fresh()->ssl_checked_at)->not->toBeNull()
        ->and($unverified->fresh()->ssl_checked_at)->toBeNull();

    $verified->forceFill(['ssl_status' => 'issuing', 'ssl_valid_until' => null])->save();
    $this->artisan('domains:mark', ['domain' => 'app.connectly.in', 'status' => 'active'])->assertSuccessful();
    expect($verified->fresh()->ssl_valid_until)->not->toBeNull();
});

test('the real probe reports an error (never a pass) when no valid certificate can be confirmed', function () {
    $r = SslChecker::probe('does-not-exist.invalid');
    expect($r['valid_until'])->toBeNull()->and($r['error'])->not->toBeEmpty();
});
