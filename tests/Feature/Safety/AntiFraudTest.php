<?php

use App\Models\Contact;
use App\Models\ContactIdentityChange;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Safety\Safety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

// Anti-fraud hints (Settings → Safety): risky-message banner, name-change history, confirm before sending payment/OTP
// details, suspicious number, name mismatch. Engine faked; nothing is sent.
beforeEach(function () {
    $this->withoutVite();
    $this->sent = 0;
    Http::fake(function () {
        $this->sent++;

        return Http::response(['wa_message_id' => 'W'.$this->sent], 202);
    });
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
    $this->number = ($this->in)(fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected', 'phone' => '919800005202']));
    $this->incoming = function (string $from, string $body, string $id, ?string $push = null) {
        $json = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => array_filter(['wa_message_id' => $id, 'from' => $from, 'body' => $body, 'type' => 'text', 'push_name' => $push])]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $json);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $json)->assertOk();
    };
});

test('a new contact asking for payment / OTP gets the red banner; ordinary messages do not', function () {
    ($this->incoming)('919811100001', 'Hello, what are your prices?', 'A1');
    $c = ($this->in)(fn () => Conversation::where('phone', '919811100001')->first());
    expect($c->risk_reason)->toBeNull();

    ($this->incoming)('919811100001', 'Urgent transfer please, send money to my UPI rahul@okaxis', 'A2');
    $c->refresh();
    expect($c->risk_reason)->toBe('payment_otp');

    $this->actingAs($this->owner)->get('/live-chat?c='.$c->id)->assertInertia(fn (Assert $p) => $p->where('active.safety.risk', 'payment_otp'));

    // Switched off in Settings → Safety: no banner.
    $this->actingAs($this->owner)->put('/settings/safety', array_merge(array_fill_keys(Safety::TOGGLES, true), ['risky_message' => false]))->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get('/live-chat?c='.$c->id)->assertInertia(fn (Assert $p) => $p->where('active.safety.risk', null));
});

test('a WhatsApp name change is recorded and shown; a clear mismatch with the saved name warns', function () {
    ($this->incoming)('919811100002', 'hi', 'B1', 'Rahul Sharma');
    ($this->in)(fn () => Contact::where('phone', '919811100002')->update(['name' => 'Rahul Sharma', 'name_from_wa' => false]));
    ($this->incoming)('919811100002', 'hi again', 'B2', 'Priya Bank Support');

    $change = ($this->in)(fn () => ContactIdentityChange::first());
    expect($change)->not->toBeNull()->and($change->field)->toBe('name')->and($change->old_value)->toBe('Rahul Sharma')->and($change->new_value)->toBe('Priya Bank Support');

    $c = ($this->in)(fn () => Conversation::where('phone', '919811100002')->first());
    $this->actingAs($this->owner)->get('/live-chat?c='.$c->id)->assertInertia(fn (Assert $p) => $p
        ->where('active.safety.name_mismatch', 'Priya Bank Support')
        ->where('active.safety.changed.name', fn ($v) => $v !== null)
        ->has('active.safety.history', 1));

    expect(Safety::namesDiffer('Mohammed Khan', 'Mohammad'))->toBeFalse()->and(Safety::namesDiffer('Ravi', 'Ravi Kumar'))->toBeFalse()->and(Safety::namesDiffer('Ravi Kumar', 'Sunita Devi'))->toBeTrue();
});

test('sending bank / UPI / OTP / card details asks for confirmation first', function () {
    $c = ($this->in)(fn () => Conversation::create(['wa_number_id' => $this->number->id, 'phone' => '919811100003', 'status' => 'open', 'last_message_at' => now()]));

    foreach (['Pay to shop@okicici', 'Your OTP is 482913', 'A/c no 123456789012 IFSC HDFC0001234', 'Card 4111 1111 1111 1111'] as $text) {
        $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => $text])->assertStatus(422)->assertJsonPath('errors.sensitive.0', 'You are sending payment/OTP details – confirm this is the right customer.');
    }
    expect($this->sent)->toBe(0);

    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913', 'confirm_sensitive' => true])->assertSuccessful();
    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Order 12345 ships tomorrow'])->assertSuccessful();
    expect($this->sent)->toBe(2);
});

test('Owner/Admin can skip the payment/OTP confirm for 30 days; Agents always confirm', function () {
    $c = ($this->in)(fn () => Conversation::create(['wa_number_id' => $this->number->id, 'phone' => '919811100005', 'status' => 'open', 'last_message_at' => now()]));
    $agent = User::factory()->create();
    $this->ws->users()->attach($agent->id, ['role' => 'agent']);
    $agent->forceFill(['current_workspace_id' => $this->ws->id])->save();
    legacyAgentPermissions($this->ws);

    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913'])->assertStatus(422)->assertJsonPath('can_snooze', true);
    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913', 'confirm_sensitive' => true, 'dont_ask_30d' => true])->assertSuccessful();
    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Pay to shop@okicici'])->assertSuccessful();

    // The agent's tick is ignored: still asked every time.
    $this->actingAs($agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913'])->assertStatus(422)->assertJsonPath('can_snooze', false);
    $this->actingAs($agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913', 'confirm_sensitive' => true, 'dont_ask_30d' => true])->assertSuccessful();
    $this->actingAs($agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913'])->assertStatus(422);

    $this->travel(31)->days();
    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Your OTP is 482913'])->assertStatus(422);
});

test('a first chat from a country code never seen before is flagged; blocked numbers too', function () {
    ($this->incoming)('919811100004', 'hi', 'C1');
    ($this->incoming)('2348012345678', 'hello dear', 'C2');
    ($this->incoming)('2348012345679', 'hello dear', 'C3');
    $flags = ($this->in)(fn () => Conversation::pluck('suspicious', 'phone'));
    expect($flags['919811100004'])->toBeNull()->and($flags['2348012345678'])->toBe('foreign')->and($flags['2348012345679'])->toBeNull();
});
