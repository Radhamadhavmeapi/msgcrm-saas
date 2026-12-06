<?php

use App\Console\Commands\DemoAccounts;
use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Notification;

function actions(): array
{
    return AuditLog::orderBy('id')->pluck('action')->all();
}

test('logins, failed logins and logouts are audited', function () {
    $user = User::factory()->withWorkspace()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/logout');

    expect(actions())->toBe(['auth.failed', 'auth.login', 'auth.logout']);

    $failed = AuditLog::where('action', 'auth.failed')->first();
    expect($failed->metadata['email'])->toBe($user->email)
        ->and($failed->ip)->toBe('127.0.0.1')
        ->and(json_encode($failed->metadata))->not->toContain('wrong');
});

test('sign-up, password change and 2FA are audited', function () {
    $this->post('/register', ['phone' => '9876543210', 'name' => 'A', 'email' => 'a@example.com', 'password' => 'password', 'password_confirmation' => 'password']);
    $user = User::where('email', 'a@example.com')->first();
    $user->markEmailAsVerified();

    $this->actingAs($user)->put('/settings/password', [
        'current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->post('/user/two-factor-authentication');

    expect(actions())->toContain('auth.registered', 'security.password_changed', 'security.2fa_enabled');
});

test('team changes are audited with the workspace', function () {
    Notification::fake();
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->fresh()->currentWorkspace;
    $agent = User::factory()->create();
    $workspace->users()->attach($agent->id, ['role' => 'agent']);

    $this->actingAs($owner)->post('/settings/invitations', ['email' => 'x@example.com', 'role' => 'agent']);
    $this->actingAs($owner)->patch("/settings/members/{$agent->id}", ['role' => 'admin']);
    $this->actingAs($owner)->delete("/settings/members/{$agent->id}");
    $this->actingAs($owner)->patch('/settings/workspace', ['name' => 'Renamed', 'timezone' => 'UTC']);

    expect(actions())->toBe(['member.invited', 'member.role_changed', 'member.removed', 'workspace.updated']);
    expect(AuditLog::where('workspace_id', $workspace->id)->count())->toBe(4);

    $role = AuditLog::where('action', 'member.role_changed')->first();
    expect($role->metadata)->toMatchArray(['from' => 'agent', 'to' => 'admin'])
        ->and($role->actor_id)->toBe($owner->id);
});

test('reseller panel actions are audited', function () {
    Notification::fake();
    $reseller = Reseller::factory()->create();

    $this->actingAs($reseller->owner)->post('/reseller/customers', ['name' => 'C', 'email' => 'c@example.com', 'workspace_name' => 'C Co']);
    $this->actingAs($reseller->owner)->post('/reseller/branding', ['app_name' => 'New Name']);
    $this->actingAs($reseller->owner)->post('/reseller/domains', ['domain' => 'app.c-brand.com']);

    expect(actions())->toContain('reseller.customer_created', 'reseller.branding_updated', 'reseller.domain_added');
    expect(AuditLog::where('action', 'like', 'reseller.%')->pluck('reseller_id')->unique()->all())->toBe([$reseller->id]);
});

test('actions taken while impersonating record the impersonator', function () {
    Notification::fake();
    $admin = User::factory()->superAdmin()->create();
    $customer = User::factory()->withWorkspace()->create();

    $this->actingAs($admin)->post("/admin/users/{$customer->id}/impersonate", ["reason" => "Support request"]);
    $this->post('/settings/invitations', ['email' => 'new@example.com', 'role' => 'agent']);

    $invite = AuditLog::where('action', 'member.invited')->first();
    expect($invite->actor_id)->toBe($customer->id)->and($invite->impersonator_id)->toBe($admin->id);

    $login = AuditLog::where('action', 'auth.login')->where('actor_id', $customer->id)->first();
    expect($login->impersonator_id)->toBe($admin->id);
});

test('workspace owners can delete their account; workspaces go with it', function () {
    $owner = User::factory()->withWorkspace()->create();
    $workspaceId = $owner->current_workspace_id;

    $this->actingAs($owner)->delete('/settings/profile', ['password' => 'password'])->assertRedirect('/');

    expect(User::find($owner->id))->toBeNull()
        ->and(Workspace::find($workspaceId))->toBeNull()
        ->and(AuditLog::where('action', 'account.deleted')->value('metadata'))->toBe(['email' => $owner->email]);
});

test('demo accounts are created once and logins only go to the secrets file', function () {
    $file = tempnam(sys_get_temp_dir(), 'secrets');
    unlink($file);

    $this->artisan('msgsaas:demo-accounts', ['--secrets' => $file])
        ->doesntExpectOutputToContain('password=')
        ->assertSuccessful();

    expect(substr(sprintf('%o', fileperms($file)), -3))->toBe('600');
    $contents = file_get_contents($file);
    preg_match('/super_admin_password=(\S+)/', $contents, $m);

    $admin = User::where('email', DemoAccounts::ADMIN_EMAIL)->first();
    $customer = User::where('email', DemoAccounts::CUSTOMER_EMAIL)->first();
    $reseller = Reseller::where('slug', 'demo')->first();

    expect($admin->is_super_admin)->toBeTrue()
        ->and(Hash::check($m[1], $admin->password))->toBeTrue()
        ->and($reseller->owner->email)->toBe(DemoAccounts::RESELLER_EMAIL)
        ->and($reseller->branding->app_name)->toBe('Demo Connect')
        ->and($customer->currentWorkspace->name)->toBe('Demo Workspace')
        ->and($customer->currentWorkspace->reseller_id)->toBe($reseller->id);

    // Second run changes nothing and writes nothing.
    $this->artisan('msgsaas:demo-accounts', ['--secrets' => $file])->assertSuccessful();
    expect(file_get_contents($file))->toBe($contents)
        ->and(User::count())->toBe(3);

    unlink($file);
});

test('--reset --only renews just the chosen demo accounts', function () {
    $file = tempnam(sys_get_temp_dir(), 'secrets');
    unlink($file);
    $this->artisan('msgsaas:demo-accounts', ['--secrets' => $file])->assertSuccessful();
    $adminHash = User::where('email', DemoAccounts::ADMIN_EMAIL)->value('password');
    $resellerHash = User::where('email', DemoAccounts::RESELLER_EMAIL)->value('password');

    $this->artisan('msgsaas:demo-accounts', ['--secrets' => $file, '--reset' => true, '--only' => 'reseller,demo_workspace'])->assertSuccessful();

    expect(User::where('email', DemoAccounts::ADMIN_EMAIL)->value('password'))->toBe($adminHash)
        ->and(User::where('email', DemoAccounts::RESELLER_EMAIL)->value('password'))->not->toBe($resellerHash);
    $tail = substr(file_get_contents($file), strrpos(file_get_contents($file), '# msgsaas demo logins'));
    expect($tail)->not->toContain('super_admin_')->toContain('reseller_password=')->toContain('demo_workspace_password=');

    $this->artisan('msgsaas:demo-accounts', ['--secrets' => $file, '--reset' => true, '--only' => 'nobody'])->assertFailed();
    unlink($file);
});
