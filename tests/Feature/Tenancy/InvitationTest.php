<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Acme')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
});

function inviteAndCaptureLink($test, string $email, string $role = 'agent'): string
{
    Notification::fake();

    $test->actingAs($test->owner)
        ->post('/settings/invitations', ['email' => $email, 'role' => $role])
        ->assertRedirect();

    $url = null;
    Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, function ($n, $channels, AnonymousNotifiable $notifiable) use (&$url, $email) {
        $url = $n->url;

        return $notifiable->routes['mail'] === $email;
    });

    return parse_url($url, PHP_URL_PATH);
}

test('an invited new user signs up and joins with the given role', function () {
    $path = inviteAndCaptureLink($this, 'newhire@example.com', 'admin');

    $this->post('/logout');
    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('state', 'guest')->where('workspace', 'Acme'));

    $this->post(route('register.store'), ['phone' => '9876543210', 
        'name' => 'New Hire', 'email' => 'newhire@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ]);
    $user = User::where('email', 'newhire@example.com')->first();
    $user->markEmailAsVerified();

    // Invited users don't get an extra personal workspace.
    expect($user->workspaces()->count())->toBe(0);

    $this->actingAs($user)->get($path)->assertInertia(fn (Assert $page) => $page->where('state', 'ready'));
    $this->actingAs($user)->post("{$path}/accept")->assertRedirect('/dashboard');

    expect($user->fresh()->roleIn($this->workspace))->toBe(WorkspaceRole::Admin)
        ->and($user->fresh()->current_workspace_id)->toBe($this->workspace->id);
});

test('existing users also get an in-app notification', function () {
    Notification::fake();
    $existing = User::factory()->withWorkspace()->create();

    $this->actingAs($this->owner)->post('/settings/invitations', ['email' => $existing->email, 'role' => 'agent']);

    Notification::assertSentTo($existing, WorkspaceInvitationNotification::class,
        fn ($n, $channels) => in_array('database', $channels));
});

test('an invitation can only be accepted by its own email', function () {
    $path = inviteAndCaptureLink($this, 'right@example.com');
    $intruder = User::factory()->withWorkspace()->create(['email' => 'wrong@example.com']);

    $this->actingAs($intruder)->get($path)->assertInertia(fn (Assert $page) => $page->where('state', 'mismatch'));
    $this->actingAs($intruder)->post("{$path}/accept")->assertForbidden();

    expect($intruder->belongsToWorkspace($this->workspace))->toBeFalse();
});

test('expired, used and fake invitations are rejected', function () {
    $path = inviteAndCaptureLink($this, 'late@example.com');
    $user = User::factory()->create(['email' => 'late@example.com']);

    WorkspaceInvitation::withoutGlobalScopes()->update(['expires_at' => now()->subDay()]);
    $this->actingAs($user)->get($path)->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));
    $this->actingAs($user)->post("{$path}/accept")->assertNotFound();

    $this->actingAs($user)->get('/invitations/not-a-real-token')->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

test('tokens are stored hashed', function () {
    $path = inviteAndCaptureLink($this, 'hash@example.com');
    $token = basename($path);

    $row = WorkspaceInvitation::withoutGlobalScopes()->first();
    expect($row->token_hash)->toBe(hash('sha256', $token))->not->toBe($token);
});

test('members cannot be invited twice and revoked invitations stop working', function () {
    $this->actingAs($this->owner)->post('/settings/invitations', ['email' => $this->owner->email, 'role' => 'agent'])
        ->assertSessionHasErrors('email');

    $path = inviteAndCaptureLink($this, 'gone@example.com');
    $invite = WorkspaceInvitation::withoutGlobalScopes()->where('email', 'gone@example.com')->first();
    $this->actingAs($this->owner)->delete("/settings/invitations/{$invite->id}")->assertRedirect();

    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

test('signing up without an invitation creates a personal workspace', function () {
    $this->post('/logout');
    $this->post(route('register.store'), ['phone' => '9876543210', 
        'name' => 'Solo', 'email' => 'solo@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ]);

    $user = User::where('email', 'solo@example.com')->first();
    expect($user->workspaces()->count())->toBe(1)
        ->and($user->roleIn($user->currentWorkspace))->toBe(WorkspaceRole::Owner);
});
