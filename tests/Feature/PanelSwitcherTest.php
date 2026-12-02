<?php

use App\Models\Reseller;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a user with workspace, reseller and admin access gets all three panels', function () {
    $user = User::factory()->withWorkspace()->superAdmin()->create();
    Reseller::factory()->create(['owner_user_id' => $user->id]);

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('panels', fn ($panels) => collect($panels)->pluck('key')->all() === ['workspace', 'reseller', 'admin']));
});

test('a plain workspace user has one panel (the pill is hidden)', function () {
    $this->actingAs(User::factory()->withWorkspace()->create())->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('panels', fn ($panels) => count($panels) === 1));
});

test('the last panel is remembered and login goes back to it', function () {
    $user = User::factory()->withWorkspace()->superAdmin()->create(['password' => bcrypt('secret-pass-1')]);

    $this->actingAs($user)->get('/admin')->assertOk();
    expect($user->fresh()->last_panel)->toBe('admin');
    $this->actingAs($user)->get('/settings/profile')->assertOk();
    expect($user->fresh()->last_panel)->toBe('admin'); // shared pages do not change it

    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect('/admin');

    $this->get('/dashboard')->assertOk();
    expect($user->fresh()->last_panel)->toBe('workspace');
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect('/dashboard');
});

test('a remembered panel the user lost access to falls back to the app', function () {
    $user = User::factory()->withWorkspace()->create(['password' => bcrypt('secret-pass-1'), 'last_panel' => 'admin']);

    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect('/dashboard');
});
