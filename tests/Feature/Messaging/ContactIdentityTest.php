<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Contact identity in Live Chat: WhatsApp name kept apart from the saved name, lazily cached photo,
// business profile + About on chat open, 7-day refresh, workspace isolation. Engine faked; nothing is sent.
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->lookups = [];
    $this->photo = 'https://pps.whatsapp.net/v/t61/abc.jpg?oh=1';
    Http::fake(function (Request $r) {
        if (str_starts_with($r->url(), 'https://pps.whatsapp.net/')) {
            return Http::response('JPEGBYTES', 200, ['Content-Type' => 'image/jpeg']);
        }
        if (str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/contact-info')) {
            $this->lookups[] = $r->data();

            return Http::response(['photo_url' => $this->photo, 'is_business' => $r->data()['business'] ? true : null, 'business' => $r->data()['business'] ? ['category' => 'Bakery', 'website' => 'https://cake.example'] : null, 'about' => $r->data()['about'] ? 'Fresh every day' : null]);
        }

        return Http::response(['ok' => true]);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->event = function (array $data) {
        $body = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
});

test('the WhatsApp name is stored from every incoming message, apart from the saved name', function () {
    ($this->event)(['wa_message_id' => 'I1', 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => 'Hi', 'type' => 'text']);
    $contact = ($this->ws)(fn () => Contact::where('phone', '919811122233')->first());
    $contact->update(['name' => 'Ravi Kumar (Supplier)']);
    ($this->event)(['wa_message_id' => 'I2', 'from' => '919811122233', 'push_name' => 'Ravi K 🌟', 'body' => 'Hello', 'type' => 'text']);

    $contact->refresh();
    expect($contact->name)->toBe('Ravi Kumar (Supplier)')->and($contact->wa_name)->toBe('Ravi K 🌟')->and($contact->wa_name_updated_at)->not->toBeNull();
    $c = ($this->ws)(fn () => Conversation::first());
    $this->actingAs($this->owner)->get('/live-chat')->assertInertia(fn (Assert $p) => $p
        ->where('conversations.data.0.saved_name', 'Ravi Kumar (Supplier)')->where('conversations.data.0.wa_name', 'Ravi K 🌟')->where('conversations.data.0.photo', null));
    expect($c)->not->toBeNull();
});

test('photos are looked up only for chats shown, cached locally, served to the workspace only, refreshed after 7 days', function () {
    ($this->event)(['wa_message_id' => 'I1', 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => 'Hi', 'type' => 'text']);
    // An imported contact without a chat is never looked up.
    ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Imported']));
    $c = ($this->ws)(fn () => Conversation::first());
    expect($this->lookups)->toBe([]);

    $r = $this->actingAs($this->owner)->postJson('/live-chat/identity', ['ids' => [$c->id]])->assertOk();
    expect($this->lookups)->toHaveCount(1)->and($this->lookups[0])->toMatchArray(['phone' => '919811122233', 'photo' => true, 'business' => false]);
    $contact = ($this->ws)(fn () => Contact::where('phone', '919811122233')->first());
    Storage::disk('local')->assertExists($contact->wa_photo_path);

    // Again: cached, no new lookup.
    $r = $this->actingAs($this->owner)->postJson('/live-chat/identity', ['ids' => [$c->id]])->assertOk()->assertJsonPath('queued', 0);
    $url = $r->json('chats.0.photo');
    expect($this->lookups)->toHaveCount(1)->and($url)->toContain('/live-chat/contacts/'.$contact->id.'/photo');
    $this->actingAs($this->owner)->get($url)->assertOk();

    // Another workspace cannot read it.
    $other = User::factory()->withWorkspace('Other Co')->create();
    $this->actingAs($other)->get($url)->assertNotFound();

    // After 7 days: looked up again; photo hidden now -> back to initials.
    $contact->forceFill(['wa_photo_checked_at' => now()->subDays(8)])->saveQuietly();
    $this->photo = null;
    $this->actingAs($this->owner)->postJson('/live-chat/identity', ['ids' => [$c->id]])->assertOk();
    expect($this->lookups)->toHaveCount(2)->and($contact->fresh()->wa_photo_path)->toBeNull();
});

test('opening a chat fetches business profile and About once; the panel shows the identity card', function () {
    ($this->event)(['wa_message_id' => 'I1', 'from' => '919811122233', 'push_name' => 'Cake Shop', 'body' => 'Hi', 'type' => 'text']);
    $c = ($this->ws)(fn () => Conversation::first());

    $this->actingAs($this->owner)->get('/live-chat?c='.$c->id)->assertOk();
    expect(collect($this->lookups)->where('business', true))->toHaveCount(1);

    $this->actingAs($this->owner)->get('/live-chat?c='.$c->id)->assertInertia(fn (Assert $p) => $p
        ->where('active.business', true)
        ->where('active.contact.wa_about', 'Fresh every day')
        ->where('active.contact.wa_business_info.category', 'Bakery')
        ->where('active.contact.first_messaged_at', fn ($v) => is_string($v)));
    expect(collect($this->lookups)->where('business', true))->toHaveCount(1); // 7-day cache
});

test('no lookups through a disconnected number', function () {
    ($this->event)(['wa_message_id' => 'I1', 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => 'Hi', 'type' => 'text']);
    $this->number->forceFill(['status' => 'disconnected'])->save();
    $c = ($this->ws)(fn () => Conversation::first());
    $this->actingAs($this->owner)->postJson('/live-chat/identity', ['ids' => [$c->id]])->assertOk()->assertJsonPath('queued', 0);
    expect($this->lookups)->toBe([]);
});

test('an auto-created contact shows the number in bold and "~ WhatsApp name"; once saved, the saved name is bold', function () {
    ($this->event)(['wa_message_id' => 'I1', 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => 'Hi', 'type' => 'text']);
    $contact = ($this->ws)(fn () => Contact::where('phone', '919811122233')->first());
    expect($contact->name)->toBe('Ravi')->and($contact->name_from_wa)->toBeTrue();
    $this->actingAs($this->owner)->get('/live-chat')->assertInertia(fn (Assert $p) => $p
        ->where('conversations.data.0.saved_name', null)->where('conversations.data.0.wa_name', 'Ravi'));

    // A user saves a name: it sticks, later WhatsApp names never overwrite it.
    ($this->ws)(fn () => $contact->fresh()->update(['name' => 'Ravi Supplier']));
    ($this->event)(['wa_message_id' => 'I2', 'from' => '919811122233', 'push_name' => 'Ravi K', 'body' => 'Hello', 'type' => 'text']);
    expect($contact->fresh())->name->toBe('Ravi Supplier')->name_from_wa->toBeFalse()->wa_name->toBe('Ravi K');
    $this->actingAs($this->owner)->get('/live-chat')->assertInertia(fn (Assert $p) => $p
        ->where('conversations.data.0.saved_name', 'Ravi Supplier')->where('conversations.data.0.wa_name', 'Ravi K'));
});
