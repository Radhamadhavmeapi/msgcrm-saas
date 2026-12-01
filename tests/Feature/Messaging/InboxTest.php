<?php

use App\Enums\WorkspaceRole;
use App\Models\ChatLabel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Media;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create(['name' => 'Agent A']);
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->agent->switchWorkspace($this->workspace);
    $this->calls = [];
    Http::fake(function (Request $r) {
        $this->calls[] = [parse_url($r->url(), PHP_URL_PATH), $r->data()];

        return Http::response(['wa_message_id' => 'OUT'.count($this->calls), 'ok' => true], 200);
    });
    $this->number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
});

test('incoming messages open a conversation with unread count; media arrives after', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => 'Hi, price?', 'type' => 'text']);
    ($this->event)('message.incoming', ['wa_message_id' => 'IN2', 'from' => '919811122233', 'body' => 'Photo', 'type' => 'image']);

    $c = Conversation::withoutGlobalScopes()->first();
    expect($c)->unread_count->toBe(2)->status->toBe('open')->name->toBe('Ravi')->last_message_preview->toBe('📷 Photo')->awaiting_since->not->toBeNull();

    $img = imagecreatetruecolor(40, 40);
    ob_start();
    imagepng($img);
    $png = base64_encode((string) ob_get_clean());
    ($this->event)('message.media', ['wa_message_id' => 'IN2', 'mime' => 'image/png', 'data' => $png]);
    $media = Media::withoutGlobalScopes()->first();
    expect($media)->kind->toBe('image')->thumb_path->not->toBeNull()
        ->and(Message::withoutGlobalScopes()->where('wa_message_id', 'IN2')->value('media_id'))->toBe($media->id);
});

test('agents reply (quoted), claim the chat, record response time; read sends blue ticks', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919811122233', 'body' => 'Hello', 'type' => 'text']);
    $c = Conversation::withoutGlobalScopes()->first();
    $in = Message::withoutGlobalScopes()->first();
    $this->travel(90)->seconds();

    $this->actingAs($this->agent)->postJson("/live-chat/{$c->id}/read")->assertOk();
    expect($this->calls[0])->toBe(["/numbers/{$this->number->id}/read", ['to' => '919811122233', 'ids' => ['IN1']]]);

    $this->actingAs($this->agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Hi {{first_name|there}}!', 'reply_to' => $in->id])
        ->assertOk()->assertJsonPath('message.body', 'Hi there!');
    $send = collect($this->calls)->first(fn ($x) => str_ends_with($x[0], '/messages'))[1];
    expect($send)->toMatchArray(['to' => '919811122233', 'type' => 'text', 'text' => 'Hi there!'])->and($send['quote'])->toMatchArray(['id' => 'IN1', 'from_me' => false]);

    $out = Message::withoutGlobalScopes()->where('direction', 'out')->first();
    expect($out)->sent_by->toBe($this->agent->id)->reply_to_message_id->toBe($in->id)->response_seconds->toBeGreaterThanOrEqual(90);
    expect($c->fresh())->assigned_to->toBe($this->agent->id)->awaiting_since->toBeNull()->unread_count->toBe(0);
});

test('replies to opted-out contacts and from disconnected numbers are blocked', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919811122233', 'body' => 'STOP', 'type' => 'text']);
    $c = Conversation::withoutGlobalScopes()->first();
    $this->actingAs($this->agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Sure?'])->assertUnprocessable();

    Contact::withoutGlobalScopes()->update(['opted_out_at' => null]);
    $this->number->forceFill(['status' => 'disconnected'])->save();
    $this->actingAs($this->agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Hello'])->assertUnprocessable();
    expect(collect($this->calls)->filter(fn ($x) => str_ends_with($x[0], '/messages')))->toBeEmpty();
});

test('assign, label, note, resolve and reopen; filters work; workspaces are isolated', function () {
    ($this->event)('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919811122233', 'body' => 'Hi', 'type' => 'text']);
    $c = Conversation::withoutGlobalScopes()->first();
    $this->actingAs($this->owner)->post('/live-chat/labels', ['name' => 'Order issue', 'color' => '#ff0000'])->assertSessionHasNoErrors();
    $this->actingAs($this->agent)->post('/live-chat/labels', ['name' => 'X', 'color' => '#ff0000'])->assertForbidden();
    $label = ChatLabel::withoutGlobalScopes()->first();

    $this->actingAs($this->agent)->patch("/live-chat/{$c->id}", ['assigned_to' => $this->agent->id, 'labels' => [$label->id]]);
    $this->actingAs($this->agent)->post("/live-chat/{$c->id}/notes", ['body' => 'VIP customer']);
    $this->actingAs($this->agent)->get('/live-chat?view=mine&c='.$c->id)->assertInertia(fn (Assert $p) => $p->component('inbox/index')
        ->has('conversations.data', 1)->where('active.labels.0.name', 'Order issue')->has('active.notes', 1)->where('counts.mine', 1));
    $this->actingAs($this->agent)->get('/live-chat?label='.$label->id)->assertInertia(fn (Assert $p) => $p->has('conversations.data', 1));
    $this->actingAs($this->owner)->get('/live-chat?view=unassigned')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 0));

    $this->actingAs($this->agent)->patch("/live-chat/{$c->id}", ['status' => 'resolved']);
    expect($c->fresh())->status->toBe('resolved')->resolved_by->toBe($this->agent->id);
    ($this->event)('message.incoming', ['wa_message_id' => 'IN2', 'from' => '919811122233', 'body' => 'One more thing', 'type' => 'text']);
    expect($c->fresh()->status)->toBe('open'); // a new message reopens it

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get('/live-chat?c='.$c->id)->assertInertia(fn (Assert $p) => $p->where('active', null)->has('conversations.data', 0));
    $this->actingAs($other)->postJson("/live-chat/{$c->id}/messages", ['text' => 'x'])->assertNotFound();
    $this->actingAs($other)->patch("/live-chat/{$c->id}", ['status' => 'resolved'])->assertNotFound();
});

test('quick replies, stats page and starting a chat from a contact', function () {
    $this->actingAs($this->owner)->post('/live-chat/quick-replies', ['shortcut' => 'price', 'title' => 'Price', 'body' => 'Our prices…'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/live-chat/quick-replies', ['shortcut' => 'Bad Shortcut', 'title' => 'x', 'body' => 'x'])->assertSessionHasErrors('shortcut');
    $this->actingAs($this->agent)->get('/live-chat')->assertInertia(fn (Assert $p) => $p->has('quickReplies', 1));
    $this->actingAs($this->agent)->get('/live-chat/stats')->assertInertia(fn (Assert $p) => $p->component('inbox/stats')->has('agents', 2));

    $contact = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha']));
    $this->actingAs($this->agent)->post("/live-chat/start/{$contact->id}")->assertRedirect();
    expect(Conversation::withoutGlobalScopes()->where('phone', '919800000001')->value('contact_id'))->toBe($contact->id);
});
