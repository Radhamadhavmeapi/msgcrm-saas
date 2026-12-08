<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AppNotification;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\AdminAlerts\AlertWhatsApp;
use App\Support\Followups\Followups;
use App\Support\Followups\FollowupSender;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// The Platform WhatsApp number (+ fallback) is the one sender for every platform WhatsApp message.
// No real sends: the engine is faked (engine.test), e-mail uses the array mailer.
beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['engine.test/*' => fn () => Http::response(['wa_message_id' => 'WA'.Str::random(6)], 202)]);
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $master = User::factory()->withWorkspace('Master admin')->create(['email' => PlatformWhatsApp::MASTER_EMAIL, 'is_super_admin' => true]);
    $this->hq = $master->fresh()->currentWorkspace;
    $this->hq->forceFill(['plan_expires_at' => null])->save();
    $num = fn (array $a, $ws = null) => app(CurrentWorkspace::class)->runAs($ws ?? $this->hq, fn () => WaNumber::factory()->create(['workspace_id' => ($ws ?? $this->hq)->id, ...$a]));
    $this->main = $num(['name' => 'MsgCRM Official', 'status' => 'connected', 'phone' => '917567125202']);
    $this->backup = $num(['name' => 'TheWebStore028', 'status' => 'connected', 'phone' => '919152346237']);
    $this->spare = $num(['name' => 'Spare', 'status' => 'disconnected', 'phone' => '919000000011']);
    // A customer's workspace and number: never a platform sender.
    $this->customer = User::factory()->withWorkspace('Customer shop')->create(['phone' => '+919800000077']);
    $this->custWs = $this->customer->fresh()->currentWorkspace;
    $this->custNumber = $num(['status' => 'connected', 'phone' => '919800000088'], $this->custWs);
    app(CurrentWorkspace::class)->set(null);

    AdminAlertRecipient::query()->delete();
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    AdminAlertRecipient::create(['channel' => 'whatsapp', 'address' => '919167696213']);
    Settings::set(['admin_alerts.sender_number_id' => $this->main->id, 'admin_alerts.fallback_number_id' => $this->backup->id]);
    Cache::forget('followups:wa-next-at');
    Cache::forget('admin-alerts:whatsapp:last');
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(11, 0)->utc()); // inside the follow-up window
});

/** @return list<array{from: int, to: string}> engine sends, by sending number id */
function pwSent(): array
{
    return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (Request $r) => str_contains($r->url(), '/messages'))
        ->map(fn (Request $r) => ['from' => (int) Str::between($r->url(), '/numbers/', '/messages'), 'to' => $r['to']])->values()->all();
}

function pwFollowup(string $phone = '919811112222'): FollowupMessage
{
    $p = FollowupPerson::create(['kind' => 'lead', 'name' => 'Asha', 'phone' => $phone, 'optin' => 'in', 'first_seen_at' => now()]);

    return Followups::queue($p, 'whatsapp', 'lead_new', 'Hi from MsgCRM', null, test()->admin);
}

function pwSave(array $aa): TestResponse
{
    return test()->actingAs(test()->admin)->put('/admin/admin-alerts/senders', ['alerts' => ['enabled' => true],
        'admin_alerts' => ['mail_from_name' => 'MsgCRM Alerts', 'quiet_enabled' => false, 'quiet_start' => '23:00', 'quiet_end' => '07:00', ...$aa]]);
}

test('choices: every number in the master admin workspaces with its status; customers\' numbers never', function () {
    $other = User::factory()->withWorkspace('Another admin')->create(['is_super_admin' => true]);
    $ows = $other->fresh()->currentWorkspace;
    $theirs = app(CurrentWorkspace::class)->runAs($ows, fn () => WaNumber::factory()->create(['workspace_id' => $ows->id, 'status' => 'connected', 'phone' => '919000000099']));

    expect(PlatformWhatsApp::choices()->pluck('status', 'id')->all())->toBe([$this->main->id => 'connected', $this->backup->id => 'connected', $this->spare->id => 'disconnected']);
    expect(PlatformWhatsApp::choices()->pluck('id'))->not->toContain($this->custNumber->id)->not->toContain($theirs->id);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/admin/admin-alerts')->assertOk()->assertInertia(fn ($p) => $p->has('numbers', 3)
        ->where('sender.id', $this->main->id)->where('fallback.id', $this->backup->id)->where('active.phone', '+91 75671 25202'));
});

test('saving: disconnected, outside, duplicate or orphan fallback numbers are refused; a valid pair is saved', function () {
    pwSave(['sender_number_id' => $this->spare->id])->assertSessionHasErrors('admin_alerts.sender_number_id');
    pwSave(['sender_number_id' => $this->custNumber->id])->assertSessionHasErrors('admin_alerts.sender_number_id');
    pwSave(['sender_number_id' => $this->main->id, 'fallback_number_id' => $this->spare->id])->assertSessionHasErrors('admin_alerts.fallback_number_id');
    pwSave(['sender_number_id' => $this->main->id, 'fallback_number_id' => $this->main->id])->assertSessionHasErrors('admin_alerts.fallback_number_id');
    pwSave(['sender_number_id' => null, 'fallback_number_id' => $this->backup->id])->assertSessionHasErrors('admin_alerts.fallback_number_id');

    pwSave(['sender_number_id' => $this->backup->id, 'fallback_number_id' => null])->assertSessionHasNoErrors();
    expect(PlatformWhatsApp::mainId())->toBe($this->backup->id)->and(PlatformWhatsApp::fallbackId())->toBe(0);
    pwSave(['sender_number_id' => $this->main->id, 'fallback_number_id' => $this->backup->id])->assertSessionHasNoErrors();
    expect(PlatformWhatsApp::mainId())->toBe($this->main->id)->and(PlatformWhatsApp::fallbackId())->toBe($this->backup->id);
});

test('every platform message goes from the main number: alerts, follow-ups, renewal notices, notification copies', function () {
    // Admin alert (with message id and sender recorded).
    AdminAlerts::fire('backup_failed', ['title' => 'Backup failed', 'detail' => 'x'], [], '/admin');
    app(AlertWhatsApp::class)->process();
    $d = AdminAlertDelivery::where('channel', 'whatsapp')->sole();
    expect($d->status)->toBe('sent')->and($d->sender_number_id)->toBe($this->main->id)->and($d->wa_message_id)->toStartWith('WA');

    // Follow-up (manual).
    pwFollowup();
    // Renewal notice to the billing profile phone.
    $this->custWs->forceFill(['plan_expires_at' => now()->addDays(3)->subHour(), 'billing_profile' => ['phone' => '+91 98000 00066']])->save();
    $this->artisan('billing:renewals')->assertSuccessful();
    // WhatsApp copy of a notification (Settings → Notifications).
    $this->customer->forceFill(['notification_prefs' => ['import_finished' => ['email' => false, 'whatsapp' => true]]])->save();
    $this->customer->notify(new AppNotification('import_finished', 'Import finished', 'ok', '/contacts'));

    $sent = pwSent();
    expect(collect($sent)->pluck('to')->all())->toBe(['919167696213', '919811112222', '919800000077', '919800000066', '919800000077']) // the owner's plan reminder copy: WhatsApp is on by default
        ->and(collect($sent)->pluck('from')->unique()->all())->toBe([$this->main->id]); // never the customer's own number
});

test('main number down: everything goes from the fallback number', function () {
    $this->main->forceFill(['status' => 'disconnected'])->save();
    expect(PlatformWhatsApp::active()?->id)->toBe($this->backup->id);

    AdminAlerts::fire('backup_failed', ['title' => 'Backup failed', 'detail' => 'x'], [], '/admin');
    app(AlertWhatsApp::class)->process();
    pwFollowup();
    $this->custWs->forceFill(['plan_expires_at' => now()->addDays(3)->subHour(), 'billing_profile' => ['phone' => '+91 98000 00066']])->save();
    $this->artisan('billing:renewals')->assertSuccessful();

    expect(collect(pwSent())->pluck('from')->unique()->all())->toBe([$this->backup->id])->and(pwSent())->toHaveCount(4)
        ->and(AdminAlertDelivery::where('channel', 'whatsapp')->where('event', 'backup_failed')->value('sender_number_id'))->toBe($this->backup->id);

    // The Follow-ups page shows where it is sending from.
    $this->withoutVite();
    $this->actingAs($this->admin)->get('/admin/followups')->assertOk()
        ->assertInertia(fn ($p) => $p->where('queue.sender.id', $this->backup->id)->where('queue.sender.is_fallback', true)->where('queue.sender.phone', '+91 91523 46237'));
});

test('main down and no fallback (or fallback down too): alerts by e-mail, no customer WhatsApp, follow-ups wait', function () {
    $this->main->forceFill(['status' => 'disconnected'])->save();
    $this->backup->forceFill(['status' => 'logged_out'])->save();
    expect(PlatformWhatsApp::active())->toBeNull();

    AdminAlerts::fire('backup_failed', ['title' => 'Backup failed', 'detail' => 'x'], [], '/admin');
    app(AlertWhatsApp::class)->process();
    $m = pwFollowup();
    $this->custWs->forceFill(['plan_expires_at' => now()->addDays(3)->subHour(), 'billing_profile' => ['phone' => '+91 98000 00066']])->save();
    $this->artisan('billing:renewals')->assertSuccessful();

    expect(pwSent())->toBe([])
        ->and(AdminAlertDelivery::where('channel', 'whatsapp')->where('event', 'backup_failed')->value('status'))->toBe('fallback')
        ->and(AdminAlertDelivery::where('channel', 'whatsapp')->where('event', 'backup_failed')->value('error'))->toContain('fallback number is not connected')
        ->and(AdminAlertDelivery::where('channel', 'email')->where('event', 'backup_failed')->where('recipient', 'ops@example.com')->exists())->toBeTrue() // e-mailed (once)
        ->and($m->fresh()->status)->toBe('queued')->and($m->fresh()->error)->toContain('not connected');

    // Main back: the waiting follow-up goes from it.
    $this->main->forceFill(['status' => 'connected'])->save();
    app(FollowupSender::class)->run();
    expect(pwSent())->toHaveCount(1)->and(pwSent()[0]['from'])->toBe($this->main->id);
});

test('neither the main nor the fallback number is ever a recipient', function () {
    expect(fn () => app(AlertWhatsApp::class)->sendTo($this->main, '919152346237', 'x'))->toThrow(RuntimeException::class);
    $this->actingAs($this->admin)->post('/admin/admin-alerts/recipients', ['channel' => 'whatsapp', 'address' => '+919152346237'])->assertSessionHasErrors('address');
    expect(fn () => pwFollowup('919152346237'))->toThrow(InvalidArgumentException::class);
    expect(PlatformWhatsApp::isSenderPhone('+91 75671 25202'))->toBeTrue()->and(PlatformWhatsApp::isSenderPhone('919167696213'))->toBeFalse();
});
