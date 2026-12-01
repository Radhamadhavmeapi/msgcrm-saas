<?php

test('home redirects to the dashboard', function () {
    $this->get(route('home'))->assertRedirect('/dashboard');
});

test('guests are sent to login from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});
