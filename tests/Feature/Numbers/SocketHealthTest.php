<?php

use App\Events\NumberUpdated;
use App\Models\PlatformAlert;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Support\Alerts\AlertDispatcher;
use App\Support\Alerts\Watchdog;
use App\Support\Engine\Signature;
use App\Support\Numbers\NumberInsights;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Health Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create([
        'workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000005', 'connected_at' => now()->subDays(3), 'first_linked_at' => now()->subDays(3),
    ]));
    Event::fake([NumberUpdated::class]);
});

test('uptime counts every drop, even one that reconnected in 3 seconds; a watchdog reconnect starts when the socket went silent', function () {
    $n = $this->number;
    app(CurrentWorkspace::class)->runAs($this->workspace, function () use ($n) {
        WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'connected', 'created_at' => now()->subDays(2)]);
        // 30 drops that each reconnected after 3 s: 30 × 2 min = 1 h down of 24 h.
        for ($i = 1; $i <= 30; $i++) {
            $at = now()->subHours(24)->addMinutes($i * 40);
            WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'reconnecting', 'reason' => 'closed_500', 'created_at' => $at]);
            WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'connected', 'created_at' => $at->copy()->addSeconds(3)]);
        }
    });
    $day = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => (new NumberInsights($n->fresh()))->uptime(now()->subDay()));
    expect($day['pct'])->toEqualWithDelta(95.8, 0.2); // was 99.9 before

    // Engine watchdog: "stale_socket" since 10 minutes ago -> the drop is recorded from then, not from now.
    $body = json_encode(['event' => 'disconnected', 'number_id' => $n->id, 'data' => ['will_retry' => true, 'reason' => 'stale_socket', 'down_since' => now()->subMinutes(10)->toIso8601String()]]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();

    $e = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $n->id)->latest('id')->first();
    expect($e->type)->toBe('reconnecting')->and($e->reason)->toBe('stale_socket')
        ->and((int) abs($e->created_at->diffInMinutes(now())))->toBe(10)
        ->and($n->fresh()->status)->toBe('connecting');
});

test('Platform number: silence alone never alerts; only engine evidence does, nothing is sent for an incident under 5 min, then one alert + one back to normal', function () {
    Settings::set([PlatformWhatsApp::MAIN => (string) $this->number->id]);
    $alarms = [];
    Http::fake(['engine.test/*' => function () use (&$alarms) {
        // Quiet for 3 hours (no customer wrote): not a problem by itself.
        return Http::response(['number_id' => $this->number->id, 'status' => 'connected', 'last_inbound_at' => now()->subHours(3)->toIso8601String(),
            'silent_since' => now()->subHours(3)->toIso8601String(), 'alarms' => $alarms], 200);
    }]);
    $key = "number_silent:{$this->number->id}";
    $run = function () {
        $d = new AlertDispatcher;
        $d->apply(app(Watchdog::class)->senderHealth());

        return array_map(fn ($s) => $s['event'], array_values(array_filter($d->sent, fn ($s) => str_starts_with($s['alert']->key, 'number_silent'))));
    };
    $this->travelTo(CarbonImmutable::parse('2026-12-12 06:00:00', 'UTC'));
    expect(app(Watchdog::class)->senderHealth())->toBe([])->and($run())->toBe([]);

    // Evidence for 3 minutes, then gone: nothing sent at all (only logged).
    $alarms = [['type' => 'probe_failed', 'since' => now()->toIso8601String(), 'detail' => 'Probe failed 2 times in a row.']];
    $p = app(Watchdog::class)->senderHealth();
    expect(array_keys($p))->toBe([$key])->and($p[$key]['title'])->toContain('not working: probe failed twice')
        ->and(AlertDispatcher::eventFor($key))->toBe('sender_silent')->and(AlertDispatcher::forAdmin($key))->toBeTrue();
    expect($run())->toBe([]);
    $this->travel(3)->minutes();
    expect($run())->toBe([]);
    $alarms = [];
    $this->travel(1)->minutes();
    expect($run())->toBe([])->and(PlatformAlert::where('key', $key)->exists())->toBeFalse();

    // Lasting incident: one alert after 5 min, no reminders, one "back to normal" once gone 5 min.
    $alarms = [['type' => 'no_receipts', 'since' => now()->toIso8601String(), 'detail' => '3 messages sent to 2 chats, no delivery receipt for 15 min.'],
        ['type' => 'decrypt_errors', 'since' => now()->toIso8601String(), 'detail' => '6 messages could not be decrypted in the last 10 min.']];
    $sent = [];
    for ($i = 0; $i < 8 * 60; $i += 1) {
        $sent = [...$sent, ...$run()];
        $this->travel(1)->minutes();
    }
    expect($sent)->toBe(['alert']);
    expect(PlatformAlert::where('key', $key)->value('title'))->toContain('no delivery receipts + decrypt errors');
    $alarms = [];
    for ($i = 0; $i < 10; $i++) {
        $sent = [...$sent, ...$run()];
        $this->travel(1)->minutes();
    }
    expect($sent)->toBe(['alert', 'resolved']);
});

test('engine "re-link needed" shows the number as needing a new link (banner + Connect) and alerts the admin for a Platform fallback number', function () {
    $n = $this->number;
    Settings::set([PlatformWhatsApp::MAIN => '999', PlatformWhatsApp::FALLBACK => (string) $n->id]);
    $body = json_encode(['event' => 'logged_out', 'number_id' => $n->id, 'data' => ['reason' => 'relink_needed']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();

    $n->refresh();
    expect($n->status)->toBe('logged_out')->and($n->last_error)->toBe('relink_needed');
    $down = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::downBanner());
    expect($down[0]['reason'] ?? null)->toBe('relink_needed');

    Http::fake(['engine.test/*' => Http::response(['ok' => true], 200)]);
    expect(app(Watchdog::class)->numbers())->not->toHaveKey("number_down:{$n->id}"); // only after alerts.number_down_minutes
    $this->travel(max(1, (int) Settings::get('alerts.number_down_minutes')) + 1)->minutes();
    $p = app(Watchdog::class)->numbers();
    expect($p)->toHaveKey("number_down:{$n->id}")->and(AlertDispatcher::eventFor("number_down:{$n->id}"))->toBe('sender_disconnected');
});
