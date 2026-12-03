<?php

use App\Enums\WorkspaceRole;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WebhookEndpoint;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'name' => 'Sales']));
    [$this->key, $this->plain] = ($this->ws)(fn () => ApiKey::issue('Main', ['numbers.read', 'contacts.read'], 60, $this->owner->id));
    $this->hooks = [];
    Http::fake(function (Request $r) {
        $this->hooks[] = $r;

        return Http::response(['received' => true], 200);
    });
});

test('playground runs a real request as the chosen key and logs it', function () {
    $r = $this->actingAs($this->owner)->postJson('/developer/playground', ['key_id' => $this->key->id, 'method' => 'GET', 'path' => '/numbers'])->assertOk();
    expect($r->json('status'))->toBe(200)->and($r->json('duration_ms'))->toBeInt()
        ->and($r->json('body.data.0.id'))->toBe($this->number->id)
        ->and($r->json('headers.x-ratelimit-limit'))->toBe('60');

    // Missing scope -> the API's own 403, shown to the user; still logged.
    $r = $this->actingAs($this->owner)->postJson('/developer/playground', ['key_id' => $this->key->id, 'method' => 'POST', 'path' => '/messages', 'body' => ['number_id' => $this->number->id, 'to' => '+919800000001', 'type' => 'text', 'text' => 'Hi']])->assertOk();
    expect($r->json('status'))->toBe(403);

    $logs = ApiRequestLog::withoutGlobalScopes()->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0])->source->toBe('playground')->path->toBe('/numbers')->status->toBe(200)
        ->and($logs[1])->status->toBe(403)->error_code->not->toBeNull();

    // The outer session is intact afterwards.
    $this->actingAs($this->owner)->get('/developer/logs')->assertOk()->assertInertia(fn (Assert $p) => $p->has('logs', 2)->where('auth.user.id', $this->owner->id));
});

test('playground refuses keys of other workspaces, revoked keys and members without developer access', function () {
    $other = User::factory()->withWorkspace('Other')->create();
    $otherWs = $other->fresh()->currentWorkspace;
    [$foreign] = app(CurrentWorkspace::class)->runAs($otherWs, fn () => ApiKey::issue('X', ['numbers.read'], 60, $other->id));
    $this->actingAs($this->owner)->postJson('/developer/playground', ['key_id' => $foreign->id, 'method' => 'GET', 'path' => '/me'])->assertNotFound();

    $this->key->forceFill(['revoked_at' => now()])->save();
    $this->actingAs($this->owner)->postJson('/developer/playground', ['key_id' => $this->key->id, 'method' => 'GET', 'path' => '/me'])->assertNotFound();

    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent->fresh())->postJson('/developer/playground', ['key_id' => $this->key->id, 'method' => 'GET', 'path' => '/me'])->assertForbidden();
    $this->actingAs($this->owner)->postJson('/developer/playground', ['key_id' => $this->key->id, 'method' => 'GET', 'path' => '/../admin'])->assertUnprocessable();
});

test('real API calls are logged per key and trimmed to the newest 100', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->plain])->getJson('/api/v1/me')->assertOk();
    }
    $this->withHeaders(['Authorization' => 'Bearer '.$this->plain])->getJson('/api/v1/messages/999')->assertStatus(403);
    expect(ApiRequestLog::withoutGlobalScopes()->where('api_key_id', $this->key->id)->where('source', 'api')->count())->toBe(4);

    ApiRequestLog::withoutGlobalScopes()->insert(collect(range(1, 120))->map(fn ($i) => ['workspace_id' => $this->workspace->id, 'api_key_id' => $this->key->id, 'method' => 'GET', 'path' => '/me', 'status' => 200, 'duration_ms' => 1, 'source' => 'api', 'created_at' => now()])->all());
    $this->withHeaders(['Authorization' => 'Bearer '.$this->plain])->getJson('/api/v1/me')->assertOk();
    expect(ApiRequestLog::withoutGlobalScopes()->where('api_key_id', $this->key->id)->count())->toBe(100)
        ->and(ApiRequestLog::withoutGlobalScopes()->latest('id')->first()->path)->toBe('/me');
});

test('webhook tester sends a signed sample event and shows the reply; private URLs are refused', function () {
    $endpoint = ($this->ws)(fn () => WebhookEndpoint::create(['url' => 'https://93.184.216.34/hooks', 'secret' => 'whsec_abc', 'events' => ['message.incoming'], 'is_active' => true]));

    $r = $this->actingAs($this->owner)->postJson('/developer/webhooks/test', ['endpoint_id' => $endpoint->id, 'event' => 'message.incoming'])->assertOk();
    expect($r->json('status'))->toBe(200)->and($r->json('response_body'))->toContain('received')->and($r->json('secret'))->toBeNull();
    $sent = $this->hooks[0];
    $body = $sent->body();
    preg_match('/t=(\d+),v1=([0-9a-f]+)/', $sent->header('X-Webhook-Signature')[0], $m);
    expect(hash_hmac('sha256', $m[1].'.'.$body, 'whsec_abc'))->toBe($m[2])
        ->and(json_decode($body, true))->toMatchArray(['event' => 'message.incoming', 'test' => true]);

    $r = $this->actingAs($this->owner)->postJson('/developer/webhooks/test', ['url' => 'https://93.184.216.34/other', 'event' => 'ping'])->assertOk();
    expect($r->json('secret'))->toStartWith('whsec_test_');

    $this->actingAs($this->owner)->postJson('/developer/webhooks/test', ['url' => 'http://127.0.0.1:8090/health', 'event' => 'ping'])->assertStatus(422);
    $this->actingAs($this->owner)->postJson('/developer/webhooks/test', ['url' => 'http://10.0.0.5/x', 'event' => 'ping'])->assertStatus(422);
    expect($this->hooks)->toHaveCount(2);
});
