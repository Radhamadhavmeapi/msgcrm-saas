<?php

use App\Models\AppRelease;
use App\Models\User;
use App\Support\Followups\Journey;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('dashboard offers the latest APK and the iPhone guide; never inside the Android app; × hides it for good', function () {
    AppRelease::create(['version_code' => 10002, 'version_name' => '1.0.2', 'apk_path' => 'x.apk', 'apk_size' => 5_000_000, 'status' => 'published', 'published_at' => now()]);
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('getApp.android.version', '1.0.2')->where('getApp.android.size', 5_000_000)
        ->where('getApp.android.url', url('/app/download/10002.apk'))->where('getApp.pageUrl', url('/app')));

    $this->actingAs($user)->withHeader('X-App-Version', '1.0.2+10002')->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('getApp', null));
    $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) wv MsgCRMApp/1.0.2+10002')->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('getApp', null));

    $this->actingAs($user)->post('/banners/dismiss', ['id' => 'get-app']);
    $this->actingAs($user->fresh())->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('getApp', null));
});

test('home-screen app: manifest opens the dashboard, iPhone tags and launch screens are in the page', function () {
    $this->get('/manifest.webmanifest')->assertJsonPath('start_url', '/dashboard')->assertJsonPath('display', 'standalone')
        ->assertJsonPath('id', '/live-chat?source=pwa')->assertJsonPath('name', 'MsgCRM');

    $html = $this->get('/login')->assertOk()->getContent();
    expect($html)->toContain('viewport-fit=cover')
        ->toContain('name="apple-mobile-web-app-capable" content="yes"')
        ->toContain('name="apple-mobile-web-app-status-bar-style" content="black-translucent"')
        ->toContain('rel="apple-touch-icon"')
        ->toContain('rel="apple-touch-startup-image" media="(device-width: 390px) and (device-height: 844px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="/icons/splash-1170x2532.png');

    // The Android app's WebView already sits between the system bars: no edge-to-edge there.
    expect($this->withHeader('User-Agent', 'Mozilla/5.0 wv MsgCRMApp/1.0.2+10002')->get('/login')->getContent())->not->toContain('viewport-fit=cover');
});

test('welcome (J1) WhatsApp and email link the app, in English and Hinglish', function () {
    $j1 = Journey::defaultTemplates()['J1'];
    foreach (['whatsapp', 'email'] as $k) {
        expect($j1[$k])->toContain('📱 Get the app: login.msgcrm.in/app')
            ->and($j1["{$k}_hi"])->toContain('📱 App download karein: login.msgcrm.in/app');
    }
});
