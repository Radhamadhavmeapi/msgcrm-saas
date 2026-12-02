<?php

use App\Models\User;
use App\Support\Audit;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Test@Example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Taken@Example.com',
        ]);

    $response
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('profile.edit'));
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});
test('changing the email needs the current password and tells the old address', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $mails = [];
    Event::listen(MessageSending::class, function ($e) use (&$mails) {
        $mails[] = array_keys($e->message->getTo() ? collect($e->message->getTo())->mapWithKeys(fn ($a) => [$a->getAddress() => 1])->all() : []);
    });

    $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => 'new@example.com'])->assertSessionHasErrors('current_password');
    $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => 'new@example.com', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    expect($user->fresh()->email)->toBe('old@example.com');

    // Name only: no password needed.
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Renamed', 'email' => 'old@example.com'])->assertSessionHasNoErrors();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Renamed', 'email' => 'new@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('new@example.com')->and($mails)->toContain(['old@example.com']);
});

test('the email cannot be changed while impersonating', function () {
    $user = User::factory()->create(['email' => 'victim@example.com']);
    $this->actingAs($user)->withSession([Audit::IMPERSONATOR_SESSION_KEY => 999])
        ->patch(route('profile.update'), ['name' => $user->name, 'email' => 'admin-owned@example.com', 'current_password' => 'password'])
        ->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe('victim@example.com');
});
