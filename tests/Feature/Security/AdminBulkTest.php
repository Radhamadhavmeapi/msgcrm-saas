<?php

use App\Models\AdminRole;
use App\Models\User;

test('a sub-admin cannot bulk-suspend other admins; a super admin can', function () {
    $role = AdminRole::create(['name' => 'Ops', 'permissions' => ['users.view', 'users.manage']]);
    $sub = User::factory()->create(['admin_role_id' => $role->id]);
    $otherSub = User::factory()->create(['admin_role_id' => $role->id]);
    $customer = User::factory()->create();

    $this->actingAs($sub)->post('/admin/users/bulk', ['ids' => [$otherSub->id, $customer->id], 'action' => 'suspend']);
    expect($otherSub->fresh()->suspended_at)->toBeNull()->and($customer->fresh()->suspended_at)->not->toBeNull();

    $super = User::factory()->create(['is_super_admin' => true]);
    $this->actingAs($super)->post('/admin/users/bulk', ['ids' => [$otherSub->id], 'action' => 'suspend']);
    expect($otherSub->fresh()->suspended_at)->not->toBeNull();
});
