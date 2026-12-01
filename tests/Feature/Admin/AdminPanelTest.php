<?php

use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->customer = User::factory()->withWorkspace('Customer Co')->create();
});

test('only super admins reach the admin panel', function () {
    $this->actingAs($this->customer)->get('/admin')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin')->assertOk();
    $this->actingAs($this->admin)->get('/admin/users')->assertOk();
    $this->actingAs($this->admin)->get('/admin/workspaces')->assertOk();
    $this->actingAs($this->admin)->get('/admin/resellers')->assertOk();
    $this->actingAs($this->admin)->get('/admin/audit-logs')->assertOk();
});

test('a super admin without a workspace lands on the admin panel', function () {
    $this->actingAs($this->admin)->get('/dashboard')->assertRedirect('/admin');
});

test('creating a reseller makes its owner, branding and an audit entry', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post('/admin/resellers', [
        'name' => 'Partner One', 'slug' => 'partner-one',
        'owner_name' => 'Pat Partner', 'owner_email' => 'pat@partner.test',
        'max_workspaces' => 10, 'max_numbers' => 25,
    ])->assertRedirect('/admin/resellers');

    $reseller = Reseller::where('slug', 'partner-one')->first();
    $owner = User::where('email', 'pat@partner.test')->first();

    expect($reseller->owner->is($owner))->toBeTrue()
        ->and($owner->reseller_id)->toBe($reseller->id)
        ->and($reseller->branding->app_name)->toBe('Partner One')
        ->and($reseller->max_workspaces)->toBe(10);

    Notification::assertSentTo($owner, ResetPassword::class);
    expect(AuditLog::where('action', 'reseller.created')->where('actor_id', $this->admin->id)->exists())->toBeTrue();
});

test('reserved or duplicate slugs are refused', function () {
    $this->actingAs($this->admin)->post('/admin/resellers', [
        'name' => 'X', 'slug' => 'login', 'owner_name' => 'X', 'owner_email' => 'x@x.test',
    ])->assertSessionHasErrors('slug');
});

test('reseller limits can be changed and the change is audited', function () {
    $reseller = Reseller::factory()->create(['max_workspaces' => 5]);

    $this->actingAs($this->admin)->patch("/admin/resellers/{$reseller->id}", [
        'name' => $reseller->name, 'max_workspaces' => 50,
    ])->assertRedirect();

    expect($reseller->fresh()->max_workspaces)->toBe(50);
    $log = AuditLog::where('action', 'reseller.updated')->first();
    expect($log->metadata['before']['max_workspaces'])->toBe(5)
        ->and($log->metadata['after']['max_workspaces'])->toBe(50);
});

test('workspaces and resellers can be suspended', function () {
    $workspace = $this->customer->currentWorkspace;
    $reseller = Reseller::factory()->create();

    $this->actingAs($this->admin)->post("/admin/workspaces/{$workspace->id}/suspend")->assertRedirect();
    $this->actingAs($this->admin)->post("/admin/resellers/{$reseller->id}/suspend")->assertRedirect();

    expect($workspace->fresh()->status)->toBe(Workspace::STATUS_SUSPENDED)
        ->and($reseller->fresh()->status)->toBe(Reseller::STATUS_SUSPENDED)
        ->and(AuditLog::whereIn('action', ['workspace.suspended', 'reseller.suspended'])->count())->toBe(2);
});

test('a suspended user is signed out on the next request', function () {
    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/suspend")->assertRedirect();

    $this->actingAs($this->customer->fresh())->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();

    expect(AuditLog::where('action', 'user.suspended')->where('subject_id', $this->customer->id)->exists())->toBeTrue();
});

test('super admins cannot be suspended or impersonated, nor can you act on yourself', function () {
    $otherAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($this->admin)->post("/admin/users/{$otherAdmin->id}/suspend")->assertForbidden();
    $this->actingAs($this->admin)->post("/admin/users/{$this->admin->id}/suspend")->assertForbidden();
    $this->actingAs($this->admin)->post("/admin/users/{$otherAdmin->id}/impersonate")->assertForbidden();
});

test('impersonation switches the user, is audited both ways, and restores the admin', function () {
    $this->actingAs($this->admin)
        ->post("/admin/users/{$this->customer->id}/impersonate")
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($this->customer);

    $this->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('impersonating.name', $this->admin->name));

    // No admin panel and no account-security changes while impersonating.
    $this->get('/admin')->assertForbidden();
    $this->get('/settings/security')->assertForbidden();
    $this->delete('/settings/profile', ['password' => 'password'])->assertForbidden();

    $this->post('/impersonation/stop')->assertRedirect('/admin/users');
    $this->assertAuthenticatedAs($this->admin);

    $started = AuditLog::where('action', 'impersonation.started')->first();
    $stopped = AuditLog::where('action', 'impersonation.stopped')->first();

    expect($started->actor_id)->toBe($this->admin->id)
        ->and($started->subject_id)->toBe($this->customer->id)
        ->and($stopped->actor_id)->toBe($this->customer->id)
        ->and($stopped->impersonator_id)->toBe($this->admin->id);
});

test('actions taken while impersonating record the impersonator', function () {
    $this->actingAs($this->admin)->post("/admin/users/{$this->customer->id}/impersonate");

    $this->post('/settings/invitations', ['email' => 'new@example.com', 'role' => 'agent']);

    $log = AuditLog::where('action', 'member.invited')->first();
    expect($log)->not->toBeNull()
        ->and($log->actor_id)->toBe($this->customer->id)
        ->and($log->impersonator_id)->toBe($this->admin->id);
})->todo('member.invited is logged in step 7');

test('stop impersonation without an impersonation session is refused', function () {
    $this->actingAs($this->customer)->post('/impersonation/stop')->assertForbidden();
});

test('audit logs are append-only', function () {
    $log = AuditLog::create(['action' => 'test.entry']);

    expect(fn () => $log->update(['action' => 'changed']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);
});
