<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Tenancy\CurrentWorkspace;
use Inertia\Testing\AssertableInertia as Assert;

function memberOf(Workspace $workspace, WorkspaceRole $role): User
{
    $user = User::factory()->create();
    $workspace->users()->attach($user->id, ['role' => $role->value]);
    $user->switchWorkspace($workspace);

    return $user;
}

beforeEach(function () {
    $this->alice = User::factory()->withWorkspace('Alice Co')->create();
    $this->wsA = $this->alice->fresh()->currentWorkspace;

    $this->bob = User::factory()->withWorkspace('Bob Co')->create();
    $this->wsB = $this->bob->fresh()->currentWorkspace;

    app(CurrentWorkspace::class)->runAs($this->wsB, function () {
        [$this->bInvite] = WorkspaceInvitation::issue('secret-hire@example.com', WorkspaceRole::Agent, $this->bob);
    });
});

test('a user cannot switch into a workspace they do not belong to', function () {
    $this->actingAs($this->alice)->post("/workspaces/{$this->wsB->id}/switch")->assertForbidden();

    expect($this->alice->fresh()->current_workspace_id)->toBe($this->wsA->id);
});

test('a stale current_workspace_id is ignored', function () {
    // Even if the column points at B, membership is re-checked on every request.
    $this->alice->forceFill(['current_workspace_id' => $this->wsB->id])->save();

    $this->actingAs($this->alice)->get('/settings/members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('workspace.id', $this->wsA->id)
            ->where('members', fn ($members) => collect($members)->pluck('email')->all() === [$this->alice->email])
            ->where('invitations', []));
});

test('another workspace\'s members and invitations are never listed', function () {
    $this->actingAs($this->alice)->get('/settings/members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('members', fn ($m) => ! collect($m)->pluck('email')->contains($this->bob->email))
            ->where('invitations', fn ($i) => collect($i)->isEmpty()));
});

test('another workspace\'s invitation cannot be revoked', function () {
    $this->actingAs($this->alice)->delete("/settings/invitations/{$this->bInvite->id}")->assertNotFound();

    expect(WorkspaceInvitation::withoutGlobalScopes()->find($this->bInvite->id))->not->toBeNull();
});

test('another workspace\'s member cannot be changed or removed', function () {
    $this->actingAs($this->alice)->patch("/settings/members/{$this->bob->id}", ['role' => 'agent'])->assertNotFound();
    $this->actingAs($this->alice)->delete("/settings/members/{$this->bob->id}")->assertNotFound();

    expect($this->bob->roleIn($this->wsB))->toBe(WorkspaceRole::Owner);
});

test('a removed member loses access on the next request', function () {
    $agent = memberOf($this->wsA, WorkspaceRole::Agent);

    $this->actingAs($this->alice)->delete("/settings/members/{$agent->id}")->assertRedirect();

    $this->actingAs($agent->fresh())->get('/dashboard')->assertRedirect('/workspaces/create');
});

test('agents cannot invite, change roles or edit settings', function () {
    $agent = memberOf($this->wsA, WorkspaceRole::Agent);
    $admin = memberOf($this->wsA, WorkspaceRole::Admin);

    $this->actingAs($agent)->post('/settings/invitations', ['email' => 'x@example.com', 'role' => 'agent'])->assertForbidden();
    $this->actingAs($agent)->patch("/settings/members/{$admin->id}", ['role' => 'agent'])->assertForbidden();
    $this->actingAs($agent)->patch('/settings/workspace', ['name' => 'Hacked', 'timezone' => 'UTC'])->assertForbidden();

    expect($this->wsA->fresh()->name)->toBe('Alice Co');
});

test('admins manage agents but not the owner or other admins', function () {
    $admin = memberOf($this->wsA, WorkspaceRole::Admin);
    $admin2 = memberOf($this->wsA, WorkspaceRole::Admin);
    $agent = memberOf($this->wsA, WorkspaceRole::Agent);

    $this->actingAs($admin)->delete("/settings/members/{$this->alice->id}")->assertForbidden();
    $this->actingAs($admin)->patch("/settings/members/{$admin2->id}", ['role' => 'agent'])->assertForbidden();
    $this->actingAs($admin)->post('/settings/invitations', ['email' => 'y@example.com', 'role' => 'admin'])->assertSessionHasErrors('role');
    $this->actingAs($admin)->delete("/settings/members/{$agent->id}")->assertRedirect();

    expect($agent->fresh()->belongsToWorkspace($this->wsA))->toBeFalse();
});

test('the owner can promote and demote, but never hand out ownership', function () {
    $agent = memberOf($this->wsA, WorkspaceRole::Agent);

    $this->actingAs($this->alice)->patch("/settings/members/{$agent->id}", ['role' => 'admin'])->assertRedirect();
    expect($agent->roleIn($this->wsA))->toBe(WorkspaceRole::Admin);

    $this->actingAs($this->alice)->patch("/settings/members/{$agent->id}", ['role' => 'owner'])->assertSessionHasErrors('role');
});

test('the owner cannot leave; others can', function () {
    $agent = memberOf($this->wsA, WorkspaceRole::Agent);

    $this->actingAs($this->alice)->post("/workspaces/{$this->wsA->id}/leave")->assertStatus(422);
    $this->actingAs($agent)->post("/workspaces/{$this->wsA->id}/leave")->assertRedirect('/dashboard');

    expect($agent->fresh()->belongsToWorkspace($this->wsA))->toBeFalse();
});

test('users switch between their workspaces', function () {
    $this->wsB->users()->attach($this->alice->id, ['role' => 'agent']);

    $this->actingAs($this->alice)->post("/workspaces/{$this->wsB->id}/switch")->assertRedirect('/dashboard');

    $this->actingAs($this->alice->fresh())->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('workspace.id', $this->wsB->id)
            ->where('workspace.role', 'agent')
            ->where('workspaces', fn ($list) => count($list) === 2));
});

test('a suspended workspace blocks the app', function () {
    $this->wsA->update(['status' => Workspace::STATUS_SUSPENDED]);

    $this->actingAs($this->alice)->get('/dashboard')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('workspace-suspended'));
});

test('users without a workspace are asked to create one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/workspaces/create');

    $this->actingAs($user)->post('/workspaces', ['name' => 'New Co'])->assertRedirect('/dashboard');

    expect($user->fresh()->currentWorkspace->name)->toBe('New Co')
        ->and($user->fresh()->roleIn($user->fresh()->currentWorkspace))->toBe(WorkspaceRole::Owner);
});

test('workspace settings can be updated by the owner', function () {
    $this->actingAs($this->alice)
        ->patch('/settings/workspace', ['name' => 'Alice Pvt Ltd', 'timezone' => 'Asia/Dubai'])
        ->assertRedirect();

    expect($this->wsA->fresh())->name->toBe('Alice Pvt Ltd')->timezone->toBe('Asia/Dubai');
});
