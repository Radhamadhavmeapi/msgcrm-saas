<?php

use App\Enums\WorkspaceRole;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Permissions\AdminPermissions;
use App\Support\Permissions\WorkspacePermissions;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->super = User::factory()->superAdmin()->create();
});

function subAdmin(array $permissions): User
{
    $role = AdminRole::create(['name' => 'Role '.uniqid(), 'permissions' => $permissions]);

    return User::factory()->create(['admin_role_id' => $role->id]);
}

// ---- Platform: sub-admins --------------------------------------------------------------------

test('sub-admin view permission opens a module read-only and nothing else', function () {
    $support = subAdmin(['users.view', 'overview.view']);
    $target = User::factory()->create();

    $this->actingAs($support)->get('/admin')->assertOk();
    $this->actingAs($support)->get('/admin/users')->assertOk();
    $this->actingAs($support)->get("/admin/users/{$target->id}")->assertOk();
    $this->actingAs($support)->post("/admin/users/{$target->id}/suspend")->assertForbidden();
    $this->actingAs($support)->get('/admin/payments')->assertForbidden();
    $this->actingAs($support)->get('/admin/settings/general')->assertForbidden();
    $this->actingAs($support)->get('/admin/roles')->assertForbidden();
    expect($target->fresh()->suspended_at)->toBeNull();
});

test('sub-admin manage permission allows changes, never on admins, never super-only actions', function () {
    $ops = subAdmin(['users.manage']);
    $customer = User::factory()->create();
    $otherAdmin = subAdmin(['users.view']);

    $this->actingAs($ops)->post("/admin/users/{$customer->id}/suspend")->assertRedirect();
    expect($customer->fresh()->suspended_at)->not->toBeNull();
    $this->actingAs($ops)->post("/admin/users/{$otherAdmin->id}/suspend")->assertForbidden();
    $this->actingAs($ops)->post("/admin/users/{$this->super->id}/suspend")->assertForbidden();
    $this->actingAs($ops)->post("/admin/users/{$customer->id}/impersonate", ["reason" => "Support request"])->assertForbidden();
    $this->actingAs($ops)->post("/admin/users/{$customer->id}/platform-role", ['role' => 'super_admin'])->assertForbidden();
    $this->actingAs($ops)->post("/admin/users/{$customer->id}/reseller", ['name' => 'X'])->assertForbidden();
    $this->actingAs($ops)->get('/admin')->assertForbidden(); // overview not granted
});

test('every admin module maps to its own view and manage permission', function (string $module, string $path) {
    $viewer = subAdmin(["{$module}.view"]);
    $none = subAdmin([]);
    $this->actingAs($viewer)->get($path)->assertSuccessful();
    $this->actingAs($none)->get($path)->assertForbidden();
    expect(AdminPermissions::forRoute(app('router')->getRoutes()->match(Illuminate\Http\Request::create($path))->getName(), 'POST'))->toBe([$module, 'manage']);
})->with([
    ['overview', '/admin'], ['users', '/admin/users'], ['workspaces', '/admin/workspaces'], ['resellers', '/admin/resellers'],
    ['numbers', '/admin/numbers'], ['plans', '/admin/plans'], ['payments', '/admin/payments'], ['payments', '/admin/invoices'],
    ['coupons', '/admin/coupons'], ['announcements', '/admin/announcements'], ['settings', '/admin/settings/general'],
    ['audit', '/admin/audit-logs'], ['system', '/admin/system'],
]);

test('sub-admins only see their modules in the shared props', function () {
    $finance = subAdmin(['payments.manage', 'coupons.view']);
    $this->actingAs($finance)->get('/admin/payments')->assertInertia(fn (Assert $p) => $p
        ->where('access.admin', true)->where('access.superAdmin', false)
        ->where('access.adminModules', ['payments' => 'manage', 'coupons' => 'view']));
});

// ---- Platform: super admin management ---------------------------------------------------------

test('super admin creates, edits and deletes sub-admin roles; all audited', function () {
    $this->actingAs($this->super)->post('/admin/roles', ['name' => 'Support', 'permissions' => ['users.view', 'numbers.manage']])->assertRedirect();
    $role = AdminRole::firstWhere('name', 'Support');
    expect($role->permissions)->toBe(['users.view', 'numbers.manage']);

    $this->actingAs($this->super)->post('/admin/roles', ['name' => 'Bad', 'permissions' => ['roles.manage']])->assertSessionHasErrors('permissions.0');
    $this->actingAs($this->super)->put("/admin/roles/{$role->id}", ['name' => 'Support', 'permissions' => ['users.manage']])->assertRedirect();
    $member = User::factory()->create(['admin_role_id' => $role->id]);
    $this->actingAs($this->super)->delete("/admin/roles/{$role->id}")->assertRedirect();
    expect($member->fresh()->admin_role_id)->toBeNull();
    $this->actingAs($member->fresh())->get('/admin/users')->assertForbidden();

    expect(AuditLog::whereIn('action', ['admin.role_created', 'admin.role_updated', 'admin.role_deleted'])->count())->toBe(3);
    expect(AuditLog::firstWhere('action', 'admin.role_updated')->metadata)->toMatchArray(['added' => ['users.manage'], 'removed' => ['users.view', 'numbers.manage']]);
});

test('super admin promotes and revokes; the last super admin cannot be demoted', function () {
    $role = AdminRole::create(['name' => 'Support', 'permissions' => ['users.view']]);
    $u = User::factory()->create();

    $this->actingAs($this->super)->post("/admin/users/{$u->id}/platform-role", ['role' => 'sub_admin', 'admin_role_id' => $role->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($u->fresh())->admin_role_id->toBe($role->id)->is_super_admin->toBeFalse();
    $this->actingAs($u->fresh())->get('/admin/users')->assertOk();

    $this->actingAs($this->super)->post("/admin/users/{$u->id}/platform-role", ['role' => 'super_admin'])->assertRedirect()->assertSessionHasNoErrors();
    expect($u->fresh())->is_super_admin->toBeTrue()->admin_role_id->toBeNull();

    // Two supers: one may step down. Then the remaining one is the last and is protected.
    $this->actingAs($u->fresh())->post("/admin/users/{$this->super->id}/platform-role", ['role' => 'none'])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->super->fresh()->is_super_admin)->toBeFalse();
    $this->actingAs($u->fresh())->post("/admin/users/{$u->id}/platform-role", ['role' => 'none'])->assertSessionHasErrors('role');
    expect($u->fresh()->is_super_admin)->toBeTrue();

    expect(AuditLog::where('action', 'admin.platform_role_changed')->count())->toBe(3);
});

test('super admin makes a user a reseller and revokes it', function () {
    $u = User::factory()->create();
    $this->actingAs($this->super)->post("/admin/users/{$u->id}/reseller", ['name' => 'Acme Digital'])->assertRedirect()->assertSessionHasNoErrors();
    $reseller = Reseller::firstWhere('owner_user_id', $u->id);
    expect($reseller)->slug->toBe('acme-digital')->status->toBe('active')->and($reseller->branding)->not->toBeNull();
    $this->actingAs($u->fresh())->get('/reseller')->assertOk();

    $this->actingAs($this->super)->delete("/admin/users/{$u->id}/reseller")->assertRedirect();
    expect($reseller->fresh()->status)->toBe('suspended');
    $this->actingAs($u->fresh())->get('/reseller')->assertForbidden();

    $this->actingAs($this->super)->post("/admin/users/{$u->id}/reseller")->assertRedirect()->assertSessionHasNoErrors();
    expect($reseller->fresh()->status)->toBe('active');
    expect(AuditLog::where('action', 'admin.reseller_granted')->count())->toBe(2)->and(AuditLog::where('action', 'admin.reseller_revoked')->count())->toBe(1);

    $this->actingAs($this->super)->post("/admin/users/{$this->super->id}/reseller", ['name' => 'Nope'])->assertStatus(422);
});

// ---- Workspace roles -------------------------------------------------------------------------

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Acme')->create();
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->member = function (WorkspaceRole $role): User {
        $u = User::factory()->create();
        $this->ws->users()->attach($u->id, ['role' => $role->value]);
        $u->switchWorkspace($this->ws);

        return $u->fresh();
    };
});

test('viewer is read-only: sees modules, changes nothing, no developer/billing by default', function () {
    $viewer = ($this->member)(WorkspaceRole::Viewer);

    $this->actingAs($viewer)->get('/contacts')->assertOk();
    $this->actingAs($viewer)->get('/campaigns')->assertOk();
    $this->actingAs($viewer)->post('/contacts', ['phone' => '919800000001', 'name' => 'X'])->assertForbidden();
    $this->actingAs($viewer)->post('/templates', ['name' => 'T', 'type' => 'text', 'body' => 'Hi'])->assertForbidden();
    $this->actingAs($viewer)->get('/developer')->assertForbidden();
    $this->actingAs($viewer)->get('/billing')->assertForbidden();
    $this->actingAs($viewer)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('access.modules.contacts', 'view')->where('access.modules.developer', null));
});

test('every workspace module is enforced for view and manage', function (string $module, string $path) {
    $viewer = ($this->member)(WorkspaceRole::Viewer);
    $this->ws->forceFill(['role_permissions' => ['viewer' => [$module => null]]])->save();
    $this->actingAs($viewer)->get($path)->assertForbidden();
    $this->ws->forceFill(['role_permissions' => ['viewer' => [$module => 'view']]])->save();
    $this->actingAs($viewer)->get($path)->assertSuccessful();
    expect(WorkspacePermissions::forRoute(app('router')->getRoutes()->match(Illuminate\Http\Request::create($path))->getName(), 'DELETE'))->toBe([$module, 'manage']);
})->with([
    ['numbers', '/numbers'], ['contacts', '/contacts'], ['templates', '/templates'], ['templates', '/media'], ['quick_send', '/quick-send'],
    ['campaigns', '/campaigns'], ['inbox', '/live-chat'], ['groups', '/groups'], ['links', '/links'], ['automation', '/automation'],
    ['flows', '/flows'], ['ai', '/ai'], ['reports', '/reports'], ['developer', '/developer'], ['integrations', '/integrations'],
    ['billing', '/billing'], ['settings', '/settings/members'],
]);

test('owner customises role permissions; others cannot; audited and resettable', function () {
    $agent = ($this->member)(WorkspaceRole::Agent);
    $admin = ($this->member)(WorkspaceRole::Admin);

    $this->actingAs($agent)->post('/contacts', ['phone' => '919800000001', 'name' => 'Asha'])->assertRedirect();

    $matrix = WorkspacePermissions::sanitize(['agent' => [...WorkspacePermissions::matrix($this->ws, 'agent'), 'contacts' => 'view']]);
    $this->actingAs($admin)->put('/settings/roles', ['matrix' => $matrix])->assertForbidden();
    $this->actingAs($this->owner)->put('/settings/roles', ['matrix' => $matrix])->assertRedirect();

    $this->actingAs($agent)->post('/contacts', ['phone' => '919800000002', 'name' => 'Bala'])->assertForbidden();
    $this->actingAs($agent)->get('/contacts')->assertOk();
    expect(AuditLog::where('action', 'workspace.roles_updated')->first()->metadata['changes'])->toContain('agent.contacts: manage -> view');

    $this->actingAs($this->owner)->put('/settings/roles', ['matrix' => [], 'reset' => true])->assertRedirect();
    expect($this->ws->fresh()->role_permissions)->toBeNull();
    $this->actingAs($agent)->post('/contacts', ['phone' => '919800000003', 'name' => 'Chitra'])->assertRedirect();
});

test('owner always has full access, even with a hostile stored matrix', function () {
    $this->ws->forceFill(['role_permissions' => ['owner' => ['contacts' => null], 'admin' => ['contacts' => null]]])->save();
    $this->actingAs($this->owner)->get('/contacts')->assertOk();
    expect(WorkspacePermissions::matrix($this->ws->fresh(), 'owner'))->each->toBe('manage');
});

test('admins invite and manage agents and viewers, but not other admins', function () {
    $admin = ($this->member)(WorkspaceRole::Admin);
    $other = ($this->member)(WorkspaceRole::Admin);
    $agent = ($this->member)(WorkspaceRole::Agent);

    $this->actingAs($admin)->post('/settings/invitations', ['email' => 'v@example.com', 'role' => 'viewer'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->patch("/settings/members/{$agent->id}", ['role' => 'viewer'])->assertRedirect()->assertSessionHasNoErrors();
    expect($agent->roleIn($this->ws))->toBe(WorkspaceRole::Viewer);
    $this->actingAs($admin)->patch("/settings/members/{$other->id}", ['role' => 'viewer'])->assertForbidden();
    $this->actingAs($admin)->patch("/settings/members/{$agent->id}", ['role' => 'admin'])->assertSessionHasErrors('role');
});
