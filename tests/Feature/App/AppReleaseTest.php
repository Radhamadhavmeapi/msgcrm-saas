<?php

use App\Models\AppRelease;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->withoutVite();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
});

function fakeApk(string $name = 'app-release.apk'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "PK\x03\x04".str_repeat('x', 2048));
}

test('admins upload a draft, publish it, and the app + download page see it; drafts stay hidden', function () {
    $this->actingAs($this->admin)->post('/admin/app-releases', ['version_code' => 10000, 'version_name' => '1.0.0', 'notes' => 'First release', 'required' => false, 'apk' => fakeApk()])->assertRedirect();
    $r = AppRelease::sole();
    expect($r->status)->toBe('draft')->and($r->sha256)->toHaveLength(64);
    Storage::disk('local')->assertExists($r->apk_path);

    // Draft: not offered anywhere public.
    $this->getJson('/api/app/latest')->assertNotFound();
    $this->get('/app/download/10000.apk')->assertNotFound();
    $this->get('/app')->assertInertia(fn (Assert $p) => $p->component('public/app-download')->where('latest', null));

    // Not an APK → rejected.
    $this->actingAs($this->admin)->post('/admin/app-releases', ['version_code' => 10001, 'version_name' => '1.0.1', 'apk' => UploadedFile::fake()->createWithContent('x.apk', 'hello')])->assertSessionHasErrors('apk');

    $this->actingAs($this->admin)->post("/admin/app-releases/{$r->id}/publish")->assertRedirect();
    $this->getJson('/api/app/latest')->assertOk()->assertJson(['version_name' => '1.0.0', 'version_code' => 10000, 'notes' => 'First release', 'required' => false, 'sha256' => $r->sha256])
        ->assertJsonPath('apk_url', url('/app/download/10000.apk'));
    $this->get('/app/download/10000.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
    $this->get('/app')->assertInertia(fn (Assert $p) => $p->where('latest.version_name', '1.0.0'));

    // A required newer release raises the minimum.
    $this->actingAs($this->admin)->post('/admin/app-releases', ['version_code' => 10100, 'version_name' => '1.1.0', 'required' => true, 'apk' => fakeApk()]);
    $this->actingAs($this->admin)->post('/admin/app-releases/'.AppRelease::where('version_code', 10100)->value('id').'/publish');
    $this->getJson('/api/app/latest')->assertJson(['version_code' => 10100, 'required' => true, 'min_version_code' => 10100]);

    // Customers cannot reach the admin page.
    $customer = User::factory()->withWorkspace('Co')->create();
    $this->actingAs($customer)->get('/admin/app-releases')->assertForbidden();
});

test('the app version from X-App-Version / User-Agent is tracked and old versions are listed', function () {
    AppRelease::create(['version_code' => 10100, 'version_name' => '1.1.0', 'apk_path' => 'app-releases/a.apk', 'status' => 'published', 'published_at' => now()]);
    $old = User::factory()->withWorkspace('Old')->create();
    $new = User::factory()->withWorkspace('New')->create();

    $this->actingAs($old)->get('/dashboard', ['X-App-Version' => '1.0.0+10000']);
    $this->actingAs($new)->get('/dashboard', ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/131 Mobile MsgCRMApp/1.1.0+10100']);
    expect($old->fresh()->app_version_code)->toBe(10000)->and($new->fresh()->app_version_name)->toBe('1.1.0');

    $this->actingAs($this->admin)->get('/admin/app-releases')->assertInertia(fn (Assert $p) => $p->component('admin/app-releases')
        ->has('versions', 2)->has('outdated', 1)->where('outdated.0.id', $old->id));
});

test('CI uploads an APK as a draft with the token only, and never overwrites a published release', function () {
    config(['services.app_release.token' => 'ci-secret-token']);
    $this->post('/api/app/releases', ['version_code' => 10000, 'version_name' => '1.0.0', 'apk' => fakeApk()], ['Accept' => 'application/json'])->assertUnauthorized();
    $this->post('/api/app/releases', ['version_code' => 10000, 'version_name' => '1.0.0', 'apk' => fakeApk()], ['Authorization' => 'Bearer wrong', 'Accept' => 'application/json'])->assertUnauthorized();

    $this->post('/api/app/releases', ['version_code' => 10000, 'version_name' => '1.0.0', 'notes' => 'Built by CI', 'apk' => fakeApk()], ['Authorization' => 'Bearer ci-secret-token', 'Accept' => 'application/json'])
        ->assertCreated()->assertJson(['status' => 'draft']);
    expect(AppRelease::sole())->status->toBe('draft')->source->toBe('ci');

    AppRelease::sole()->update(['status' => 'published']);
    $this->post('/api/app/releases', ['version_code' => 10000, 'version_name' => '1.0.0', 'apk' => fakeApk()], ['Authorization' => 'Bearer ci-secret-token', 'Accept' => 'application/json'])->assertStatus(409);
});
