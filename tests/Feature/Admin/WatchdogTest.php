<?php

use App\Models\PlatformAlert;
use App\Models\RemoteBackupRun;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Support\Alerts\AlertDispatcher;
use App\Support\Alerts\Watchdog;
use App\Support\Branding\SslChecker;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_super_admin' => true, 'email' => 'boss@example.com']);
    $this->owner = User::factory()->withWorkspace('Alerts Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->mails = [];
    Event::listen(MessageSending::class, fn ($e) => $this->mails[] = $e->message->getSubject());
});

function dispatcher(): AlertDispatcher
{
    return app(AlertDispatcher::class);
}

test('a new problem notifies once, stays quiet while it lasts, and sends "resolved" when it clears', function () {
    $p = ['disk' => ['level' => 'warning', 'title' => 'Disk 90% full', 'detail' => '3 GB free']];

    dispatcher()->apply($p);
    expect($this->mails)->toBe(['🟠 Warning: Disk 90% full']);

    dispatcher()->apply($p);
    dispatcher()->apply($p);
    expect($this->mails)->toHaveCount(1);
    expect(PlatformAlert::where('key', 'disk')->value('checks'))->toBe(3);

    dispatcher()->apply([]);
    expect($this->mails)->toHaveCount(2)->and($this->mails[1])->toBe('✅ Resolved: Disk 90% full');
    expect(PlatformAlert::where('key', 'disk')->value('status'))->toBe('resolved');

    // A new occurrence later is a new alert.
    dispatcher()->apply($p);
    expect($this->mails)->toHaveCount(3);
});

test('site, engine and queue problems must be seen twice; a blip is never sent', function () {
    $p = ['engine_down' => ['level' => 'critical', 'title' => 'WhatsApp engine is down', 'detail' => 'x']];
    dispatcher()->apply($p);
    expect($this->mails)->toBe([]);
    dispatcher()->apply([]);
    expect($this->mails)->toBe([])->and(PlatformAlert::count())->toBe(0);

    dispatcher()->apply($p);
    dispatcher()->apply($p);
    expect($this->mails)->toBe(['🔴 Critical: WhatsApp engine is down']);
});

test('reminders follow alerts.remind_hours', function () {
    Settings::set(['alerts.remind_hours' => 2]);
    $p = ['disk' => ['level' => 'warning', 'title' => 'Disk 90% full', 'detail' => null]];
    dispatcher()->apply($p);
    $this->travel(1)->hours();
    dispatcher()->apply($p);
    expect($this->mails)->toHaveCount(1);
    $this->travel(2)->hours();
    dispatcher()->apply($p);
    expect($this->mails)->toHaveCount(2)->and($this->mails[1])->toStartWith('🟠 Still failing');
});

test('channels: emails from settings, WhatsApp from the platform alerts number, nothing when off', function () {
    $number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000001']));
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'X'], 202)]);
    Settings::set(['alerts.emails' => 'ops@example.com, bad-address', 'alerts.whatsapp_number_id' => $number->id, 'alerts.whatsapp_to' => '+91 98765 43210']);

    expect(AlertDispatcher::emails())->toBe(['ops@example.com']);
    dispatcher()->apply(['disk' => ['level' => 'warning', 'title' => 'Disk 90% full', 'detail' => 'x']]);
    expect($this->mails)->toHaveCount(1);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/numbers/{$number->id}/messages") && $r['to'] === '919876543210' && str_contains($r['text'], 'Disk 90% full'));

    // A paused alerts number still sends alerts (it is the admin's own phone).
    $number->forceFill(['sending_paused_at' => now()])->save();
    dispatcher()->apply([]);
    Http::assertSentCount(2);

    Settings::set(['alerts.enabled' => false]);
    dispatcher()->apply(['disk' => ['level' => 'warning', 'title' => 'Disk 91% full', 'detail' => 'x']]);
    expect($this->mails)->toHaveCount(2);
});

test('email falls back to every super admin', function () {
    expect(AlertDispatcher::emails())->toBe(['boss@example.com']);
});

test('number check: only real drops older than the limit, not deliberate logouts or fresh drops', function () {
    $mk = fn (array $a) => app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, ...$a]));
    $dropped = $mk(['status' => 'disconnected', 'phone' => '919000000011', 'name' => 'Sales']);
    $fresh = $mk(['status' => 'connecting', 'phone' => '919000000012']);
    $loggedOut = $mk(['status' => 'logged_out', 'phone' => '919000000013']);
    $never = $mk(['status' => 'disconnected', 'phone' => '919000000014']);
    $ev = fn ($n, $type, $reason, $ago) => WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $n->workspace_id, 'wa_number_id' => $n->id, 'type' => $type, 'reason' => $reason, 'created_at' => now()->subMinutes($ago)]);
    $ev($dropped, 'disconnected', 'max_retries', 30);
    $ev($fresh, 'reconnecting', 'connection_lost', 3);
    $ev($loggedOut, 'logged_out', 'user_logout', 60);

    $keys = array_keys(app(Watchdog::class)->numbers());
    expect($keys)->toBe(["number_down:{$dropped->id}"]);
});

test('backup check: failed run, nothing in 26 hours', function () {
    Settings::set(['backup.remote_enabled' => true, 'backup.s3_endpoint' => 'https://a.r2.cloudflarestorage.com', 'backup.s3_bucket' => 'bkt', 'backup.s3_key' => 'k', 'backup.s3_secret' => 's']);
    RemoteBackupRun::create(['trigger' => 'scheduled', 'status' => 'ok', 'started_at' => now()->subHours(30), 'finished_at' => now()->subHours(30)]);
    expect(app(Watchdog::class)->backups())->toHaveKey('backup_remote_stale');

    RemoteBackupRun::create(['trigger' => 'scheduled', 'status' => 'failed', 'error' => 'AccessDenied', 'started_at' => now(), 'finished_at' => now()]);
    expect(app(Watchdog::class)->backups())->toHaveKey('backup_remote_failed');

    RemoteBackupRun::create(['trigger' => 'scheduled', 'status' => 'ok', 'started_at' => now(), 'finished_at' => now()]);
    expect(app(Watchdog::class)->backups())->toBe([]);
});

test('failed job spike and disk thresholds come from settings', function () {
    Settings::set(['alerts.failed_jobs_spike' => 2]);
    foreach ([1, 2] as $i) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendChatPush']), 'exception' => "RuntimeException: boom\n#0", 'failed_at' => now()]);
    }
    expect(app(Watchdog::class)->failedJobs())->toHaveKey('failed_jobs');

    Settings::set(['alerts.disk_pct' => 50]);
    $used = (int) round(100 * (1 - disk_free_space(base_path()) / disk_total_space(base_path())));
    expect(array_keys(app(Watchdog::class)->disk()))->toBe($used > 50 ? ['disk'] : []);
});

test('ssl check alerts under the threshold and on invalid certificates', function () {
    SslChecker::fake(fn (string $d) => match ($d) {
        'login.msgcrm.in' => ['valid_until' => now()->addDays(5), 'error' => null],
        'msgcrm.in' => ['valid_until' => null, 'error' => 'certificate verify failed'],
        default => ['valid_until' => now()->addDays(80), 'error' => null],
    });
    config(['msgsaas.platform_host' => 'login.msgcrm.in', 'msgsaas.api_host' => 'loginapi.msgcrm.in']);
    $p = app(Watchdog::class)->ssl();
    SslChecker::fake(null);

    expect(array_keys($p))->toBe(['ssl:login.msgcrm.in', 'ssl:msgcrm.in']);
    expect($p['ssl:login.msgcrm.in']['title'])->toContain('expires in 5 days');
});

test('alerts settings tab: admin only, validated, test alert goes out', function () {
    $this->actingAs($this->owner)->get('/admin/settings/alerts')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/settings/alerts')->assertOk();
    $this->actingAs($this->admin)->post('/admin/settings/alerts', [
        'alerts__enabled' => true, 'alerts__emails' => 'nope', 'alerts__push' => true, 'alerts__remind_hours' => 6, 'alerts__queue_stuck_jobs' => 20,
        'alerts__failed_jobs_spike' => 5, 'alerts__disk_pct' => 85, 'alerts__number_down_minutes' => 10, 'alerts__ssl_days' => 14,
    ])->assertSessionHasErrors('alerts__emails');

    $this->actingAs($this->admin)->post('/admin/settings/alerts/test')->assertRedirect();
    expect($this->mails)->toBe(['🟠 Warning: Test alert']);
});

test('/health reports ok or 503 without details', function () {
    Http::fake(['engine.test/health' => Http::sequence()->push(['ok' => true], 200)->push([], 500)]);
    $this->get('/health')->assertOk()->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'redis' => 'ok', 'engine' => 'ok']]);

    Cache::forget('health:checks');
    $this->get('/health')->assertStatus(503)->assertJsonPath('checks.engine', 'fail');
});
