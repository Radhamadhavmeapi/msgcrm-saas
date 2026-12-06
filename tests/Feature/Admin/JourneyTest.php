<?php

use App\Jobs\ProcessFollowups;
use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\MarketingLead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Billing\Billing;
use App\Support\Followups\FollowupSender;
use App\Support\Followups\Journey;
use App\Support\Inbox\Inbox;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

// Customer journey (Follow-ups → Journey). No real sends: the engine is faked, e-mail uses the array mailer.
beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['engine.test/*' => fn () => Http::response(['wa_message_id' => 'X'.Str::random(8)], 202)]);
    $hqOwner = User::factory()->withWorkspace('HQ')->create(['is_super_admin' => true, 'email' => 'superadmin@msgcrm.in']);
    $this->hq = $hqOwner->fresh()->currentWorkspace;
    $this->hq->forceFill(['plan_expires_at' => null])->save();
    $this->sender = app(CurrentWorkspace::class)->runAs($this->hq, fn () => WaNumber::factory()->create(['workspace_id' => $this->hq->id, 'status' => 'connected', 'phone' => '917567125202']));
    app(CurrentWorkspace::class)->set(null);
    AdminAlertRecipient::query()->delete();
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    Settings::set(['admin_alerts.sender_number_id' => $this->sender->id, 'alerts.enabled' => true, 'registration.trial_days' => 2]);
    Cache::forget('followups:wa-next-at');
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(11, 0)->utc());
    Settings::set(['followups.journey_since' => now()->subHour()->toIso8601String()]);
    $this->mails = [];
    Event::listen(MessageSending::class, fn ($e) => $this->mails[] = [$e->message->getSubject(), $e->message->getTo()[0]->getAddress(), $e->message->getHtmlBody()]);
});

function jWa(): array
{
    return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (Request $r) => str_contains($r->url(), '/messages'))->map(fn (Request $r) => ['to' => $r['to'], 'text' => $r['text']])->values()->all();
}

/** A direct sign-up the way the form makes it (phone + tick box), then the journey trigger. */
function jSignup(array $over = []): User
{
    $u = User::factory()->withWorkspace()->create(['phone' => '919876500001', 'whatsapp_optin' => true, ...$over]);
    $u->fresh()->currentWorkspace->forceFill(['plan_expires_at' => now()->addDays(2)])->save();
    Journey::onSignup($u->id);

    return $u->fresh();
}

function jPerson(User $u): FollowupPerson
{
    return FollowupPerson::where('user_id', $u->id)->firstOrFail();
}

function jSend(int $times = 1): void
{
    for ($i = 0; $i < $times; $i++) {
        Cache::forget('followups:wa-next-at');
        app(FollowupSender::class)->run();
    }
}

function jPay(Workspace $ws, string $status): Payment
{
    return Payment::withoutGlobalScopes()->forceCreate(['workspace_id' => $ws->id, 'purpose' => 'plan', 'subtotal' => 599, 'tax' => 107.82, 'discount' => 0, 'total' => 706.82,
        'currency' => 'INR', 'method' => 'razorpay', 'status' => $status, 'collected_by_reseller' => false]);
}

test('sign-up queues J1 on WhatsApp and e-mail; the form stores the number and the tick; no backfill; unticked = e-mail only', function () {
    // Through the real form: phone + pre-ticked box.
    $this->post(route('register.store'), ['name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '+91 98765 00002', 'whatsapp_optin' => '1',
        'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasNoErrors();
    $u = User::where('email', 'asha@example.com')->firstOrFail();
    expect($u->phone)->toBe('919876500002')->and($u->whatsapp_optin)->toBeTrue();
    $p = jPerson($u);
    expect($p->journey_started_at)->not->toBeNull()
        ->and($p->messages()->where('journey_step', 'J1')->pluck('channel')->sort()->values()->all())->toBe(['email', 'whatsapp'])
        ->and(collect(jWa())->firstWhere('to', '919876500002')['text'])->toContain('Welcome to MsgCRM, Asha')
        ->and(collect($this->mails)->where(1, 'asha@example.com')->pluck(0)->all())->toContain('Welcome to MsgCRM, Asha 🎉');

    // Unticked: e-mail only.
    $this->travel(2)->minutes();
    $v = jSignup(['phone' => '919876500003', 'whatsapp_optin' => false]);
    expect(jPerson($v)->messages()->where('journey_step', 'J1')->pluck('channel')->all())->toBe(['email']);

    // Signed up before the deploy: never enters the journey.
    $old = User::factory()->withWorkspace()->create(['created_at' => now()->subDays(3), 'phone' => '919876500004']);
    Journey::onSignup($old->id);
    expect(FollowupMessage::whereNotNull('journey_step')->where('to', '919876500004')->exists())->toBeFalse();
});

test('website demo lead queues J2 (not when already signed up), partner application J3', function () {
    $demo = MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Ravi Sharma', 'business_name' => 'Sharma Clinic', 'email' => 'ravi@example.com',
        'phone' => '919876511111', 'business_type' => 'clinic', 'is_test' => false, 'checks' => ['whatsapp_consent' => true]]);
    Journey::onLead($demo->id);
    $p = FollowupPerson::where('marketing_lead_id', $demo->id)->firstOrFail();
    expect($p->messages()->where('journey_step', 'J2')->pluck('channel')->sort()->values()->all())->toBe(['email', 'whatsapp']);

    $partner = MarketingLead::create(['form' => 'partner', 'status' => 'qualified', 'name' => 'Pixel Media', 'business_name' => 'Pixel Media', 'email' => 'pixel@example.com',
        'phone' => '919876522222', 'business_type' => 'agency', 'is_test' => false]);
    Journey::onLead($partner->id);
    $pp = FollowupPerson::where('marketing_lead_id', $partner->id)->firstOrFail();
    expect($pp->messages()->where('journey_step', 'J3')->pluck('channel')->all())->toBe(['email']); // no WhatsApp consent on the form

    // A demo lead from someone who already has an account: J2 is skipped.
    $u = jSignup(['email' => 'has@example.com', 'phone' => '919876533333']);
    $again = MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Has Account', 'business_name' => 'X', 'email' => 'has@example.com',
        'phone' => '919876533333', 'business_type' => 'clinic', 'is_test' => false]);
    Journey::onLead($again->id);
    expect(FollowupMessage::where('journey_step', 'J2')->where('to', 'has@example.com')->exists())->toBeFalse();
});

test('timed steps: J4 or J5 at 2 h, J6 next day 10:00, J7 trial-end day, J8 the day after with the offer; paid skips', function () {
    $u = jSignup();
    $p = jPerson($u);
    $this->travel(121)->minutes();
    Journey::run();
    expect($p->fresh()->journey['J4']['result'])->toBe('queued')->and($p->fresh()->journey['J5']['result'])->toBe('skipped');

    $connected = jSignup(['email' => 'live@example.com', 'phone' => '919876500009']);
    app(CurrentWorkspace::class)->runAs($connected->currentWorkspace, fn () => WaNumber::factory()->create(['workspace_id' => $connected->currentWorkspace->id, 'status' => 'connected', 'first_linked_at' => now()]));
    $this->travel(121)->minutes();
    Journey::run();
    $c = jPerson($connected)->fresh();
    expect($c->journey['J5']['result'])->toBe('queued')->and($c->journey['J4']['result'])->toBe('skipped');

    // Next day 10:00 IST: J6 for the trial; the one who paid is skipped.
    jPay($connected->currentWorkspace, 'approved');
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->addDay()->setTime(10, 1)->utc());
    Journey::run();
    expect($p->fresh()->journey['J6']['result'])->toBe('queued')
        ->and($c->fresh()->journey['J6'])->toMatchArray(['result' => 'skipped', 'why' => 'Paid']);

    // Trial-end day 11:00 IST: J7 "ends today"; the day after: J8 with the offer code (offer on), or skipped when it is off.
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->addDay()->setTime(11, 1)->utc());
    Journey::run();
    expect($p->fresh()->journey['J7']['result'])->toBe('queued');
    Settings::set(['followups.offer_enabled' => false]);
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->addDay()->setTime(11, 1)->utc());
    Journey::run();
    expect($p->fresh()->journey['J8']['result'])->toBe('skipped')->and($p->fresh()->journey['J8']['why'])->toStartWith('Offer off');
});

test('each step re-checks its condition just before it goes', function () {
    Bus::fake([ProcessFollowups::class]); // queued messages wait for jSend() instead of going at once
    $u = jSignup();
    $p = jPerson($u);
    $this->travel(121)->minutes();
    Journey::run(); // J4 queued (not connected)
    app(CurrentWorkspace::class)->runAs($u->currentWorkspace, fn () => WaNumber::factory()->create(['workspace_id' => $u->currentWorkspace->id, 'status' => 'connected', 'first_linked_at' => now()]));
    jSend(3);
    expect($p->messages()->where('journey_step', 'J4')->pluck('status')->unique()->all())->toBe(['cancelled'])
        ->and($p->messages()->where('journey_step', 'J4')->value('error'))->toBe('Skipped: Number connected');
});

test('payments: success sends J9 (also to customers from before the tick box), open payments J10 after 30 min unless paid', function () {
    Bus::fake([ProcessFollowups::class]);
    $u = jSignup();
    $p = jPerson($u);
    $plan = Plan::create(['name' => 'Starter', 'price' => 599, 'is_active' => true]);
    $pay = jPay($u->currentWorkspace, 'pending');
    $pay->forceFill(['plan_id' => $plan->id, 'interval' => 'month'])->save();
    Billing::approve($pay);
    expect($p->messages()->where('journey_step', 'J9')->pluck('channel')->sort()->values()->all())->toBe(['email', 'whatsapp']);

    // J10: a checkout left open for 30 minutes.
    $v = jSignup(['email' => 'open@example.com', 'phone' => '919876500077']);
    $open = jPay($v->currentWorkspace, 'pending');
    $this->travel(20)->minutes();
    Journey::run();
    expect(jPerson($v)->messages()->where('journey_step', 'J10')->exists())->toBeFalse();
    $this->travel(11)->minutes();
    Journey::run();
    expect(jPerson($v)->fresh()->journey['J10:'.$open->id]['result'])->toBe('queued');

    // Paid in the meantime: the queued J10 is skipped before it goes.
    $open->forceFill(['status' => 'approved'])->save();
    jSend(6);
    expect(jPerson($v)->messages()->where('journey_step', 'J10')->pluck('status')->unique()->all())->toBe(['cancelled']);
});

test('one journey WhatsApp a day (instant steps exempt, never more than two) and only 09:00-20:00 IST; e-mail always goes', function () {
    $u = jSignup();
    $p = jPerson($u);
    jSend(2);
    $this->travel(121)->minutes();
    Journey::run();   // J4: second message today (J1 was instant): allowed
    jSend(2);
    expect($p->messages()->where('channel', 'whatsapp')->whereIn('status', ['sent'])->count())->toBe(2);

    // A third journey WhatsApp the same day waits for tomorrow.
    $pay = jPay($u->currentWorkspace, 'approved');
    Journey::onPaid($pay->id);
    jSend(3);
    expect($p->messages()->where('journey_step', 'J9')->where('channel', 'whatsapp')->value('status'))->toBe('queued')
        ->and($p->messages()->where('journey_step', 'J9')->where('channel', 'email')->value('status'))->toBe('sent');
    expect(Journey::dayAllows($p, 'J9'))->toBeFalse();

    // Next day at 21:00 IST: outside the window, still waits; at 09:05 IST it goes.
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(21, 0)->utc());
    jSend(2);
    expect($p->messages()->where('journey_step', 'J9')->where('channel', 'whatsapp')->value('status'))->toBe('queued');
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->addDay()->setTime(9, 5)->utc());
    jSend(2);
    expect($p->messages()->where('journey_step', 'J9')->where('channel', 'whatsapp')->value('status'))->toBe('sent');
});

test('STOP on the platform number turns off journey WhatsApp; e-mail continues', function () {
    Bus::fake([ProcessFollowups::class]); // queued messages wait for jSend() instead of going at once
    $u = jSignup();
    $p = jPerson($u);
    jSend(2);
    $this->travel(121)->minutes();
    Journey::run(); // J4 queued on both channels
    $in = app(CurrentWorkspace::class)->runAs($this->hq, fn () => Message::create(['wa_number_id' => $this->sender->id, 'direction' => 'in', 'type' => 'text', 'body' => 'STOP', 'remote_phone' => '919876500001', 'status' => 'received', 'source' => 'incoming']));
    app(CurrentWorkspace::class)->runAs($this->hq, fn () => Inbox::incoming($this->sender, $in, null, 'Asha'));
    jSend(3);
    $p->refresh();
    expect($p->journey_wa_off_at)->not->toBeNull()
        ->and($p->messages()->where('journey_step', 'J4')->where('channel', 'whatsapp')->value('status'))->toBe('cancelled')
        ->and($p->messages()->where('journey_step', 'J4')->where('channel', 'email')->value('status'))->toBe('sent')
        ->and(Journey::whatsappAllowed($p, 'J9'))->toBeFalse();
});

test('every step renders in English and Hinglish, follows the copy rules and has one main link; e-mail is branded with an unsubscribe link', function () {
    $p = new FollowupPerson(['name' => 'Ravi Sharma', 'business' => 'Sharma Clinic', 'email' => 'ravi@example.com', 'kind' => 'user']);
    foreach (['en', 'hi'] as $lang) {
        $p->locale = $lang;
        foreach (array_keys(Journey::steps()) as $step) {
            $r = Journey::render($step, $p, null, null, true);
            $all = mb_strtolower($r['whatsapp'].' '.$r['subject'].' '.$r['email']);
            expect($r['whatsapp'])->not->toContain('{{')->and($r['email'])->not->toContain('{{')->and($r['subject'])->not->toBe('')
                ->and($all)->not->toContain(' call')->not->toContain('bulk')->not->toContain('official api')->not->toContain('no ban')
                ->and(substr_count($r['whatsapp'], 'http'))->toBeLessThanOrEqual($step === 'J10' ? 2 : 1)
                ->and($r['whatsapp'])->toContain('*');
        }
    }
    $p->locale = 'hi';
    expect(Journey::render('J1', $p, null, null, true)['whatsapp'])->toContain('swagat');

    // Real e-mail: logo, one button, address footer, working unsubscribe.
    Settings::set(['billing.company_name' => 'Radhamadhav webstore LLP', 'billing.address' => 'A1903, Exotica']);
    $u = jSignup();
    jSend();
    $html = collect($this->mails)->where(1, $u->email)->firstWhere(0, 'Welcome to MsgCRM, '.Str::before($u->name, ' ').' 🎉')[2];
    expect($html)->toContain('msgcrm-logo')->toContain('Log in to MsgCRM')->toContain('A1903, Exotica')->toContain('u/journey/');
    $link = Journey::unsubscribeUrl(jPerson($u));
    $this->get($link)->assertOk()->assertSee('Unsubscribe');
    $this->post($link)->assertOk();
    expect(jPerson($u)->email_unsub_at)->not->toBeNull();
});

test('the sign-up alert carries phone, e-mail, source, trial end and country; WhatsApp shows the e-mail for these events only', function () {
    AdminAlertRecipient::create(['channel' => 'whatsapp', 'address' => '919167696213']);
    $u = User::factory()->withWorkspace()->create(['name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '919876500002', 'email_verified_at' => null]);
    $u->fresh()->currentWorkspace->forceFill(['plan_expires_at' => now()->addDays(2)])->save();
    PlatformEvents::signup($u->fresh());
    $wa = AdminAlertDelivery::where('event', 'signup')->where('channel', 'whatsapp')->firstOrFail();
    $mail = AdminAlertDelivery::where('event', 'signup')->where('channel', 'email')->firstOrFail();
    expect($wa->body)->toContain('*Phone:* +91 98765 00002 wa.me/919876500002')->toContain('*Email:* asha@example.com (verified: no)')
        ->toContain('*Source:* Direct')->toContain('*Trial ends:*')->toContain('*Country:* India (+91)')->toContain('/admin/users/'.$u->id)
        ->and(AdminAlerts::whatsappText($wa->body, true))->toContain('asha@example.com')
        ->and(AdminAlerts::whatsappText('Lead from a@b.example'))->toBe('Lead from [email hidden]')
        ->and(collect($mail->payload['fields'])->pluck(0)->all())->toContain('Phone', 'Email', 'Source', 'Trial ends', 'Country (phone)', 'Signed up');

    // Payment alert: customer, plan, amount with GST, method, invoice.
    $pay = jPay($u->currentWorkspace, 'pending');
    PlatformEvents::paymentAttention($pay, 'Payment failed', 'Card declined');
    $pw = AdminAlertDelivery::where('event', 'payment_attention')->where('channel', 'whatsapp')->firstOrFail();
    expect($pw->body)->toContain('*Customer:* Asha Rao')->toContain('*Amount:* ₹706.82 (incl. GST)')->toContain('*Method:* RAZORPAY')->toContain('*Invoice:* issued on approval');

    // Trials ended without payment: daily digest (name, phone, plan).
    $this->travel(49)->hours();
    expect(PlatformEvents::trialEndedDigest())->toBe(1)
        ->and(AdminAlertDelivery::where('event', 'trial_ended_digest')->where('channel', 'whatsapp')->value('body'))->toContain('• Asha Rao · +91 98765 00002');
});

test('the Journey tab shows every step and the funnel; a step can be switched off, edited and reset', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    jSignup();
    $this->actingAs($admin)->get('/admin/followups?tab=journey')->assertOk()
        ->assertInertia(fn ($p) => $p->component('admin/followups')->has('journey.steps', 10)->where('journey.funnel.signups', 1)->where('journey.funnel.welcomed', 1));
    $this->actingAs($admin)->put('/admin/followups/journey/J6', ['enabled' => false, 'timing' => ['days' => 1, 'time' => '10:30'],
        'templates' => [...Journey::defaultTemplates()['J6'], 'whatsapp' => 'Tip for {{name}}: {{flow_guide}}']])->assertRedirect();
    $j6 = Journey::config()['J6'];
    expect($j6['enabled'])->toBeFalse()->and($j6['timing']['time'])->toBe('10:30')->and($j6['templates']['whatsapp'])->toBe('Tip for {{name}}: {{flow_guide}}')->and($j6['custom'])->toBeTrue();
    $this->actingAs($admin)->delete('/admin/followups/journey/J6')->assertRedirect();
    expect(Journey::config()['J6'])->enabled->toBeFalse()->custom->toBeFalse()->and(Journey::config()['J6']['timing']['time'])->toBe('10:00');
});

test('fixes: no keycap emoji in journey WhatsApp, the WhatsApp number is required at sign-up, test leads never become the sign-up source', function () {
    foreach (Journey::defaultTemplates() as $t) {
        expect($t['whatsapp'].$t['whatsapp_hi'])->not->toContain('️⃣');
    }
    expect(Journey::defaultTemplates()['J1']['whatsapp'])->toContain("1. Connect your WhatsApp by QR\n2. Import your contacts\n3. Send your first campaign");

    $this->post(route('register.store'), ['name' => 'No Phone', 'email' => 'nophone@example.com', 'phone' => '+91 ', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSessionHasErrors('phone');
    $this->post(route('register.store'), ['name' => 'Ten Digits', 'email' => 'ten@example.com', 'phone' => '98765 00111', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSessionHasNoErrors();
    expect(User::where('email', 'ten@example.com')->value('phone'))->toBe('919876500111');
    auth()->logout();

    // An "endpoint-check" lead with the same phone, and an old real one: neither is the source → Direct.
    MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Owner', 'business_name' => 'X', 'email' => 'o@example.com', 'phone' => '919876500222',
        'business_type' => 'clinic', 'is_test' => false, 'ad_name' => 'endpoint-check', 'utm_source' => 'test', 'utm_campaign' => 'endpoint-check']);
    MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Owner', 'business_name' => 'X', 'email' => 'o2@example.com', 'phone' => '919876500222',
        'business_type' => 'clinic', 'is_test' => false, 'ad_name' => 'Real ad'])->forceFill(['created_at' => now()->subDays(40)])->save();
    $u = User::factory()->withWorkspace()->create(['name' => 'Src', 'phone' => '919876500222']);
    PlatformEvents::signup($u);
    expect(AdminAlertDelivery::where('event', 'signup')->where('channel', 'email')->latest('id')->value('body'))->toContain('Source: Direct');
});
