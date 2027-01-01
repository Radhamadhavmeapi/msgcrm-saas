<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\AdminRole;
use App\Models\User;
use App\Observers\UserSecurityObserver;
use App\Support\Security\GeoIp;
use App\Support\Security\SecurityStats;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Security monitoring: counters, the Admin → System → Security page, pattern alerts instead of per-IP alerts,
 * instant alerts for what needs a human, and the 9:00 IST daily summary.
 */

beforeEach(function () {
    UserSecurityObserver::$quiet = false;
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    GeoIp::fake(['198.51.100.1' => 'US', '198.51.100.2' => 'RU', 'net:198.51.100.1' => 'AS7922 Comcast']);
    $this->export = storage_path('framework/testing/security-export-'.getmypid().'.json');
    @mkdir(dirname($this->export), 0775, true);
    config(['msgsaas.security_export' => $this->export]);
});

afterEach(function () {
    GeoIp::fake(null);
    @unlink($this->export);
});

function sent(string $event): int
{
    return AdminAlertDelivery::where('event', $event)->where('recipient', 'ops@example.com')->count();
}

test('one "attack in progress" alert, one update per 6 h while it lasts, one "stopped" after 2 quiet hours', function () {
    SecurityStats::hit('login_failed', 30);
    SecurityStats::hit('turnstile_failed', 25);
    Artisan::call('security:watch');
    expect(sent('security_attack_started'))->toBe(1);

    foreach (range(1, 5) as $i) {                    // still hot: no new alerts
        $this->travel(5)->minutes();
        SecurityStats::hit('api_refused', 60);
        Artisan::call('security:watch');
    }
    expect(sent('security_attack_started'))->toBe(1)->and(sent('security_attack_update'))->toBe(0);

    $this->travel(6)->hours();
    SecurityStats::hit('nginx_blocked', 80);
    Artisan::call('security:watch');
    expect(sent('security_attack_update'))->toBe(1);

    $this->travel(90)->minutes();                    // quiet, but not 2 hours yet
    Artisan::call('security:watch');
    expect(sent('security_attack_stopped'))->toBe(0);
    $this->travel(40)->minutes();
    Artisan::call('security:watch');
    expect(sent('security_attack_stopped'))->toBe(1)
        ->and(DB::table('security_incidents')->whereNull('ended_at')->count())->toBe(0);
});

test('watch takes in the root export: nginx blocklist hits and new fail2ban bans', function () {
    $m = now()->startOfMinute();
    file_put_contents($this->export, json_encode(['generated_at' => now()->timestamp,
        'bans' => [['ip' => '198.51.100.1', 'jail' => 'msgcrm-incident', 'banned_at' => now()->timestamp, 'expires_at' => now()->addDays(7)->timestamp],
            ['ip' => '198.51.100.2', 'jail' => 'sshd', 'banned_at' => now()->timestamp, 'expires_at' => null]],
        'blocklist' => ['198.51.100.1'],
        'nginx_blocked' => [$m->format('Y-m-d\TH:i') => 7]]));
    Artisan::call('security:watch');
    Artisan::call('security:watch');                 // idempotent
    expect(SecurityStats::sum(['nginx_blocked'], now()->subHour()))->toBe(7)
        ->and(SecurityStats::sum(['ip_banned'], now()->subHour()))->toBe(2);
});

test('the Security page: super admins only, status badge, bans with country and network', function () {
    file_put_contents($this->export, json_encode(['generated_at' => now()->timestamp, 'bans' => [['ip' => '198.51.100.1', 'jail' => 'msgcrm-incident', 'banned_at' => now()->timestamp, 'expires_at' => null]], 'blocklist' => [], 'nginx_blocked' => []]));
    $admin = User::factory()->create(['is_super_admin' => true]);
    $sub = User::factory()->create(['admin_role_id' => AdminRole::create(['name' => 'Ops', 'permissions' => ['system.view', 'system.manage']])->id]);

    $this->actingAs($admin)->get('/admin/security')->assertInertia(fn (Assert $p) => $p->component('admin/security')
        ->where('bans.count', 1)->where('bans.rows.0.country', 'US')->where('bans.rows.0.network', 'AS7922 Comcast')
        ->where('topCountries.0.name', 'US'));
    $this->actingAs($sub)->get('/admin/security')->assertForbidden();

    // Adding the sub-admin raised a "new admin" notice → Needs attention; reviewing clears it.
    $this->actingAs($admin)->get('/admin/security')->assertInertia(fn (Assert $p) => $p->where('status', 'attention'));
    $this->actingAs($admin)->post('/admin/security/notices/review');
    $this->actingAs($admin)->get('/admin/security?range=7d')->assertInertia(fn (Assert $p) => $p->where('status', 'quiet')->has('series', 168));
    SecurityStats::hit('login_failed', 60);
    $this->actingAs($admin)->get('/admin/security')->assertInertia(fn (Assert $p) => $p->where('status', 'attack')->where('totals.login_failed', 60));
});

test('instant alerts: suspended-account sign-in, new admin, admin email change, API key on a new account', function () {
    Settings::set(['security.login_attempts_per_email' => 50, 'security.login_attempts_per_ip' => 200]);
    $s = User::factory()->create(['password' => 'Secret-pass-1', 'suspended_at' => now()]);
    $this->post('/login', ['email' => $s->email, 'password' => 'Secret-pass-1']);
    $this->post('/login', ['email' => $s->email, 'password' => 'Secret-pass-1']);
    $this->assertGuest();
    expect(sent('security_suspended_login'))->toBe(1);

    $u = User::factory()->create();
    $u->forceFill(['is_super_admin' => true])->save();
    expect(sent('security_new_admin'))->toBe(1);
    $u->forceFill(['email' => 'changed@example.com'])->save();
    expect(sent('security_admin_email_changed'))->toBe(1);
    User::factory()->create()->forceFill(['email' => 'x2@example.com'])->save(); // not an admin
    expect(sent('security_admin_email_changed'))->toBe(1);

    $owner = User::factory()->withWorkspace('New Co')->create();
    $this->actingAs($owner)->post('/developer/keys', ['name' => 'k', 'scopes' => ['numbers.read'], 'rate_limit' => 60]);
    expect(sent('security_new_account_key'))->toBe(1);
    $old = User::factory()->withWorkspace('Old Co')->create(['created_at' => now()->subDays(30)]);
    $this->actingAs($old)->post('/developer/keys', ['name' => 'k', 'scopes' => ['numbers.read'], 'rate_limit' => 60]);
    expect(sent('security_new_account_key'))->toBe(1);
});

test('counters: sign-ins, resets, sign-ups and refused API calls', function () {
    $user = User::factory()->create(['password' => 'Secret-pass-1']);
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    $this->post('/login', ['email' => $user->email, 'password' => 'Secret-pass-1']);
    auth()->logout();
    $this->post('/forgot-password', ['email' => 'nobody@example.com']);
    $this->getJson('/api/v1/me')->assertStatus(401);
    expect(SecurityStats::totals(now()->subHour()))->toMatchArray(['login_ok' => 1, 'login_failed' => 1, 'reset_request' => 1, 'api_refused' => 1]);
});

test('daily summary at 9:00 IST: "All quiet", or what needs the admin', function () {
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(9, 0)->utc());
    Artisan::call('security:daily-summary');
    $d = AdminAlertDelivery::where('event', 'security_daily_summary')->where('recipient', 'ops@example.com')->latest('id')->first();
    expect($d->subject)->toContain('All quiet');

    DB::table('security_notices')->insert(['kind' => 'security_new_admin', 'title' => 'New admin user', 'detail' => 'x@example.com', 'created_at' => now(), 'updated_at' => now()]);
    $this->travel(-10)->hours();
    SecurityStats::hit('signup_ok', 2);
    SecurityStats::hit('signup_blocked', 5);
    $this->travel(10)->hours();
    Artisan::call('security:daily-summary');
    $d = AdminAlertDelivery::where('event', 'security_daily_summary')->where('recipient', 'ops@example.com')->latest('id')->first();
    expect($d->subject)->toContain('1 item needs you')->and($d->body)->toContain('2 real, 5 blocked')->toContain('New admin user');
});
