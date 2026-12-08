<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ExportLog;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Inbox\Inbox;
use App\Support\Team\PhoneMask;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

// Team phase 2/3: number access for agents, number masking, export lock + log, per-number round robin. Nothing is sent.
beforeEach(function () {
    $this->withoutVite();
    Http::fake(['*' => Http::response(['wa_message_id' => 'W1'], 202)]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->sales = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919800005202', 'nickname' => 'Sales']));
    $this->support = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919800007777', 'nickname' => 'Support']));
    $this->member = function (string $role, ?array $numbers) {
        $u = User::factory()->create();
        $this->workspace->users()->attach($u->id, ['role' => $role, 'number_ids' => $numbers === null ? null : json_encode($numbers)]);
        $u->forceFill(['current_workspace_id' => $this->workspace->id])->save();

        return $u;
    };
    $this->chat = fn (WaNumber $n, string $phone) => ($this->ws)(function () use ($n, $phone) {
        $contact = Contact::create(['phone' => $phone, 'name' => 'Rajesh '.substr($phone, -2)]);

        return Conversation::create(['wa_number_id' => $n->id, 'contact_id' => $contact->id, 'phone' => $phone, 'name' => 'Rajesh', 'status' => 'open', 'last_message_at' => now()]);
    });
});

test('an agent only sees chats, contacts and numbers they are given', function () {
    $mine = ($this->chat)($this->sales, '919811100001');
    $other = ($this->chat)($this->support, '919811100002');
    $agent = ($this->member)('agent', [$this->sales->id]);

    $this->actingAs($agent)->get('/live-chat?numbers=all')->assertInertia(fn (Assert $p) => $p
        ->has('conversations.data', 1)->where('conversations.data.0.id', $mine->id)
        ->where('numbers', fn ($n) => collect($n)->pluck('id')->all() === [$this->sales->id]));
    $this->actingAs($agent)->get("/live-chat/{$other->id}/messages")->assertNotFound();
    $this->actingAs($agent)->post("/live-chat/{$other->id}/messages", ['text' => 'hi'])->assertNotFound();
    $this->actingAs($agent)->get("/contacts/{$other->contact_id}")->assertNotFound();
    $this->actingAs($agent)->get("/contacts/{$mine->contact_id}")->assertOk();

    // The owner still sees everything.
    $this->actingAs($this->owner)->get('/live-chat?numbers=all')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 2));
});

test('agents see masked customer numbers (default on); owners see them in full; the setting turns it off', function () {
    ($this->chat)($this->sales, '919876543215');
    $agent = ($this->member)('agent', null);
    expect(PhoneMask::mask('919876543215'))->toBe('+91 98XXX XX215');

    $body = $this->actingAs($agent)->get('/live-chat?numbers=all')->assertOk()->getContent();
    expect($body)->not->toContain('9876543215')->and($body)->toContain('+91 98XXX XX215')->and($body)->toContain('919800005202'); // own numbers stay visible

    $full = $this->actingAs($this->owner)->get('/live-chat?numbers=all')->getContent();
    expect($full)->toContain('919876543215');

    $this->actingAs($this->owner)->put('/settings/team', ['mask_numbers' => false, 'manager_export' => false])->assertSessionHasNoErrors();
    expect($this->actingAs($agent)->get('/live-chat?numbers=all')->getContent())->toContain('919876543215');
});

test('only owner and admin export; managers when allowed; every export is logged', function () {
    $agent = ($this->member)('agent', null);
    $manager = ($this->member)('manager', null);

    $this->actingAs($agent)->get('/contacts/export')->assertForbidden();
    $this->actingAs($manager)->get('/contacts/export')->assertForbidden();
    $this->actingAs($this->owner)->get('/contacts/export')->assertOk();

    $this->actingAs($this->owner)->put('/settings/team', ['mask_numbers' => true, 'manager_export' => true]);
    $this->actingAs($manager)->get('/contacts/export')->assertOk();

    $logs = ($this->ws)(fn () => ExportLog::orderBy('id')->get());
    expect($logs)->toHaveCount(2)->and($logs->pluck('user_id')->all())->toBe([$this->owner->id, $manager->id])->and($logs[0]->kind)->toBe('contacts.export');
    // Managers cannot change members or roles.
    $this->actingAs($manager)->patch("/settings/members/{$agent->id}", ['role' => 'viewer'])->assertForbidden();
});

test('per-number round robin alternates between the agents on that number; agents of other numbers get nothing', function () {
    $a = ($this->member)('agent', [$this->sales->id]);
    $b = ($this->member)('agent', [$this->sales->id]);
    $c = ($this->member)('agent', [$this->support->id]);
    $this->sales->forceFill(['routing_mode' => 'round_robin'])->save();

    $assigned = collect(['919811100011', '919811100012', '919811100013', '919811100014'])->map(fn ($phone) => ($this->ws)(function () use ($phone) {
        $m = Message::create(['wa_number_id' => $this->sales->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hi', 'remote_phone' => $phone, 'status' => 'received', 'source' => 'incoming']);
        $this->travel(1)->seconds();

        return Inbox::incoming($this->sales->fresh(), $m, null, 'Ravi')->assigned_to;
    }))->all();

    expect(array_unique($assigned))->toHaveCount(2)->and($assigned)->not->toContain($c->id)
        ->and($assigned[0])->not->toBe($assigned[1])->and($assigned[0])->toBe($assigned[2]);

    // Sticky: the same contact goes back to the same agent.
    $this->sales->forceFill(['routing_mode' => 'sticky'])->save();
    $again = ($this->ws)(function () use ($assigned) {
        Conversation::where('phone', '919811100011')->update(['assigned_to' => $assigned[0]]);
        $m = Message::create(['wa_number_id' => $this->support->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hi', 'remote_phone' => '919811100011', 'status' => 'received', 'source' => 'incoming']);
        $this->support->forceFill(['routing_mode' => 'sticky'])->save();

        return Inbox::incoming($this->support->fresh(), $m, null, 'Ravi')->assigned_to;
    });
    expect($again)->toBe($c->id); // only $c works the support number, so sticky falls back to the pool
});
