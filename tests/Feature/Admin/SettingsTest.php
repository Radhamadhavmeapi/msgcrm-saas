<?php

use App\Mail\TestMail;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Settings\MailTemplates;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsSchema;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
});

test('secrets are stored encrypted, decrypted on read and never sent to the browser', function () {
    $this->actingAs($this->admin)->post('/admin/settings/email', [
        'mail__host' => 'smtp.example.com', 'mail__port' => 587, 'mail__encryption' => 'tls',
        'mail__username' => 'apikey', 'mail__password' => 'super-secret-pass',
        'mail__from_address' => 'no-reply@example.com', 'mail__from_name' => 'MsgCrm',
    ])->assertRedirect();

    $row = Setting::where('key', 'mail.password')->first();
    expect($row->is_encrypted)->toBeTrue()
        ->and($row->value)->not->toContain('super-secret-pass')
        ->and(Crypt::decryptString($row->value))->toBe('super-secret-pass')
        ->and(Settings::get('mail.password'))->toBe('super-secret-pass');

    $this->actingAs($this->admin)->get('/admin/settings/email')
        ->assertInertia(fn (Assert $p) => $p->where('values', fn ($v) => $v['mail.password'] === null)->where('secretsSet', fn ($s) => $s['mail.password'] === true))
        ->assertDontSee('super-secret-pass');

    $log = AuditLog::where('action', 'settings.updated')->latest('id')->first();
    expect($log->metadata['keys'])->toContain('mail.password')
        ->and(json_encode($log->metadata))->not->toContain('super-secret-pass');
});

test('a blank secret keeps the saved value', function () {
    Settings::set(['mail.password' => 'keep-me']);

    $this->actingAs($this->admin)->post('/admin/settings/email', [
        'mail__host' => 'smtp.example.com', 'mail__encryption' => 'tls', 'mail__password' => '',
        'mail__from_address' => 'a@example.com', 'mail__from_name' => 'X',
    ])->assertRedirect();

    expect(Settings::get('mail.password'))->toBe('keep-me');
});

test('settings fall back to .env defaults and are cached until changed', function () {
    expect(Settings::get('general.timezone'))->toBe('Asia/Kolkata');

    Settings::set(['general.timezone' => 'Asia/Dubai']);
    expect(Settings::get('general.timezone'))->toBe('Asia/Dubai');

    $v = Settings::version();
    Settings::set(['general.timezone' => 'Asia/Dubai']); // unchanged -> no new version
    expect(Settings::version())->toBe($v);
});

test('SMTP settings drive the mailer at runtime', function (string $enc, string $scheme, bool $autoTls) {
    Settings::set(['mail.host' => 'mail.example.org', 'mail.port' => 2525, 'mail.encryption' => $enc, 'mail.username' => 'u', 'mail.password' => 'p', 'mail.from_address' => 'hi@example.org', 'mail.from_name' => 'Hi', 'mail.reply_to' => 'help@example.org']);
    RuntimeConfig::apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('mail.example.org')
        ->and(config('mail.mailers.smtp.port'))->toBe(2525)
        ->and(config('mail.mailers.smtp.password'))->toBe('p')
        ->and(config('mail.mailers.smtp.scheme'))->toBe($scheme)
        ->and(config('mail.mailers.smtp.auto_tls'))->toBe($autoTls)
        ->and(config('mail.from.address'))->toBe('hi@example.org')
        ->and(config('mail.reply_to.address'))->toBe('help@example.org');
})->with([
    'tls' => ['tls', 'smtp', true],
    'ssl' => ['ssl', 'smtps', true],
    'none' => ['none', 'smtp', false],
]);

test('queue workers pick up changed SMTP settings before the next job', function () {
    RuntimeConfig::apply();
    Settings::set(['mail.host' => 'old.example.org']);
    RuntimeConfig::apply();

    // Another process (the admin panel) changes the host; this worker still has the old config.
    Setting::where('key', 'mail.host')->update(['value' => 'new.example.org']);
    Settings::flush();
    expect(config('mail.mailers.smtp.host'))->toBe('old.example.org');

    $job = new SyncJob(app(), json_encode(['uuid' => 'x', 'displayName' => 'Mail', 'job' => 'x', 'data' => []]), 'sync', 'default');
    event(new JobProcessing('sync', $job));

    expect(config('mail.mailers.smtp.host'))->toBe('new.example.org');
});

test('send test email reports success', function () {
    Mail::fake();
    $this->actingAs($this->admin)->post('/admin/settings/email/test', ['to' => 'me@example.com'])
        ->assertSessionHas('mailTest.ok', true);
    Mail::assertSent(TestMail::class);
});

test('send test email shows the exact SMTP error', function () {
    // Real transport pointed at a closed port: the error text must come back to the admin.
    Settings::set(['mail.host' => '127.0.0.1', 'mail.port' => 1, 'mail.encryption' => 'none']);
    $this->actingAs($this->admin)->post('/admin/settings/email/test', ['to' => 'me@example.com'])
        ->assertSessionHas('mailTest', fn ($r) => $r['ok'] === false && $r['message'] !== '');
    expect(AuditLog::where('action', 'settings.test_mail_failed')->exists())->toBeTrue();
});

test('templates are editable, used for real emails, previewable and escape variables', function () {
    Settings::set(['templates.verification.subject' => 'Confirm {{name}} please', 'templates.verification.body' => 'Hello **{{name}}**']);
    $user = User::factory()->unverified()->create(['name' => 'Asha']);

    $mail = (new VerifyEmail)->toMail($user);
    expect($mail->subject)->toBe('Confirm Asha please');

    $this->actingAs($this->admin)->postJson('/admin/settings/templates/preview', [
        'name' => 'welcome', 'subject' => 'Hi {{name}}', 'body' => 'Workspace {{workspace}}', 'action' => 'Go',
    ])->assertOk()->assertJsonPath('subject', 'Hi Ravi Kumar')->assertJson(fn ($j) => $j->where('html', fn ($h) => str_contains($h, 'Sharma Traders'))->etc());

    $rendered = MailTemplates::render('welcome', ['name' => '<script>x</script>', 'workspace' => 'W']);
    expect($rendered['body'])->not->toContain('<script>');
});

test('registration can be closed and verification switched off', function () {
    Settings::set(['registration.enabled' => false]);
    $this->get('/register')->assertRedirect('/login');
    $this->post('/register', ['phone' => '9876543210', 'name' => 'A', 'email' => 'a@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertForbidden();

    Settings::set(['registration.enabled' => true, 'registration.require_verification' => false, 'registration.trial_days' => 14]);
    $this->post('/register', ['phone' => '9876543210', 'name' => 'B', 'email' => 'b@example.com', 'password' => 'password', 'password_confirmation' => 'password']);
    $user = User::where('email', 'b@example.com')->first();
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->currentWorkspace->plan_expires_at?->isFuture())->toBeTrue();
});

test('maintenance mode blocks customers but not admins or the login page', function () {
    $customer = User::factory()->withWorkspace()->create();
    Settings::set(['maintenance.enabled' => true, 'maintenance.message' => 'Back at 11']);

    $this->actingAs($customer)->get('/dashboard')->assertStatus(503)->assertInertia(fn (Assert $p) => $p->component('maintenance')->where('message', 'Back at 11'));
    $this->actingAs($this->admin)->get('/admin')->assertOk();
    auth()->logout();
    $this->get('/login')->assertOk();
});

test('force admin 2FA and the IP allowlist protect the admin panel', function () {
    Settings::set(['security.force_admin_2fa' => true]);
    $this->actingAs($this->admin)->get('/admin')->assertRedirect('/settings/security');

    Settings::set(['security.force_admin_2fa' => false, 'security.admin_ip_allowlist' => '203.0.113.0/24']);
    $this->actingAs($this->admin)->get('/admin')->assertForbidden();
});

test('saving an allowlist that excludes your own IP is refused', function () {
    $this->actingAs($this->admin)->post('/admin/settings/security', [
        'security__session_lifetime' => 120, 'security__login_attempts_per_email' => 5, 'security__login_attempts_per_ip' => 20,
        'security__admin_ip_allowlist' => '203.0.113.7',
    ])->assertSessionHasErrors('security__admin_ip_allowlist');

    $this->actingAs($this->admin)->post('/admin/settings/security', [
        'security__session_lifetime' => 120, 'security__login_attempts_per_email' => 5, 'security__login_attempts_per_ip' => 20,
        'security__admin_ip_allowlist' => "127.0.0.1\nnot-an-ip",
    ])->assertSessionHasErrors('security__admin_ip_allowlist');
});

test('login rate limits come from settings', function () {
    Settings::set(['security.login_attempts_per_email' => 2]);
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
});

test('WhatsApp defaults apply to new numbers and engine connections', function () {
    Http::fake(['engine.test/*' => Http::response(['status' => 'connecting'], 202)]);
    Settings::set(['whatsapp.default_hourly_cap' => 50, 'whatsapp.default_daily_cap' => 400, 'whatsapp.qr_expiry_seconds' => 60, 'whatsapp.reconnect_attempts' => 3, 'whatsapp.default_max_numbers' => 1]);
    $owner = User::factory()->withWorkspace()->create();

    $this->actingAs($owner)->post('/numbers', ['method' => 'qr'])->assertRedirect();
    $n = WaNumber::withoutGlobalScopes()->first();
    expect($n)->hourly_cap->toBe(50)->daily_cap->toBe(400);
    Http::assertSent(fn ($r) => $r['qr_max_refreshes'] === 3 && $r['max_attempts'] === 3);
    expect(WhatsAppEngine::options())->toBe(['qr_max_refreshes' => 3, 'max_attempts' => 3]);

    $n->forceFill(['first_linked_at' => now(), 'status' => 'connected'])->save(); // only linked numbers count towards the plan
    $this->actingAs($owner)->post('/numbers', ['method' => 'qr'])->assertSessionHasErrors('method'); // plan max 1
});

test('general settings rebrand the platform', function () {
    Settings::set(['general.platform_name' => 'ChatPro', 'general.support_email' => 'care@chatpro.in', 'general.terms_url' => 'https://chatpro.in/terms']);

    $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('brand.app_name', 'ChatPro')->where('brand.support_email', 'care@chatpro.in')->where('brand.terms_url', 'https://chatpro.in/terms'));
});

test('every settings tab renders for admins', function (string $tab) {
    $this->actingAs($this->admin)->get("/admin/settings/{$tab}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/settings')->where('tab', $tab));
})->with(['general', 'email', 'templates', 'registration', 'whatsapp', 'payments', 'ai', 'storage', 'security', 'maintenance']);

test('mail defaults come from config (cache-safe), never env() at runtime', function () {
    config(['msgsaas.env_defaults.mail_host' => 'smtp.from-env.test', 'msgsaas.env_defaults.mail_username' => 'env-user']);
    expect(SettingsSchema::fields()['mail.host']['default'])->toBe('smtp.from-env.test')
        ->and(SettingsSchema::fields()['mail.username']['default'])->toBe('env-user');
    expect(file_get_contents(app_path('Support/Settings/SettingsSchema.php')))->not->toContain('env(');
    expect(RuntimeConfig::buildingConfigCache())->toBeFalse();
});
