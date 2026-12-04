<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\DirectSender;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Every outgoing message lands in the sending number's Live Chat (docs/PROGRESS.md, 2026-12-04). No real sends: the engine is faked.
beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->sent = 0;
    Http::fake(function () {
        $this->sent++;

        return Http::response(['wa_message_id' => 'OUT'.$this->sent, 'ok' => true], 200);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919152346237']));
    $this->event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
});

test('a first message to a new number creates the contact and an open, unassigned chat with no SLA clock', function () {
    $m = ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919693083425', ['type' => 'text', 'text' => '🎁 *Limited-time offer*'], 'followup'));

    $c = Conversation::withoutGlobalScopes()->where('phone', '919693083425')->sole();
    $contact = Contact::withoutGlobalScopes()->where('phone', '919693083425')->sole();
    expect($c)->workspace_id->toBe($this->workspace->id)->wa_number_id->toBe($this->number->id)->status->toBe('open')->assigned_to->toBeNull()
        ->contact_id->toBe($contact->id)->unread_count->toBe(0)->last_direction->toBe('out')->opened_at->toBeNull()->awaiting_since->toBeNull()
        ->last_message_preview->toBe('🎁 *Limited-time offer*')
        ->and($c->sla())->toBeNull()
        ->and($m->fresh()->contact_id)->toBe($contact->id);

    // A second message reuses the chat and contact: no duplicates.
    ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919693083425', ['type' => 'text', 'text' => 'Second'], 'quick_send'));
    expect(Conversation::withoutGlobalScopes()->where('phone', '919693083425')->count())->toBe(1)
        ->and(Contact::withoutGlobalScopes()->where('phone', '919693083425')->count())->toBe(1);

    // It shows in Live Chat (Open, anyone) with the message in the thread.
    $this->actingAs($this->owner)->get('/live-chat?status=open')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('conversations.data.0.phone', '919693083425'));
    $this->actingAs($this->owner)->getJson('/live-chat/'.$c->id.'/messages')->assertOk()->assertJsonPath('data.0.body', '🎁 *Limited-time offer*')->assertJsonPath('data.0.source', 'followup');

    // The customer replies: the open period and SLA clocks start now.
    ($this->event)('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919693083425', 'push_name' => 'Adarsh', 'body' => 'Interested', 'type' => 'text']);
    expect($c->fresh())->opened_at->not->toBeNull()->awaiting_since->not->toBeNull()->unread_count->toBe(1)
        ->and($c->fresh()->sla())->not->toBeNull();
});

test('the number test message and platform notices land in the chat; an existing chat keeps its status and assignee', function () {
    $this->actingAs($this->owner)->post('/numbers/'.$this->number->id.'/test-message', ['to' => '+91 90490 09901', 'text' => 'Test from MsgCRM'])->assertSessionHasNoErrors();
    expect(Conversation::withoutGlobalScopes()->where('phone', '919049009901')->value('last_message_preview'))->toBe('Test from MsgCRM');

    // Billing notice / notification sent straight through the engine.
    $m = Inbox::record($this->number, '919811100002', ['type' => 'text', 'text' => 'Your plan renews in 3 days'], 'WAID1', 'billing');
    expect($m)->workspace_id->toBe($this->workspace->id)->source->toBe('billing')
        ->and(Conversation::withoutGlobalScopes()->where('phone', '919811100002')->exists())->toBeTrue();

    $c = Conversation::withoutGlobalScopes()->where('phone', '919049009901')->sole();
    $c->forceFill(['status' => 'resolved', 'assigned_to' => $this->owner->id])->save();
    ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919049009901', ['type' => 'text', 'text' => 'Follow-up'], 'followup'));
    expect($c->fresh())->status->toBe('resolved')->assigned_to->toBe($this->owner->id)->last_message_preview->toBe('Follow-up');
});

test('warm-up, groups and the platform\'s own numbers never become chats; a deleted contact is not brought back', function () {
    $other = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '918238943800']));
    ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '918238943800', ['type' => 'text', 'text' => 'hello twin'], 'test'));
    ($this->ws)(fn () => Inbox::outgoing(Message::create(['wa_number_id' => $this->number->id, 'direction' => 'out', 'type' => 'text', 'body' => '[warm-up]', 'remote_phone' => '919000000002', 'status' => 'sent', 'source' => 'warmup'])));
    ($this->ws)(fn () => Inbox::outgoing(Message::create(['wa_number_id' => $this->number->id, 'direction' => 'out', 'type' => 'text', 'body' => 'group', 'remote_phone' => '120363000000000000@g.us', 'status' => 'sent', 'source' => 'group'])));
    expect(Conversation::withoutGlobalScopes()->count())->toBe(0)->and($other)->not->toBeNull();

    $gone = ($this->ws)(fn () => Contact::create(['phone' => '919811100003', 'name' => 'Gone']));
    $gone->delete();
    ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919811100003', ['type' => 'text', 'text' => 'Hi'], 'api'));
    expect(Conversation::withoutGlobalScopes()->where('phone', '919811100003')->value('contact_id'))->toBeNull()
        ->and(Contact::withoutGlobalScopes()->where('phone', '919811100003')->whereNull('deleted_at')->exists())->toBeFalse()
        ->and(Contact::withoutGlobalScopes()->where('phone', '919811100003')->count())->toBe(1);
});

test('backfill gives earlier outgoing messages their contact and chat, once', function () {
    $known = ($this->ws)(fn () => Contact::create(['phone' => '919049009901', 'name' => 'Rajesh Khairnar']));
    $mk = fn (string $phone, string $body, ?int $contact, string $at) => ($this->ws)(fn () => Message::create(['wa_number_id' => $this->number->id, 'contact_id' => $contact,
        'direction' => 'out', 'type' => 'text', 'body' => $body, 'remote_phone' => $phone, 'status' => 'delivered', 'source' => 'followup', 'created_at' => $at]));
    $a = $mk('919049009901', 'Offer 1', $known->id, '2026-12-04 15:54:54');
    $b = $mk('919049009901', 'Offer 2', $known->id, '2026-12-04 15:58:38');
    $c = $mk('919693083425', 'Offer', null, '2026-12-04 15:57:06');
    $mk('919000000002', '[warm-up]', null, '2026-12-04 15:00:00')->forceFill(['source' => 'warmup'])->save();

    expect(Inbox::backfillOutgoing())->toBe(['conversations' => 2, 'linked' => 0]);
    $chat = Conversation::withoutGlobalScopes()->where('phone', '919049009901')->sole();
    expect($chat)->contact_id->toBe($known->id)->last_message_preview->toBe('Offer 2')->status->toBe('open')->name->toBe('Rajesh Khairnar')
        ->and($c->fresh()->contact_id)->not->toBeNull()
        ->and(Conversation::withoutGlobalScopes()->where('phone', '919000000002')->exists())->toBeFalse();

    expect(Inbox::backfillOutgoing())->toBe(['conversations' => 0, 'linked' => 0])
        ->and(Conversation::withoutGlobalScopes()->count())->toBe(2)
        ->and(Contact::withoutGlobalScopes()->where('phone', '919693083425')->count())->toBe(1)
        ->and([$a->fresh()->contact_id, $b->fresh()->contact_id])->toBe([$known->id, $known->id]);
});

test('menu replies and menus show their content; older empty ones show a readable label everywhere', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'L1', 'from' => '919811100004', 'type' => 'listResponse', 'body' => 'Pricing (plans_1)']);
    ($this->event)('message.incoming', ['wa_message_id' => 'L2', 'from' => '919811100004', 'type' => 'list', 'body' => null]);
    $c = Conversation::withoutGlobalScopes()->sole();
    $reply = Message::withoutGlobalScopes()->where('wa_message_id', 'L1')->sole();
    $old = Message::withoutGlobalScopes()->where('wa_message_id', 'L2')->sole();
    expect($reply->label())->toBe('Pricing (plans_1)')->and($old->label())->toBe('List menu (content not saved)')
        ->and($c->last_message_preview)->toBe('📋 List menu (content not saved)')
        ->and(Inbox::messageCard($old)['label'])->toBe('List menu (content not saved)')
        ->and(Inbox::messageCard($reply)['label'])->toBeNull();

    $this->actingAs($this->owner)->get('/numbers/'.$this->number->id)->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('recent.0.body', 'List menu (content not saved)')->where('recent.1.body', 'Pricing (plans_1)'));
    $this->actingAs($this->owner)->get('/contacts/'.$c->contact_id)->assertOk()
        ->assertInertia(fn (Assert $p) => $p->has('timeline', fn (Assert $t) => $t->etc()));
});

test('messages delivered late are stored; auto-replies only answer fresh ones', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'OLD', 'from' => '919811100005', 'type' => 'text', 'body' => 'sent during reconnect', 'offline' => true, 'timestamp' => now()->subHours(3)->getTimestamp()]);
    ($this->event)('message.incoming', ['wa_message_id' => 'OLD', 'from' => '919811100005', 'type' => 'text', 'push_name' => 'Retry', 'body' => 'sent during reconnect', 'offline' => true, 'timestamp' => now()->subHours(3)->getTimestamp()]);
    expect(Message::withoutGlobalScopes()->where('wa_message_id', 'OLD')->count())->toBe(1)
        ->and(Conversation::withoutGlobalScopes()->where('phone', '919811100005')->value('unread_count'))->toBe(1);
});
