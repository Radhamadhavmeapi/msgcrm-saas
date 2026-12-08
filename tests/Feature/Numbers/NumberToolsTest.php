<?php

use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\StatusPost;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Warmup;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->calls = [];
    Http::fake(function (Request $r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        $this->calls[] = [$r->method(), $path, $r->data()];

        return match (true) {
            str_ends_with($path, '/profile') && $r->method() === 'GET' => Http::response(['name' => 'Sales', 'about' => 'Hi']),
            str_ends_with($path, '/blocklist') => Http::response(['phones' => ['919444444444']]),
            default => Http::response(['ok' => true, 'wa_message_id' => uniqid('W')]),
        };
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->a = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000001']));
    $this->b = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919000000002']));
});

test('tools page shows profile, block list and health; profile updates are managers only', function () {
    $this->actingAs($this->agent)->get("/numbers/{$this->a->id}/tools")->assertInertia(fn (Assert $p) => $p->component('numbers/tools')
        ->where('profile.name', 'Sales')->where('blocked', ['919444444444'])->has('health.score'));
    $this->actingAs($this->agent)->post("/numbers/{$this->a->id}/profile", ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->owner)->post("/numbers/{$this->a->id}/profile", ['name' => 'Patel Sweets', 'about' => 'Open 9-9'])->assertSessionHas('success');
    expect(collect($this->calls)->last())->toBe(['POST', "/numbers/{$this->a->id}/profile", ['name' => 'Patel Sweets', 'about' => 'Open 9-9']]);
});

test('status posts go to subscribed contacts only; scheduled ones wait', function () {
    ($this->ws)(fn () => Contact::create(['phone' => '919800000001']));
    ($this->ws)(fn () => Contact::create(['phone' => '919800000002', 'opted_out_at' => now()]));

    $this->actingAs($this->owner)->post("/numbers/{$this->a->id}/status-posts", ['type' => 'text', 'text' => 'Diwali sale!'])->assertSessionHas('success');
    $post = collect($this->calls)->first(fn ($c) => str_ends_with($c[1], '/status-post'));
    expect($post[2])->toMatchArray(['type' => 'text', 'text' => 'Diwali sale!', 'recipients' => ['919800000001']]);
    expect(StatusPost::withoutGlobalScopes()->first())->status->toBe('sent')->audience->toBe(1);

    $this->actingAs($this->owner)->post("/numbers/{$this->a->id}/status-posts", ['type' => 'text', 'text' => 'Later', 'schedule_at' => now('Asia/Kolkata')->addHour()->format('Y-m-d H:i')]);
    expect(StatusPost::withoutGlobalScopes()->latest('id')->first()->status)->toBe('scheduled');
    $this->actingAs($this->owner)->post("/numbers/{$this->a->id}/status-posts", ['type' => 'image'])->assertSessionHasErrors('media_id');
});

test('blocking opts the contact out; chat export is CSV and excludes warm-up', function () {
    $c = ($this->ws)(fn () => Contact::create(['phone' => '919800000009']));
    $this->actingAs($this->owner)->post("/numbers/{$this->a->id}/block", ['phone' => '98000 00009', 'action' => 'block'])->assertSessionHas('success');
    expect($c->fresh()->opted_out_at)->not->toBeNull()->and($c->fresh()->opt_out_source)->toBe('blocked');

    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->a->id, 'direction' => 'in', 'type' => 'text', 'body' => '=SUM(A1)', 'remote_phone' => '919800000009', 'status' => 'received', 'source' => 'incoming']));
    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->a->id, 'direction' => 'out', 'type' => 'text', 'body' => '[warm-up]', 'remote_phone' => '919000000002', 'status' => 'sent', 'source' => 'warmup']));
    $csv = $this->actingAs($this->owner)->get("/numbers/{$this->a->id}/export")->assertOk()->streamedContent();
    expect($csv)->toContain("'=SUM(A1)")->not->toContain('warm-up');
    $this->actingAs($this->agent)->get("/numbers/{$this->a->id}/export")->assertForbidden();
});

test('warm-up only messages own numbers, grows daily, respects hours; own-number chats stay out of CRM', function () {
    $this->actingAs($this->owner)->post('/warmups', ['number_ids' => [$this->a->id], 'days' => 7, 'start_volume' => 4, 'max_volume' => 10])->assertSessionHasErrors('number_ids');
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));
    $this->actingAs($this->owner)->post('/warmups', ['number_ids' => [$this->a->id, $this->b->id], 'days' => 7, 'start_volume' => 4, 'max_volume' => 10])->assertSessionHas('success');
    $w = Warmup::withoutGlobalScopes()->first();
    expect($w->targetPerNumber())->toBe(4);

    $this->artisan('automation:run');
    $sends = collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], '/messages'));
    expect($sends)->toHaveCount(1)->and($sends->first()[2]['to'])->toBeIn(['919000000001', '919000000002']);

    $this->artisan('automation:run'); // next_at not reached yet
    expect(collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], '/messages')))->toHaveCount(1);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 22:00', 'Asia/Kolkata'));
    expect($w->fresh()->targetPerNumber())->toBe(6);
    $this->artisan('automation:run'); // after 9 pm: nothing
    expect(collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], '/messages')))->toHaveCount(1);

    // The receiving number sees the message, but it is not a contact or a chat.
    $payload = json_encode(['event' => 'message.incoming', 'number_id' => $this->b->id, 'data' => ['wa_message_id' => 'W1', 'from' => '919000000001', 'body' => 'Hi', 'type' => 'text']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    expect(Contact::withoutGlobalScopes()->count())->toBe(0)->and(Conversation::withoutGlobalScopes()->count())->toBe(0)
        ->and(Message::withoutGlobalScopes()->where('wa_message_id', 'W1')->value('source'))->toBe('warmup');

    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Kolkata'));
    $this->artisan('automation:run');
    expect($w->fresh()->status)->toBe('completed');
});

test('another workspace cannot use these tools', function () {
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/numbers/{$this->a->id}/tools")->assertNotFound();
    $this->actingAs($other)->post("/numbers/{$this->a->id}/block", ['phone' => '9876543210', 'action' => 'block'])->assertNotFound();
    $this->actingAs($other)->post('/warmups', ['number_ids' => [$this->a->id, $this->b->id], 'days' => 7, 'start_volume' => 4, 'max_volume' => 10])->assertSessionHasErrors('number_ids');
});
