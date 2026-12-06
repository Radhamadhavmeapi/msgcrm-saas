<?php

use App\Models\AdminAlertDelivery;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\Deal;
use App\Models\MarketingLead;
use App\Models\Message;
use App\Models\MetaCapiEvent;
use App\Models\Pipeline;
use App\Models\Plan;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminAlertNotification;
use App\Support\Billing\Billing;
use App\Support\Billing\Pricing;
use App\Support\Marketing\LeadQualifier;
use App\Support\Marketing\MetaCapi;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

const LEADS = '/api/public/leads';
const SITE = ['Origin' => 'https://msgcrm.in', 'Accept' => 'application/json'];

function leadForm(array $over = []): array
{
    return [
        'form' => 'demo', 'name' => 'Asha Patel', 'business_name' => 'Patel Sweets', 'email' => 'asha@patelsweets.example',
        'phone' => '98765 43210', 'business_type' => 'Retail', 'team_size' => '2-5', 'monthly_customers' => '500-1000', 'city' => 'Pune',
        'interests' => ['campaigns', 'live chat'], 'utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'Diwali leads', 'utm_content' => 'Video ad 3',
        'fbclid' => 'IwAR123abc', 'fbp' => 'fb.1.1764736500000.1234567890', 'event_id' => 'ev-123', 'page_url' => 'https://msgcrm.in/demo?utm_source=facebook',
        ...$over,
    ];
}

beforeEach(function () {
    Http::preventStrayRequests(); // every outside call must be faked by the test itself
    RateLimiter::clear('leads:ip:127.0.0.1');
    $this->owner = User::factory()->withWorkspace('MsgCRM HQ')->create();
    $this->hq = $this->owner->fresh()->currentWorkspace;
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    app(CurrentWorkspace::class)->set(null);
    Settings::set(['marketing.workspace_id' => $this->hq->id, 'marketing.limit_ip_hour' => 50]);
});

test('a qualified demo request becomes a contact + deal in the platform workspace and alerts the admins', function () {
    Notification::fake();
    $this->postJson(LEADS, leadForm(), SITE)->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://msgcrm.in')
        ->assertExactJson(['ok' => true, 'status' => 'qualified', 'duplicate' => false, 'event_id' => 'ev-123', 'qualified_event_id' => 'ev-123-q']);

    $lead = MarketingLead::sole();
    expect($lead)->phone->toBe('919876543210')->status->toBe('qualified')->business_type->toBe('retail')->ad_name->toBe('Video ad 3')
        ->and($lead->checks)->toBe(['turnstile' => 'skipped']);

    $contact = Contact::withoutGlobalScope(WorkspaceScope::class)->findOrFail($lead->contact_id);
    expect($contact)->workspace_id->toBe($this->hq->id)->name->toBe('Asha Patel')->email->toBe('asha@patelsweets.example')
        ->and($contact->tags()->withoutGlobalScopes()->pluck('name')->all())->toEqualCanonicalizing(['Demo request', 'Retail', 'Ad: Video ad 3']);
    $deal = Deal::withoutGlobalScopes()->findOrFail($lead->deal_id);
    $pipeline = Pipeline::withoutGlobalScopes()->findOrFail($deal->pipeline_id);
    expect($pipeline->name)->toBe('Demo requests')->and($deal->stage()->withoutGlobalScopes()->first()->name)->toBe('New')->and($deal->title)->toBe('Demo: Patel Sweets');
    expect(ContactNote::withoutGlobalScopes()->where('contact_id', $contact->id)->value('body'))->toContain('Customers per month: 500-1000')->toContain('Ad: Video ad 3');

    Notification::assertSentTo($this->admin, AdminAlertNotification::class, fn ($n, $channels) => $channels === ['database'] && $n->title === 'New lead: Patel Sweets (Pune) – qualified');
    Notification::assertNotSentTo($this->owner, AdminAlertNotification::class);
    $mail = AdminAlertDelivery::where('event', 'lead_qualified')->where('channel', 'email')->sole();
    expect($mail->recipient)->toBe('webstore028@gmail.com')->and($mail->subject)->toBe('New lead: Patel Sweets (Pune) – qualified')
        ->and($mail->body)->toContain('Phone: +91 98765 43210')->toContain('Monthly customers: 500-1000')->toContain('UTM campaign: Diwali leads')->toContain('Ad: Video ad 3');

    // Partner leads go to their own pipeline; the same pipeline is reused, not duplicated.
    $this->postJson(LEADS, leadForm(['form' => 'partner', 'phone' => '+91 99887 76655', 'email' => 'ravi@agency.example', 'business_name' => 'Ravi Digital', 'website' => 'ravidigital.example', 'clients_count' => '10-25', 'services' => ['ads', 'websites'], 'event_id' => 'ev-200']), SITE)
        ->assertJson(['status' => 'qualified']);
    $this->postJson(LEADS, leadForm(['phone' => '+91 91234 56780', 'email' => 'b@shop.example', 'event_id' => 'ev-300']), SITE)->assertJson(['status' => 'qualified']);
    expect(Pipeline::withoutGlobalScopes()->where('workspace_id', $this->hq->id)->pluck('name')->sort()->values()->all())->toBe(['Demo requests', 'Partner leads']);
});

test('not-a-fit leads are kept for reports only: no contact, deal or alert', function () {
    Notification::fake();
    $this->postJson(LEADS, leadForm(['business_type' => 'Job seeker']), SITE)->assertOk()->assertJson(['status' => 'not_fit', 'qualified_event_id' => null]);
    $this->postJson(LEADS, leadForm(['phone' => '9811111111', 'email' => 'x@y.example', 'message' => 'Need a LOAN urgently']), SITE)->assertJson(['status' => 'not_fit']);

    expect(MarketingLead::pluck('reasons')->all())->toBe([['business_type:job_seeker'], ['keyword:loan']])
        ->and(Contact::withoutGlobalScopes()->where('workspace_id', $this->hq->id)->count())->toBe(0)
        ->and(Deal::withoutGlobalScopes()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('qualification: business types and whole-word keywords from the settings', function () {
    expect(LeadQualifier::reasons(['business_type' => 'Student']))->toBe(['business_type:student'])
        ->and(LeadQualifier::reasons(['business_type' => 'personal-use']))->toBe(['business_type:personal_use'])
        ->and(LeadQualifier::reasons(['business_type' => 'retail', 'business_name' => 'Jobanputra Sweets']))->toBe([])
        ->and(LeadQualifier::reasons(['business_type' => 'retail', 'interests' => ['work from home', 'astrology']]))->toBe(['keyword:astrology', 'keyword:work from home']);
    Settings::set(['marketing.disqualify_business_types' => 'astrologer', 'marketing.disqualify_keywords' => "casino\n"]);
    expect(LeadQualifier::reasons(['business_type' => 'Student', 'message' => 'loan']))->toBe([])
        ->and(LeadQualifier::reasons(['business_type' => 'Astrologer', 'message' => 'Casino night']))->toBe(['business_type:astrologer', 'keyword:casino']);
});

test('validation: required fields, E.164 phone with +91 default, partner-only fields, tracking formats', function () {
    $this->postJson(LEADS, [], SITE)->assertStatus(422)->assertJson(['ok' => false, 'error' => 'validation_failed'])
        ->assertJsonValidationErrors(['form', 'name', 'business_name', 'email', 'phone', 'business_type']);
    $this->postJson(LEADS, leadForm(['phone' => '12345']), SITE)->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->postJson(LEADS, leadForm(['form' => 'other']), SITE)->assertJsonValidationErrors('form');
    $this->postJson(LEADS, leadForm(['email' => 'not-an-email']), SITE)->assertJsonValidationErrors('email');
    $this->postJson(LEADS, leadForm(['website' => 'x.example']), SITE)->assertJsonValidationErrors('website'); // demo form: partner fields refused
    $this->postJson(LEADS, leadForm(['event_id' => 'bad id <script>', 'fbc' => 'nope', 'page_url' => 'javascript:alert(1)']), SITE)->assertJsonValidationErrors(['event_id', 'fbc', 'page_url']);
    $this->postJson(LEADS, leadForm(['interests' => array_fill(0, 30, 'x')]), SITE)->assertJsonValidationErrors('interests');
    expect(MarketingLead::count())->toBe(0);

    $this->postJson(LEADS, leadForm(['phone' => '+44 7911 123456']), SITE)->assertOk();
    expect(MarketingLead::sole()->phone)->toBe('447911123456');
});

test('spam: honeypot, disposable e-mail, Turnstile, per-IP and per-contact limits, 24 h duplicates', function () {
    // Honeypot: looks accepted, nothing stored.
    $this->postJson(LEADS, leadForm(['hp' => 'http://spam.example']), SITE)->assertOk()->assertJson(['status' => 'not_fit']);
    expect(MarketingLead::count())->toBe(0);

    $this->postJson(LEADS, leadForm(['email' => 'a@mailinator.com']), SITE)->assertJsonValidationErrors('email');
    $this->postJson(LEADS, leadForm(['email' => 'a@x.yopmail.com']), SITE)->assertJsonValidationErrors('email');
    Settings::set(['marketing.disposable_domains' => "throwaway.example\n"]);
    $this->postJson(LEADS, leadForm(['email' => 'a@throwaway.example']), SITE)->assertJsonValidationErrors('email');

    // Turnstile: missing / rejected token → 422; Cloudflare down → accepted and flagged.
    Settings::set(['marketing.turnstile_secret' => 'ts-secret']);
    $this->postJson(LEADS, leadForm(), SITE)->assertStatus(422)->assertJson(['error' => 'captcha_failed']);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->push(['success' => true, 'hostname' => 'evil.example'])
        ->push(['success' => true, 'hostname' => 'msgcrm.in'])
        ->push('down', 500)]);
    $this->postJson(LEADS, leadForm(['turnstile_token' => 'bad']), SITE)->assertJson(['error' => 'captcha_failed']);
    $this->postJson(LEADS, leadForm(['turnstile_token' => 'other-site']), SITE)->assertJson(['error' => 'captcha_failed']);
    $this->postJson(LEADS, leadForm(['turnstile_token' => 'good']), SITE)->assertOk()->assertJson(['status' => 'qualified', 'duplicate' => false]);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'turnstile') && $r['secret'] === 'ts-secret' && $r['response'] === 'good');
    $this->postJson(LEADS, leadForm(['turnstile_token' => 'x', 'phone' => '9822222222', 'email' => 'c@shop.example']), SITE)->assertOk();
    expect(MarketingLead::latest('id')->first()->checks)->toBe(['turnstile' => 'error']);

    // Same phone within 24 h: the earlier answer, flagged duplicate, nothing new stored.
    $before = MarketingLead::count();
    $this->postJson(LEADS, leadForm(['turnstile_token' => 'x', 'email' => 'other@shop.example']), SITE)->assertOk()->assertJson(['status' => 'qualified', 'duplicate' => true, 'event_id' => 'ev-123']);
    expect(MarketingLead::count())->toBe($before);

    // Per e-mail per day.
    Settings::set(['marketing.turnstile_secret' => null, 'marketing.limit_contact_day' => 1, 'marketing.dedupe_hours' => 0]);
    Setting::where('key', 'marketing.turnstile_secret')->delete();
    Settings::flush();
    $this->postJson(LEADS, leadForm(['phone' => '9833333333', 'email' => 'd@shop.example', 'event_id' => 'e1']), SITE)->assertOk();
    $this->postJson(LEADS, leadForm(['phone' => '9844444444', 'email' => 'd@shop.example', 'event_id' => 'e2']), SITE)->assertStatus(429)->assertJson(['error' => 'rate_limited']);

    // Per IP per hour.
    Settings::set(['marketing.limit_ip_hour' => 1]);
    RateLimiter::clear('leads:ip:127.0.0.1');
    $this->postJson(LEADS, leadForm(['phone' => '9855555555', 'email' => 'e@shop.example']), SITE)->assertOk();
    $this->postJson(LEADS, leadForm(['phone' => '9866666666', 'email' => 'f@shop.example']), SITE)->assertStatus(429)->assertJsonStructure(['retry_after']);
});

test('CORS: only the marketing origins; preflight answers', function () {
    $this->call('OPTIONS', LEADS, [], [], [], ['HTTP_ORIGIN' => 'https://www.msgcrm.in', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://www.msgcrm.in')->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    $this->call('OPTIONS', LEADS, [], [], [], ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
    $this->postJson(LEADS, leadForm(), ['Origin' => 'https://evil.example'])->assertForbidden()->assertJson(['error' => 'origin_not_allowed']);
    expect(MarketingLead::count())->toBe(0);

    // The developer API keeps its open CORS (API keys, any site).
    $this->call('OPTIONS', '/api/v1/me', [], [], [], ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET'])->assertHeader('Access-Control-Allow-Origin', '*');

    Settings::set(['marketing.enabled' => false]);
    $this->postJson(LEADS, leadForm(), SITE)->assertStatus(503)->assertJson(['error' => 'disabled']);
});

test('Meta CAPI: Lead + QualifiedLead with hashed user data, site event_id, test code; token never stored', function () {
    Settings::set(['marketing.capi_enabled' => true, 'marketing.pixel_id' => '123456789', 'marketing.capi_token' => 'EAAG-secret-token', 'marketing.capi_test_code' => 'TEST42']);
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'AbC'], 200)]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('User-Agent', 'Mozilla/5.0 Test')->postJson(LEADS, leadForm(), SITE)->assertOk();

    $events = MetaCapiEvent::orderBy('id')->get();
    expect($events->pluck('event_name')->all())->toBe(['Lead', 'QualifiedLead'])
        ->and($events->pluck('event_id')->all())->toBe(['ev-123', 'ev-123-q'])
        ->and($events->pluck('status')->unique()->all())->toBe(['sent'])
        ->and($events[0]->events_received)->toBe(1);

    $u = $events[0]->payload['user_data'];
    expect($u['em'])->toBe([hash('sha256', 'asha@patelsweets.example')])
        ->and($u['ph'])->toBe([hash('sha256', '919876543210')])
        ->and($u['fn'])->toBe([hash('sha256', 'asha')])
        ->and($u['ct'])->toBe([hash('sha256', 'pune')])
        ->and($u['country'])->toBe([hash('sha256', 'in')])
        ->and($u['client_ip_address'])->toBe('203.0.113.9')
        ->and($u['client_user_agent'])->toBe('Mozilla/5.0 Test')
        ->and($u['fbp'])->toBe('fb.1.1764736500000.1234567890')
        ->and($u['fbc'])->toStartWith('fb.1.')->toEndWith('.IwAR123abc')
        ->and($events[0]->payload)->toMatchArray(['event_name' => 'Lead', 'action_source' => 'website', 'event_source_url' => 'https://msgcrm.in/demo?utm_source=facebook']);
    expect(json_encode(MetaCapiEvent::all()->toArray()))->not->toContain('EAAG-secret-token');

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://graph.facebook.com/v26.0/123456789/events'
        && $r['access_token'] === 'EAAG-secret-token' && $r['test_event_code'] === 'TEST42' && $r['data'][0]['event_id'] === 'ev-123'
        && ! str_contains($r->url(), 'secret'));

    // Not a fit: no "Lead" (ads optimise on real leads), a custom "LeadNotFit" with the same event_id instead.
    $this->postJson(LEADS, leadForm(['phone' => '9877777777', 'email' => 'q@q.example', 'business_type' => 'student', 'event_id' => 'ev-9']), SITE)->assertOk();
    expect(MetaCapiEvent::where('event_id', 'like', 'ev-9%')->get(['event_name', 'event_id'])->toArray())->toBe([['event_name' => 'LeadNotFit', 'event_id' => 'ev-9']])
        ->and(MetaCapiEvent::where('event_id', 'ev-9')->value('payload'))->not->toHaveKey('custom_data.value');
});

test('Meta CAPI: off = logged as skipped; 4xx fails for good; 5xx retries', function () {
    $this->postJson(LEADS, leadForm(), SITE)->assertOk();
    expect(MetaCapiEvent::pluck('status')->unique()->all())->toBe(['skipped']);
    Http::assertNothingSent();

    Settings::set(['marketing.capi_enabled' => true, 'marketing.pixel_id' => '1', 'marketing.capi_token' => 'tok-abc']);
    Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['error' => ['message' => 'Invalid parameter tok-abc', 'fbtrace_id' => 'T1']], 400)->push(['error' => ['message' => 'Temporary']], 503)]);
    $lead = MarketingLead::sole();
    $a = MetaCapi::queue($lead, 'CompleteRegistration', 'ev-123-reg');
    expect($a->fresh())->status->toBe('failed')->error->toBe('Invalid parameter [token]')->http_status->toBe(400);

    $b = MetaCapiEvent::create(['marketing_lead_id' => $lead->id, 'event_name' => 'Purchase', 'event_id' => 'p1', 'status' => 'pending', 'payload' => ['event_name' => 'Purchase']]);
    expect(MetaCapi::send($b))->toBeFalse()->and($b->fresh())->status->toBe('pending')->attempts->toBe(1);
});

test('funnel: the lead signs up (CompleteRegistration) and pays (Purchase in INR)', function () {
    Settings::set(['marketing.capi_enabled' => true, 'marketing.pixel_id' => '1', 'marketing.capi_token' => 'tok']);
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    $this->postJson(LEADS, leadForm(), SITE)->assertOk();
    auth()->logout();

    $this->post('/register', ['phone' => '9876543210', 'name' => 'Asha Patel', 'email' => 'Asha@PatelSweets.example', 'password' => 'password-123', 'password_confirmation' => 'password-123']);
    $user = User::where('email', 'asha@patelsweets.example')->firstOrFail();
    $lead = MarketingLead::sole();
    expect($lead->user_id)->toBe($user->id)->and($lead->signed_up_at)->not->toBeNull();
    expect(MetaCapiEvent::where('event_name', 'CompleteRegistration')->sole())->event_id->toBe('ev-123-reg')->status->toBe('sent');

    $ws = $user->fresh()->currentWorkspace;
    $plan = Plan::create(['name' => 'Pro', 'price' => 1000, 'price_yearly' => 10000, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 1, 'max_messages_month' => 100, 'features' => [], 'is_public' => true, 'is_active' => true]);
    $p = app(CurrentWorkspace::class)->runAs($ws, fn () => Billing::create($ws, $user, Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $plan->id, 'interval' => 'month']), 'manual'));
    Billing::approve($p, $this->admin);
    Billing::approve($p, $this->admin); // idempotent

    $purchase = MetaCapiEvent::where('event_name', 'Purchase')->sole();
    expect($purchase->payload['custom_data'])->toMatchArray(['currency' => 'INR', 'value' => round((float) $p->fresh()->total, 2)])
        ->and($lead->fresh())->paid_amount->toEqual($p->fresh()->total)->payment_id->toBe($p->id);
});

test('admin: Marketing leads page, per-ad counts, export; settings tab with encrypted secrets', function () {
    $this->postJson(LEADS, leadForm(), SITE);
    $this->postJson(LEADS, leadForm(['phone' => '9811111111', 'email' => 'x@y.example', 'business_type' => 'student', 'event_id' => 'e2']), SITE);

    $this->actingAs($this->admin)->get('/admin/marketing-leads')->assertOk()->assertInertia(fn ($p) => $p->component('admin/marketing-leads')
        ->where('kpis.leads', 2)->where('kpis.qualified', 1)->where('kpis.qualified_pct', 50)
        ->where('ads.0.ad', 'Video ad 3')->where('ads.0.leads', 2)->where('ads.0.qualified', 1));
    $this->actingAs($this->admin)->get('/admin/marketing-leads?status=not_fit')->assertInertia(fn ($p) => $p->where('leads.total', 1));
    $id = MarketingLead::first()->id;
    $this->actingAs($this->admin)->get("/admin/marketing-leads?lead={$id}")->assertInertia(fn ($p) => $p->where('detail.id', $id)->has('detail.events')
        // The same lead details card as the contact / deal drawers (services list, short labels, tracking kept apart).
        ->has('detail.card.services')->has('detail.card.tracking')->where('detail.card.ad', fn ($a) => $a === null || str_contains($a, 'Video ad 3')));
    $this->actingAs($this->admin)->get('/admin/marketing-leads/export?format=csv')->assertOk();

    $this->actingAs($this->admin)->post('/admin/settings/marketing', ['section' => 'capi', 'marketing__capi_enabled' => true, 'marketing__pixel_id' => '987', 'marketing__capi_token' => 'EAAsecret', 'marketing__capi_version' => 'v26.0'])->assertSessionHasNoErrors();
    expect(Setting::where('key', 'marketing.capi_token')->value('value'))->not->toContain('EAAsecret')->and(Settings::get('marketing.capi_token'))->toBe('EAAsecret');
    $this->actingAs($this->admin)->get('/admin/settings/marketing')->assertOk()->assertInertia(fn ($p) => $p->where('secretsSet', fn ($s) => $s['marketing.capi_token'] === true)->where('values', fn ($v) => ! isset($v['marketing.capi_token']) || $v['marketing.capi_token'] !== 'EAAsecret'));

    $this->actingAs($this->owner)->get('/admin/marketing-leads')->assertForbidden();
});

test('marketing:backfill-crm puts earlier qualified leads into the CRM once, with no alerts or messages', function () {
    Notification::fake();
    Settings::set(['marketing.workspace_id' => null]);
    $this->postJson(LEADS, leadForm(), SITE)->assertJson(['status' => 'qualified']);
    $this->postJson(LEADS, leadForm(['name' => 'Test – please delete', 'business_name' => 'Test – please delete', 'phone' => '+91 91234 56781', 'email' => 't@shop.example', 'event_id' => 'ev-t']), SITE)->assertJson(['status' => 'qualified']);
    $lead = MarketingLead::where('name', 'Asha Patel')->sole();
    expect($lead->deal_id)->toBeNull()->and($lead->checks['crm'] ?? null)->toBe('no_workspace');
    $alerts = AdminAlertDelivery::count();

    Settings::set(['marketing.workspace_id' => $this->hq->id]);
    $this->artisan('marketing:backfill-crm', ['--dry-run' => true])->assertSuccessful();
    expect(Deal::withoutGlobalScopes()->count())->toBe(0);

    $this->artisan('marketing:backfill-crm')->assertSuccessful();
    $this->artisan('marketing:backfill-crm')->assertSuccessful(); // second run: nothing new
    $lead->refresh();
    expect($lead->workspace_id)->toBe($this->hq->id)->and(Deal::withoutGlobalScopes()->count())->toBe(1)
        ->and(Contact::withoutGlobalScope(WorkspaceScope::class)->where('phone', '919876543210')->count())->toBe(1)
        ->and(Deal::withoutGlobalScopes()->find($lead->deal_id)->title)->toBe('Demo: Patel Sweets')
        ->and(MarketingLead::where('name', 'like', 'Test%')->value('deal_id'))->toBeNull()
        ->and(AdminAlertDelivery::count())->toBe($alerts)
        ->and(Message::withoutGlobalScopes()->count())->toBe(0);
});

test('admin "Open contact" on a lead switches to the workspace holding it, only for members', function () {
    Notification::fake();
    $this->postJson(LEADS, leadForm(), SITE)->assertJson(['status' => 'qualified']);
    $lead = MarketingLead::sole();
    $other = User::factory()->withWorkspace('Elsewhere')->create(['is_super_admin' => true]);
    $this->actingAs($other)->from('/admin/marketing-leads')->post("/admin/marketing-leads/{$lead->id}/use-workspace")->assertRedirect('/admin/marketing-leads');
    expect($other->fresh()->current_workspace_id)->not->toBe($this->hq->id);

    $this->owner->forceFill(['is_super_admin' => true])->save();
    $this->owner->forceFill(['current_workspace_id' => null])->save();
    $this->actingAs($this->owner)->from('/admin/marketing-leads')->post("/admin/marketing-leads/{$lead->id}/use-workspace")->assertRedirect('/admin/marketing-leads');
    expect($this->owner->fresh()->current_workspace_id)->toBe($this->hq->id);
});
