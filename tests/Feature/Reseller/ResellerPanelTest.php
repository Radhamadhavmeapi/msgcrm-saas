<?php

use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->reseller = Reseller::factory()->create(['max_workspaces' => 3]);
    $this->owner = $this->reseller->owner;

    $this->other = Reseller::factory()->create();
    $this->otherCustomer = Workspace::factory()->create(['reseller_id' => $this->other->id, 'name' => 'Rival Customer']);
    $this->ownCustomer = Workspace::factory()->create(['reseller_id' => $this->reseller->id, 'name' => 'Own Customer']);
});

test('only reseller owners can open the panel', function () {
    $this->actingAs(User::factory()->withWorkspace()->create())->get('/reseller')->assertForbidden();
    $this->actingAs($this->owner)->get('/reseller')->assertOk();
});

test('a suspended reseller cannot use the panel', function () {
    $this->reseller->update(['status' => Reseller::STATUS_SUSPENDED]);

    $this->actingAs($this->owner)->get('/reseller/customers')->assertForbidden();
});

test('the customer list shows only this reseller\'s customers', function () {
    $this->actingAs($this->owner)->get('/reseller/customers')
        ->assertInertia(fn (Assert $page) => $page
            ->component('reseller/customers/index')
            ->where('customers.data', fn ($rows) => collect($rows)->pluck('name')->all() === ['Own Customer']));
});

test('another reseller\'s customer cannot be suspended', function () {
    $this->actingAs($this->owner)->post("/reseller/customers/{$this->otherCustomer->id}/suspend")->assertNotFound();

    expect($this->otherCustomer->fresh()->status)->toBe(Workspace::STATUS_ACTIVE);
});

test('a reseller suspends and reactivates its own customer', function () {
    $this->actingAs($this->owner)->post("/reseller/customers/{$this->ownCustomer->id}/suspend")->assertRedirect();
    expect($this->ownCustomer->fresh()->status)->toBe(Workspace::STATUS_SUSPENDED);

    $member = $this->ownCustomer->owner;
    $member->switchWorkspace($this->ownCustomer);
    $this->actingAs($member)->get('/dashboard')->assertForbidden();

    $this->actingAs($this->owner)->post("/reseller/customers/{$this->ownCustomer->id}/activate")->assertRedirect();
    expect($this->ownCustomer->fresh()->status)->toBe(Workspace::STATUS_ACTIVE);
});

test('a reseller creates a customer with a password-setup email', function () {
    Notification::fake();

    $this->actingAs($this->owner)->post('/reseller/customers', [
        'name' => 'Ravi Kumar', 'email' => 'Ravi@Example.com', 'workspace_name' => 'Ravi Stores',
    ])->assertRedirect('/reseller/customers');

    $user = User::where('email', 'ravi@example.com')->first();
    expect($user->reseller_id)->toBe($this->reseller->id)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->currentWorkspace->name)->toBe('Ravi Stores')
        ->and($user->currentWorkspace->reseller_id)->toBe($this->reseller->id);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('the customer limit is enforced', function () {
    Workspace::factory()->count(2)->create(['reseller_id' => $this->reseller->id]); // 3 of 3 used

    $this->actingAs($this->owner)->post('/reseller/customers', [
        'name' => 'One Too Many', 'email' => 'extra@example.com', 'workspace_name' => 'Extra',
    ])->assertSessionHasErrors('workspace_name');

    expect(User::where('email', 'extra@example.com')->exists())->toBeFalse();
});

test('branding is saved with a logo, and SVG or bad colours are refused', function () {
    Storage::fake('public');

    $this->actingAs($this->owner)->post('/reseller/branding', [
        'app_name' => 'My Brand',
        'primary_color' => '#123abc',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertRedirect();

    $branding = $this->reseller->branding->fresh();
    expect($branding->app_name)->toBe('My Brand')->and($branding->primary_color)->toBe('#123abc');
    Storage::disk('public')->assertExists($branding->logo_path);

    $this->actingAs($this->owner)->post('/reseller/branding', [
        'app_name' => 'x', 'primary_color' => 'red;background:url(x)',
    ])->assertSessionHasErrors('primary_color');

    $this->actingAs($this->owner)->post('/reseller/branding', [
        'app_name' => 'x', 'logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'),
    ])->assertSessionHasErrors('logo');
});

test('custom domains are validated and kept per reseller', function () {
    $this->actingAs($this->owner)->post('/reseller/domains', ['domain' => 'App.MyBrand.com'])->assertRedirect();
    expect($this->reseller->domains()->first())
        ->domain->toBe('app.mybrand.com')
        ->verified_at->toBeNull()
        ->ssl_status->toBe('pending');

    $this->actingAs($this->owner)->post('/reseller/domains', ['domain' => 'app.mybrand.com'])->assertSessionHasErrors('domain');
    $this->actingAs($this->owner)->post('/reseller/domains', ['domain' => 'evil.msgcrm.in'])->assertSessionHasErrors('domain');
    $this->actingAs($this->owner)->post('/reseller/domains', ['domain' => 'localhost'])->assertSessionHasErrors('domain');
    $this->actingAs($this->owner)->post('/reseller/domains', ['domain' => 'not a domain'])->assertSessionHasErrors('domain');

    $foreign = $this->other->domains()->create(['domain' => 'rival.example.com']);
    $this->actingAs($this->owner)->delete("/reseller/domains/{$foreign->id}")->assertNotFound();
    expect($foreign->fresh())->not->toBeNull();
});
