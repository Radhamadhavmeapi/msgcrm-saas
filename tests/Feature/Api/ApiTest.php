<?php

use App\Enums\WorkspaceRole;
use App\Jobs\CampaignTick;
use App\Models\ApiKey;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Engine\Signature;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->sent = [];
    $this->hooks = [];
    $this->hookStatus = 200;
    Http::fake(function (Request $r) {
        if (str_contains($r->url(), 'engine.test')) {
            str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') && $this->sent[] = $r->data();

            return Http::response(['wa_message_id' => uniqid('W')], 202);
        }
        $this->hooks[] = $r;

        return Http::response('ok', $this->hookStatus);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    // API sends follow sending hours; these tests run at any time of day (the hours are tested below).
    Settings::set(['safety.window_start' => '00:00', 'safety.window_end' => '00:00']);
    [$this->key, $this->plain] = ($this->ws)(fn () => ApiKey::issue('Test', ['messages.send', 'messages.read', 'numbers.read', 'contacts.read', 'contacts.write', 'campaigns'], 60, $this->owner->id));
    $this->api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$this->plain, 'Accept' => 'application/json']);
});

test('keys authenticate; bad, revoked and wrong-scope keys get consistent JSON errors', function () {
    $this->getJson('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    $this->withHeaders(['Authorization' => 'Bearer msk_abcdefgh_'.str_repeat('x', 40)])->getJson('/api/v1/me')->assertStatus(401);
    ($this->api)()->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.workspace.id', $this->workspace->id);
    ($this->api)()->getJson('/api/v1/numbers')->assertOk()->assertJsonPath('data.0.id', $this->number->id);
    ($this->api)()->getJson('/api/v1/numbers/999999')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    ($this->api)()->postJson('/api/v1/flows/1/trigger', ['phone' => '1'])->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    ($this->api)()->postJson('/api/v1/messages', [])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['number_id']]]);

    $this->key->forceFill(['revoked_at' => now()])->save();
    ($this->api)()->getJson('/api/v1/me')->assertStatus(401);
});

test('send messages: text with variables, buttons as numbered list, opt-out refused, idempotent retries', function () {
    ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha Rao']));
    ($this->ws)(fn () => Contact::create(['phone' => '919800000002', 'opted_out_at' => now()]));

    $r = ($this->api)()->withHeaders(['Idempotency-Key' => 'order-1'])->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '98000 00001', 'type' => 'text', 'text' => 'Hi {{first_name}}, order {{order}} is ready', 'variables' => ['order' => 'A1']]);
    $r->assertCreated()->assertJsonPath('data.status', 'sent');
    expect($this->sent[0])->toMatchArray(['to' => '919800000001', 'text' => 'Hi Asha, order A1 is ready']);

    ($this->api)()->withHeaders(['Idempotency-Key' => 'order-1'])->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '98000 00001', 'type' => 'text', 'text' => 'Hi {{first_name}}, order {{order}} is ready', 'variables' => ['order' => 'A1']])
        ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
    ($this->api)()->withHeaders(['Idempotency-Key' => 'order-1'])->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '98000 00001', 'type' => 'text', 'text' => 'different'])->assertStatus(409);
    expect($this->sent)->toHaveCount(1);
    $this->flushHeaders();

    ($this->api)()->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '919800000002', 'type' => 'text', 'text' => 'x'])->assertStatus(422)->assertJsonPath('error.code', 'contact_opted_out');
    ($this->api)()->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '919800000009', 'type' => 'buttons', 'text' => 'Pick one', 'buttons' => ['Yes', 'No']])->assertCreated();
    expect(end($this->sent)['text'])->toBe("Pick one\n\n1. Yes\n2. No");

    $id = $r->json('data.id');
    ($this->api)()->getJson("/api/v1/messages/{$id}")->assertOk()->assertJsonPath('data.to', '919800000001');
});

test('rate limit per key and plan gating', function () {
    $this->key->forceFill(['rate_limit' => 2])->save();
    ($this->api)()->getJson('/api/v1/me')->assertOk();
    ($this->api)()->getJson('/api/v1/me')->assertOk();
    ($this->api)()->getJson('/api/v1/me')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');

    $plan = Plan::create(['name' => 'No API', 'price' => 0, 'features' => ['webhooks'], 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    $this->key->forceFill(['rate_limit' => 60])->save();
    RateLimiter::clear('api-key:'.$this->key->id);
    ($this->api)()->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error.code', 'plan_feature_missing');
});

test('contacts CRUD with tags and custom fields; isolation between workspaces', function () {
    ($this->api)()->postJson('/api/v1/contacts', ['phone' => '+91 98000 00005', 'name' => 'Ravi', 'tags' => ['vip']])->assertCreated()->assertJsonPath('data.tags.0', 'vip');
    ($this->api)()->postJson('/api/v1/contacts', ['phone' => '9800000005'])->assertStatus(409);
    $id = Contact::withoutGlobalScopes()->value('id');
    ($this->api)()->patchJson("/api/v1/contacts/{$id}", ['email' => 'ravi@example.com', 'tags' => ['wholesale']])->assertOk()->assertJsonPath('data.tags', ['wholesale']);
    ($this->api)()->getJson('/api/v1/contacts?tag=wholesale')->assertOk()->assertJsonPath('meta.total', 1);
    ($this->api)()->deleteJson("/api/v1/contacts/{$id}/tags/wholesale")->assertOk()->assertJsonPath('data.tags', []);

    $other = User::factory()->withWorkspace('Other')->create();
    $theirs = app(CurrentWorkspace::class)->runAs($other->fresh()->currentWorkspace, fn () => Contact::create(['phone' => '919800000099']));
    ($this->api)()->getJson("/api/v1/contacts/{$theirs->id}")->assertNotFound();
    ($this->api)()->deleteJson("/api/v1/contacts/{$id}")->assertNoContent();
});

test('bulk send creates a paced campaign', function () {
    ($this->api)()->postJson('/api/v1/messages/bulk', ['number_ids' => [$this->number->id], 'to' => ['9800000001'], 'text' => 'Sale today!'])
        ->assertStatus(422)->assertJsonPath('error.code', 'consent_required');
    ($this->api)()->postJson('/api/v1/messages/bulk', ['number_ids' => [$this->number->id], 'to' => ['9800000001', '9800000002', 'junk'], 'text' => 'Sale today!', 'consent' => true])
        ->assertStatus(202)->assertJsonPath('data.total', 2)->assertJsonPath('data.invalid_numbers', 1);
    expect(Campaign::withoutGlobalScopes()->first())->status->toBe('running')->settings->min_delay->toBe(8);
});

test('webhooks: signed deliveries for incoming messages, retries with backoff, management in the app', function () {
    $this->actingAs($this->owner)->post('/developer/webhooks', ['url' => 'http://example.com/hook', 'events' => ['message.incoming']])->assertSessionHasErrors('url');
    $this->actingAs($this->owner)->post('/developer/webhooks', ['url' => 'https://8.8.8.8/hook', 'events' => ['message.incoming', 'contact.created']])->assertSessionHas('newSecret');
    $secret = WebhookEndpoint::withoutGlobalScopes()->first()->secret;

    $payload = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => 'IN1', 'from' => '919811122233', 'body' => 'Hello', 'type' => 'text']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();

    $events = collect($this->hooks)->map(fn ($r) => $r->data()['event'])->all();
    expect($events)->toContain('message.incoming')->toContain('contact.created');
    $req = collect($this->hooks)->first(fn ($r) => $r->data()['event'] === 'message.incoming');
    preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $req->header('X-Webhook-Signature')[0], $m);
    expect(hash_equals(hash_hmac('sha256', $m[1].'.'.$req->body(), $secret), $m[2]))->toBeTrue()
        ->and($req->data()['data'])->toMatchArray(['from' => '919811122233', 'text' => 'Hello']);

    // Failure -> pending with backoff; replay re-sends.
    $this->hookStatus = 500;
    Webhooks::dispatch($this->workspace->id, 'contact.created', ['contact_id' => 1]);
    $d = WebhookDelivery::latest('id')->first();
    expect($d)->status->toBe('pending')->attempts->toBe(1)->response_code->toBe(500)->and($d->next_attempt_at->isFuture())->toBeTrue();
    $this->actingAs($this->owner)->post("/developer/deliveries/{$d->id}/replay")->assertSessionHas('success');

    foreach (['/developer', '/developer/webhooks', '/developer/docs'] as $url) {
        $this->actingAs($this->owner)->get($url)->assertOk();
    }
    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->get('/developer')->assertForbidden();
    $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0');
});

test('key creation shows the secret once and stores only a hash', function () {
    $this->actingAs($this->owner)->post('/developer/keys', ['name' => 'Zapier', 'scopes' => ['contacts.write'], 'rate_limit' => 30])->assertSessionHas('newKey');
    $plain = session('newKey');
    $k = ApiKey::withoutGlobalScopes()->where('name', 'Zapier')->first();
    expect($plain)->toStartWith('msk_'.$k->prefix.'_')->and($k->key_hash)->toBe(hash('sha256', $plain))->and($k->toArray())->not->toHaveKey('key_hash');
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->postJson('/api/v1/contacts', ['phone' => '9800000077'])->assertCreated();
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/contacts')->assertForbidden();
});

test('API sends follow the workspace\'s sending safety: sending hours and safety pause', function () {
    Settings::set(['safety.window_start' => '09:00', 'safety.window_end' => '20:00']);
    $this->travelTo(Carbon::parse('2026-12-08 16:00:00', 'UTC')); // 21:30 IST
    $send = fn () => ($this->api)()->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '9800000001', 'type' => 'text', 'text' => 'Hi']);
    $send()->assertStatus(422)->assertJsonPath('error.code', 'outside_sending_hours');
    // Someone who wrote in the last 24 h (a reply, order update, OTP) is never held by sending hours.
    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->number->id, 'direction' => 'in', 'type' => 'text', 'body' => 'Where is my order?', 'remote_phone' => '919800000001', 'status' => 'received', 'source' => 'whatsapp', 'wa_message_id' => 'IN-OTP']));
    $send()->assertCreated();
    ($this->api)()->postJson('/api/v1/messages', ['number_id' => $this->number->id, 'to' => '9800000077', 'type' => 'text', 'text' => 'Hi'])->assertStatus(422)->assertJsonPath('error.code', 'outside_sending_hours');

    $this->travelTo(Carbon::parse('2026-12-09 05:00:00', 'UTC')); // 10:30 IST
    $this->number->forceFill(['safety_paused_at' => now(), 'safety_reason' => 'failed_rate'])->save();
    $send()->assertStatus(422)->assertJsonPath('error.code', 'number_paused');
    $this->number->forceFill(['safety_paused_at' => null])->save();
    $send()->assertCreated();
});
