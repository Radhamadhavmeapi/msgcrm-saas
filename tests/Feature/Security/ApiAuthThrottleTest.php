<?php

test('failed API authentications are limited per IP', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer msk_abcdefgh_'.str_repeat('x', 40)])->assertStatus(401);
    }
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer msk_abcdefgh_'.str_repeat('x', 40)])
        ->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
});
