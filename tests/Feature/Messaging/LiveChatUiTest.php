<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Live Chat (chat-app look): pin / mute, reactions both ways, star, delete for me, forward, location / contact
// cards, voice notes, list ticks. Engine faked; nothing is sent.
beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    Http::fake(function (Request $r) {
        $this->calls[] = $r->data();

        return Http::response(['wa_message_id' => 'W'.Str::random(10)], 202);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919152346237']));
    $this->chatWith = fn (string $phone) => ($this->ws)(fn () => Inbox::outgoing(app(DirectSender::class)->send($this->number, $phone, ['type' => 'text', 'text' => 'Hi'], 'quick_send')));
    $this->chat = ($this->chatWith)('919811100001');
    $this->first = fn (Conversation $c) => Message::withoutGlobalScopes()->where('remote_phone', $c->phone)->latest('id')->first();
    $this->event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
});

test('pinned chats sit on top of the list; the list shows ticks for our last message; mute and unmute', function () {
    $other = ($this->chatWith)('919811100002');
    $this->travel(1)->minutes();
    ($this->chatWith)('919811100003');
    $this->actingAs($this->owner)->patch('/live-chat/'.$other->id, ['pinned' => true])->assertRedirect();
    $this->actingAs($this->owner)->patch('/live-chat/'.$this->chat->id, ['muted' => '8h'])->assertRedirect();

    $this->withoutVite()->actingAs($this->owner)->get('/live-chat')->assertInertia(fn ($p) => $p
        ->where('pinned.0.id', $other->id)->where('pinned.0.pinned', true)
        ->where('conversations.data', fn ($rows) => collect($rows)->pluck('id')->doesntContain($other->id) && collect($rows)->firstWhere('id', $this->chat->id)['muted'] === true
            && collect($rows)->every(fn ($r) => $r['last_status'] === 'sent')));
    expect($this->chat->fresh()->muted_until->between(now()->addHours(7), now()->addHours(9)))->toBeTrue();
    $this->actingAs($this->owner)->patch('/live-chat/'.$this->chat->id, ['muted' => null])->assertRedirect();
    expect($this->chat->fresh()->muted_until)->toBeNull();
    $this->actingAs($this->owner)->patch('/live-chat/'.$this->chat->id, ['muted' => 'forever'])->assertSessionHasErrors('muted');
});

test('react: sent to WhatsApp on that message, shown on it; their reactions arrive on our message', function () {
    $m = ($this->first)($this->chat);
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/react", ['emoji' => '👍'])->assertOk()->assertJsonPath('message.reactions.me', '👍');
    expect(collect($this->calls)->last())->toMatchArray(['type' => 'reaction', 'reaction' => ['id' => $m->wa_message_id, 'from_me' => true, 'emoji' => '👍']]);
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/react", ['emoji' => ''])->assertOk()->assertJsonPath('message.reactions', null);

    ($this->event)('message.reaction', ['from' => '919811100001', 'wa_message_id' => $m->wa_message_id, 'emoji' => '❤️']);
    expect($m->fresh()->reactions)->toBe(['them' => '❤️']);
    // Someone else cannot react on this chat's message; an empty emoji removes theirs.
    ($this->event)('message.reaction', ['from' => '919800000000', 'wa_message_id' => $m->wa_message_id, 'emoji' => '😡']);
    expect($m->fresh()->reactions)->toBe(['them' => '❤️']);
    ($this->event)('message.reaction', ['from' => '919811100001', 'wa_message_id' => $m->wa_message_id, 'emoji' => '', 'n' => 2]);
    expect($m->fresh()->reactions)->toBeNull();

    // Another chat's message cannot be used through this chat.
    $other = ($this->chatWith)('919811100002');
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/".($this->first)($other)->id.'/react', ['emoji' => '👍'])->assertNotFound();
});

test('star and "delete for me": hidden from Live Chat only, audited', function () {
    $m = ($this->first)($this->chat);
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/star")->assertOk()->assertJsonPath('message.starred', true);
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/hide")->assertOk();
    expect($m->fresh()->hidden_at)->not->toBeNull();
    $this->withoutVite()->actingAs($this->owner)->get('/live-chat?c='.$this->chat->id)->assertInertia(fn ($p) => $p->has('active.messages', 0));
    $this->actingAs($this->owner)->getJson("/live-chat/{$this->chat->id}/messages")->assertJsonCount(0, 'data');
});

test('forward to up to 5 chats; opted-out chats are skipped', function () {
    $m = ($this->first)($this->chat);
    $a = ($this->chatWith)('919811100002');
    $b = ($this->chatWith)('919811100003');
    $b->contact->forceFill(['opted_out_at' => now()])->save();
    $before = count($this->calls);
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/forward", ['to' => [$a->id, $b->id]])->assertOk()->assertJsonPath('sent', 1)->assertJsonCount(1, 'errors');
    expect(count($this->calls) - $before)->toBe(1)->and(collect($this->calls)->last()['to'] ?? collect($this->calls)->last()['phone'] ?? null)->not->toBe('919811100003');
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages/{$m->id}/forward", ['to' => range(1, 6)])->assertUnprocessable();
});

test('send a location pin and a contact card; they keep their details for the cards', function () {
    $url = "/live-chat/{$this->chat->id}/messages";
    $this->actingAs($this->owner)->postJson($url, ['location' => ['lat' => 19.076, 'lng' => 72.8777, 'name' => 'Shop', 'address' => 'MG Road']])->assertOk()
        ->assertJsonPath('message.type', 'location')->assertJsonPath('message.meta.name', 'Shop');
    expect(collect($this->calls)->last()['location'])->toMatchArray(['lat' => 19.076, 'lng' => 72.8777]);
    $this->actingAs($this->owner)->postJson($url, ['contact_card' => ['name' => 'Ravi', 'phone' => '+91 98765 43210']])->assertOk()->assertJsonPath('message.meta.phone', '919876543210');
    $this->actingAs($this->owner)->postJson($url, ['location' => ['lat' => 120, 'lng' => 0]])->assertUnprocessable();

    ($this->event)('message.incoming', ['wa_message_id' => 'LOC1', 'from' => '919811100001', 'type' => 'location', 'body' => '📍 Cafe', 'meta' => ['lat' => 12.9, 'lng' => 77.6, 'name' => 'Cafe']]);
    expect(Message::withoutGlobalScopes()->where('wa_message_id', 'LOC1')->first()->meta['name'])->toBe('Cafe');
});

test('a recorded Ogg/Opus clip goes as a voice note; other audio as a file', function () {
    $ogg = ['type' => 'audio', 'media' => ['url' => 'x', 'mime' => 'audio/ogg']];
    expect(OutboundPayload::voice($ogg, true)['ptt'])->toBeTrue()
        ->and(OutboundPayload::voice(['type' => 'audio', 'media' => ['url' => 'x', 'mime' => 'audio/mp4']], true))->not->toHaveKey('ptt')
        ->and(OutboundPayload::voice($ogg, false))->not->toHaveKey('ptt')
        ->and(OutboundPayload::voice(['type' => 'image', 'media' => ['mime' => 'image/png']], true))->not->toHaveKey('ptt');
});
