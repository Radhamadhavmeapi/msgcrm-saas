<?php

use App\Models\User;
use App\Support\AppVersion;
use App\Support\PlatformVersion;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

test('Settings → About shows the platform version, and the app version inside the Android app', function () {
    $this->withoutVite();
    $u = User::factory()->withWorkspace('Co')->create();

    $this->actingAs($u)->get('/settings/about')->assertInertia(fn (Assert $p) => $p->component('settings/about')
        ->where('platform.label', PlatformVersion::get()['label'])->where('appVersion', null));
    $this->actingAs($u)->get('/settings/about', ['X-App-Version' => '1.2.0+7'])->assertInertia(fn (Assert $p) => $p->where('appVersion', ['name' => '1.2.0', 'code' => 7]));
    $this->actingAs($u)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('platform.label'));

    expect(PlatformVersion::get()['label'])->toMatch('/^(v\d{4}\.\d{2}\.\d{2} · [0-9a-f]{7}|dev)$/')
        ->and(AppVersion::fromRequest(Request::create('/', 'GET', server: ['HTTP_X_APP_VERSION' => 'evil<script>'])))->toBeNull();
});
