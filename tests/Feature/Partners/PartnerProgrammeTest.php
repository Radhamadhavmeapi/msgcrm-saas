<?php

use App\Models\ApiKey;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\MarketingLead;
use App\Models\MetaCapiEvent;
use App\Models\PartnerCharge;
use App\Models\PartnerPayout;
use App\Models\PartnerPlan;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Notifications\AdminAlertNotification;
use App\Services\WhatsAppEngine;
use App\Support\Billing\Billing;
use App\Support\Billing\Pricing;
use App\Support\Partners\Capacity;
use App\Support\Partners\Partners;
use App\Support\Partners\Referrals;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;

function partner(string $slug, array $attrs = []): Reseller
{
    $r = Reseller::factory()->create(['commission_rate' => 0]);
    Partners::startPlan($r, PartnerPlan::where('slug', $slug)->firstOrFail());
    $r->forceFill(['agreement_version' => Settings::get('partners.agreement_version'), 'agreement_accepted_at' => now(), ...$attrs])->save();

    return $r->fresh(['partnerPlan', 'owner']);
}

function customerOf(Reseller $r, string $name = 'Shop'): Workspace
{
    $u = User::factory()->create(['reseller_id' => $r->id]);

    return Workspace::createFor($u, $name.' '.uniqid(), $r->id);
}

/** N live paid customers without going through charges (volume tests). */
function livePaid(Reseller $r, int $n): void
{
    for ($i = 0; $i < $n; $i++) {
        customerOf($r)->forceFill(['partner_paid_until' => now()->addMonths(6), 'first_paid_at' => now()->subMonth()])->save();
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Plan::create(['name' => 'Starter Plan', 'price' => 599, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 1, 'max_messages_month' => 1000, 'features' => [], 'is_public' => true, 'is_active' => true]);
    Plan::create(['name' => 'Premium Plan', 'price' => 799, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 2, 'max_messages_month' => 5000, 'features' => [], 'is_public' => true, 'is_active' => true]);
    $this->admin = User::factory()->create(['is_super_admin' => true]);
});

test('the five partner plans are seeded with the agreed numbers', function () {
    $p = PartnerPlan::orderBy('sort')->get()->keyBy('slug');
    expect($p->keys()->all())->toBe(['referral', 'reseller', 'free-whitelabel', 'paid-whitelabel', 'whitelabel-2yr'])
        ->and((float) $p['reseller']->wholesale_starter_year)->toBe(2999.0)->and((float) $p['reseller']->wholesale_premium_month)->toBe(449.0)
        ->and((float) $p['free-whitelabel']->wholesale_premium_year)->toBe(4499.0)
        ->and((float) $p['paid-whitelabel']->fee)->toBe(24999.0)->and($p['paid-whitelabel']->included_accounts)->toBe(10)
        ->and((float) $p['whitelabel-2yr']->fee)->toBe(44999.0)->and($p['whitelabel-2yr']->term_months)->toBe(24)->and($p['whitelabel-2yr']->included_accounts)->toBe(25)
        ->and($p['whitelabel-2yr']->priority_support)->toBeTrue()->and($p['whitelabel-2yr']->android_app_included)->toBeTrue();
});

test('wholesale: included accounts first, Premium-difference rule, proration to the billing date, monthly reseller', function () {
    $this->travelTo(now()->startOfDay());
    $r = partner('paid-whitelabel'); // started today: billing date = today + 1 year, 10 included
    $ws = customerOf($r);

    $c = Partners::chargeCustomer($r, $ws, 'starter');
    expect($c)->status->toBe('paid')->used_included->toBeTrue()->and((float) $c->amount)->toBe(0.0)
        ->and($r->fresh()->included_accounts_used)->toBe(1)
        ->and($ws->fresh()->partner_paid_until->isSameDay($r->partner_term_ends_at))->toBeTrue()
        ->and($ws->fresh()->plan->name)->toBe('Starter Plan'); // tier plan, limits unchanged

    $c2 = Partners::chargeCustomer($r, customerOf($r), 'premium');
    expect($c2)->used_included->toBeTrue()->status->toBe('pending')->and((float) $c2->amount)->toBe(round((3499 - 2499) * 365 / 365, 2));

    // Included used up → wholesale price, prorated to the billing date (half a year later = ~half price).
    $r->forceFill(['included_accounts_used' => 10])->save();
    $this->travel(182)->days();
    $q = Partners::quoteCustomer($r->fresh('partnerPlan'), 'starter');
    expect($q['used_included'])->toBeFalse()->and($q['amount'])->toBe(round(2499 * 183 / 365, 2))->and($q['period_end']->isSameDay($r->partner_started_at->copy()->addYear()))->toBeTrue();

    // Reseller plan billed monthly.
    $res = partner('reseller', ['wholesale_interval' => 'month']);
    $m = Partners::quoteCustomer($res, 'premium', 'month');
    expect($m['amount'])->toBe(449.0)->and($m['interval'])->toBe('month');
    expect(fn () => Partners::quoteCustomer(partner('free-whitelabel'), 'starter', 'month'))->not->toThrow(Throwable::class); // falls back to yearly
    expect(Partners::quoteCustomer(partner('free-whitelabel'), 'starter', 'month')['interval'])->toBe('year');
});

test('volume discount: 10% from 50 live paid customers, 20% from 100; the next tier is shown', function () {
    expect(Partners::discountFor(49))->toBe(0)->and(Partners::discountFor(50))->toBe(10)->and(Partners::discountFor(100))->toBe(20)
        ->and(Partners::nextTier(42))->toMatchArray(['min' => 50, 'pct' => 10, 'missing' => 8])->and(Partners::nextTier(100))->toBeNull();

    $r = partner('free-whitelabel');
    livePaid($r, 50);
    $q = Partners::quoteCustomer($r, 'starter');
    expect($q['discount_pct'])->toBe(10)->and($q['amount'])->toBe(round($q['list_amount'] * 0.9, 2));
});

test('upgrade credits the unused part of the current fee; downgrades wait for the term end', function () {
    $r = partner('paid-whitelabel');
    $r->forceFill(['partner_started_at' => now()->subMonths(6), 'partner_term_ends_at' => now()->addMonths(6)])->save();
    $credit = Partners::upgradeCredit($r->fresh('partnerPlan'));
    expect($credit)->toBeGreaterThan(12000)->toBeLessThan(13000);

    $charge = Partners::requestPlanChange($r->fresh('partnerPlan'), PartnerPlan::where('slug', 'whitelabel-2yr')->first());
    expect($charge)->kind->toBe('upgrade')->and((float) $charge->amount)->toBe(round(44999 - $credit, 2));
    Partners::markPaid($charge);
    expect($r->fresh())->partner_plan_id->toBe(PartnerPlan::where('slug', 'whitelabel-2yr')->value('id'))->included_accounts_total->toBe(25)
        ->and($r->fresh()->partner_term_ends_at->isSameDay(now()->addMonths(24)))->toBeTrue();

    expect(Partners::requestPlanChange($r->fresh('partnerPlan'), PartnerPlan::where('slug', 'reseller')->first()))->toBeNull();
    expect($r->fresh()->pending_partner_plan_id)->toBe(PartnerPlan::where('slug', 'reseller')->value('id'));
});

test('conditions job: warning after a missed 90-day target, domain sleeps after 60 days with no live paid customer, wakes on the next paid one; customers never paused', function () {
    $r = partner('free-whitelabel');
    $ws = customerOf($r);
    Partners::chargeCustomer($r, $ws, 'starter');
    $c = PartnerCharge::where('workspace_id', $ws->id)->firstOrFail();
    Partners::markPaid($c);
    expect($r->fresh()->activated_at)->not->toBeNull(); // brand + domain live with the first paid customer

    $this->travel(91)->days();
    Partners::runDaily();
    expect($r->fresh())->partner_status->toBe('warning')->warning_reason->toContain('3 paid customers');
    expect($ws->fresh()->read_only_at)->toBeNull()->and($ws->fresh()->sendingPaused())->toBeFalse();

    // The customer's paid period ends: no live paid customer from now on.
    $ws->forceFill(['partner_paid_until' => now()->subDay(), 'partner_auto_renew' => false])->save();
    Partners::runDaily();
    expect($r->fresh()->no_live_paid_since)->not->toBeNull();
    $this->travel(61)->days();
    Partners::runDaily();
    expect($r->fresh())->partner_status->toBe('domain_sleeping')->and($r->fresh()->domainSleeping())->toBeTrue();

    // Next paid customer wakes it.
    $ws2 = customerOf($r);
    Partners::markPaid(Partners::chargeCustomer($r->fresh('partnerPlan'), $ws2, 'starter'));
    expect($r->fresh()->domain_sleeping_at)->toBeNull();
});

test('admin can waive the conditions', function () {
    $r = partner('whitelabel-2yr', ['activated_at' => now()->subDays(100), 'no_live_paid_since' => now()->subDays(70)]);
    Partners::runDaily();
    expect($r->fresh()->domain_sleeping_at)->not->toBeNull();
    $this->actingAs($this->admin)->post("/admin/partners/{$r->id}/waive", ['waived' => true])->assertRedirect();
    expect($r->fresh())->conditions_waived->toBeTrue()->domain_sleeping_at->toBeNull();
});

test('unpaid wholesale 7 days after due: customer panel read-only (web + API), restored on payment, nothing deleted', function () {
    $r = partner('free-whitelabel');
    $ws = customerOf($r, 'Kumar Opticals');
    $charge = Partners::chargeCustomer($r, $ws, 'starter');
    expect($charge->status)->toBe('pending');

    $this->travel(8)->days();
    Partners::runDaily();
    $ws->refresh();
    expect($ws->read_only_at)->not->toBeNull()->and($ws->sendingBlock())->toBe('read_only')->and($ws->sendingPaused())->toBeTrue();

    $owner = User::find($ws->owner_id);
    $owner->switchWorkspace($ws);
    $this->actingAs($owner)->from('/contacts')->post('/contacts', ['phone' => '919876543210', 'name' => 'X'])->assertRedirect('/contacts');
    expect(Contact::withoutGlobalScopes()->where('workspace_id', $ws->id)->count())->toBe(0);
    $this->actingAs($owner)->get('/contacts')->assertOk(); // still readable

    $key = app(CurrentWorkspace::class)->runAs($ws, fn () => ApiKey::issue('t', ['contacts.write'], 60, $owner->id));
    $ws->forceFill(['feature_overrides' => ['features' => ['api' => true]]])->save();
    $this->withHeader('Authorization', 'Bearer '.$key[1])->postJson('/api/v1/contacts', ['phone' => '919876543210'])->assertStatus(423)->assertJsonPath('error.code', 'workspace_read_only');

    Partners::markPaid($charge->fresh());
    expect($ws->fresh()->read_only_at)->toBeNull();
});

test('partner pays its charges through the normal checkout; approval marks them paid and issues a GST invoice', function () {
    Settings::set(['payments.upi.enabled' => true, 'payments.upi.vpa' => 'msgcrm@okhdfcbank', 'billing.gst_rate' => 18]);
    $r = partner('free-whitelabel');
    $c = Partners::chargeCustomer($r, customerOf($r), 'premium');
    $owner = $r->owner;
    $owner->switchWorkspace(Workspace::createFor($owner, 'Partner account'));

    $res = $this->actingAs($owner)->postJson('/billing/checkout', ['purpose' => 'partner', 'charge_ids' => [$c->id], 'method' => 'upi'])->assertOk();
    $p = Payment::withoutGlobalScopes()->findOrFail($res->json('payment_id'));
    expect($p)->purpose->toBe('partner')->collected_by_reseller->toBeFalse()->and((float) $p->subtotal)->toBe((float) $c->amount)->and((float) $p->tax)->toBe(round((float) $c->amount * 0.18, 2));
    expect($res->json('upi_url'))->toContain('msgcrm%40okhdfcbank');

    // Somebody else's charge can't be paid from here.
    $other = partner('reseller');
    $oc = Partners::chargeCustomer($other, customerOf($other), 'starter');
    $this->actingAs($owner)->postJson('/billing/checkout', ['purpose' => 'partner', 'charge_ids' => [$oc->id], 'method' => 'upi'])->assertStatus(422);

    Billing::approve($p, $this->admin);
    expect($c->fresh()->status)->toBe('paid')->and(Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->exists())->toBeTrue();
});

test('referral: attribution at sign-up (locked), 20% before GST for 12 months, reversed on refund, none for partner-billed customers', function () {
    $r = partner('referral');
    $this->post('/register', ['phone' => '9876543210', 'name' => 'Asha', 'email' => 'asha@shop.example', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'ref' => strtolower($r->referral_code)]);
    $u = User::where('email', 'asha@shop.example')->firstOrFail();
    expect($u->referred_by_reseller_id)->toBe($r->id);
    expect(Referrals::attribute($u, partner('reseller')->referral_code))->toBeFalse(); // locked

    $ws = $u->currentWorkspace;
    $plan = Plan::where('name', 'Starter Plan')->first();
    $pay = fn () => app(CurrentWorkspace::class)->runAs($ws, fn () => Billing::create($ws, $u, Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $plan->id, 'interval' => 'month']), 'manual'));
    $p1 = $pay();
    Billing::approve($p1, $this->admin);
    expect(ResellerLedgerEntry::where('reseller_id', $r->id)->where('type', 'commission')->sum('amount'))->toEqual(round(599 * 0.2, 2))
        ->and((float) $r->fresh()->commission_balance)->toBe(round(599 * 0.2, 2));

    $this->actingAs($this->admin)->post("/admin/payments/{$p1->id}/refund", ['reason' => 'Customer cancelled'])->assertSessionHas('success');
    expect(Referrals::balance($r))->toBe(0.0)->and(Payment::withoutGlobalScopes()->find($p1->id)->status)->toBe('refunded');

    $this->travel(13)->months();
    Billing::approve($pay(), $this->admin);
    expect(Referrals::balance($r))->toBe(0.0); // after 12 months: no more commission

    // A customer the partner bills itself never earns referral commission.
    $own = partner('reseller');
    $cu = User::factory()->create(['reseller_id' => $own->id]);
    expect(Referrals::attribute($cu, $own->referral_code))->toBeFalse();
});

test('payout threshold ₹1,000; admin marks it paid with a reference', function () {
    $r = partner('referral');
    Referrals::record($r, 'commission', 900, 'test');
    expect(fn () => Referrals::requestPayout($r, $r->owner, 'upi', 'partner@okaxis'))->toThrow(HttpException::class);

    Referrals::record($r, 'commission', 300, 'test');
    $this->actingAs($r->owner)->post('/reseller/programme/payouts', ['method' => 'upi', 'details' => 'partner@okaxis'])->assertRedirect();
    $po = PartnerPayout::sole();
    expect((float) $po->amount)->toBe(1200.0)->and(Referrals::available($r))->toBe(0.0);
    $this->actingAs($this->admin)->post("/admin/partners/payouts/{$po->id}/paid", ['reference' => 'UPI412345678901'])->assertRedirect();
    expect($po->fresh()->status)->toBe('paid')->and(Referrals::balance($r))->toBe(0.0);
});

test('lead intake: partner applications (source=partners) are qualified and queued; unknown plan slug refused; honeypot stores nothing', function () {
    RateLimiter::clear('leads:ip:127.0.0.1');
    $site = ['Origin' => 'https://msgcrm.in', 'Accept' => 'application/json'];
    $base = ['source' => 'partners', 'name' => 'Ravi Shah', 'email' => 'ravi@pixelgrowth.example', 'phone' => '98765 43210', 'agency_name' => 'Pixel Growth',
        'website' => 'pixelgrowth.example', 'city' => 'Surat', 'clients_range' => '11-50', 'services' => ['ads', 'websites'], 'partner_plan' => 'paid-whitelabel', 'event_id' => 'ev-p1'];

    $this->postJson('/api/public/leads', [...$base, 'partner_plan' => 'gold'], $site)->assertStatus(422)->assertJsonValidationErrors('partner_plan');
    $this->postJson('/api/public/leads', [...$base, 'clients_range' => '5-6'], $site)->assertJsonValidationErrors('clients_range');
    $this->postJson('/api/public/leads', [...$base, 'hp' => 'bot'], $site)->assertOk();
    expect(MarketingLead::count())->toBe(0);

    $this->postJson('/api/public/leads', $base, $site)->assertOk()->assertJson(['status' => 'qualified', 'event_id' => 'ev-p1']);
    $l = MarketingLead::sole();
    expect($l)->form->toBe('partner')->source->toBe('partners')->agency_name->toBe('Pixel Growth')->business_name->toBe('Pixel Growth')
        ->partner_plan->toBe('paid-whitelabel')->clients_count->toBe('11-50')->application_status->toBe('new')->business_type->toBe('agency');
    // form:"partner" (live website) still works; a "student" agency is still qualified (partners skip the demo rules).
    $this->postJson('/api/public/leads', [...$base, 'form' => 'partner', 'phone' => '9811111111', 'email' => 'x@agency.example', 'business_type' => 'student', 'partner_plan' => 'not-sure', 'event_id' => 'ev-p2'], $site)
        ->assertJson(['status' => 'qualified']);
    expect(MetaCapiEvent::whereIn('event_id', ['ev-p1', 'ev-p2'])->where('event_name', 'Lead')->count())->toBe(2);
});

test('public partner plans endpoint: 5 active plans, public fields, CORS for msgcrm.in, cached', function () {
    $r = $this->getJson('/api/public/partner-plans', ['Origin' => 'https://www.msgcrm.in'])->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://www.msgcrm.in');
    expect(collect($r->json('plans'))->pluck('slug')->all())->toBe(['referral', 'reseller', 'free-whitelabel', 'paid-whitelabel', 'whitelabel-2yr'])
        ->and($r->json('plans.3'))->toMatchArray(['fee' => 24999, 'included_accounts' => 10, 'term_months' => 12])->and($r->json('plans.3.wholesale.starter_year'))->toEqual(2499);
    $this->getJson('/api/public/partner-plans', ['Origin' => 'https://evil.example'])->assertForbidden();
});

test('admin approves an application: partner account, plan, invite; reject records a reason', function () {
    $lead = MarketingLead::create(['form' => 'partner', 'status' => 'qualified', 'name' => 'Ravi Shah', 'business_name' => 'Pixel Growth', 'agency_name' => 'Pixel Growth', 'email' => 'ravi@pixelgrowth.example',
        'phone' => '919876543210', 'business_type' => 'agency', 'application_status' => 'new']);
    $plan = PartnerPlan::where('slug', 'free-whitelabel')->first();
    $this->actingAs($this->admin)->get('/admin/partners?tab=applications')->assertOk()->assertInertia(fn ($p) => $p->component('admin/partners')->where('applications.0.id', $lead->id));
    $this->actingAs($this->admin)->post("/admin/partners/applications/{$lead->id}/approve", ['plan_id' => $plan->id])->assertSessionHasNoErrors();

    $r = Reseller::where('application_lead_id', $lead->id)->firstOrFail();
    expect($r)->slug->toBe('pixel-growth')->partner_status->toBe('active')->partner_plan_id->toBe($plan->id)->referral_code->not->toBeNull()
        ->and($r->owner->email)->toBe('ravi@pixelgrowth.example')->and($lead->fresh()->application_status)->toBe('approved');

    // The partner must accept the agreement first.
    $this->actingAs($r->owner)->get('/reseller/programme')->assertRedirect('/reseller/agreement');
    $this->actingAs($r->owner)->post('/reseller/agreement', ['accept' => true])->assertRedirect('/reseller/programme');
    expect($r->fresh())->agreement_version->toBe('2026-12-v1')->agreement_accepted_at->not->toBeNull();
    $this->actingAs($r->owner)->get('/reseller/programme')->assertOk()->assertInertia(fn ($p) => $p->component('reseller/programme')->where('partner.plan.slug', 'free-whitelabel'));

    $other = MarketingLead::create(['form' => 'partner', 'status' => 'qualified', 'name' => 'B', 'business_name' => 'B', 'email' => 'b@b.example', 'phone' => '919800000000', 'business_type' => 'agency', 'application_status' => 'new']);
    $this->actingAs($this->admin)->post("/admin/partners/applications/{$other->id}/reject", ['reason' => 'Not an agency'])->assertRedirect();
    expect($other->fresh())->application_status->toBe('rejected')->application_note->toBe('Not an agency');
    $this->actingAs($this->admin)->get('/admin/partner-plans')->assertOk()->assertInertia(fn ($p) => $p->component('admin/partner-plans')->has('plans', 5));
});

test('capacity guard: new connections stop at the limit (existing ones count once); admin notice at 80%', function () {
    Notification::fake();
    Settings::set(['whatsapp.max_live_sessions' => 5]);
    $ws = Workspace::factory()->create();
    $mk = fn (string $status) => app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id, 'status' => $status]));
    $live = collect(range(1, 4))->map(fn () => $mk('connected'));
    expect(Capacity::check())->toBe('high');
    Notification::assertSentTo($this->admin, AdminAlertNotification::class);
    expect(Capacity::check())->toBeNull(); // once per level

    $new = $mk('disconnected');
    expect(Capacity::allows($new))->toBeTrue();
    $mk('connecting');
    expect(Capacity::allows($new))->toBeFalse()->and(Capacity::allows($live[0]))->toBeTrue();

    $owner = User::find($ws->owner_id);
    $owner->switchWorkspace($ws);
    $this->actingAs($owner)->post("/numbers/{$new->id}/connect", ['method' => 'qr'])->assertRedirect();
    Http::assertNothingSent(); // the engine was not asked
    expect($new->fresh()->status)->toBe('disconnected');
});

test('domain sleep shows a neutral page; /p/<slug> serves the partner brand on the platform host', function () {
    $r = partner('whitelabel-2yr', ['activated_at' => now(), 'domain_sleeping_at' => now()]);
    $r->domains()->create(['domain' => 'app.pixelgrowth.in', 'verification_token' => 'x', 'verified_at' => now(), 'ssl_status' => 'active']);
    $r->branding()->updateOrCreate([], ['app_name' => 'Pixel Chat']);

    $page = $this->get('http://app.pixelgrowth.in/login')->assertStatus(503)->getContent();
    expect($page)->toContain('temporarily unavailable')->toContain('/p/'.$r->slug)->not->toContain('Pixel Chat')->not->toContain('MsgCRM');

    $this->get('http://localhost/p/'.$r->slug)->assertRedirect('http://localhost/login')->assertCookie('partner_brand', $r->slug, false);
    $this->withUnencryptedCookie('partner_brand', $r->slug)->get('http://localhost/login')->assertOk()->assertInertia(fn ($p) => $p->where('brand.app_name', 'Pixel Chat'));

    $r->forceFill(['domain_sleeping_at' => null])->save();
    $this->get('http://app.pixelgrowth.in/login')->assertOk();
});

test('white-label linked-device name: partner brand for its customers, default for direct customers', function () {
    $r = partner('paid-whitelabel');
    $r->branding()->updateOrCreate([], ['app_name' => 'Pixel Chat']);
    $ws = customerOf($r);
    $n = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id]));
    expect(WhatsAppEngine::deviceName($n))->toBe(['browser_name' => 'Pixel Chat']);

    $direct = Workspace::factory()->create();
    $d = app(CurrentWorkspace::class)->runAs($direct, fn () => WaNumber::factory()->create(['workspace_id' => $direct->id]));
    expect(WhatsAppEngine::deviceName($d))->toBe([]);
    $res = partner('reseller');
    $rw = customerOf($res);
    $rn = app(CurrentWorkspace::class)->runAs($rw, fn () => WaNumber::factory()->create(['workspace_id' => $rw->id]));
    expect(WhatsAppEngine::deviceName($rn))->toBe([]); // Reseller plan uses our brand
});

test('existing resellers stay legacy until a plan is assigned; legacy commission (incl. GST) unchanged', function () {
    $legacy = Reseller::factory()->create(['commission_rate' => 10])->fresh();
    expect($legacy->partner_status)->toBe('legacy')->and($legacy->isPartner())->toBeFalse();
    $this->actingAs($legacy->owner)->get('/reseller/programme')->assertOk()->assertInertia(fn ($p) => $p->where('partner.is_partner', false));
});

test('branded Android app: yearly ₹3,999 renewal charge created 7 days before the anniversary, once', function () {
    $r = partner('free-whitelabel');
    $buy = Partners::buyAddon($r->fresh('partnerPlan'), 'android_app');
    Partners::markPaid($buy);

    $this->travel(300)->days();
    Partners::runDaily();
    expect(PartnerCharge::where('addon', 'android_app')->count())->toBe(1);

    $this->travel(60)->days(); // 360 days after purchase: inside the 7-day window
    Partners::runDaily();
    Partners::runDaily();
    $renewal = PartnerCharge::where('addon', 'android_app')->where('status', 'pending')->sole();
    expect((float) $renewal->amount)->toBe(3999.0)->and($renewal->period_start->isSameDay($buy->fresh()->paid_at->copy()->addYear()))->toBeTrue()
        ->and($renewal->period_end->isSameDay($renewal->period_start->copy()->addYear()))->toBeTrue();

    // Overdue add-on renewals never make customers read-only.
    $ws = customerOf($r);
    $this->travel(30)->days();
    Partners::runDaily();
    expect($ws->fresh()->read_only_at)->toBeNull();

    // Plans that include the app never get a renewal.
    $inc = partner('whitelabel-2yr');
    Partners::markPaid(Partners::buyAddon($inc->fresh('partnerPlan'), 'android_app'));
    $this->travel(400)->days();
    Partners::runDaily();
    expect(PartnerCharge::where('reseller_id', $inc->id)->where('addon', 'android_app')->count())->toBe(1);
});

test('the partner gets one e-mail listing customers that turned read-only', function () {
    config(['mail.default' => 'array']);
    $r = partner('free-whitelabel');
    Partners::chargeCustomer($r, customerOf($r, 'Kumar Opticals'), 'starter');
    Partners::chargeCustomer($r, customerOf($r, 'Sharma Sweets'), 'starter');

    $this->travel(8)->days();
    Partners::runDaily();
    Partners::runDaily(); // already read-only: no second e-mail
    $sent = collect(app('mailer')->getSymfonyTransport()->messages())->filter(fn ($m) => str_contains($m->getOriginalMessage()->getSubject(), 'read-only'));
    expect($sent)->toHaveCount(1);
    $msg = $sent->first()->getOriginalMessage();
    expect($msg->getTo()[0]->getAddress())->toBe($r->owner->email)->and($msg->getSubject())->toBe('2 customer accounts are now read-only')
        ->and($msg->getTextBody())->toContain('- Kumar Opticals')->toContain('- Sharma Sweets');
});
