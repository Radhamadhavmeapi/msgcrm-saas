<?php

use App\Enums\WorkspaceRole;
use App\Jobs\CampaignTick;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WaNumber;
use App\Notifications\BillingNotification;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Billing\Billing;
use App\Support\Billing\Pricing;
use App\Support\Billing\Proration;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    Storage::fake('local');
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'W1'], 202), 'api.razorpay.com/*' => Http::response(['id' => 'order_TEST123'], 200)]);
    $this->owner = User::factory()->withWorkspace('Shop Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->pro = Plan::create(['name' => 'Pro', 'price' => 1000, 'price_yearly' => 10000, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 2, 'max_messages_month' => 1000, 'features' => ['api'], 'is_public' => true, 'is_active' => true]);
    Settings::set(['billing.state_code' => '27', 'billing.gst_rate' => 18, 'billing.company_name' => 'MsgCRM Pvt Ltd', 'billing.gstin' => '27ABCDE1234F1Z5', 'payments.upi.enabled' => true, 'payments.upi.vpa' => 'shop@okhdfcbank', 'payments.bank.enabled' => true, 'payments.bank.ifsc' => 'HDFC0001234', 'payments.razorpay.enabled' => true, 'payments.razorpay.key_id' => 'rzp_test_x', 'payments.razorpay.key_secret' => 'rzsecret', 'payments.razorpay.webhook_secret' => 'whsecret', 'billing.addon_number_price' => 300, 'billing.addon_messages_price' => 50]);
});

test('quotes: monthly/yearly, coupon before GST, CGST+SGST in state and IGST outside', function () {
    Coupon::create(['code' => 'DIWALI20', 'type' => 'percent', 'value' => 20, 'is_active' => true]);
    $q = Pricing::quote($this->workspace, ['purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'year', 'coupon' => 'diwali20']);
    expect($q)->subtotal->toBe(10000.0)->discount->toBe(2000.0)->tax->toBe(1440.0)->cgst->toBe(720.0)->sgst->toBe(720.0)->igst->toBe(0.0)->total->toBe(9440.0);

    $this->workspace->forceFill(['billing_profile' => ['state_code' => '29']])->save();
    $q = Pricing::quote($this->workspace->fresh(), ['purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month', 'coupon' => 'NOPE']);
    expect($q)->igst->toBe(180.0)->cgst->toBe(0.0)->total->toBe(1180.0)->coupon_error->toBe('not_found');

    expect(Pricing::quote($this->workspace, ['purpose' => 'wallet', 'amount' => 500]))->tax->toBe(0.0)->total->toBe(500.0);
    expect(Pricing::quote($this->workspace, ['purpose' => 'addon', 'addons' => ['extra_messages' => 4500]]))->addons->toBe(['extra_messages' => 5000])->subtotal->toBe(250.0);
});

test('UPI: checkout gives a QR link, UTR submitted for review, admin approves, plan extended and GST invoice issued', function () {
    $r = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month', 'method' => 'upi'])->assertOk();
    expect($r->json('upi_url'))->toStartWith('upi://pay?pa=shop%40okhdfcbank')->toContain('am=1180.00');
    $id = $r->json('payment_id');

    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => 'abc'])->assertSessionHasErrors('reference');
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => '412345678901', 'proof' => UploadedFile::fake()->image('shot.png')])->assertSessionHas('success');
    expect(Payment::withoutGlobalScopes()->find($id))->status->toBe('review');

    $this->actingAs($this->admin)->get('/admin/payments')->assertOk()->assertInertia(fn ($p) => $p->component('admin/payments')->where('payments.data.0.id', $id));
    $this->actingAs($this->admin)->get("/admin/payments/{$id}/proof")->assertOk();
    $this->actingAs($this->admin)->post("/admin/payments/{$id}/approve")->assertSessionHas('success');
    $this->actingAs($this->admin)->post("/admin/payments/{$id}/approve")->assertNotFound(); // already approved

    $ws = $this->workspace->fresh();
    expect($ws->plan_id)->toBe($this->pro->id)->and($ws->plan_expires_at->isSameDay(now()->addMonth()))->toBeTrue();
    $inv = Invoice::withoutGlobalScopes()->firstOrFail();
    expect($inv)->number->toBe('INV-'.now()->year.'-00001')->cgst->toEqual('90.00')->sgst->toEqual('90.00')->total->toEqual('1180.00');

    // Renewing the same plan extends from the current expiry, not from today.
    $p2 = app(CurrentWorkspace::class)->runAs($ws, fn () => Billing::create($ws, $this->owner, Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month']), 'manual'));
    Billing::approve($p2, $this->admin);
    expect($ws->fresh()->plan_expires_at->isSameDay(now()->addMonths(2)))->toBeTrue();
    expect(Invoice::withoutGlobalScopes()->count())->toBe(2);

    $this->actingAs($this->owner)->get("/billing/invoices/{$inv->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('bank transfer needs a receipt; rejection tells the customer and allows resubmitting; duplicate references refused', function () {
    $id = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'wallet', 'amount' => 500, 'method' => 'bank'])->assertOk()->json('payment_id');
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => 'NEFT123456'])->assertSessionHasErrors('proof');
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => 'NEFT123456', 'proof' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post("/admin/payments/{$id}/reject", ['reason' => 'Not received'])->assertSessionHas('success');
    expect(Payment::withoutGlobalScopes()->find($id))->status->toBe('rejected')->reject_reason->toBe('Not received');
    $this->actingAs($this->owner)->post("/billing/payments/{$id}/proof", ['reference' => 'NEFT999999', 'proof' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();

    $id2 = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'wallet', 'amount' => 500, 'method' => 'bank'])->json('payment_id');
    $this->actingAs($this->owner)->post("/billing/payments/{$id2}/proof", ['reference' => 'NEFT999999', 'proof' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf')])->assertSessionHasErrors('reference');

    $this->actingAs($this->admin)->post("/admin/payments/{$id}/approve");
    expect((float) Wallet::for($this->workspace)->fresh()->balance)->toBe(500.0)->and(Invoice::withoutGlobalScopes()->count())->toBe(0); // top-ups are not invoiced
});

test('Razorpay: checkout signature verified; webhook approves once and checks the amount', function () {
    $r = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $this->pro->id, 'method' => 'razorpay'])->assertOk()->assertJsonPath('order_id', 'order_TEST123')->assertJsonPath('amount', 118000);
    $id = $r->json('payment_id');

    $this->actingAs($this->owner)->postJson("/billing/payments/{$id}/razorpay", ['razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_TEST123', 'razorpay_signature' => 'bad'])->assertStatus(422);
    $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_TEST123', 'amount' => 118000]]]]);
    $this->call('POST', '/hooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'nope'], $body)->assertStatus(401);
    $sig = hash_hmac('sha256', $body, 'whsecret');
    $this->call('POST', '/hooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body)->assertOk();
    $this->call('POST', '/hooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body)->assertOk();
    $this->actingAs($this->owner)->postJson("/billing/payments/{$id}/razorpay", ['razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_TEST123', 'razorpay_signature' => hash_hmac('sha256', 'order_TEST123|pay_1', 'rzsecret')])->assertOk();

    expect(Payment::withoutGlobalScopes()->find($id))->status->toBe('approved')->reference->toBe('pay_1')
        ->and(Invoice::withoutGlobalScopes()->count())->toBe(1)
        ->and($this->workspace->fresh()->plan_id)->toBe($this->pro->id);
});

test('wallet pays for add-ons, which raise limits until expiry; coupons count uses', function () {
    Wallet::for($this->workspace)->post('credit', 1000, 'seed');
    $this->workspace->forceFill(['plan_id' => $this->pro->id, 'plan_expires_at' => now()->addDays(20)])->save();
    $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'addon', 'addons' => ['extra_numbers' => 5], 'method' => 'wallet'])->assertStatus(422)->assertJsonPath('reason', 'wallet_low');
    $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'addon', 'addons' => ['extra_numbers' => 2], 'method' => 'wallet'])->assertOk()->assertJsonPath('status', 'approved');

    expect((float) Wallet::for($this->workspace)->fresh()->balance)->toBe(292.0) // 1000 - 600*1.18
        ->and($this->workspace->fresh()->planLimits()['max_numbers'])->toBe(4);
    $this->travel(21)->days();
    expect($this->workspace->fresh()->planLimits()['max_numbers'])->toBe(2);
});

test('expired plans get a grace period, then sending pauses everywhere while data stays', function () {
    $number = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->workspace->forceFill(['plan_id' => $this->pro->id, 'plan_expires_at' => now()->subDay()])->save();
    expect($this->workspace->fresh()->billingState())->toBe('grace');
    app(WhatsAppEngine::class)->send($number->fresh(), '919800000001', ['type' => 'text', 'text' => 'ok']);

    $this->workspace->forceFill(['plan_expires_at' => now()->subDays(5)])->save();
    expect($this->workspace->fresh()->billingState())->toBe('paused');
    expect(fn () => app(WhatsAppEngine::class)->send($number->fresh(), '919800000001', ['type' => 'text', 'text' => 'x']))->toThrow(EngineException::class);
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($p) => $p->where('workspace.billing.state', 'paused'));
    $this->actingAs($this->owner)->get('/contacts')->assertOk();
});

test('renewal reminders go once per stage', function () {
    Notification::fake();
    $this->workspace->forceFill(['plan_id' => $this->pro->id, 'plan_expires_at' => now()->addDays(3)->subHour()])->save();
    $this->artisan('billing:renewals')->assertSuccessful();
    $this->artisan('billing:renewals')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, BillingNotification::class, 1);
    expect($this->workspace->fresh()->renewal_stage)->toBe('d3');
});

test('only the owner manages billing; admins manage coupons; customers cannot see others\' payments', function () {
    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Admin->value]);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->get('/billing')->assertForbidden();
    $this->actingAs($this->owner)->get('/billing')->assertOk()->assertInertia(fn ($p) => $p->component('billing/index')->has('plans', 1));

    $other = User::factory()->withWorkspace('Other')->create();
    $id = $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'wallet', 'amount' => 500, 'method' => 'upi'])->json('payment_id');
    $this->actingAs($other)->post("/billing/payments/{$id}/proof", ['reference' => '412345678901'])->assertNotFound();
    $this->actingAs($this->owner)->post('/admin/payments/'.$id.'/approve')->assertForbidden();

    $this->actingAs($this->admin)->post('/admin/coupons', ['code' => 'new10', 'type' => 'percent', 'value' => 10, 'is_active' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/admin/coupons', ['code' => 'NEW10', 'type' => 'percent', 'value' => 10])->assertSessionHasErrors('code');
    $this->actingAs($this->admin)->get('/admin/coupons')->assertOk();
    $this->actingAs($this->admin)->get('/admin/invoices')->assertOk();
});

test('plan seat limit blocks extra invitations', function () {
    $this->pro->forceFill(['max_agents' => 1])->save();
    $this->workspace->forceFill(['plan_id' => $this->pro->id])->save();
    $this->actingAs($this->owner)->post('/settings/invitations', ['email' => 'new@example.com', 'role' => 'agent'])->assertSessionHasErrors('email');
});

test('an admin working in their own workspace records a manual payment (amount and date) for a customer', function () {
    // The 500 on 8 Dec 2026: the admin's own workspace was current, so the payment was refused as "another workspace".
    $admin = User::factory()->withWorkspace('HQ')->create(['is_super_admin' => true]);
    $this->travelTo(Carbon::parse('2026-12-08 06:38:00', 'UTC'));

    $this->actingAs($admin)->post('/admin/payments/manual', ['workspace_id' => $this->workspace->id, 'purpose' => 'wallet', 'base' => 2500, 'gst' => 'none', 'paid_at' => '2026-12-08', 'method' => 'cash', 'reference' => 'CASH-0812'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/admin/payments/manual', ['workspace_id' => $this->workspace->id, 'purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month', 'base' => 1000, 'gst' => 'add', 'paid_at' => '2026-12-08', 'method' => 'cheque', 'reference' => 'CHQ-77'])
        ->assertRedirect()->assertSessionHasNoErrors();

    [$wallet, $plan] = Payment::withoutGlobalScopes()->where('method', 'manual')->orderBy('id')->get()->all();
    expect($wallet->workspace_id)->toBe($this->workspace->id)->and($wallet->status)->toBe('approved')->and((float) $wallet->total)->toBe(2500.0)
        ->and($wallet->created_at->toDateTimeString())->toBe('2026-12-08 06:38:00')->and($wallet->reference)->toBe('CASH-0812')
        ->and((float) Wallet::withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->value('balance'))->toBe(2500.0)
        ->and($plan->status)->toBe('approved')->and((float) $plan->total)->toBe(1180.0)
        ->and(Invoice::withoutGlobalScopes()->where('payment_id', $plan->id)->value('workspace_id'))->toBe($this->workspace->id)
        ->and(Payment::withoutGlobalScopes()->where('workspace_id', $admin->fresh()->current_workspace_id)->count())->toBe(0);
});

test('manual payment: GST modes, payment date, nothing sent unless "Send invoice to customer" is ticked', function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-08 06:00:00', 'UTC'));
    $post = fn (array $x) => $this->actingAs($this->admin)->post('/admin/payments/manual', [...['workspace_id' => $this->workspace->id, 'purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month', 'paid_at' => '2026-12-05', 'method' => 'upi', 'reference' => 'UTR1'], ...$x])->assertSessionHasNoErrors();

    $post(['base' => 1180, 'gst' => 'includes']);
    $p = Payment::withoutGlobalScopes()->latest('id')->first();
    expect((float) $p->subtotal)->toBe(1000.0)->and((float) $p->tax)->toBe(180.0)->and((float) $p->total)->toBe(1180.0)
        ->and($p->paid_at->setTimezone('Asia/Kolkata')->toDateString())->toBe('2026-12-05')->and($p->meta)->toMatchArray(['manual_method' => 'upi', 'gst_mode' => 'includes']);
    Notification::assertNothingSentTo($this->owner);

    $post(['base' => 500, 'gst' => 'none', 'reference' => 'UTR2', 'send_invoice' => true]);
    expect((float) Payment::withoutGlobalScopes()->latest('id')->first()->total)->toBe(500.0);
    Notification::assertSentTo($this->owner, BillingNotification::class, fn ($n) => $n->template === 'payment_approved');
});

test('editing a payment never overwrites its invoice: credit note + corrected invoice; delete = credit note; all audit-logged', function () {
    $this->actingAs($this->admin)->post('/admin/payments/manual', ['workspace_id' => $this->workspace->id, 'purpose' => 'plan', 'plan_id' => $this->pro->id, 'interval' => 'month', 'base' => 1000, 'gst' => 'add', 'paid_at' => now()->toDateString(), 'method' => 'bank', 'reference' => 'NEFT1']);
    $p = Payment::withoutGlobalScopes()->latest('id')->first();
    $first = Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->sole();
    $expires = $this->workspace->fresh()->plan_expires_at;

    $this->actingAs($this->admin)->put("/admin/payments/{$p->id}", ['base' => 900, 'gst' => 'add', 'reference' => 'NEFT1-fixed'])->assertSessionHasNoErrors()->assertRedirect();
    $docs = Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->orderBy('id')->get();
    expect($docs)->toHaveCount(3)
        ->and($docs[0]->only(['id', 'total']))->toBe(['id' => $first->id, 'total' => '1180.00'])->and($docs[0]->cancelled_at)->not->toBeNull()
        ->and($docs[1]->type)->toBe('credit_note')->and((float) $docs[1]->total)->toBe(-1180.0)->and($docs[1]->credits_invoice_id)->toBe($first->id)->and($docs[1]->number)->toStartWith('CN-')
        ->and($docs[2]->type)->toBe('invoice')->and((float) $docs[2]->total)->toBe(1062.0)
        ->and(app(CurrentWorkspace::class)->runAs($this->workspace, fn () => $p->fresh()->invoice?->id))->toBe($docs[2]->id)->and($p->fresh()->reference)->toBe('NEFT1-fixed')
        ->and($this->workspace->fresh()->plan_expires_at->equalTo($expires))->toBeTrue();

    $this->actingAs($this->admin)->delete("/admin/payments/{$p->id}", ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
    expect($p->fresh()->status)->toBe('void')
        ->and(Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->where('type', 'credit_note')->orderByDesc('id')->first()->total)->toBe('-1062.00')
        ->and(AuditLog::whereIn('action', ['billing.manual_payment', 'billing.payment_corrected', 'billing.payment_deleted'])->count())->toBe(3);
});

test('upgrade mid-cycle is prorated: Starter ₹599 with 15 of 30 days left -> Premium ₹799 = ₹100 + GST, same expiry', function () {
    $this->travelTo(Carbon::parse('2026-12-01 06:00:00', 'UTC'));
    $starter = Plan::create(['name' => 'Starter', 'price' => 599, 'price_yearly' => 5990, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 1, 'max_messages_month' => 1000, 'is_public' => true, 'is_active' => true]);
    $premium = Plan::create(['name' => 'Premium', 'price' => 799, 'price_yearly' => 7990, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 3, 'max_messages_month' => 5000, 'is_public' => true, 'is_active' => true]);
    $expires = Carbon::parse('2026-12-15 23:59:59', 'UTC'); // 16 Dec in India: cycle 16 Nov -> 16 Dec = 30 days, 15 left
    $this->workspace->forceFill(['plan_id' => $starter->id, 'plan_expires_at' => $expires])->save();
    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => Payment::withoutGlobalScopes()->create(['workspace_id' => $this->workspace->id, 'purpose' => 'plan', 'plan_id' => $starter->id, 'interval' => 'month', 'subtotal' => 599, 'tax' => 107.82, 'total' => 706.82, 'method' => 'upi', 'status' => 'approved']));

    $q = Pricing::quote($this->workspace->fresh(), ['purpose' => 'plan', 'plan_id' => $premium->id, 'interval' => 'month']);
    expect($q['change'])->toMatchArray(['mode' => 'upgrade', 'days_left' => 15, 'days_in_cycle' => 30, 'credit' => 299.5, 'cost' => 399.5, 'pay' => 100.0])
        ->and($q['change']['next_renewal']['amount'])->toBe(799.0)
        ->and($q)->subtotal->toBe(100.0)->tax->toBe(18.0)->total->toBe(118.0);

    Wallet::for($this->workspace)->post('credit', 500, 'test');
    $this->actingAs($this->owner)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $premium->id, 'interval' => 'month', 'method' => 'wallet'])->assertOk();
    $ws = $this->workspace->fresh();
    expect($ws->plan_id)->toBe($premium->id)->and($ws->plan_expires_at->equalTo($expires))->toBeTrue()
        ->and(collect(Invoice::withoutGlobalScopes()->where('workspace_id', $ws->id)->latest('id')->first()->lines)->pluck('amount')->all())->toBe([399.5, -299.5]);

    // Monthly -> yearly: starts today with the unused value as credit. A cheaper plan waits for the renewal.
    expect(Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $premium->id, 'interval' => 'year'])['change'])->toMatchArray(['mode' => 'to_yearly', 'credit' => 399.5, 'pay' => 7590.5]);
    $this->actingAs($this->owner)->postJson('/billing/quote', ['purpose' => 'plan', 'plan_id' => $starter->id, 'interval' => 'month'])->assertStatus(422)->assertJsonPath('reason', 'downgrade');
    $this->actingAs($this->owner)->post('/billing/downgrade', ['plan_id' => $starter->id, 'interval' => 'month'])->assertSessionHasNoErrors();
    expect($ws->fresh()->plan_id)->toBe($premium->id)->and($ws->fresh()->scheduled_plan['plan_id'])->toBe($starter->id);
    $this->travelTo($expires->copy()->addMinute());
    Proration::applyScheduled();
    expect($ws->fresh()->plan_id)->toBe($starter->id);
});
