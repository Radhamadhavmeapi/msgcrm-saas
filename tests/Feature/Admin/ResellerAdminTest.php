<?php

use App\Models\Reseller;
use App\Models\ResellerDomain;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->owner = User::factory()->create();
    $this->reseller = Reseller::factory()->create(['owner_user_id' => $this->owner->id, 'max_workspaces' => 10, 'commission_rate' => 15]);
    $this->reseller->branding()->updateOrCreate([], ['app_name' => 'AcmeChat', 'primary_color' => '#ff5500']);
    $this->customer = Workspace::factory()->create(['reseller_id' => $this->reseller->id]);
});

test('reseller list shows usage vs limits, revenue and balance; detail page has customers, domains, branding', function () {
    ResellerDomain::create(['reseller_id' => $this->reseller->id, 'domain' => 'chat.acme.test', 'verification_token' => 'x', 'verified_at' => now(), 'ssl_status' => 'active']);
    $this->actingAs($this->admin)->get('/admin/resellers')->assertInertia(fn (Assert $p) => $p
        ->where('resellers.data.0.stats.0.key', 'customers')->where('resellers.data.0.stats.0.used', 1)->where('resellers.data.0.stats.0.limit', 10)->has('resellers.data.0.revenue_month'));
    $this->actingAs($this->admin)->get("/admin/resellers/{$this->reseller->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/resellers/show')->has('customers', 1)->where('domains.0.verified', true)->where('branding.app_name', 'AcmeChat')->where('reseller.commission_rate', 15));
});

test('suspend: customers keep working, or are paused and restored on reactivation', function () {
    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/suspend", ['customers_keep_working' => true])->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/suspend", ['customers_keep_working' => true, 'reason' => 'Late payments'])->assertRedirect();
    expect($this->reseller->fresh()->status)->toBe('suspended')->and($this->customer->fresh()->sendingBlock())->toBeNull();
    $this->actingAs($this->owner)->get('/reseller')->assertForbidden();
    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/activate");

    // Admin pause on another customer is not lifted by reactivation.
    $other = Workspace::factory()->create(['reseller_id' => $this->reseller->id, 'sending_suspended_at' => now(), 'sending_suspended_reason' => 'Spam']);
    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/suspend", ['customers_keep_working' => false, 'reason' => 'Fraud review'])->assertRedirect();
    expect($this->customer->fresh()->sendingBlock())->toBe('admin')->and($this->customer->fresh()->sending_suspended_reason)->toStartWith('Reseller suspended');

    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/activate")->assertRedirect();
    expect($this->customer->fresh()->sendingBlock())->toBeNull()->and($other->fresh()->sending_suspended_reason)->toBe('Spam');
});

test('ledger: payouts and credits are super-admin only; limits and commission are edited by resellers.manage', function () {
    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/ledger", ['type' => 'credit', 'amount' => 1000, 'description' => 'Opening balance'])->assertRedirect();
    $this->actingAs($this->admin)->post("/admin/resellers/{$this->reseller->id}/ledger", ['type' => 'payout', 'amount' => 400, 'description' => 'NEFT 778'])->assertRedirect();
    expect((float) ResellerLedgerEntry::latest('id')->first()->balance_after)->toBe(600.0);

    $manager = adminWith(['resellers.manage']);
    $this->actingAs($manager)->post("/admin/resellers/{$this->reseller->id}/ledger", ['type' => 'credit', 'amount' => 1, 'description' => 'x y z'])->assertForbidden();
    $this->actingAs($manager)->patch("/admin/resellers/{$this->reseller->id}", ['name' => 'Acme', 'commission_rate' => 22.5, 'max_workspaces' => 20])->assertRedirect();
    expect((float) $this->reseller->fresh()->commission_rate)->toBe(22.5);
    $this->actingAs(adminWith(['resellers.view']))->get("/admin/resellers/{$this->reseller->id}")->assertOk();
});
