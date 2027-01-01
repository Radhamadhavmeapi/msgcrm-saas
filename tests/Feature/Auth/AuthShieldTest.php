<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\LoginEvent;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Security\GeoIp;
use App\Support\Settings\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sign-in protection (App\Support\Security\AuthShield): Turnstile on the platform host's auth forms, reset-link limits with
 * one answer for every email, 5-wrong-passwords lockout per account + IP, and the Security admin alerts.
 */

beforeEach(function () {
    Settings::set(['security.turnstile_enabled' => false, 'security.turnstile_site_key' => '0x4AAAAAAAtest', 'marketing.turnstile_secret' => 'secret-test',
        'security.login_attempts_per_email' => 50, 'security.login_attempts_per_ip' => 200]);
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    GeoIp::fake([]);
});

afterEach(fn () => GeoIp::fake(null));

function securityAlerts(string $event): int
{
    return AdminAlertDelivery::where('event', $event)->where('recipient', 'ops@example.com')->count();
}

test('Turnstile guards login, register and forgot password on the platform host; partner domains skip it; Cloudflare down lets it through', function () {
    Settings::set(['security.turnstile_enabled' => true]);
    $user = User::factory()->create(['password' => 'Secret-pass-1']);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->push(['success' => true, 'hostname' => 'localhost'])
        ->push('down', 500)]);

    $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', '0x4AAAAAAAtest'));
    $this->get('/forgot-password')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', '0x4AAAAAAAtest'));

    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])->assertSessionHasErrors('captcha');           // no token
    $this->post('/register', ['name' => 'X', 'email' => 'new@example.com', 'password' => 'Secret-pass-1', 'password_confirmation' => 'Secret-pass-1'])
        ->assertSessionHasErrors('captcha');
    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1', 'cf-turnstile-response' => 'bad'])->assertSessionHasErrors('captcha');
    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1', 'cf-turnstile-response' => 'good']);
    $this->assertAuthenticatedAs($user);
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1', 'cf-turnstile-response' => 'any'])->assertSessionDoesntHaveErrors('captcha'); // 500
    auth()->logout();

    Reseller::factory()->withDomain('app.acme-reseller.com')->create(['slug' => 'acme']);
    $this->get('http://app.acme-reseller.com/login')->assertInertia(fn (Assert $p) => $p->where('turnstileSiteKey', null));
    $this->post('http://app.acme-reseller.com/forgot-password', ['email' => 'x@example.com'])->assertSessionDoesntHaveErrors('captcha');
});

test('forgot password answers the same for unknown emails and stops after 3 links per email and N per IP an hour', function () {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
    $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHasNoErrors();
    expect($unknown->getSession()->get('status'))->toBe($known->getSession()->get('status'))
        ->toBe('If an account exists for that email, we have sent a password reset link.');

    foreach (range(1, 3) as $i) {               // past Laravel's own one-minute resend wait each time
        $this->travel(2)->minutes();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors()->assertSessionHas('status');
    }
    Notification::assertSentToTimes($user, ResetPassword::class, 3);
    expect(securityAlerts('security_attack'))->toBe(1);

    $this->travel(61)->minutes();               // an hour later the email may ask again
    $this->post('/forgot-password', ['email' => $user->email]);
    Notification::assertSentToTimes($user, ResetPassword::class, 4);

    Settings::set(['security.reset_per_ip_hour' => 2]);
    $other = User::factory()->create();
    $this->travel(61)->minutes();
    $this->post('/forgot-password', ['email' => 'a@example.com']);
    $this->post('/forgot-password', ['email' => 'b@example.com']);
    $this->post('/forgot-password', ['email' => $other->email])->assertSessionHasNoErrors()->assertSessionHas('status');
    Notification::assertNothingSentTo($other);
});

test('5 wrong passwords lock that account for that IP for 15 minutes (right password too); other IPs still sign in', function () {
    $user = User::factory()->create(['password' => 'Secret-pass-1']);
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    }
    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])->assertSessionHasErrors(['email' => 'Too many failed sign-in attempts. Try again in 15 minutes.']);
    $this->assertGuest();
    expect(securityAlerts('security_attack'))->toBe(1);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1']);
    $this->assertAuthenticatedAs($user);
    auth()->logout();

    $this->travel(16)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1']);
    $this->assertAuthenticatedAs($user);
});

test('an admin sign-in from a new device or country raises a Security alert; a known one, a first sign-in or a customer does not', function () {
    GeoIp::fake(['203.0.113.1' => 'IN', '203.0.113.2' => 'RU']);
    $admin = User::factory()->superAdmin()->create(['password' => 'Secret-pass-1']);
    $customer = User::factory()->create(['password' => 'Secret-pass-1']);
    $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
    $firefox = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:130.0) Gecko/20100101 Firefox/130.0';
    $signIn = function (User $u, string $ua, string $ip) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $ua)->post('/login', ['email' => $u->email, 'password' => 'Secret-pass-1']);
        $this->assertAuthenticatedAs($u);
        auth()->logout();
    };

    $signIn($admin, $chrome, '203.0.113.1');                 // first recorded sign-in: the baseline
    $signIn($admin, $chrome, '203.0.113.1');                 // same device + country
    expect(securityAlerts('security_admin_login'))->toBe(0)
        ->and(LoginEvent::where('user_id', $admin->id)->latest('id')->value('country'))->toBe('IN');

    $signIn($admin, $firefox, '203.0.113.1');
    $signIn($admin, $chrome, '203.0.113.2');
    $subjects = AdminAlertDelivery::where('event', 'security_admin_login')->where('recipient', 'ops@example.com')->pluck('subject')->all();
    expect($subjects)->toHaveCount(2)->and($subjects[0])->toContain('a new device')->and($subjects[1])->toContain('a new country');

    $signIn($customer, $chrome, '203.0.113.1');
    $signIn($customer, $firefox, '203.0.113.2');
    expect(securityAlerts('security_admin_login'))->toBe(2);
});

test('security:ip-blocked (fail2ban) sends one alert per IP a day', function () {
    GeoIp::fake(['203.0.113.9' => 'RU']);
    expect(Artisan::call('security:ip-blocked', ['ip' => '203.0.113.9', 'rule' => 'msgcrm-auth-abuse']))->toBe(0)
        ->and(Artisan::call('security:ip-blocked', ['ip' => '203.0.113.9', 'rule' => 'msgcrm-auth-abuse']))->toBe(0)
        ->and(Artisan::call('security:ip-blocked', ['ip' => 'not-an-ip']))->not->toBe(0);
    $d = AdminAlertDelivery::where('event', 'security_ip_blocked')->where('recipient', 'ops@example.com')->sole();
    expect($d->subject)->toBe('🛡️ Security: IP 203.0.113.9 blocked')->and($d->body)->toContain('RU')->toContain('msgcrm-auth-abuse');
});
