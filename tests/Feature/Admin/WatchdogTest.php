<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\PlatformAlert;
use App\Models\RemoteBackupRun;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Support\Alerts\AlertDispatcher;
use App\Support\Alerts\Watchdog;
use App\Support\Branding\SslChecker;
use App\Support\Platform\EngineRestarts;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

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

test('channels go through Admin alerts: e-mail recipients, WhatsApp from the alerts sender, nothing when off', function () {
    Sleep::fake();
    $number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000001']));
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'X'], 202)]);
    AdminAlertRecipient::query()->delete();
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    AdminAlertRecipient::create(['channel' => 'whatsapp', 'address' => '919876543210']);
    Settings::set(['admin_alerts.sender_number_id' => $number->id]);

    dispatcher()->apply(['disk' => ['level' => 'warning', 'title' => 'Disk 90% full', 'detail' => 'x']]);
    expect($this->mails)->toBe(['🟠 Warning: Disk 90% full']);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/numbers/{$number->id}/messages") && $r['to'] === '919876543210' && str_contains($r['text'], 'Disk 90% full'));
    expect(AdminAlertDelivery::where('event', 'resources')->pluck('channel')->sort()->values()->all())->toBe(['email', 'inapp', 'push', 'whatsapp']);

    // A paused alerts number still sends alerts (it is the admin's own phone).
    $number->forceFill(['sending_paused_at' => now()])->save();
    dispatcher()->apply([]);
    Http::assertSentCount(2);

    Settings::set(['alerts.enabled' => false]);
    dispatcher()->apply(['disk' => ['level' => 'warning', 'title' => 'Disk 91% full', 'detail' => 'x']]);
    expect($this->mails)->toHaveCount(2);
});

test('watchdog problems map to Admin alerts events', function () {
    Settings::set(['admin_alerts.sender_number_id' => 7]);
    expect(AlertDispatcher::eventFor('backup_remote_failed'))->toBe('backup_failed')
        ->and(AlertDispatcher::eventFor('ssl:login.msgcrm.in'))->toBe('ssl')
        ->and(AlertDispatcher::eventFor('failed_jobs'))->toBe('queue_failures')
        ->and(AlertDispatcher::eventFor('memory'))->toBe('resources')
        ->and(AlertDispatcher::eventFor('disk'))->toBe('resources')
        ->and(AlertDispatcher::eventFor('number_down:7'))->toBe('sender_disconnected')
        ->and(AlertDispatcher::eventFor('number_down:8'))->toBe('numbers_down')
        ->and(AlertDispatcher::eventFor('engine_down'))->toBe('platform_down');
});

test('RAM check: over the limit only', function () {
    $w = app(Watchdog::class);
    expect($w->memory("MemTotal:       6000000 kB\nMemAvailable:    300000 kB\n"))->toHaveKey('memory')
        ->and($w->memory("MemTotal:       6000000 kB\nMemAvailable:   3000000 kB\n"))->toBe([]);
});

test('number check: only real drops older than the limit, not deliberate logouts or fresh drops', function () {
    $mk = fn (array $a) => app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'first_linked_at' => now()->subDays(3), ...$a]));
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

test('disk threshold comes from settings (failed jobs: over 20 in an hour, see below)', function () {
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

test('alerts settings tab: admin only, validated, links to Admin alerts', function () {
    $this->actingAs($this->owner)->get('/admin/settings/alerts')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/settings/alerts')->assertOk();
    $this->actingAs($this->admin)->post('/admin/settings/alerts', [
        'alerts__enabled' => true, 'alerts__remind_hours' => 6, 'alerts__queue_stuck_jobs' => 20,
        'alerts__failed_jobs_spike' => 11, 'alerts__disk_pct' => 90, 'alerts__memory_pct' => 20, 'alerts__number_down_minutes' => 10, 'alerts__ssl_days' => 7,
    ])->assertSessionHasErrors('alerts__memory_pct');
    expect(Settings::get('alerts.failed_jobs_spike'))->toBe(11)->and(Settings::get('alerts.disk_pct'))->toBe(90)->and(Settings::get('alerts.ssl_days'))->toBe(7);
});

test('/health reports ok or 503 without details', function () {
    Http::fake(['engine.test/health' => Http::sequence()->push(['ok' => true], 200)->push([], 500)]);
    $this->get('/health')->assertOk()->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'redis' => 'ok', 'engine' => 'ok']]);

    Cache::forget('health:checks');
    $this->get('/health')->assertStatus(503)->assertJsonPath('checks.engine', 'fail');
});

test('number alerts: IST times, "Name (+91 …) disconnected", nothing for never-linked numbers', function () {
    Sleep::fake();
    $this->travelTo(Carbon::parse('2026-12-07 18:20:00', 'UTC'));
    $sender = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '917567125202', 'first_linked_at' => now()->subDay()]));
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'X'], 202)]);
    AdminAlertRecipient::query()->delete();
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    AdminAlertRecipient::create(['channel' => 'whatsapp', 'address' => '919876543210']);
    Settings::set(['admin_alerts.sender_number_id' => $sender->id, 'admin_alerts.matrix' => json_encode(['numbers_down' => ['email' => true, 'whatsapp' => true, 'inapp' => false, 'push' => false]])]);
    $mk = fn (array $a) => app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, ...$a]));
    $n = $mk(['name' => 'SJX_MEDIA', 'phone' => '919575593755', 'status' => 'disconnected', 'first_linked_at' => now()->subDays(2)]);
    $never = $mk(['name' => 'New', 'phone' => null, 'status' => 'disconnected', 'first_linked_at' => null]);
    foreach ([$n, $never] as $x) {
        WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $x->workspace_id, 'wa_number_id' => $x->id, 'type' => 'disconnected', 'reason' => 'max_retries', 'created_at' => '2026-12-07 17:46:00']);
    }

    $problems = app(Watchdog::class)->numbers();
    expect(array_keys($problems))->toBe(["number_down:{$n->id}"])
        ->and($problems["number_down:{$n->id}"]['title'])->toBe('SJX_MEDIA (+91 95755 93755) disconnected')
        ->and($problems["number_down:{$n->id}"]['detail'])->toContain('down since 7 Dec 2026, 11:16 PM IST');
    dispatcher()->apply($problems);

    // A customer number: listed in the Command centre only, no admin WhatsApp / e-mail (the owner gets their own alert).
    expect(PlatformAlert::where('key', "number_down:{$n->id}")->value('status'))->toBe('active')
        ->and(AdminAlertDelivery::count())->toBe(0)->and($this->mails)->toBe([]);

    // The Platform sender going down does alert the admin.
    $sender->forceFill(['status' => 'logged_out'])->save();
    WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $sender->workspace_id, 'wa_number_id' => $sender->id, 'type' => 'logged_out', 'reason' => 'logged_out', 'created_at' => now()->subMinutes(20)]);
    dispatcher()->apply(app(Watchdog::class)->numbers());
    expect(AdminAlertDelivery::where('event', 'sender_disconnected')->count())->toBeGreaterThan(0)->and(AdminAlertDelivery::where('event', 'numbers_down')->count())->toBe(0);
});

test('a flapping number is one incident: one "down", hourly reminders at most, one "back online" after 5 stable minutes', function () {
    $n = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Shop', 'phone' => '919000000021', 'status' => 'disconnected', 'first_linked_at' => now()->subDays(2)]));
    $drop = fn () => WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $n->workspace_id, 'wa_number_id' => $n->id, 'type' => 'disconnected', 'reason' => 'max_retries', 'created_at' => now()]);
    $up = function () use ($n) {
        $n->forceFill(['status' => 'connected'])->save();
        WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $n->workspace_id, 'wa_number_id' => $n->id, 'type' => 'connected', 'created_at' => now()]);
    };
    $down = function () use ($n, $drop) {
        $n->forceFill(['status' => 'disconnected'])->save();
        $drop();
    };
    $tick = fn () => dispatcher()->apply(app(Watchdog::class)->numbers());

    $drop();
    $this->travel(6)->minutes();
    $tick();
    // Back for 2 minutes, then down again: still one incident.
    $up();
    $this->travel(2)->minutes();
    $tick();
    $down();
    $this->travel(1)->minutes();
    $tick();
    expect(PlatformAlert::count())->toBe(1)->and(PlatformAlert::sole()->status)->toBe('active');
    $this->travel(61)->minutes();
    $tick();
    $up();
    $this->travel(6)->minutes();
    $tick();
    $tick();
    // Customer numbers never message the admin: down, reminders and "back online" stay in the Command centre.
    expect(PlatformAlert::sole()->status)->toBe('resolved')->and($this->mails)->toBe([])->and(AdminAlertDelivery::count())->toBe(0);
});

function massNumbers(object $t, int $n, string $status = 'connecting', int $droppedMinutesAgo = 6): array
{
    $out = [];
    foreach (range(1, $n) as $i) {
        $x = app(CurrentWorkspace::class)->runAs($t->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $t->workspace->id, 'status' => $status, 'first_linked_at' => now()->subDays(2)]));
        WaNumberEvent::withoutGlobalScopes()->create(['workspace_id' => $x->workspace_id, 'wa_number_id' => $x->id, 'type' => 'reconnecting', 'reason' => 'closed_500', 'created_at' => now()->subMinutes($droppedMinutesAgo)]);
        $out[] = $x;
    }

    return $out;
}

test('many numbers: alert only when 3+ are still disconnected 5 minutes after dropping; a blip that reconnects is only logged', function () {
    // The 20:16 IST case: 5 numbers dropped (WhatsApp stream:error) and all reconnected within seconds -> no alert.
    massNumbers($this, 5, 'connected', 2);
    expect(app(Watchdog::class)->massDrop())->toBe([]);
    $this->travel(6)->minutes();
    expect(app(Watchdog::class)->massDrop())->toBe([]);

    // 2 still down after 5 minutes: below the threshold.
    massNumbers($this, 2, 'connecting', 6);
    expect(app(Watchdog::class)->massDrop())->toBe([]);

    // Dropped 2 minutes ago and still down: not yet (they get 5 minutes to come back by themselves).
    $fresh = massNumbers($this, 3, 'connecting', 2);
    expect(app(Watchdog::class)->massDrop())->toBe([]);

    $this->travel(4)->minutes();
    $p = app(Watchdog::class)->massDrop();
    expect(array_keys($p))->toBe(['numbers_mass_drop'])->and($p['numbers_mass_drop']['title'])->toBe('5 WhatsApp numbers still disconnected after 5 minutes')
        ->and(AlertDispatcher::eventFor('numbers_mass_drop'))->toBe('numbers_down');
});

test('a mass-drop incident is one alert, open until every number is back, then "✅ back to normal"', function () {
    $nums = massNumbers($this, 3);
    $tick = fn () => dispatcher()->apply(app(Watchdog::class)->massDrop());
    $tick();
    $tick();
    expect(PlatformAlert::where('key', 'numbers_mass_drop')->value('status'))->toBe('active')
        ->and(collect($this->mails)->filter(fn ($m) => str_contains($m, 'still disconnected'))->count())->toBe(1);

    $nums[0]->forceFill(['status' => 'connected'])->save();
    $nums[1]->forceFill(['status' => 'connected'])->save();
    $tick(); // 1 still down: same incident, no new alert
    expect(PlatformAlert::where('key', 'numbers_mass_drop')->value('status'))->toBe('active')->and(PlatformAlert::count())->toBe(1);

    $nums[2]->forceFill(['status' => 'connected'])->save();
    $tick();
    expect(PlatformAlert::where('key', 'numbers_mass_drop')->value('status'))->toBe('resolved')
        ->and(end($this->mails))->toStartWith('✅ Resolved: 3 WhatsApp numbers still disconnected');
});

test('planned restarts never alert: no mass drop or engine-down for 10 minutes after a deploy starts', function () {
    DB::table('deploy_windows')->insert(['started_at' => now()->subMinutes(7), 'commit' => 'abc', 'source' => 'deploy']);
    massNumbers($this, 5, 'connecting', 6);
    Http::fake(['engine.test/health' => Http::response([], 500)]);
    $w = app(Watchdog::class);
    expect($w->massDrop())->toBe([])->and($w->engine())->toBe([]);

    $this->travel(4)->minutes(); // 11 min after the deploy start: real problems alert again
    expect(app(Watchdog::class)->engine())->toHaveKey('engine_down');
});

test('engine restarts: a deploy restart is recorded as planned (no alert); an unplanned one alerts once with the reason, then "back to normal"', function () {
    $state = ['ok' => true, 'uptime_s' => 0, 'sessions' => 5, 'connected' => 5, 'memory_mb' => 0];
    Http::fake(['engine.test/health' => function () use (&$state) {
        return Http::response($state, 200);
    }]);
    $health = function (int $uptime, int $mem = 180) use (&$state) {
        $state['uptime_s'] = $uptime;
        $state['memory_mb'] = $mem;
    };
    $pm2 = storage_path('framework/testing-pm2.log');
    putenv('PM2_HOME='.dirname($pm2));
    @mkdir(dirname($pm2), 0777, true);
    $pm2File = dirname($pm2).'/pm2.log';
    $tick = function () {
        $p = app(Watchdog::class)->engineRestart();
        dispatcher()->apply($p);

        return $p;
    };

    $health(3600, 1400);
    expect($tick())->toBe([]); // first reading: nothing to compare with

    // Deploy: window started, engine back 40 s later -> planned, silent.
    $this->travel(2)->minutes();
    DB::table('deploy_windows')->insert(['started_at' => now()->subSeconds(40), 'commit' => 'abc', 'source' => 'deploy']);
    $health(30, 160);
    expect($tick())->toBe([]);
    expect(DB::table('engine_restarts')->sole())->toMatchObject(['planned' => 1, 'reason' => 'deploy']);

    // 2 hours later PM2 kills it at the memory limit.
    $this->travel(2)->hours();
    file_put_contents($pm2File, now()->subSeconds(5)->utc()->format('Y-m-d\TH:i:s').": PM2 log: [PM2][WORKER] Process 3 restarted because it exceeds --max-memory-restart value (current_memory=1600000000 max_memory_limit=1572864000 [octets])\n");
    $health(7200 + 115, 1490);
    $tick(); // reads 1490 MB (same process)
    $this->travel(1)->minutes();
    $health(3, 150);
    $p = $tick();
    expect(array_keys($p))->toHaveCount(1);
    $a = array_values($p)[0];
    expect($a['title'])->toBe('WhatsApp engine hit the PM2 memory limit')->and($a['detail'])->toContain('Memory before: 1490 MB')->toContain('max-memory-restart');
    $alerts = fn () => collect($this->mails)->filter(fn ($m) => str_contains($m, 'WhatsApp engine hit the PM2 memory limit'));
    expect($alerts()->count())->toBe(1);

    $this->travel(2)->minutes();
    $health(123, 160);
    $tick();
    expect($alerts()->count())->toBe(1); // one alert per incident

    $this->travel(4)->minutes();
    $health(363, 160);
    $tick();
    expect(end($this->mails))->toBe('✅ Resolved: WhatsApp engine hit the PM2 memory limit');
    expect(DB::table('engine_restarts')->where('planned', 0)->sole()->reason)->toBe('memory');
    @unlink($pm2File);
    putenv('PM2_HOME');
});

test('PM2 restart reasons: crash, manual restart, unknown', function () {
    $f = tempnam(sys_get_temp_dir(), 'pm2');
    $at = CarbonImmutable::parse('2026-12-11T10:00:00Z');
    file_put_contents($f, "2026-12-11T09:59:58: PM2 log: App [msgsaas-engine:3] exited with code [1] via signal [SIGINT]\n");
    expect(EngineRestarts::reasonFromPm2($at, $f)[0])->toBe('crash');
    file_put_contents($f, "2026-12-11T09:59:58: PM2 log: App [msgsaas-engine:3] exited with code [0] via signal [SIGINT]\n");
    expect(EngineRestarts::reasonFromPm2($at, $f)[0])->toBe('manual');
    file_put_contents($f, "2026-12-11T08:00:00: PM2 log: App [msgsaas-engine:3] exited with code [1] via signal [SIGINT]\n");
    expect(EngineRestarts::reasonFromPm2($at, $f)[0])->toBe('unknown');
    unlink($f);
});

test('Admin → System shows engine restarts and unplanned drops for the last 7 days', function () {
    DB::table('engine_restarts')->insert([
        ['started_at' => now()->subDays(2), 'planned' => true, 'reason' => 'deploy', 'memory_mb' => null, 'detail' => null, 'source' => 'watchdog', 'created_at' => now()],
        ['started_at' => now()->subDay(), 'planned' => false, 'reason' => 'crash', 'memory_mb' => 300, 'detail' => 'PM2: exited with code [1]', 'source' => 'watchdog', 'created_at' => now()],
    ]);
    massNumbers($this, 2, 'connected', 30);
    $this->actingAs($this->admin)->get('/admin/system')->assertOk()->assertInertia(fn ($page) => $page
        ->has('stability.days', 7)
        ->where('stability.days.6.drops', 2)
        ->where('stability.days.6.numbers', 2)
        ->where('stability.unplanned.0.reason', 'crash')
        ->has('stability.unplanned', 1));
});

test('a number added but not scanned for 30 minutes alerts the admin once, with the customer\'s details', function () {
    $this->owner->forceFill(['phone' => '919812345678'])->save();
    $n = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Front desk', 'phone' => null, 'status' => 'waiting_qr', 'created_at' => now()->subMinutes(20)]));

    $this->artisan('numbers:unscanned-alert')->assertSuccessful();
    expect(AdminAlertDelivery::where('event', 'qr_not_scanned')->count())->toBe(0);

    $this->travel(11)->minutes();
    $this->artisan('numbers:unscanned-alert')->assertSuccessful();
    $this->artisan('numbers:unscanned-alert')->assertSuccessful();
    $mail = AdminAlertDelivery::where('event', 'qr_not_scanned')->where('channel', 'email')->get();
    expect($mail)->toHaveCount(1)
        ->and($mail[0]->subject)->toBe('New number added but QR not scanned: '.$this->owner->name.' (Alerts Co)')
        ->and($mail[0]->body)->toContain('+91 98123 45678')->toContain($this->owner->email)->toContain('Alerts Co')->toContain(' IST')->toContain('Front desk (not linked yet)')
        ->and($n->fresh()->unscanned_alerted_at)->not->toBeNull()
        ->and(app(Watchdog::class)->numbers())->toBe([]);
});

test('the number label uses only that number\'s own linked phone, never the platform sender\'s', function () {
    $mk = fn (array $a) => app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, ...$a]));
    $platform = $mk(['name' => 'MsgCRM Official', 'phone' => '917567125202', 'status' => 'connected', 'first_linked_at' => now()->subDay()]);
    Settings::set(['admin_alerts.sender_number_id' => $platform->id]);

    expect(Watchdog::numberLabel($mk(['name' => 'SJX_MEDIA', 'phone' => null, 'first_linked_at' => null])))->toBe('SJX_MEDIA (not linked yet)')
        // A stray phone on a never-linked number is not shown either.
        ->and(Watchdog::numberLabel($mk(['name' => 'SJX_MEDIA', 'phone' => '917567125202', 'first_linked_at' => null])))->toBe('SJX_MEDIA (not linked yet)')
        ->and(Watchdog::numberLabel($mk(['name' => 'SJX_MEDIA', 'phone' => '919575593755', 'first_linked_at' => now()])))->toBe('SJX_MEDIA (+91 95755 93755)')
        ->and(Watchdog::numberLabel($mk(['name' => null, 'phone' => null, 'first_linked_at' => null])))->toEndWith('(not linked yet)');
});

test('restored for the master admin: backups, SSL within 14 days, abuse banner, failed jobs over 20 in an hour', function () {
    foreach (['backup_local', 'backup_remote_failed', 'ssl:login.msgcrm.in', 'failed_jobs', 'abuse:7', 'engine_down', 'number_down:1'] as $k) {
        $expect[$k] = AlertDispatcher::forAdmin($k);
    }
    expect($expect)->toBe(['backup_local' => true, 'backup_remote_failed' => true, 'ssl:login.msgcrm.in' => true, 'failed_jobs' => true, 'abuse:7' => true, 'engine_down' => true, 'number_down:1' => false]);

    foreach (range(1, 20) as $i) {
        DB::table('failed_jobs')->insert(['uuid' => "f{$i}", 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'E', 'failed_at' => now()->subMinutes(50)]);
    }
    expect(app(Watchdog::class)->failedJobs())->toBe([]);
    DB::table('failed_jobs')->insert(['uuid' => 'f21', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'E', 'failed_at' => now()]);
    expect(array_keys(app(Watchdog::class)->failedJobs()))->toBe(['failed_jobs']);
});
