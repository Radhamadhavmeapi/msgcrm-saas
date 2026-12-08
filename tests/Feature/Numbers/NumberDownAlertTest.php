<?php

use App\Models\AdminAlertDelivery;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\NumberDownNotification;
use App\Support\Engine\Signature;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-08 06:00:00', 'UTC')); // 11:30 IST
    $this->owner = User::factory()->withWorkspace('Shop Co')->create(['phone' => '919167696213']);
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->mk = fn (array $a = []) => app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Shop', 'phone' => '919000000021', 'status' => 'connected', 'first_linked_at' => now()->subDays(3), ...$a]));
    $this->event = function (WaNumber $n, string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $n->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
    Notification::fake();
});

test('logged out: ONE WhatsApp + e-mail + in-app to the owner (English + Hinglish), once a day, nothing after a reconnect, no admin alert', function () {
    $n = ($this->mk)();
    ($this->event)($n, 'logged_out', ['reason' => 'logged_out']);
    $this->artisan('numbers:down-alert')->assertOk();

    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 1);
    Notification::assertSentTo($this->owner, NumberDownNotification::class, function (NumberDownNotification $x, array $via) {
        $text = $x->toWhatsApp($this->owner);

        return $via === ['database', 'mail', WhatsAppChannel::class]
            && str_contains($text, '⚠️ Your WhatsApp number Shop (+91 90000 00021) has been logged out from MsgCRM at 8 Dec, 11:30 AM IST. Campaigns and automations on this number are paused. To keep using it, open MsgCRM → Numbers → Connect and scan again. Guide: ')
            && str_contains($text, '/docs/connect-qr') && str_contains($text, 'logout ho gaya hai') && ! preg_match('/\bcall/i', $text);
    });

    // Next minute, and a second logout the same day: nothing more.
    $this->artisan('numbers:down-alert');
    $n->forceFill(['status' => 'connected'])->save();
    WaNumberEvent::record($n, 'connected', null);
    $this->travel(2)->hours();
    ($this->event)($n, 'logged_out', ['reason' => 'logged_out']);
    $this->artisan('numbers:down-alert');
    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 1);
    expect(AdminAlertDelivery::count())->toBe(0);
});

test('other drops: nothing for short drops; one alert after 30 minutes still down; outside 09:00–21:00 IST it waits for 09:00; never for the Platform sender', function () {
    $n = ($this->mk)();
    ($this->event)($n, 'disconnected', ['will_retry' => true, 'reason' => 'closed_428']);
    $this->travel(4)->minutes();
    $this->artisan('numbers:down-alert');
    Notification::assertNothingSent();
    $this->travel(27)->minutes();
    $this->artisan('numbers:down-alert');
    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 1);

    // A logout at 22:00 IST: sent at 09:00 the next morning.
    $late = ($this->mk)(['name' => 'Late', 'phone' => '919000000022']);
    $this->travelTo(Carbon::parse('2026-12-08 16:30:00', 'UTC'));
    ($this->event)($late, 'logged_out', ['reason' => 'logged_out']);
    $this->artisan('numbers:down-alert');
    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 1);
    $this->travelTo(Carbon::parse('2026-12-09 03:31:00', 'UTC')); // 09:01 IST
    $this->artisan('numbers:down-alert');
    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 2);

    // The Platform sender is the admin's business.
    $sender = ($this->mk)(['name' => 'Platform', 'phone' => '919000000023']);
    Settings::set(['admin_alerts.sender_number_id' => $sender->id]);
    ($this->event)($sender, 'logged_out', ['reason' => 'logged_out']);
    $this->artisan('numbers:down-alert');
    Notification::assertSentToTimes($this->owner, NumberDownNotification::class, 2);
});

test('Dashboard and Numbers show the logged-out banner', function () {
    ($this->mk)(['status' => 'logged_out']);
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($p) => $p->where('downNumbers.0.status', 'logged_out'));
    $this->actingAs($this->owner)->get('/numbers')->assertInertia(fn ($p) => $p->where('downNumbers.0.name', 'Shop'));
});
