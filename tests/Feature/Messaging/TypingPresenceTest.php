<?php

use App\Enums\WorkspaceRole;
use App\Events\ChatPresence;
use App\Jobs\SendAutoReply;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Engine\Signature;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\Typing;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Typing / presence (docs/PROGRESS.md 2026-12-05). The engine is faked; nothing is sent.
beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    Http::fake(function (Request $r) {
        $this->calls[] = [parse_url($r->url(), PHP_URL_PATH), $r->data()];

        return Http::response(['wa_message_id' => 'OUT'.Str::random(10), 'ok' => true], 200);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->chat = ($this->ws)(fn () => Inbox::outgoing(app(DirectSender::class)->send($this->number, '919811100001', ['type' => 'text', 'text' => 'Hi'], 'quick_send')));
    $this->calls = [];
    $this->sends = fn () => collect($this->calls)->filter(fn ($c) => str_ends_with($c[0], '/messages'))->values();
    $this->presences = fn () => collect($this->calls)->filter(fn ($c) => str_ends_with($c[0], '/presence'))->map(fn ($c) => $c[1]['state'])->values()->all();
});

test('typing time: 40 ms per character, 0.8–3.5 s, ±20 % jitter, recording for voice notes', function () {
    expect(Typing::ms(['type' => 'text', 'text' => 'Hi'], 0))->toBe(800)                       // short: minimum
        ->and(Typing::ms(['type' => 'text', 'text' => str_repeat('a', 50)], 0))->toBe(2000)    // 50 × 40 ms
        ->and(Typing::ms(['type' => 'text', 'text' => str_repeat('a', 50)], 0.2))->toBe(2400)  // +20 %
        ->and(Typing::ms(['type' => 'text', 'text' => str_repeat('a', 50)], -0.2))->toBe(1600) // −20 %
        ->and(Typing::ms(['type' => 'text', 'text' => str_repeat('a', 50)], 5))->toBe(2400)    // jitter capped at 20 %
        ->and(Typing::ms(['type' => 'text', 'text' => str_repeat('a', 900)], 0.2))->toBe(3500) // long: maximum
        ->and(Typing::ms(['type' => 'image', 'caption' => 'Look'], -0.2))->toBe(800);
    foreach (range(1, 200) as $i) {
        expect(Typing::ms(['type' => 'text', 'text' => str_repeat('x', random_int(0, 200))]))->toBeGreaterThanOrEqual(800)->toBeLessThanOrEqual(3500);
    }
    expect(Typing::state(['type' => 'audio']))->toBe('recording')->and(Typing::state(['type' => 'text']))->toBe('composing');
});

test('automatic replies type first; campaigns, quick sends and agent replies do not; the setting turns it off', function () {
    (new SendAutoReply($this->workspace->id, $this->number->id, '919811100001', OutboundPayload::text('Thanks! We will reply soon.'), 'automation'))->handle(app(CurrentWorkspace::class), app(WhatsAppEngine::class));
    $typing = ($this->sends)()->last()[1]['typing'];
    expect($typing['state'])->toBe('composing')->and($typing['ms'])->toBeGreaterThanOrEqual(800)->toBeLessThanOrEqual(3500);

    // A flow burst: each reply keeps the typing time it was spaced for.
    (new SendAutoReply($this->workspace->id, $this->number->id, '919811100001', ['type' => 'text', 'text' => 'x'], 'flow', ['ms' => 1234, 'state' => 'composing']))->handle(app(CurrentWorkspace::class), app(WhatsAppEngine::class));
    expect(($this->sends)()->last()[1]['typing'])->toBe(['ms' => 1234, 'state' => 'composing']);

    ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919811100001', ['type' => 'text', 'text' => 'Offer'], 'quick_send'));
    expect(($this->sends)()->last()[1])->not->toHaveKey('typing');

    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['typing_auto' => false]]])->save();
    (new SendAutoReply($this->workspace->id, $this->number->id, '919811100001', OutboundPayload::text('Hello'), 'automation'))->handle(app(CurrentWorkspace::class), app(WhatsAppEngine::class));
    expect(($this->sends)()->last()[1])->not->toHaveKey('typing');
});

test('agent typing: at most one update per 4 s, paused only after typing, nothing when switched off', function () {
    $this->actingAs($this->owner);
    $url = '/live-chat/'.$this->chat->id.'/typing';
    $this->postJson($url, ['state' => 'composing'])->assertJson(['sent' => true]);
    $this->postJson($url, ['state' => 'composing'])->assertJson(['sent' => false]);
    $this->travel(5)->seconds();
    $this->postJson($url, ['state' => 'composing'])->assertJson(['sent' => true]);
    $this->postJson($url, ['state' => 'paused'])->assertJson(['sent' => true]);
    $this->postJson($url, ['state' => 'paused'])->assertJson(['sent' => false]); // nothing to stop
    expect(($this->presences)())->toBe(['composing', 'composing', 'paused']);

    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['typing_agents' => false]]])->save();
    $this->travel(5)->seconds();
    $this->postJson($url, ['state' => 'composing'])->assertJson(['sent' => false]);
    expect(($this->presences)())->toHaveCount(3);
});

test('opening a chat: blue ticks only when on; presence subscription; the contact\'s presence shows live', function () {
    Event::fake([ChatPresence::class]);
    $this->chat->forceFill(['unread_count' => 2])->save();
    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->number->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hi', 'wa_message_id' => 'IN9', 'remote_phone' => '919811100001', 'status' => 'received', 'source' => 'incoming']));
    $this->actingAs($this->owner)->postJson('/live-chat/'.$this->chat->id.'/read')->assertOk();
    expect(collect($this->calls)->filter(fn ($c) => str_ends_with($c[0], '/read'))->count())->toBe(1)
        ->and(($this->presences)())->toBe(['subscribe']);

    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['read_receipts' => false]]])->save();
    $this->chat->forceFill(['unread_count' => 1])->save();
    $this->actingAs($this->owner)->postJson('/live-chat/'.$this->chat->id.'/read')->assertOk();
    expect(collect($this->calls)->filter(fn ($c) => str_ends_with($c[0], '/read'))->count())->toBe(1)
        ->and($this->chat->fresh()->unread_count)->toBe(0);

    $body = json_encode(['event' => 'presence', 'number_id' => $this->number->id, 'data' => ['from' => '919811100001', 'state' => 'composing', 'last_seen' => null]]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    Event::assertDispatched(ChatPresence::class, fn ($e) => $e->conversationId === $this->chat->id && $e->presence['state'] === 'composing');
    $this->actingAs($this->owner)->postJson('/live-chat/'.$this->chat->id.'/read')->assertJsonPath('presence.state', 'composing');
});

test('Settings → WhatsApp shows and saves the switches and the interactive mode (owners only)', function () {
    $this->withoutVite();
    $this->actingAs($this->owner)->get('/settings/whatsapp')->assertOk()
        ->assertInertia(fn ($p) => $p->component('settings/whatsapp')->where('settings', ['typing_auto' => true, 'typing_agents' => true, 'read_receipts' => true, 'interactive' => 'text']));
    $this->actingAs($this->owner)->put('/settings/whatsapp', ['typing_auto' => false, 'typing_agents' => true, 'read_receipts' => false, 'interactive' => 'text'])->assertSessionHasNoErrors();
    expect(Typing::enabled($this->workspace->fresh(), 'typing_auto'))->toBeFalse()->and(Typing::enabled($this->workspace->fresh(), 'read_receipts'))->toBeFalse()
        ->and(Typing::enabled($this->workspace->fresh(), 'typing_agents'))->toBeTrue();

    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->put('/settings/whatsapp', ['typing_auto' => true, 'typing_agents' => true, 'read_receipts' => true, 'interactive' => 'auto'])->assertForbidden();
});
