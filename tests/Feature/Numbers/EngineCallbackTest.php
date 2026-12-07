<?php

use App\Enums\WorkspaceRole;
use App\Events\NumberUpdated;
use App\Http\Controllers\Internal\EngineEventController;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Notifications\NumberDisconnectedNotification;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connecting']));
    Event::fake([NumberUpdated::class]);
});

function engineEvent($test, string $event, array $data = [], ?int $numberId = null, string $secret = 'test-engine-secret', ?int $ts = null)
{
    $body = json_encode(['event' => $event, 'number_id' => $numberId ?? $test->number->id, 'data' => $data]);
    $headers = Signature::headers($secret, 'POST', '/internal/engine/events', $body, $ts);

    return $test->call('POST', '/internal/engine/events', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_ENGINE_TIMESTAMP' => $headers['X-Engine-Timestamp'],
        'HTTP_X_ENGINE_SIGNATURE' => $headers['X-Engine-Signature'],
    ], $body);
}

test('unsigned, wrongly signed and stale callbacks are rejected', function () {
    $this->postJson('/internal/engine/events', ['event' => 'qr', 'number_id' => $this->number->id])->assertUnauthorized();
    engineEvent($this, 'qr', ['qr' => 'x'], secret: 'wrong')->assertUnauthorized();
    engineEvent($this, 'qr', ['qr' => 'x'], ts: time() - 120)->assertUnauthorized();

    expect($this->number->fresh()->status)->toBe('connecting');
});

test('a replayed callback is refused', function () {
    $body = json_encode(['event' => 'qr', 'number_id' => $this->number->id, 'data' => ['qr' => 'Q']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']];

    $this->call('POST', '/internal/engine/events', [], [], [], $server, $body)->assertOk();
    $this->call('POST', '/internal/engine/events', [], [], [], $server, $body)->assertStatus(409);
});

test('qr updates status, is broadcast to the workspace and cached for late viewers', function () {
    engineEvent($this, 'qr', ['qr' => 'QR-DATA', 'expires_in' => 20])->assertOk();

    expect($this->number->fresh()->status)->toBe('qr');
    Event::assertDispatched(NumberUpdated::class, fn ($e) => $e->extra['qr'] === 'QR-DATA'
        && $e->broadcastOn()[0]->name === 'private-workspace.'.$this->workspace->id);
    expect(Cache::get(EngineEventController::linkingKey($this->number->id))['qr'])->toBe('QR-DATA');
});

test('pairing_code is relayed', function () {
    engineEvent($this, 'pairing_code', ['code' => 'ABCD1234'])->assertOk();

    expect($this->number->fresh()->status)->toBe('pairing');
    Event::assertDispatched(NumberUpdated::class, fn ($e) => $e->extra['pairing_code'] === 'ABCD1234');
});

test('connected stores phone and time and clears the cached code', function () {
    engineEvent($this, 'qr', ['qr' => 'Q']);
    engineEvent($this, 'connected', ['phone' => '919876543210', 'name' => 'Shop'])->assertOk();

    expect($this->number->fresh())->status->toBe('connected')->phone->toBe('919876543210')->connected_at->not->toBeNull();
    expect(Cache::has(EngineEventController::linkingKey($this->number->id)))->toBeFalse();
});

test('incoming messages are stored in the number\'s workspace, once', function () {
    $payload = ['wa_message_id' => 'IN-1', 'from' => '919800000001', 'push_name' => 'Ravi', 'type' => 'text', 'body' => 'Price?', 'timestamp' => 1764590000];

    $now = time(); // pinned: two calls straddling a second boundary must not share a timestamp
    engineEvent($this, 'message.incoming', $payload, ts: $now)->assertOk();
    // An engine retry is re-signed (new timestamp), so it is not a replay; the message is still stored once.
    engineEvent($this, 'message.incoming', $payload, ts: $now - 1)->assertOk();

    $msgs = Message::withoutGlobalScopes()->get();
    expect($msgs)->toHaveCount(1)
        ->and($msgs[0])->workspace_id->toBe($this->workspace->id)->direction->toBe('in')->body->toBe('Price?')->remote_phone->toBe('919800000001');
    expect($this->number->fresh()->last_seen_at)->not->toBeNull();
});

test('message status only moves forward', function () {
    $m = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => Message::create([
        'wa_number_id' => $this->number->id, 'direction' => 'out', 'status' => 'sent', 'source' => 'test', 'wa_message_id' => 'OUT-1',
    ]));

    engineEvent($this, 'message.status', ['wa_message_id' => 'OUT-1', 'status' => 'read']);
    engineEvent($this, 'message.status', ['wa_message_id' => 'OUT-1', 'status' => 'delivered']);

    expect($m->fresh())->status->toBe('read')->read_at->not->toBeNull()->delivered_at->not->toBeNull();
});

test('giving up notifies owners and admins, not agents', function () {
    Notification::fake();
    $agent = User::factory()->create();
    $admin = User::factory()->create();
    $this->workspace->users()->attach([$agent->id => ['role' => WorkspaceRole::Agent->value], $admin->id => ['role' => WorkspaceRole::Admin->value]]);
    $this->number->forceFill(['first_linked_at' => now()->subDay()])->save();

    engineEvent($this, 'disconnected', ['will_retry' => true, 'attempt' => 1, 'reason' => 'closed_428'])->assertOk();
    expect($this->number->fresh()->status)->toBe('connecting');
    Notification::assertNothingSent();

    engineEvent($this, 'disconnected', ['will_retry' => false, 'gave_up' => true, 'reason' => 'max_retries'])->assertOk();
    expect($this->number->fresh())->status->toBe('disconnected')->last_error->toBe('max_retries');
    Notification::assertSentTo([$this->owner, $admin], NumberDisconnectedNotification::class);
    Notification::assertNotSentTo($agent, NumberDisconnectedNotification::class);
});

test('an expired QR does not alert anyone; a never-linked number is "Waiting for QR scan", not disconnected', function () {
    Notification::fake();
    engineEvent($this, 'disconnected', ['gave_up' => true, 'reason' => 'qr_timeout'])->assertOk();
    Notification::assertNothingSent();
    expect($this->number->fresh())->status->toBe('waiting_qr')->last_error->toBe('qr_timeout')
        ->and(WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $this->number->id)->count())->toBe(0);

    // Never linked: even a real give-up records no drop and e-mails nobody.
    engineEvent($this, 'disconnected', ['gave_up' => true, 'reason' => 'max_retries'])->assertOk();
    Notification::assertNothingSent();
    expect(WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $this->number->id)->count())->toBe(0);
});

test('logged_out marks the number', function () {
    engineEvent($this, 'logged_out', ['reason' => 'logged_out'])->assertOk();
    expect($this->number->fresh())->status->toBe('logged_out')->connected_at->toBeNull();
});

test('events for deleted or unknown numbers are ignored', function () {
    $this->number->delete();
    engineEvent($this, 'connected', ['phone' => '919876543210'])->assertOk()->assertJson(['ignored' => true]);
    engineEvent($this, 'connected', ['phone' => '1'], numberId: 999999)->assertOk()->assertJson(['ignored' => true]);
});

test('the signature format matches the engine (shared test vector)', function () {
    // Same inputs as engine/test/hmac.test.ts
    expect(Signature::sign('test-secret', 1800000000, 'post', '/numbers', '{}'))
        ->toBe(hash_hmac('sha256', '1800000000.POST./numbers.{}', 'test-secret'));
});

test('the WhatsApp profile photo is stored locally, only from WhatsApp\'s CDN', function () {
    Storage::fake('public');
    Http::fake(['pps.whatsapp.net/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg'])]);

    engineEvent($this, 'connected', ['phone' => '919876543210', 'avatar_url' => 'https://pps.whatsapp.net/v/t61/photo.jpg']);
    $path = $this->number->fresh()->avatar_path;
    expect($path)->toStartWith('avatars/numbers/');
    Storage::disk('public')->assertExists($path);

    // Anything else is ignored (no server-side fetch of arbitrary URLs).
    engineEvent($this, 'connected', ['phone' => '919876543210', 'avatar_url' => 'http://169.254.169.254/latest/meta-data'], ts: time() - 1);
    engineEvent($this, 'connected', ['phone' => '919876543210', 'avatar_url' => 'https://evil.example.com/x.jpg'], ts: time() - 2);
    expect($this->number->fresh()->avatar_path)->toBe($path);
    // Only the one WhatsApp CDN fetch (the engine's own profile refresh aside).
    expect(collect(Http::recorded())->reject(fn ($p) => str_ends_with(parse_url($p[0]->url(), PHP_URL_PATH), '/profile'))->count())->toBe(1);
});
