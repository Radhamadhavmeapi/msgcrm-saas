<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerDomain;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Support\Billing\Billing;
use App\Support\Billing\PaymentConfig;
use App\Support\Branding\BrandContext;
use App\Support\Branding\DnsLookup;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_R1'], 200)]);
    Settings::set(['payments.upi.enabled' => true, 'payments.upi.vpa' => 'platform@okicici', 'billing.state_code' => '27']);
    $this->reseller = Reseller::factory()->create(['max_numbers' => 5, 'monthly_message_pool' => 50000, 'slug' => 'acme']);
    $this->rOwner = $this->reseller->owner;
    $this->customer = User::factory()->create(['reseller_id' => $this->reseller->id]);
    $this->ws = Workspace::createFor($this->customer, 'Kirana Store', $this->reseller->id);
    $this->customer->switchWorkspace($this->ws);
    $this->other = Reseller::factory()->create();
});

test('reseller plans are capped by the reseller limits and shown to its customers instead of platform plans', function () {
    Plan::create(['name' => 'Platform Pro', 'price' => 999, 'currency' => 'INR', 'interval' => 'month', 'is_public' => true, 'is_active' => true]);
    $this->actingAs($this->rOwner)->post('/reseller/plans', ['name' => 'Huge', 'price' => 500, 'max_numbers' => 10, 'max_messages_month' => 1000])->assertSessionHasErrors('max_numbers');
    $this->actingAs($this->rOwner)->post('/reseller/plans', ['name' => 'Unlimited', 'price' => 500, 'max_numbers' => null, 'max_messages_month' => 1000])->assertSessionHasErrors('max_numbers');
    $this->actingAs($this->rOwner)->post('/reseller/plans', ['name' => 'Starter', 'price' => 499, 'price_yearly' => 4990, 'max_numbers' => 2, 'max_messages_month' => 5000, 'is_public' => true, 'is_active' => true, 'features' => ['api']])->assertSessionHasNoErrors();
    $plan = Plan::where('reseller_id', $this->reseller->id)->firstOrFail();

    $this->actingAs($this->customer)->get('/billing')->assertInertia(fn (Assert $p) => $p->where('plans', fn ($plans) => collect($plans)->pluck('name')->all() === ['Starter']));

    $this->actingAs($this->rOwner)->patch("/reseller/customers/{$this->ws->id}/plan", ['plan_id' => $plan->id, 'plan_expires_at' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors();
    expect($this->ws->fresh()->plan_id)->toBe($plan->id);
    $this->actingAs($this->rOwner)->delete("/reseller/plans/{$plan->id}")->assertSessionHasErrors('plan');

    $foreign = Plan::create(['name' => 'Theirs', 'price' => 1, 'currency' => 'INR', 'interval' => 'month', 'reseller_id' => $this->other->id]);
    $this->actingAs($this->rOwner)->patch("/reseller/customers/{$this->ws->id}/plan", ['plan_id' => $foreign->id])->assertSessionHasErrors('plan_id');
    $this->actingAs($this->rOwner)->put("/reseller/plans/{$foreign->id}", ['name' => 'x', 'price' => 1, 'max_numbers' => 1, 'max_messages_month' => 1])->assertNotFound();
});

test('with its own methods the reseller collects, reviews and invoices its customers\' payments; secrets stay encrypted', function () {
    Notification::fake();
    $plan = Plan::create(['name' => 'Starter', 'price' => 500, 'currency' => 'INR', 'interval' => 'month', 'reseller_id' => $this->reseller->id, 'is_public' => true, 'is_active' => true, 'max_numbers' => 1, 'max_messages_month' => 100]);
    $this->actingAs($this->rOwner)->put('/reseller/payments/settings', [
        'upi' => ['enabled' => true, 'vpa' => 'acme@okhdfcbank', 'payee' => 'Acme Digital'],
        'razorpay' => ['enabled' => true, 'key_id' => 'rzp_test_acme', 'key_secret' => 'acme-secret', 'webhook_secret' => 'acme-wh'],
        'invoice' => ['company_name' => 'Acme Digital LLP', 'state_code' => '29', 'invoice_prefix' => 'ACME-'],
    ])->assertSessionHasNoErrors();

    $raw = DB::table('resellers')->where('id', $this->reseller->id)->value('payment_settings');
    expect($raw)->not->toContain('acme-secret')->and($this->reseller->fresh()->payment_settings['razorpay']['key_secret'])->toBe('acme-secret');
    // Saving again with empty secrets keeps them.
    $this->actingAs($this->rOwner)->put('/reseller/payments/settings', ['upi' => ['enabled' => true, 'vpa' => 'acme@okhdfcbank'], 'razorpay' => ['enabled' => true, 'key_id' => 'rzp_test_acme', 'key_secret' => '']])->assertSessionHasNoErrors();
    expect($this->reseller->fresh()->payment_settings['razorpay']['key_secret'])->toBe('acme-secret');
    $this->actingAs($this->rOwner)->get('/reseller/payments')->assertInertia(fn (Assert $p) => $p->where('settings.razorpay.has_secret', true)->missing('settings.razorpay.key_secret'));

    $r = $this->actingAs($this->customer)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $plan->id, 'method' => 'upi'])->assertOk();
    expect($r->json('upi_url'))->toContain('pa=acme%40okhdfcbank');
    $id = $r->json('payment_id');
    expect(Payment::withoutGlobalScopes()->find($id)->collected_by_reseller)->toBeTrue();
    $this->actingAs($this->customer)->post("/billing/payments/{$id}/proof", ['reference' => '412345678901'])->assertSessionHasNoErrors();

    // Another reseller cannot see or approve it.
    $this->actingAs($this->other->owner)->post("/reseller/payments/{$id}/approve")->assertNotFound();
    $this->actingAs($this->rOwner)->get('/reseller/payments')->assertInertia(fn (Assert $p) => $p->where('payments.data.0.id', $id));
    $this->actingAs($this->rOwner)->post("/reseller/payments/{$id}/approve")->assertSessionHasNoErrors();

    $inv = Invoice::withoutGlobalScopes()->firstOrFail();
    expect($inv->number)->toStartWith('ACME-')->and($inv->seller['name'])->toBe('Acme Digital LLP')
        ->and((float) $inv->cgst)->toBe(45.0); // buyer state unknown counts as intra-state
    $this->actingAs($this->rOwner)->get("/reseller/invoices/{$inv->id}")->assertOk();
    $this->actingAs($this->other->owner)->get("/reseller/invoices/{$inv->id}")->assertNotFound();

    // Razorpay webhook per reseller uses the reseller's secret and only settles its own orders.
    $rp = $this->actingAs($this->customer)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $plan->id, 'method' => 'razorpay'])->assertOk()->assertJsonPath('key_id', 'rzp_test_acme');
    $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_r1', 'order_id' => 'order_R1', 'amount' => 59000]]]]);
    $this->call('POST', '/hooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'acme-wh')], $body)->assertStatus(401);
    $this->call('POST', '/hooks/razorpay/acme', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'acme-wh')], $body)->assertOk();
    expect(Payment::withoutGlobalScopes()->find($rp->json('payment_id'))->status)->toBe('approved');
});

test('without its own methods the platform collects for reseller customers', function () {
    expect(PaymentConfig::for($this->ws)->byReseller())->toBeFalse();
    $id = $this->actingAs($this->customer)->postJson('/billing/checkout', ['purpose' => 'wallet', 'amount' => 500, 'method' => 'upi'])->assertOk()->json('payment_id');
    expect(Payment::withoutGlobalScopes()->find($id)->collected_by_reseller)->toBeFalse();
    $this->actingAs($this->rOwner)->post("/reseller/payments/{$id}/approve")->assertNotFound();
});

test('domains: DNS verification marks the domain for SSL; provisioning reports back', function () {
    $this->app->instance(DnsLookup::class, new class extends DnsLookup
    {
        /** @var array<string, list<string>> TXT values per record name */
        public array $txt = [];

        public function txt(string $name): array
        {
            return $this->txt[$name] ?? [];
        }

        public function cname(string $name): array
        {
            return in_array($name, ['app.acme.in', 'old.acme.in'], true) ? [strtolower((string) config('msgsaas.custom_domain_cname_target'))] : [];
        }

        public function a(string $name): array
        {
            return [];
        }
    });
    $d = ResellerDomain::create(['reseller_id' => $this->reseller->id, 'domain' => 'app.acme.in']);
    $this->actingAs($this->rOwner)->post("/reseller/domains/{$d->id}/verify")->assertRedirect();
    expect($d->fresh())->verified_at->toBeNull()->last_error->toContain('_domain-verify.app.acme.in')->not->toContain('msgcrm');

    app(DnsLookup::class)->txt = ['_domain-verify.app.acme.in' => [$d->verification_token]];
    $this->artisan('domains:verify')->assertSuccessful();
    expect($d->fresh())->verified_at->not->toBeNull()->ssl_status->toBe('issuing');
    $this->artisan('domains:pending')->expectsOutput('["app.acme.in"]')->assertSuccessful();
    $this->artisan('domains:mark app.acme.in active')->assertSuccessful();
    expect($d->fresh()->ssl_status)->toBe('active');
    $this->actingAs($this->other->owner)->post("/reseller/domains/{$d->id}/verify")->assertNotFound();

    // Domains set up with the old record name keep verifying.
    $old = ResellerDomain::create(['reseller_id' => $this->reseller->id, 'domain' => 'old.acme.in']);
    app(DnsLookup::class)->txt = ['_msgcrm-verify.old.acme.in' => [$old->verification_token]];
    $this->artisan('domains:verify')->assertSuccessful();
    expect($old->fresh()->verified_at)->not->toBeNull();
});

test('reseller customers get reseller-branded billing emails with links on the reseller domain', function () {
    Notification::fake();
    $this->reseller->branding()->updateOrCreate([], ['app_name' => 'Acme Chat', 'support_email' => 'help@acme.in']);
    ResellerDomain::create(['reseller_id' => $this->reseller->id, 'domain' => 'chat.acme.in', 'verified_at' => now(), 'ssl_status' => 'active']);
    Billing::notify($this->ws->load('owner'), 'plan_expiry', ['plan' => 'Starter', 'expires_at' => 'soon', 'days_left' => 3, 'workspace' => 'Kirana Store']);

    Notification::assertSentTo($this->customer, BillingNotification::class, function ($n) {
        $mail = BrandContext::forWorkspace($this->ws, fn () => $n->toMail($this->customer));

        // The scheme follows the request (https in production).
        return str_contains($mail->subject, 'Starter') && str_contains($mail->viewData['actionUrl'], '://chat.acme.in/billing');
    });

    $this->actingAs($this->rOwner)->get('/reseller')->assertInertia(fn (Assert $p) => $p->has('revenue.months', 6)->has('usage'));
});
