<?php

use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;

test('admin bulk-suspends workspaces, one audit row each', function () {
    $admin = User::factory()->superAdmin()->create();
    $ws = Workspace::factory()->count(3)->create();

    $this->actingAs($admin)->post('/admin/workspaces/bulk', ['ids' => $ws->pluck('id')->all(), 'action' => 'suspend'])->assertRedirect();

    expect(Workspace::where('status', 'suspended')->count())->toBe(3)
        ->and(AuditLog::where('action', 'workspace.suspended')->count())->toBe(3);
});

test('admin bulk user actions skip super admins and yourself', function () {
    $admin = User::factory()->superAdmin()->create();
    $other = User::factory()->superAdmin()->create();
    $u = User::factory()->create();

    $this->actingAs($admin)->post('/admin/users/bulk', ['ids' => [$admin->id, $other->id, $u->id], 'action' => 'suspend'])->assertRedirect();

    expect($u->fresh()->isSuspended())->toBeTrue()
        ->and($admin->fresh()->isSuspended())->toBeFalse()
        ->and($other->fresh()->isSuspended())->toBeFalse();
});

test('non-admins cannot use admin bulk endpoints', function () {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->post('/admin/workspaces/bulk', ['ids' => [1], 'action' => 'suspend'])->assertForbidden();
});

test('reseller bulk actions only touch its own customers', function () {
    $reseller = Reseller::factory()->create();
    $own = Workspace::factory()->create(['reseller_id' => $reseller->id]);
    $foreign = Workspace::factory()->create(['reseller_id' => Reseller::factory()->create()->id]);

    $this->actingAs($reseller->owner)->post('/reseller/customers/bulk', ['ids' => [$own->id, $foreign->id], 'action' => 'suspend'])->assertRedirect();

    expect($own->fresh()->status)->toBe('suspended')
        ->and($foreign->fresh()->status)->toBe('active');
});

test('list filters return matching rows and counts', function () {
    $admin = User::factory()->superAdmin()->create();
    Workspace::factory()->suspended()->create(['name' => 'Gone Co']);
    Workspace::factory()->create(['name' => 'Live Co']);

    $this->actingAs($admin)->get('/admin/workspaces?status=suspended')
        ->assertInertia(fn ($page) => $page
            ->where('workspaces.data', fn ($rows) => collect($rows)->pluck('name')->all() === ['Gone Co'])
            ->where('counts.suspended', 1)
            ->where('counts.all', 2));
});
