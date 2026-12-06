<?php

use App\Models\Reseller;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->reseller = Reseller::factory()->withDomain('app.acme-reseller.com')->create(['name' => 'Acme Reseller', 'slug' => 'acme']);
    $this->reseller->branding->update(['app_name' => 'AcmeChat', 'primary_color' => '#ff5500', 'support_email' => 'help@acme.test']);
});

test('the platform host shows the platform brand', function () {
    $this->get('http://localhost/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('brand.is_platform', true)
            ->where('brand.app_name', config('msgsaas.brand.app_name')));
});

test('a verified reseller domain shows the reseller brand and nothing of the platform', function () {
    $response = $this->get('http://app.acme-reseller.com/login');

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('brand.is_platform', false)
            ->where('brand.app_name', 'AcmeChat')
            ->where('brand.primary_color', '#ff5500')
            ->where('brand.support_email', 'help@acme.test')
            ->where('name', 'AcmeChat'));

    expect($response->getContent())
        ->toContain('<meta name="application-name" content="AcmeChat">')
        ->toContain('--brand-primary: #ff5500')
        ->not->toContain('MsgCRM')
        ->not->toContain('/brand/msgcrm');
});

test('the slug subdomain fallback resolves the reseller', function () {
    $this->get('http://acme.msgcrm.test/login')
        ->assertInertia(fn (Assert $page) => $page->where('brand.app_name', 'AcmeChat'));
});

test('reserved subdomains are not resellers', function () {
    Reseller::factory()->create(['slug' => 'login']);

    $this->get('http://login.msgcrm.test/login')->assertNotFound();
});

test('unverified domains and unknown hosts get 404', function () {
    $this->reseller->domains()->create(['domain' => 'pending.acme-reseller.com']);

    $this->get('http://pending.acme-reseller.com/login')->assertNotFound();
    $this->get('http://evil.example.org/login')->assertNotFound();
});

test('a suspended reseller domain is unavailable', function () {
    $this->reseller->update(['status' => Reseller::STATUS_SUSPENDED]);

    $this->get('http://app.acme-reseller.com/login')
        ->assertStatus(503)
        ->assertSee('AcmeChat');
});

test('signing up on a reseller domain makes you that reseller\'s customer', function () {
    $this->post('http://app.acme-reseller.com/register', ['phone' => '9876543210', 
        'name' => 'Customer', 'email' => 'cust@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertRedirect();

    $user = User::where('email', 'cust@example.com')->first();
    expect($user->reseller_id)->toBe($this->reseller->id)
        ->and($user->currentWorkspace->reseller_id)->toBe($this->reseller->id);
});

test('sign-up on a reseller domain respects the reseller workspace limit', function () {
    $this->reseller->update(['max_workspaces' => 0]);

    $this->post('http://app.acme-reseller.com/register', ['phone' => '9876543210', 
        'name' => 'Customer', 'email' => 'late@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('email');

    expect(User::where('email', 'late@example.com')->exists())->toBeFalse();
});

test('a reseller domain only accepts that reseller\'s accounts', function () {
    $platformUser = User::factory()->withWorkspace()->create();
    $otherReseller = Reseller::factory()->create();
    $otherCustomer = User::factory()->withWorkspace()->create(['reseller_id' => $otherReseller->id]);
    $ownCustomer = User::factory()->withWorkspace()->create(['reseller_id' => $this->reseller->id]);

    $this->post('http://app.acme-reseller.com/login', ['email' => $platformUser->email, 'password' => 'password']);
    $this->assertGuest();

    $this->post('http://app.acme-reseller.com/login', ['email' => $otherCustomer->email, 'password' => 'password']);
    $this->assertGuest();

    $this->post('http://app.acme-reseller.com/login', ['email' => $ownCustomer->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($ownCustomer);
});

test('suspended users cannot log in', function () {
    $user = User::factory()->withWorkspace()->create(['suspended_at' => now()]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
});
