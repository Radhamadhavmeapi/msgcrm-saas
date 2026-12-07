<?php

use App\Enums\WorkspaceRole;
use App\Events\NumberUpdated;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Engine\Signature;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\SendRefused;
use App\Support\Numbers\NumberInsights;
use App\Support\Numbers\NumberProfile;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Detail Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create([
        'workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000001', 'connected_at' => now()->subDays(10), 'hourly_cap' => 10, 'daily_cap' => 50,
    ]));
    Event::fake([NumberUpdated::class]);
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'W1', 'name' => 'Shop', 'about' => 'Open 9-9', 'business' => true, 'category' => 'Retail'], 200)]);
});

function signedEngineEvent($test, string $event, array $data = [])
{
    $body = json_encode(['event' => $event, 'number_id' => $test->number->id, 'data' => $data]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

    return $test->call('POST', '/internal/engine/events', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature'],
    ], $body);
}

function numWs($test, callable $fn)
{
    return app(CurrentWorkspace::class)->runAs($test->workspace, $fn);
}

test('engine callbacks record connection events, collapsing repeated reconnect attempts', function () {
    // Before the first link nothing is recorded (it never worked, so it cannot "drop").
    signedEngineEvent($this, 'disconnected', ['will_retry' => true, 'attempt' => 1, 'reason' => 'closed_408'])->assertOk();
    signedEngineEvent($this, 'connected', ['phone' => '919000000001', 'name' => 'Shop'])->assertOk();
    signedEngineEvent($this, 'disconnected', ['will_retry' => true, 'attempt' => 1, 'reason' => 'connection_lost'])->assertOk();
    signedEngineEvent($this, 'disconnected', ['will_retry' => true, 'attempt' => 2, 'reason' => 'connection_lost'])->assertOk();
    signedEngineEvent($this, 'connected', ['phone' => '919000000001'])->assertOk();
    signedEngineEvent($this, 'disconnected', ['gave_up' => true, 'reason' => 'max_retries'])->assertOk();

    $types = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $this->number->id)->orderBy('id')->pluck('type')->all();
    expect($types)->toBe(['connected', 'reconnecting', 'connected', 'disconnected']);
    expect($this->number->fresh()->first_linked_at)->not->toBeNull();
});

test('uptime comes only from recorded events', function () {
    $n = $this->number;
    numWs($this, function () use ($n) {
        WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'connected', 'created_at' => now()->subDays(3)]);
        WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'disconnected', 'reason' => 'max_retries', 'created_at' => now()->subHours(12)]);
        WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'connected', 'created_at' => now()->subHours(6)]);
    });

    $i = numWs($this, fn () => new NumberInsights($n->fresh()));
    $day = numWs($this, fn () => $i->uptime(now()->subDay()));
    $week = numWs($this, fn () => $i->uptime(now()->subDays(7)));

    // 24h: up 12h, down 6h, up 6h = 75%.
    expect($day['pct'])->toEqualWithDelta(75.0, 0.2)->and($day['partial'])->toBeFalse();
    // 7d: knowledge starts 3 days ago (first event), down 6h of 72h.
    expect($week['partial'])->toBeTrue()->and($week['pct'])->toEqualWithDelta(91.7, 0.2);
});

test('no events and not connected = no uptime (null, not a made-up number)', function () {
    $this->number->forceFill(['status' => 'disconnected', 'connected_at' => null])->save();
    $u = numWs($this, fn () => (new NumberInsights($this->number->fresh()))->uptime(now()->subDay()));
    expect($u)->toBeNull();
});

test('detail page shows insights from real data', function () {
    $n = $this->number;
    numWs($this, function () use ($n) {
        Message::create(['wa_number_id' => $n->id, 'direction' => 'out', 'type' => 'text', 'body' => 'a', 'remote_phone' => '919111111111', 'status' => 'read', 'source' => 'campaign']);
        Message::create(['wa_number_id' => $n->id, 'direction' => 'out', 'type' => 'text', 'body' => 'b', 'remote_phone' => '919111111112', 'status' => 'failed', 'source' => 'campaign']);
        Message::create(['wa_number_id' => $n->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hi', 'remote_phone' => '919111111111', 'status' => 'received', 'source' => 'incoming']);
        Message::create(['wa_number_id' => $n->id, 'direction' => 'out', 'type' => 'text', 'body' => '[warm-up]', 'remote_phone' => '919000000002', 'status' => 'sent', 'source' => 'warmup']);
    });

    $this->actingAs($this->owner)->get("/numbers/{$n->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('numbers/show')
        ->where('insights.daily.6.sent', 2)       // warm-up left out
        ->where('insights.daily.6.failed', 1)
        ->where('insights.daily.6.read_pct', 100) // 1 read of 1 not failed
        ->where('insights.daily.6.replies', 1)
        ->where('insights.capacity.hour.used', 3)  // caps count every outgoing message
        ->where('insights.capacity.hour.cap', 10)
        ->has('insights.health.factors', 4)
        ->missing('logs'));
});

test('profile is read from the engine and stored, never shown as fake', function () {
    expect(NumberProfile::stale($this->number))->toBeTrue();
    NumberProfile::refresh($this->number, app(WhatsAppEngine::class));

    $p = $this->number->fresh()->wa_profile;
    expect($p['name'])->toBe('Shop')->and($p['about'])->toBe('Open 9-9')->and($p['business'])->toBeTrue()->and($p['category'])->toBe('Retail');
    expect(NumberProfile::stale($this->number->fresh()))->toBeFalse();
});

test('pause sending: owner only, audited, recorded, and enforced on automated sends', function () {
    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent, ['role' => WorkspaceRole::Agent->value]);
    $this->actingAs($agent)->post("/numbers/{$this->number->id}/pause", ['paused' => true])->assertForbidden();

    $this->actingAs($this->owner)->post("/numbers/{$this->number->id}/pause", ['paused' => true])->assertRedirect();
    $n = $this->number->fresh();
    expect($n->sendingPaused())->toBeTrue();
    expect(AuditLog::where('action', 'number.sending_paused')->exists())->toBeTrue();
    expect(WaNumberEvent::withoutGlobalScopes()->where('type', 'paused')->exists())->toBeTrue();

    // Automated: refused with 409 (campaigns treat it as "number unavailable" and fail over).
    expect(fn () => app(WhatsAppEngine::class)->send($n, '919111111111', ['type' => 'text', 'text' => 'x']))
        ->toThrow(fn (EngineException $e) => expect($e->getCode())->toBe(409));
    expect(fn () => numWs($this, fn () => app(DirectSender::class)->send($n, '919111111111', ['type' => 'text', 'text' => 'x'], 'api')))
        ->toThrow(SendRefused::class);
    Http::assertNothingSent();

    // A person replying in Live Chat still goes out.
    app(WhatsAppEngine::class)->send($n, '919111111111', ['type' => 'text', 'text' => 'x'], human: true);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/numbers/{$n->id}/messages"));

    $this->actingAs($this->owner)->post("/numbers/{$this->number->id}/pause", ['paused' => false]);
    expect($this->number->fresh()->sendingPaused())->toBeFalse();
});

test('another workspace cannot see or pause the number', function () {
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/numbers/{$this->number->id}")->assertNotFound();
    $this->actingAs($other)->post("/numbers/{$this->number->id}/pause", ['paused' => true])->assertNotFound();
    expect($this->number->fresh()->sendingPaused())->toBeFalse();
});

test('risk signals come from real counts', function () {
    $n = $this->number;
    numWs($this, function () use ($n) {
        for ($i = 0; $i < 3; $i++) {
            WaNumberEvent::create(['wa_number_id' => $n->id, 'type' => 'disconnected', 'reason' => 'max_retries', 'created_at' => now()->subDays($i + 1)]);
        }
    });
    $risks = numWs($this, fn () => (new NumberInsights($n->fresh()))->risks());
    expect(collect($risks)->pluck('key')->all())->toContain('disconnects')->not->toContain('volume_spike');
});

test('numbers list cards carry uptime and weekly drops', function () {
    $this->actingAs($this->owner)->get('/numbers')->assertInertia(fn (Assert $p) => $p
        ->where('numbers.0.uptime_7d', 100)
        ->where('numbers.0.disconnects_week', 0)
        ->where('numbers.0.sending_paused', false));
});
