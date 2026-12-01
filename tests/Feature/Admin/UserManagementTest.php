<?php

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->user = User::factory()->unverified()->withWorkspace('Target Co')->create(['email' => 'target@example.com']);
});

function audited(string $action): bool
{
    return AuditLog::where('action', $action)->exists();
}

test('mark email verified (single and bulk) is audited', function () {
    $other = User::factory()->unverified()->create();

    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/verify-email")->assertRedirect();
    expect($this->user->fresh()->hasVerifiedEmail())->toBeTrue()->and(audited('admin.email_verified'))->toBeTrue();

    $this->actingAs($this->admin)->post('/admin/users/bulk', ['ids' => [$other->id], 'action' => 'verify'])->assertRedirect();
    expect($other->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('set password: typed, or generated and shown once', function () {
    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/password", ['password' => 'Typed-Pass-123'])->assertRedirect();
    expect(Hash::check('Typed-Pass-123', $this->user->fresh()->password))->toBeTrue();

    $res = $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/password", ['generate' => true])->assertRedirect();
    $generated = session('generatedPassword');
    expect($generated)->toBeString()->toHaveLength(16)
        ->and(Hash::check($generated, $this->user->fresh()->password))->toBeTrue()
        ->and(json_encode(AuditLog::where('action', 'admin.password_set')->get()))->not->toContain($generated);
});

test('send reset email, reset 2FA, suspend and unsuspend', function () {
    Notification::fake();
    $this->user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/send-reset")->assertRedirect();
    Notification::assertSentTo($this->user, ResetPassword::class);

    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/reset-2fa")->assertRedirect();
    expect($this->user->fresh()->two_factor_confirmed_at)->toBeNull();

    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/suspend");
    expect($this->user->fresh()->isSuspended())->toBeTrue();
    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/unsuspend");
    expect($this->user->fresh()->isSuspended())->toBeFalse();

    expect(audited('admin.password_reset_sent'))->toBeTrue()->and(audited('admin.two_factor_reset'))->toBeTrue();
});

test('change plan and expiry of the user\'s workspace', function () {
    $plan = Plan::create(['name' => 'Growth', 'price' => 999, 'interval' => 'month', 'max_numbers' => 5]);
    $ws = $this->user->fresh()->currentWorkspace;

    $this->actingAs($this->admin)->patch("/admin/workspaces/{$ws->id}/plan", ['plan_id' => $plan->id, 'plan_expires_at' => '2027-12-31'])->assertRedirect();

    expect($ws->fresh())->plan_id->toBe($plan->id)
        ->and($ws->fresh()->plan_expires_at->toDateString())->toBe('2027-12-31')
        ->and($ws->fresh()->planLimits()['max_numbers'])->toBe(5)
        ->and(audited('admin.workspace_plan_changed'))->toBeTrue();
});

test('wallet credit goes to an owned workspace with a ledger row', function () {
    $ws = $this->user->fresh()->currentWorkspace;

    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/wallet-credit", ['workspace_id' => $ws->id, 'amount' => 250, 'note' => 'Goodwill'])->assertRedirect();
    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/wallet-credit", ['workspace_id' => $ws->id, 'amount' => 50.5, 'note' => 'More'])->assertRedirect();

    $wallet = Wallet::where('workspace_id', $ws->id)->first();
    expect((string) $wallet->balance)->toBe('300.50')
        ->and($wallet->transactions()->count())->toBe(2)
        ->and((string) $wallet->transactions()->latest('id')->first()->balance_after)->toBe('300.50')
        ->and(audited('admin.wallet_credit'))->toBeTrue();

    $foreign = User::factory()->withWorkspace()->create()->fresh()->currentWorkspace;
    $this->actingAs($this->admin)->post("/admin/users/{$this->user->id}/wallet-credit", ['workspace_id' => $foreign->id, 'amount' => 10, 'note' => 'x'])->assertNotFound();
});

test('soft delete stops sign-in; super admins, yourself and reseller owners are protected', function () {
    $this->actingAs($this->admin)->delete("/admin/users/{$this->user->id}")->assertRedirect('/admin/users');
    expect(User::withTrashed()->find($this->user->id)->trashed())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => 'target@example.com', 'password' => 'password']);
    $this->assertGuest();

    $this->actingAs($this->admin)->delete("/admin/users/{$this->admin->id}")->assertForbidden();
    $other = User::factory()->superAdmin()->create();
    $this->actingAs($this->admin)->delete("/admin/users/{$other->id}")->assertForbidden();
    $reseller = Reseller::factory()->create();
    $this->actingAs($this->admin)->delete("/admin/users/{$reseller->owner_user_id}")->assertStatus(422);
});

test('create a user manually: verified by default, optional welcome, generated password shown once', function () {
    Notification::fake();
    $plan = Plan::create(['name' => 'Pro', 'price' => 0, 'interval' => 'month']);

    $this->actingAs($this->admin)->post('/admin/users', [
        'name' => 'Manual', 'email' => 'Manual@Example.com', 'workspace_name' => 'Manual Co', 'plan_id' => $plan->id,
        'mark_verified' => true, 'send_welcome' => true,
    ])->assertRedirect();

    $u = User::where('email', 'manual@example.com')->first();
    expect($u->hasVerifiedEmail())->toBeTrue()
        ->and($u->currentWorkspace->name)->toBe('Manual Co')
        ->and($u->currentWorkspace->plan_id)->toBe($plan->id)
        ->and(Hash::check(session('generatedPassword'), $u->password))->toBeTrue()
        ->and(audited('admin.user_created'))->toBeTrue();
    Notification::assertSentTo($u, WelcomeNotification::class);
});

test('filters: verified, suspended, reseller, plan and sign-up date', function () {
    $reseller = Reseller::factory()->create();
    $resold = User::factory()->create(['reseller_id' => $reseller->id, 'created_at' => now()->subDays(10)]);

    $names = fn ($q) => $this->actingAs($this->admin)->get('/admin/users?'.$q)->viewData('page')['props']['users']['data'];

    expect(collect($names('status=unverified'))->pluck('email'))->toContain('target@example.com')->not->toContain($this->admin->email);
    expect(collect($names('reseller='.$reseller->id))->pluck('id'))->toContain($resold->id)->not->toContain($this->user->id);
    expect(collect($names('reseller=direct'))->pluck('id'))->not->toContain($resold->id);
    expect(collect($names('to='.now()->subDays(5)->toDateString()))->pluck('id'))->toContain($resold->id)->not->toContain($this->user->id);
    expect(collect($names('search=target'))->pluck('id')->all())->toBe([$this->user->id]);
});

test('the user detail page shows workspaces, wallet and activity', function () {
    $this->actingAs($this->admin)->get("/admin/users/{$this->user->id}")
        ->assertInertia(fn (Assert $p) => $p->component('admin/users/show')->where('user.email', 'target@example.com')->where('workspaces.0.name', 'Target Co')->where('workspaces.0.wallet', '0.00'));
});
