<?php

use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\GroupPost;
use App\Models\User;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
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
            str_ends_with($path, '/groups') && $r->method() === 'GET' => Http::response(['groups' => [
                ['id' => '120363000000000001@g.us', 'subject' => 'Customers', 'size' => 3, 'is_admin' => true],
                ['id' => '120363000000000002@g.us', 'subject' => 'Family', 'size' => 9, 'is_admin' => false],
                ['id' => 'bad-id', 'subject' => 'x'],
            ]]),
            str_ends_with($path, '/participants') => Http::response(['results' => array_map(fn ($p) => ['phone' => $p, 'status' => '200'], $r->data()['phones'])]),
            str_ends_with($path, '/invite') => Http::response(['code' => 'ABC']),
            str_ends_with($path, '/messages') => Http::response(['wa_message_id' => uniqid('G')], 202),
            (bool) preg_match('#/groups/[\d-]+@g\.us$#', $path) => Http::response(['id' => 'x', 'subject' => 'Customers', 'participants' => [['phone' => '919800000001', 'admin' => 'admin'], ['phone' => '919800000002', 'admin' => null], ['phone' => null, 'admin' => null]]]),
            default => Http::response(['ok' => true]),
        };
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919999999999']));
    $this->actingAs($this->agent)->post("/groups/sync/{$this->number->id}")->assertSessionHas('success');
    $this->admin = WaGroup::withoutGlobalScopes()->where('subject', 'Customers')->first();
    $this->member = WaGroup::withoutGlobalScopes()->where('subject', 'Family')->first();
});

test('sync stores valid groups; members load; import to contacts with a tag; CSV export is for managers', function () {
    expect(WaGroup::withoutGlobalScopes()->count())->toBe(2)->and($this->admin->is_admin)->toBeTrue();

    $this->actingAs($this->agent)->getJson("/groups/{$this->admin->id}")->assertOk()->assertJsonPath('invite', 'ABC')->assertJsonCount(3, 'members');
    $this->actingAs($this->agent)->getJson("/groups/{$this->member->id}")->assertOk()->assertJsonPath('invite', null);

    $this->actingAs($this->agent)->post("/groups/{$this->admin->id}/import")->assertForbidden();
    $this->actingAs($this->owner)->post("/groups/{$this->admin->id}/import", ['tag' => 'VIP group'])->assertSessionHas('success');
    expect(Contact::withoutGlobalScopes()->pluck('phone')->sort()->values()->all())->toBe(['919800000001', '919800000002']);
    expect(Contact::withoutGlobalScopes()->first()->source)->toBe('group');

    $this->actingAs($this->agent)->get("/groups/{$this->admin->id}/export")->assertForbidden();
    $csv = $this->actingAs($this->owner)->get("/groups/{$this->admin->id}/export")->assertOk()->streamedContent();
    expect($csv)->toContain('+919800000001')->toContain('(hidden)');
});

test('adding participants: admin groups only, opted-out skipped, daily cap', function () {
    $ids = ($this->ws)(fn () => collect(range(1, 20))->map(fn ($i) => Contact::create(['phone' => '9198000001'.str_pad($i, 2, '0', STR_PAD_LEFT)])->id)->all());
    $out = ($this->ws)(fn () => Contact::create(['phone' => '919811100000', 'opted_out_at' => now()]));

    $this->actingAs($this->owner)->post("/groups/{$this->member->id}/participants", ['contact_ids' => $ids])->assertForbidden();
    $this->actingAs($this->owner)->post("/groups/{$this->admin->id}/participants", ['contact_ids' => [$out->id]])->assertSessionHasErrors('contact_ids');

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->owner)->post("/groups/{$this->admin->id}/participants", ['contact_ids' => $ids])->assertSessionHasNoErrors();
    }
    $this->actingAs($this->owner)->post("/groups/{$this->admin->id}/participants", ['contact_ids' => $ids])->assertSessionHasErrors('contact_ids'); // 100/day reached
    $adds = collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], '/participants'));
    expect($adds)->toHaveCount(5)->and($adds->first()[2]['phones'])->toHaveCount(20);
});

test('group posts go to each group with spintax rendered per group; scheduled posts wait; repeats reschedule', function () {
    $this->actingAs($this->agent)->post('/group-posts', [])->assertForbidden();
    $this->actingAs($this->owner)->post('/group-posts', ['number_id' => $this->number->id, 'name' => 'Deal', 'group_ids' => [$this->admin->id, $this->member->id], 'text' => '{Hi|Hello} all', 'repeat' => 'none'])->assertSessionHas('success');

    $sends = collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], '/messages'))->values();
    expect($sends)->toHaveCount(2)->and($sends[0][1])->toContain('120363000000000001@g.us')->and($sends[0][2]['text'])->toBeIn(['Hi all', 'Hello all']);
    expect(GroupPost::withoutGlobalScopes()->first())->status->toBe('done')->results->toBe(['120363000000000001@g.us' => 'sent', '120363000000000002@g.us' => 'sent']);

    $this->actingAs($this->owner)->post('/group-posts', ['number_id' => $this->number->id, 'name' => 'Daily', 'group_ids' => [$this->admin->id], 'text' => 'Good morning', 'repeat' => 'daily', 'schedule_at' => now('Asia/Kolkata')->addHour()->format('Y-m-d H:i')]);
    $daily = GroupPost::withoutGlobalScopes()->where('name', 'Daily')->first();
    expect($daily->status)->toBe('scheduled');
    $this->travel(61)->minutes();
    $this->artisan('automation:run');
    expect($daily->fresh())->status->toBe('scheduled')->runs->toBe(1)->and($daily->fresh()->scheduled_at->isFuture())->toBeTrue();
});

test('pages render; groups are isolated; disconnected numbers are refused', function () {
    $this->actingAs($this->agent)->get('/groups')->assertInertia(fn (Assert $p) => $p->component('groups/index')->has('groups', 2));
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->getJson("/groups/{$this->admin->id}")->assertNotFound();
    $this->actingAs($other)->get('/groups')->assertInertia(fn (Assert $p) => $p->has('groups', 0));

    $this->number->forceFill(['status' => 'disconnected'])->save();
    $this->actingAs($this->owner)->post("/groups/sync/{$this->number->id}")->assertSessionHasErrors('number');
});
