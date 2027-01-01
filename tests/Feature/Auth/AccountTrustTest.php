<?php

use App\Models\ApiKey;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Security\GeoIp;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sign-up abuse (2027-01-02 "Artex Probe"): Turnstile on every host of ours (not only app.url's), 3 sign-ups per IP a
 * day, email verified only by a POST from the opened link, and no numbers / sending / API until the owner's email is
 * verified and the human check passed.
 */

beforeEach(function () {
    Settings::set(['security.turnstile_enabled' => true, 'security.turnstile_site_key' => '0x4AAAAAAAtest', 'marketing.turnstile_secret' => 'secret-test',
        'registration.require_verification' => true, 'security.signups_per_ip_day' => 3]);
    config(['msgsaas.api_host' => 'loginapi.example.test']);
    GeoIp::fake([]);
    Http::fake(['challenges.cloudflare.com/*' => fn ($r) => Http::response($r['response'] === 'good' ? ['success' => true] : ['success' => false])]);
});

afterEach(fn () => GeoIp::fake(null));

function signUp($test, string $email, string $host = 'localhost', ?string $token = 'good')
{
    return $test->post("http://{$host}/register", array_filter(['name' => 'Probe', 'email' => $email, 'phone' => '9876543210', 'password' => 'Secret-pass-1',
        'password_confirmation' => 'Secret-pass-1', 'cf-turnstile-response' => $token]));
}

test('Turnstile also guards our other hosts and the partner fallback; only real partner domains skip it', function () {
    $this->get('http://loginapi.example.test/register')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', '0x4AAAAAAAtest'));
    signUp($this, 'a@example.com', 'loginapi.example.test', null)->assertSessionHasErrors('captcha');

    Reseller::factory()->withDomain('app.acme-reseller.com')->create(['slug' => 'acme']);
    $this->withCookie('partner_brand', 'acme')->get('/register')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', '0x4AAAAAAAtest'));
    $this->get('http://app.acme-reseller.com/register')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', null));

    signUp($this, 'b@example.com', 'loginapi.example.test')->assertSessionDoesntHaveErrors();
    expect(User::where('email', 'b@example.com')->first()->turnstile_passed_at)->not->toBeNull();
});

test('at most 3 sign-ups per IP a day', function () {
    foreach (['s1', 's2', 's3'] as $n) {
        signUp($this, "$n@example.com")->assertSessionDoesntHaveErrors();
        auth()->logout();
    }
    signUp($this, 's4@example.com')->assertSessionHasErrors('email');
    expect(User::where('email', 's4@example.com')->exists())->toBeFalse();

    $this->travel(25)->hours();
    signUp($this, 's4@example.com')->assertSessionDoesntHaveErrors();
});

test('opening the emailed link (GET or HEAD) verifies nothing; the confirm button POST does', function () {
    $user = User::factory()->unverified()->create(['turnstile_passed_at' => now()]);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/confirm-email')->where('action', $url));
    $this->actingAs($user)->call('HEAD', $url);
    expect($user->fresh()->email_verified_at)->toBeNull();

    $this->actingAs($user)->post(str_replace('signature=', 'signature=x', $url))->assertForbidden(); // tampered link
    $this->actingAs($user)->post($url)->assertRedirect();
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

test('confirming the email also records the human check; a missing token is refused', function () {
    $user = User::factory()->unverified()->create(['turnstile_passed_at' => null]);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->post($url)->assertSessionHasErrors('captcha');
    expect($user->fresh()->email_verified_at)->toBeNull();
    $this->actingAs($user)->post($url, ['cf-turnstile-response' => 'good']);
    expect($user->fresh())->email_verified_at->not->toBeNull()->turnstile_passed_at->not->toBeNull();
});

test('until the owner passed the human check: no number connect, no API key, API refused, sending blocked', function () {
    $owner = User::factory()->withWorkspace('Probe Co')->create(['turnstile_passed_at' => null]);
    $ws = $owner->fresh()->currentWorkspace;
    [, $plain] = app(CurrentWorkspace::class)->runAs($ws, fn () => ApiKey::issue('k', ['numbers.read'], 60, $owner->id));

    expect($ws->fresh()->sendingBlock())->toBe('unverified');
    $this->actingAs($owner)->post('/numbers', ['method' => 'qr'])->assertRedirect(route('security-check.show'));
    $this->actingAs($owner)->post('/developer/keys', ['name' => 'x', 'scopes' => ['numbers.read'], 'rate_limit' => 60])->assertRedirect(route('security-check.show'));
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/me')->assertStatus(403)->assertJsonPath('error.code', 'account_not_verified');

    $this->actingAs($owner)->get('/security-check')->assertInertia(fn (Assert $p) => $p->component('auth/security-check'));
    $this->actingAs($owner)->post('/security-check', ['cf-turnstile-response' => 'bad'])->assertSessionHasErrors('captcha');
    $this->actingAs($owner)->post('/security-check', ['cf-turnstile-response' => 'good'])->assertRedirect(route('dashboard'));

    expect($ws->fresh()->sendingBlock())->toBeNull();
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/me')->assertOk();
});

test('a suspended owner or key creator cannot use the API', function () {
    $owner = User::factory()->withWorkspace('Probe Co')->create(['turnstile_passed_at' => now()]);
    $ws = $owner->fresh()->currentWorkspace;
    [, $plain] = app(CurrentWorkspace::class)->runAs($ws, fn () => ApiKey::issue('k', ['numbers.read'], 60, $owner->id));
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/me')->assertOk();

    $owner->forceFill(['suspended_at' => now()])->save();
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/me')->assertStatus(403);
});
