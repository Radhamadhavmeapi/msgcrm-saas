<?php

use App\Enums\WorkspaceRole;
use App\Jobs\SendChatPush;
use App\Models\ChatLabel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Crm\Assignment;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->sent = [];
    Http::fake(function (Request $r) {
        str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') && $this->sent[] = $r->data();

        return Http::response(['wa_message_id' => uniqid('W')], 202);
    });
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->ws->forceFill(['timezone' => 'Asia/Kolkata'])->save();
    $this->in = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->ws, $fn);
    $this->member = function (WorkspaceRole $role, array $pivot = []): User {
        $u = User::factory()->create();
        $this->ws->users()->attach($u->id, ['role' => $role->value, ...$pivot]);
        $u->switchWorkspace($this->ws);

        return $u->fresh();
    };
    $this->number = ($this->in)(fn () => WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']));
    $this->incoming = function (string $from, string $body, string $id) {
        $json = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => $id, 'from' => $from, 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $json);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $json)->assertOk();

        return Conversation::withoutGlobalScopes()->where('phone', $from)->first();
    };
});

test('statuses: pending, snooze until a time (crm:tick wakes it, a new message reopens it), star; SLA period and timers', function () {
    $c = ($this->incoming)('919800000001', 'Hi', 'IN-1');
    expect($c)->status->toBe('open')->opened_at->not->toBeNull()->and($c->sla())->first_due->not->toBeNull();

    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'snoozed'])->assertSessionHasErrors('snoozed_until');
    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'snoozed', 'snoozed_until' => now()->addHours(2)->toIso8601String(), 'starred' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect($c->fresh())->status->toBe('snoozed')->starred->toBeTrue();
    $this->travel(3)->hours();
    $this->artisan('crm:tick');
    expect($c->fresh())->status->toBe('open')->snoozed_until->toBeNull();

    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'pending'])->assertRedirect();
    ($this->incoming)('919800000001', 'Any update?', 'IN-2');
    expect($c->fresh())->status->toBe('open')->first_response_at->toBeNull();

    // First response and resolution times.
    $this->travel(10)->minutes();
    $this->actingAs($this->owner)->post("/live-chat/{$c->id}/messages", ['text' => 'Yes, it ships today'])->assertRedirect()->assertSessionHasNoErrors();
    expect($c->fresh()->first_response_seconds)->toBe(600);
    $this->travel(50)->minutes();
    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'resolved'])->assertRedirect();
    expect($c->fresh())->status->toBe('resolved')->resolution_seconds->toBe(3600);

    $this->actingAs($this->owner)->get('/live-chat?status=resolved')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 1)->where('conversations.data.0.starred', true));
});

test('SLA overdue: open chats without a reply past the target are flagged and filterable', function () {
    $late = ($this->incoming)('919800000001', 'Hello?', 'IN-1');
    $this->travel(20)->minutes(); // default first response target: 15 minutes
    $fresh = ($this->incoming)('919800000002', 'Hi', 'IN-2');
    expect($late->fresh()->sla()['overdue'])->toBeTrue()->and($fresh->fresh()->sla()['overdue'])->toBeFalse();
    $this->actingAs($this->owner)->get('/live-chat?view=overdue')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 1)->where('conversations.data.0.id', $late->id)->where('overdue', 1));
});

test('CSAT: resolving asks for a rating; "5" is stored, thanked, and the chat stays resolved', function () {
    $this->ws->forceFill(['crm_settings' => ['csat' => ['enabled' => true]]])->save();
    $c = ($this->incoming)('919800000001', 'Where is my order?', 'IN-1');
    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'resolved'])->assertRedirect();
    expect($c->fresh()->csat_requested_at)->not->toBeNull()->and($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toContain('How would you rate');

    ($this->incoming)('919800000001', '5', 'IN-2');
    expect($c->fresh())->csat_score->toBe(5)->status->toBe('resolved')->and($this->sent)->toHaveCount(2)->and($this->sent[1]['text'])->toBe('Thank you for your feedback!');

    ($this->incoming)('919800000001', 'One more question', 'IN-3');
    expect($c->fresh())->status->toBe('open')->csat_score->toBe(5);
    $this->actingAs($this->owner)->get('/live-chat/stats')->assertInertia(fn (Assert $p) => $p->where('totals.csat', 5)->where('totals.ratings', 1));
});

test('round robin assigns new chats to available agents inside working hours, least recently assigned first', function () {
    $this->ws->forceFill(['crm_settings' => ['round_robin' => ['enabled' => true]]])->save();
    $this->ws->users()->updateExistingPivot($this->owner->id, ['available' => false]);
    $a = ($this->member)(WorkspaceRole::Agent);
    $b = ($this->member)(WorkspaceRole::Agent);
    $away = ($this->member)(WorkspaceRole::Agent, ['available' => false]);
    $offHours = ($this->member)(WorkspaceRole::Agent, ['working_hours' => json_encode(['sun' => ['00:00', '00:01']])]);
    $viewer = ($this->member)(WorkspaceRole::Viewer);

    $c1 = ($this->incoming)('919800000001', 'Hi', 'IN-1');
    $c2 = ($this->incoming)('919800000002', 'Hi', 'IN-2');
    $c3 = ($this->incoming)('919800000003', 'Hi', 'IN-3');
    expect([$c1->assigned_to, $c2->assigned_to, $c3->assigned_to])->toBe([$a->id, $b->id, $a->id]);

    expect(Assignment::working(['mon' => ['09:00', '18:00']], now()->setTimezone('Asia/Kolkata')->next('Monday')->setTime(10, 0)))->toBeTrue()
        ->and(Assignment::working(['mon' => ['09:00', '18:00']], now()->setTimezone('Asia/Kolkata')->next('Monday')->setTime(19, 0)))->toBeFalse()
        ->and(Assignment::working(['mon' => ['09:00', '18:00']], now()->setTimezone('Asia/Kolkata')->next('Tuesday')->setTime(10, 0)))->toBeFalse()
        ->and(Assignment::working(null, now()))->toBeTrue();

    $this->actingAs($a)->patch('/live-chat/availability', ['available' => false])->assertRedirect();
    $c4 = ($this->incoming)('919800000004', 'Hi', 'IN-4');
    expect($c4->assigned_to)->toBe($b->id);
    $this->actingAs($a)->put("/live-chat/members/{$b->id}/hours", ['hours' => ['mon' => ['09:00', '18:00']]])->assertForbidden();
    $this->actingAs($this->owner)->put("/live-chat/members/{$b->id}/hours", ['hours' => ['mon' => ['09:00', '18:00'], 'tue' => ['18:00', '09:00']]])->assertRedirect();
    expect(json_decode($this->ws->users()->whereKey($b->id)->first()->pivot->working_hours, true))->toBe(['mon' => ['09:00', '18:00']]);
});

test('bulk assign / resolve / label; transfer with a note notifies the new agent; agents cannot change service settings', function () {
    Queue::fake([SendChatPush::class]);
    $agent = ($this->member)(WorkspaceRole::Agent);
    $c1 = ($this->incoming)('919800000001', 'Hi', 'IN-1');
    $c2 = ($this->incoming)('919800000002', 'Hi', 'IN-2');
    $label = ($this->in)(fn () => ChatLabel::create(['name' => 'Order', 'color' => '#ff0000']));

    $this->actingAs($this->owner)->post('/live-chat/bulk', ['ids' => [$c1->id, $c2->id], 'action' => 'assign', 'value' => $agent->id])->assertRedirect();
    $this->actingAs($this->owner)->post('/live-chat/bulk', ['ids' => [$c1->id, $c2->id], 'action' => 'label', 'value' => $label->id])->assertRedirect();
    $this->actingAs($this->owner)->post('/live-chat/bulk', ['ids' => [$c1->id], 'action' => 'status', 'value' => 'resolved'])->assertRedirect();
    expect($c1->fresh())->assigned_to->toBe($agent->id)->status->toBe('resolved')->and($c2->fresh()->labels()->count())->toBe(1);
    $this->actingAs($this->owner)->post('/live-chat/bulk', ['ids' => [$c1->id], 'action' => 'assign', 'value' => 999999])->assertStatus(422);

    $this->actingAs($agent)->patch("/live-chat/{$c2->id}", ['assigned_to' => $this->owner->id, 'note' => 'Customer wants a bulk discount'])->assertRedirect();
    Queue::assertPushed(SendChatPush::class, fn ($j) => $j->mentioned === [$this->owner->id] && str_contains($j->preview, 'bulk discount'));
    expect($c2->fresh()->assigned_to)->toBe($this->owner->id);

    $this->actingAs($agent)->put('/live-chat/settings', ['sla' => ['first_response_minutes' => 5]])->assertForbidden();
    $this->actingAs($this->owner)->put('/live-chat/settings', ['sla' => ['first_response_minutes' => 5, 'resolution_hours' => 8], 'round_robin' => ['enabled' => true]])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->ws->fresh()->crm_settings)->toMatchArray(['sla' => ['first_response_minutes' => 5, 'resolution_hours' => 8], 'round_robin' => ['enabled' => true]]);
});

test('chat CRM panel data, AI only when configured, viewer is read-only, other workspaces are invisible', function () {
    $c = ($this->incoming)('919800000001', 'Hi', 'IN-1');
    $this->actingAs($this->owner)->get("/live-chat?c={$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('active.contact.phone', '919800000001')->has('active.contact.deals')->has('active.contact.tasks')->where('aiReady', false)
        ->where('pipeline.stages', fn ($s) => count($s) === 6));
    $this->actingAs($this->owner)->postJson("/live-chat/{$c->id}/ai-suggest")->assertStatus(422);

    $viewer = ($this->member)(WorkspaceRole::Viewer);
    $this->actingAs($viewer)->get("/live-chat?c={$c->id}")->assertOk();
    $this->actingAs($viewer)->post("/live-chat/{$c->id}/messages", ['text' => 'Hi'])->assertForbidden();
    $this->actingAs($viewer)->patch("/live-chat/{$c->id}", ['status' => 'resolved'])->assertForbidden();
    $this->actingAs($viewer)->post('/live-chat/bulk', ['ids' => [$c->id], 'action' => 'star'])->assertForbidden();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/live-chat/contact/{$c->contact_id}")->assertNotFound();
    $this->actingAs($other)->patch("/live-chat/{$c->id}", ['starred' => true])->assertNotFound();
    $this->actingAs($this->owner)->getJson("/live-chat/contact/{$c->contact_id}")->assertOk()->assertJsonPath('conversation.id', $c->id);
});
