<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->superAdmin()->create();
    $this->plan = Plan::create(['name' => 'Pro', 'price' => 1000, 'price_yearly' => 10000, 'interval' => 'month']);
});

function reviewPayment(Workspace $ws, array $attrs = []): Payment
{
    return Payment::withoutGlobalScopes()->forceCreate([
        'workspace_id' => $ws->id, 'reseller_id' => $ws->reseller_id, 'purpose' => 'plan', 'plan_id' => test()->plan->id, 'interval' => 'month',
        'subtotal' => 1000, 'discount' => 0, 'tax' => 180, 'total' => 1180, 'method' => 'upi', 'status' => 'review', 'reference' => 'UTR123', ...$attrs,
    ]);
}

test('review queue: proof type, duplicate UTR warning, history; approve applies, reject explains', function () {
    $ws = Workspace::factory()->create();
    $first = reviewPayment($ws, ['proof_path' => 'proofs/a.pdf']);
    $dup = reviewPayment($ws);

    $this->actingAs($this->admin)->get('/admin/payments?status=review')->assertInertia(fn (Assert $p) => $p
        ->where('payments.data.0.id', $dup->id)->where('payments.data.0.duplicate_reference', true)->where('payments.data.1.proof_type', 'pdf')->where('payments.data.0.history.approved', 0));

    $this->actingAs($this->admin)->post("/admin/payments/{$first->id}/approve")->assertRedirect();
    expect($first->fresh()->status)->toBe('approved')->and($ws->fresh()->plan_id)->toBe($this->plan->id)->and(Invoice::withoutGlobalScopes()->count())->toBe(1);
    $this->actingAs($this->admin)->post("/admin/payments/{$dup->id}/reject", ['reason' => 'Duplicate of an earlier payment'])->assertRedirect();
    expect($dup->fresh()->reject_reason)->toBe('Duplicate of an earlier payment');
});

test('reseller commission is credited on platform-collected payments of their customers', function () {
    $reseller = Reseller::factory()->create(['commission_rate' => 20]);
    $ws = Workspace::factory()->create(['reseller_id' => $reseller->id]);
    $p = reviewPayment($ws, ['collected_by_reseller' => false]);
    $this->actingAs($this->admin)->post("/admin/payments/{$p->id}/approve");
    $entry = ResellerLedgerEntry::first();
    expect((float) $entry->amount)->toBe(236.0)->and($entry->type)->toBe('commission')->and($entry->payment_id)->toBe($p->id);

    $byReseller = reviewPayment($ws, ['collected_by_reseller' => true, 'reference' => 'R2']);
    $this->actingAs($this->admin)->post("/admin/payments/{$byReseller->id}/approve");
    expect(ResellerLedgerEntry::count())->toBe(1); // they kept the money themselves
});

test('subscriptions: states, filters and bulk extend / change plan with a reason', function () {
    $active = Workspace::factory()->create(['plan_id' => $this->plan->id, 'plan_expires_at' => now()->addDays(10)]);
    Payment::withoutGlobalScopes()->forceCreate(['workspace_id' => $active->id, 'purpose' => 'plan', 'interval' => 'month', 'subtotal' => 1000, 'tax' => 0, 'total' => 1000, 'method' => 'upi', 'status' => 'approved', 'reviewed_at' => now()]);
    $trial = Workspace::factory()->create(['plan_id' => $this->plan->id, 'plan_expires_at' => now()->addDays(2)]);
    $pastDue = Workspace::factory()->create(['plan_id' => $this->plan->id, 'plan_expires_at' => now()->subDay()]);
    $expired = Workspace::factory()->create(['plan_id' => $this->plan->id, 'plan_expires_at' => now()->subDays(30)]);

    $this->actingAs($this->admin)->get('/admin/subscriptions')->assertInertia(fn (Assert $p) => $p->component('admin/subscriptions')
        ->where('counts.active', 1)->where('counts.trial', 1)->where('counts.past_due', 1)->where('counts.expired', 1));
    $this->actingAs($this->admin)->get('/admin/subscriptions?state=active')->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.mrr', 1000)->where('rows.data.0.state', 'active'));

    $this->actingAs($this->admin)->post('/admin/subscriptions/bulk', ['ids' => [$trial->id, $expired->id], 'action' => 'extend', 'days' => 30])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post('/admin/subscriptions/bulk', ['ids' => [$trial->id, $expired->id], 'action' => 'extend', 'days' => 30, 'reason' => 'Outage compensation'])->assertRedirect();
    expect($trial->fresh()->plan_expires_at->isAfter(now()->addDays(31)))->toBeTrue()->and($expired->fresh()->plan_expires_at->isAfter(now()->addDays(29)))->toBeTrue();

    $gold = Plan::create(['name' => 'Gold', 'price' => 2000, 'interval' => 'month']);
    $this->actingAs($this->admin)->post('/admin/subscriptions/bulk', ['ids' => [$pastDue->id], 'action' => 'plan', 'plan_id' => $gold->id, 'reason' => 'Upgrade deal'])->assertRedirect();
    expect($pastDue->fresh()->plan_id)->toBe($gold->id);
    expect(\App\Models\AuditLog::where('action', 'admin.subscription_extend')->count())->toBe(2);
});

test('revenue report groups by plan, reseller and method; GST summary adds up; exports work', function () {
    $ws = Workspace::factory()->create();
    $p = reviewPayment($ws);
    $this->actingAs($this->admin)->post("/admin/payments/{$p->id}/approve");
    $inv = Invoice::withoutGlobalScopes()->first();

    $this->actingAs($this->admin)->get('/admin/revenue')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/revenue')
        ->where('totals.revenue', fn ($v) => $v == 1180)->where('byPlan.0.label', 'Pro')->where('byReseller.0.label', 'Direct')->where('byMethod.0.label', 'UPI')->where('byMethod.0.payments', 1)
        ->where('gst.0.invoices', 1)->where('gst.0.invoice_total', fn ($v) => $v == (float) $inv->total)->where('gst.0.total_tax', fn ($v) => abs($v - ((float) $inv->cgst + (float) $inv->sgst + (float) $inv->igst)) < 0.01));

    $csv = $this->actingAs($this->admin)->get('/admin/revenue/export/gst_summary?format=csv')->assertOk()->streamedContent();
    expect($csv)->toContain('month,invoices,b2b_invoices')->toContain(now()->format('Y-m'));
    $reg = $this->actingAs($this->admin)->get('/admin/revenue/export/invoice_register?format=csv')->assertOk()->streamedContent();
    expect($reg)->toContain($inv->number)->toContain('B2C');
});

test('payments sub-admins: view cannot approve; revenue needs its own module', function () {
    $ws = Workspace::factory()->create();
    $p = reviewPayment($ws);
    $viewer = adminWith(['payments.view']);
    $this->actingAs($viewer)->get('/admin/payments')->assertOk();
    $this->actingAs($viewer)->get('/admin/subscriptions')->assertOk();
    $this->actingAs($viewer)->post("/admin/payments/{$p->id}/approve")->assertForbidden();
    $this->actingAs($viewer)->post('/admin/subscriptions/bulk', ['ids' => [$ws->id], 'action' => 'extend', 'days' => 1, 'reason' => 'x y z'])->assertForbidden();
    $this->actingAs($viewer)->get('/admin/revenue')->assertForbidden();
    $this->actingAs(adminWith(['revenue.view']))->get('/admin/revenue')->assertOk();
    $this->actingAs(adminWith(['revenue.view']))->get('/admin/revenue/export/gst_summary?format=csv')->assertOk();
});
