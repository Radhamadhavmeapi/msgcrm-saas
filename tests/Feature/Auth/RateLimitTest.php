<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => RateLimiter::clear('login-ip|127.0.0.1'));

test('one IP is limited across many accounts', function () {
    foreach (range(1, 20) as $i) {
        $this->post(route('login.store'), ['email' => "nobody{$i}@example.com", 'password' => 'wrong-password']);
    }

    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests();

    $this->assertGuest();
});

test('sign up is throttled per IP', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('register.store'), ['phone' => '9876543210', 'name' => 'x', 'email' => 'bad']);
    }

    $this->post(route('register.store'), ['phone' => '9876543210', 
        'name' => 'Test',
        'email' => 'ok@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertTooManyRequests();
});

test('password reset requests are throttled per IP', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('password.email'), ['email' => "x{$i}@example.com"]);
    }

    $this->post(route('password.email'), ['email' => 'y@example.com'])->assertTooManyRequests();
});
