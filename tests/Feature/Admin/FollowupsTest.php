<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ContactImport;
use App\Models\Coupon;
use App\Models\Flow;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\MarketingLead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Billing\Billing;
use App\Support\Billing\Pricing;
use App\Support\Followups\FollowupAutomation;
use App\Support\Followups\Followups;
use App\Support\Followups\FollowupSender;
use App\Support\Followups\Offer;
use App\Support\Followups\Stages;
use App\Support\Inbox\Inbox;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

// No real sends: the engine is faked (engine.test), e-mail uses the array mailer.
beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['engine.test/*' => fn () => Http::response(['wa_message_id' => 'X'.Str::random(8)], 202)]);
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $hqOwner = User::factory()->withWorkspace('HQ')->create(['is_super_admin' => true]);
    $this->hq = $hqOwner->fresh()->currentWorkspace;
    $this->hq->forceFill(['plan_expires_at' => null])->save();
    $this->sender = app(CurrentWorkspace::class)->runAs($this->hq, fn () => WaNumber::factory()->create(['workspace_id' => $this->hq->id, 'status' => 'connected', 'phone' => '919152346237']));
    app(CurrentWorkspace::class)->set(null);
    AdminAlertRecipient::query()->delete();
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    Settings::set(['admin_alerts.sender_number_id' => $this->sender->id]);
    Cache::forget('followups:wa-next-at');
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(11, 0)->utc()); // inside the 10:00-19:00 IST window
    $this->mails = [];
    Event::listen(MessageSending::class, fn ($e) => $this->mails[] = [$e->message->getSubject(), $e->message->getTo()[0]->getAddress()]);
});

function fuWaSent(): array
{
    return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (Request $r) => str_contains($r->url(), '/messages'))->map(fn (Request $r) => ['to' => $r['to'], 'text' => $r['text']])->values()->all();
}

/** A direct sign-up with its own workspace. */
function fuUser(array $user = [], array $ws = []): User
{
    $u = User::factory()->withWorkspace($user['ws_name'] ?? null)->create(collect($user)->except('ws_name')->all());
    $u->fresh()->currentWorkspace->forceFill(['plan_expires_at' => null, ...$ws])->save();

    return $u->fresh();
}

function fuPayment(Workspace $ws, string $status = 'approved', float $total = 706.82): Payment
{
    return Payment::withoutGlobalScopes()->forceCreate(['workspace_id' => $ws->id, 'purpose' => 'plan', 'subtotal' => $total, 'tax' => 0, 'discount' => 0, 'total' => $total,
        'currency' => 'INR', 'method' => 'upi', 'status' => $status, 'collected_by_reseller' => false]);
}

function fuLead(array $over = []): MarketingLead
{
    return MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Ravi Sharma', 'business_name' => 'Sharma Clinic', 'email' => 'ravi'.random_int(1, 99999).'@example.com',
        'phone' => '9198765'.random_int(10000, 99999), 'business_type' => 'clinic', 'is_test' => false, ...$over]);
}

function fuPerson(User|MarketingLead $who): FollowupPerson
{
    return $who instanceof User ? FollowupPerson::where('user_id', $who->id)->firstOrFail() : FollowupPerson::where('marketing_lead_id', $who->id)->firstOrFail();
}

test('stage chips are computed for every state', function () {
    $lead = fuLead(['ad_name' => 'Biz - Never miss a customer', 'utm_source' => 'meta']);
    $unverified = fuUser(['email_verified_at' => null, 'created_at' => now()->subDays(3)]);
    $connected = fuUser();
    app(CurrentWorkspace::class)->runAs($connected->currentWorkspace, fn () => WaNumber::factory()->create(['workspace_id' => $connected->current_workspace_id, 'first_linked_at' => now()]));
    $trial = fuUser([], ['plan_expires_at' => now()->addDays(5)]);
    $ended = fuUser([], ['plan_expires_at' => now()->subDay()]);
    $pending = fuUser();
    fuPayment($pending->currentWorkspace, 'review');
    $renewal = fuUser([], ['plan_expires_at' => now()->addDays(4)]);
    fuPayment($renewal->currentWorkspace);
    $expired = fuUser([], ['plan_expires_at' => now()->subDays(2)]);
    fuPayment($expired->currentWorkspace);
    $demoLead = fuLead(['form' => 'demo']);
    $demoUser = fuUser(['email' => $demoLead->email]);

    Followups::sync();

    expect(fuPerson($lead))->stageKeys()->toBe(['lead_new'])->source->toBe('ad')->source_detail->toContain('Never miss a customer')
        ->and(fuPerson($unverified)->stageKeys())->toContain('email_unverified', 'never_logged_in', 'wa_not_connected')
        ->and(fuPerson($connected)->stageKeys())->toContain('connected_no_plan')->not->toContain('wa_not_connected')
        ->and(fuPerson($trial)->stageKeys())->toContain('trial_active')->and(fuPerson($trial)->trial_days_left)->toBe(5)
        ->and(fuPerson($ended)->stageKeys())->toContain('trial_ended')
        ->and(fuPerson($pending)->stageKeys())->toContain('payment_pending')
        ->and(fuPerson($renewal)->stageKeys())->toContain('renewal_due')->not->toContain('trial_active')
        ->and(fuPerson($expired)->stageKeys())->toContain('expired')
        ->and(fuPerson($demoUser)->stageKeys())->toContain('had_demo')
        ->and(FollowupPerson::where('marketing_lead_id', $demoLead->id)->value('kind'))->toBe('user'); // the lead merged into the sign-up

    // Stages update by themselves: the trial user pays.
    fuPayment($trial->currentWorkspace);
    $trial->currentWorkspace->forceFill(['plan_expires_at' => now()->addYear()])->save();
    Followups::sync();
    expect(fuPerson($trial)->stageKeys())->not->toContain('trial_active');
});

test('partner, reseller and legacy-reseller customers, not-fit and test leads never appear', function () {
    $reseller = Reseller::factory()->create();
    $resellerCustomer = fuUser([], ['reseller_id' => $reseller->id]);
    $legacyUser = fuUser(['reseller_id' => $reseller->id]);
    $referred = fuUser(['referred_by_reseller_id' => $reseller->id]);
    $notFit = fuLead(['status' => 'not_fit']);
    $testLead = fuLead(['name' => 'TEST lead']);
    $partnerLead = fuLead(['form' => 'partner', 'reseller_id' => $reseller->id]);
    $direct = fuUser();

    Followups::sync();

    expect(FollowupPerson::pluck('user_id')->filter()->all())->toBe([$direct->id])
        ->and(FollowupPerson::whereIn('marketing_lead_id', [$notFit->id, $testLead->id, $partnerLead->id])->count())->toBe(0)
        ->and(FollowupPerson::whereIn('user_id', [$resellerCustomer->id, $legacyUser->id, $referred->id, $this->admin->id])->count())->toBe(0);
});

test('WhatsApp opt-in follows the form tick box, contacts, replies and the admin override', function () {
    $consent = fuLead(['checks' => ['whatsapp_consent' => true]]);
    $plain = fuLead();
    $optedOut = fuLead();
    $wrote = fuLead();
    app(CurrentWorkspace::class)->runAs($this->hq, function () use ($optedOut, $wrote) {
        Contact::create(['phone' => $optedOut->phone, 'name' => 'X', 'opted_out_at' => now()]);
        Message::create(['wa_number_id' => $this->sender->id, 'direction' => 'in', 'type' => 'text', 'body' => 'hi', 'remote_phone' => $wrote->phone, 'status' => 'received', 'source' => 'incoming']);
    });
    Followups::sync();

    expect(fuPerson($consent)->optin)->toBe('in')->and(fuPerson($plain)->optin)->toBe('email')
        ->and(fuPerson($optedOut)->optin)->toBe('out')->and(fuPerson($wrote)->optin)->toBe('in');

    Settings::set(['followups.lead_optin' => 'form']); // any demo-form lead counts
    Followups::sync();
    expect(fuPerson($plain)->optin)->toBe('in')->and(fuPerson($optedOut)->optin)->toBe('out');

    $this->actingAs($this->admin)->post('/admin/followups/people/'.fuPerson($consent)->id.'/optin', ['optin' => 'out'])->assertRedirect();
    expect(fuPerson($consent)->optin)->toBe('out');

    // The intake stores the site's optional tick box.
    $this->postJson('/api/public/leads', ['form' => 'demo', 'name' => 'Asha', 'business_name' => 'Asha Salon', 'email' => 'asha@example.com', 'phone' => '+91 98200 11223', 'business_type' => 'Salon / spa', 'whatsapp_consent' => true]);
    expect(MarketingLead::where('email', 'asha@example.com')->value('checks'))->toHaveKey('whatsapp_consent', true);
})->skip(fn () => ! Route::has('marketing.leads.store') && ! collect(Route::getRoutes())->contains(fn ($r) => $r->uri() === 'api/public/leads'), 'lead endpoint path differs');

test('WhatsApp follow-ups go one at a time with spacing, a daily cap and the sending window; manual WhatsApp needs consent', function () {
    $people = collect(range(1, 3))->map(fn () => fuLead(['checks' => ['whatsapp_consent' => true]]));
    $plain = fuLead();
    Followups::sync();
    $sender = app(FollowupSender::class);

    foreach ($people as $l) {
        $this->actingAs($this->admin)->post('/admin/followups/people/'.fuPerson($l)->id.'/send', ['stage' => 'lead_new', 'channel' => 'whatsapp', 'body' => 'Hi from MsgCRM'])->assertSessionHasNoErrors();
    }
    expect(fuWaSent())->toHaveCount(1); // the dispatched run sent one; the others wait for the spacing
    $sender->run();
    expect(fuWaSent())->toHaveCount(1);

    $this->travel(95)->seconds();
    $sender->run();
    expect(fuWaSent())->toHaveCount(2)->and(FollowupMessage::where('status', 'sent')->first()->message_id)->not->toBeNull();

    Settings::set(['followups.daily_cap' => 2]);
    $this->travel(95)->seconds();
    $sender->run();
    expect(fuWaSent())->toHaveCount(2)->and(FollowupMessage::where('status', 'queued')->count())->toBe(1);

    // Not opted in: WhatsApp only after the admin confirms they agreed.
    $this->actingAs($this->admin)->post('/admin/followups/people/'.fuPerson($plain)->id.'/send', ['stage' => 'lead_new', 'channel' => 'whatsapp', 'body' => 'Hi'])->assertSessionHasErrors('agreed');

    // Bulk / automatic sends wait for the window.
    Settings::set(['followups.daily_cap' => 30]);
    $this->travelTo(now()->setTimezone('Asia/Kolkata')->setTime(21, 0)->utc());
    $bulk = Followups::queue(fuPerson($people[2]), 'whatsapp', 'lead_new', 'Hi', null, $this->admin, null, true);
    FollowupMessage::whereKeyNot($bulk->id)->where('status', 'queued')->update(['status' => 'cancelled']);
    Cache::forget('followups:wa-next-at');
    $sender->run();
    expect($bulk->fresh()->status)->toBe('queued');
    $this->travelTo(now()->addDay()->setTimezone('Asia/Kolkata')->setTime(10, 30)->utc());
    $sender->run();
    expect($bulk->fresh()->status)->toBe('sent');
});

test('automation sends by rule, only WhatsApp to opted-in people, and stops on reply, done and payment', function () {
    Settings::set(['followups.automation' => true, 'followups.rules' => json_encode([['id' => 'trial', 'stage' => 'trial_ended', 'wait_hours' => 0, 'channel' => 'whatsapp', 'repeats' => 1, 'every_days' => 2, 'enabled' => true]])]);
    $optedIn = fuUser(['phone' => '+91 98111 22334'], ['plan_expires_at' => now()->subDay()]);
    $emailOnly = fuUser(['phone' => '+91 98111 99887'], ['plan_expires_at' => now()->subDay()]);
    $payer = fuUser(['phone' => '+91 98111 55667'], ['plan_expires_at' => now()->subDay()]);
    Followups::sync();
    fuPerson($optedIn)->forceFill(['optin_manual' => 'in'])->save();
    fuPerson($payer)->forceFill(['optin_manual' => 'in'])->save();
    Followups::refreshOptin();
    $sender = app(FollowupSender::class);

    $sender->run();
    expect(FollowupMessage::where('channel', 'whatsapp')->count())->toBe(2)
        ->and(FollowupMessage::where('channel', 'email')->where('followup_person_id', fuPerson($emailOnly)->id)->value('status'))->toBe('sent')
        ->and(fuWaSent())->toHaveCount(1);

    // The payer pays before their queued message goes: it is cancelled (no longer in the stage).
    $queued = FollowupMessage::where('channel', 'whatsapp')->where('status', 'queued')->firstOrFail();
    $paying = $queued->person->user;
    fuPayment($paying->currentWorkspace);
    $paying->currentWorkspace->forceFill(['plan_expires_at' => now()->addYear()])->save();
    Followups::sync();
    $this->travel(2)->minutes();
    $sender->run();
    expect($queued->fresh())->status->toBe('cancelled')->error->toBe('No longer in this stage');

    // A reply stops automation, raises an admin alert and the repeat never goes.
    $p = FollowupMessage::where('status', 'sent')->where('channel', 'whatsapp')->firstOrFail()->person;
    $in = app(CurrentWorkspace::class)->runAs($this->hq, fn () => Message::create(['wa_number_id' => $this->sender->id, 'direction' => 'in', 'type' => 'text', 'body' => 'Yes, send the pricing', 'remote_phone' => $p->phone, 'status' => 'received', 'source' => 'incoming']));
    app(CurrentWorkspace::class)->runAs($this->hq, fn () => Inbox::incoming($this->sender, $in, null, 'Ravi'));
    expect($p->fresh())->auto_stop_reason->toBe('replied')->replied_at->not->toBeNull()
        ->and(AdminAlertDelivery::where('event', 'followup_reply')->where('channel', 'email')->exists())->toBeTrue();
    $this->travel(3)->days();
    $sender->run();
    expect(FollowupMessage::where('followup_person_id', $p->id)->count())->toBe(1);

    // Marked done: nothing more for the e-mail-only person either.
    $before = FollowupMessage::where('followup_person_id', fuPerson($emailOnly)->id)->count();
    expect($before)->toBe(2); // first message + one repeat (repeats: 1)
    $this->actingAs($this->admin)->post('/admin/followups/people/'.fuPerson($emailOnly)->id.'/done', ['reason' => 'not_interested'])->assertRedirect();
    Settings::set(['followups.rules' => json_encode([['id' => 'trial', 'stage' => 'trial_ended', 'wait_hours' => 0, 'channel' => 'whatsapp', 'repeats' => 5, 'every_days' => 1, 'enabled' => true]])]);
    $this->travel(3)->days();
    $sender->run();
    expect(FollowupMessage::where('followup_person_id', fuPerson($emailOnly)->id)->count())->toBe($before);
});

test('automation is off by default and nothing is queued', function () {
    fuUser([], ['plan_expires_at' => now()->subDay()]);
    Followups::sync();
    app(FollowupSender::class)->run();
    expect(Settings::get('followups.automation'))->toBeFalse()->and(FollowupMessage::count())->toBe(0);
});

test('bulk send needs the shown count; WhatsApp to opted-in, e-mail to the rest', function () {
    fuLead(['checks' => ['whatsapp_consent' => true]]);
    fuLead();
    fuLead();
    Followups::sync();

    $this->actingAs($this->admin)->post('/admin/followups/bulk?show=now&stages[]=lead_new', ['confirm' => 2])->assertSessionHasErrors('confirm');
    expect(FollowupMessage::count())->toBe(0);

    $this->actingAs($this->admin)->post('/admin/followups/bulk?show=now&stages[]=lead_new', ['confirm' => 3])->assertSessionHasNoErrors();
    expect(FollowupMessage::where('channel', 'whatsapp')->count())->toBe(1)->and(FollowupMessage::where('channel', 'email')->count())->toBe(2)
        ->and(FollowupMessage::where('bulk', true)->count())->toBe(3);
});

test('templates render every variable, never mention phone calls, and can be edited and reset', function () {
    $p = new FollowupPerson(['name' => 'Ravi Sharma', 'business' => 'Sharma Clinic', 'trial_days_left' => 4]);
    foreach (Stages::TEMPLATED as $s) {
        $r = Followups::render($p, $s);
        expect($r['whatsapp'].$r['email'].$r['subject'])->not->toContain('{{')->and(mb_strtolower($r['whatsapp'].$r['email']))->not->toMatch('/\bcall(s|ed|ing)?\b|phone call/');
        expect($r['whatsapp'])->toStartWith('Hi Ravi');
    }
    expect(Followups::render($p, 'trial_active')['whatsapp'])->toContain('4 days')->toContain('/docs/campaigns')
        ->and(Followups::render($p, 'wa_not_connected')['email'])->toContain('/docs/connect-qr')
        ->and(Followups::render($p, 'payment_pending')['whatsapp'])->toContain('/docs/pay-upi')
        ->and(Followups::render($p, 'trial_ended')['whatsapp'])->toContain('₹599')->toContain('₹799');

    $this->actingAs($this->admin)->put('/admin/followups/templates/lead_new', ['enabled' => false, 'whatsapp' => 'Hello {{name}}!', 'subject' => 'Hi', 'email' => 'Hello {{name}}'])->assertSessionHasNoErrors();
    expect(Followups::render($p, 'lead_new')['whatsapp'])->toBe('Hello Ravi!')->and(Stages::templates()['lead_new']['enabled'])->toBeFalse();
    $this->actingAs($this->admin)->delete('/admin/followups/templates/lead_new')->assertRedirect();
    expect(Stages::templates()['lead_new'])->enabled->toBeTrue()->custom->toBeFalse();
});

test('the Follow-ups page renders every tab and saves rules and settings', function () {
    $this->withoutVite();
    fuLead();
    fuUser([], ['plan_expires_at' => now()->addDays(1)]);
    foreach (['people', 'templates', 'automation', 'tracker', 'settings'] as $tab) {
        $this->actingAs($this->admin)->get('/admin/followups?tab='.$tab)->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/followups')->where('tab', $tab)->where('automation', false)->has('people.data', 2));
    }
    $this->actingAs($this->admin)->get('/admin/followups?tab=tracker')->assertInertia(fn ($page) => $page->where('tracker.funnel.0.value', 1)->where('tracker.funnel.1.value', 1));
    expect(Followups::attention()['trials_ending'])->toBe(1);

    $this->actingAs($this->admin)->put('/admin/followups/rules', ['automation' => false, 'rules' => Followups::defaultRules()])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put('/admin/followups/settings', ['sender_number_id' => $this->sender->id, 'mail_from_name' => 'MsgCRM', 'mail_from_address' => null, 'daily_cap' => 25,
        'gap_min' => 60, 'gap_max' => 90, 'window_start' => '10:00', 'window_end' => '19:00', 'lead_optin' => 'consent', 'winback_coupon' => null])->assertSessionHasNoErrors();
    expect(Settings::get('followups.daily_cap'))->toBe(25);

    $agent = User::factory()->create();
    $this->actingAs($agent)->get('/admin/followups')->assertForbidden();
});

test('follow-ups: bulk Add to pipeline is only ready when the admin is in the marketing workspace', function () {
    $this->actingAs($this->admin)->get('/admin/followups')->assertOk()->assertInertia(fn ($p) => $p->where('pipelineWorkspace.ready', false));
});

// ---------------------------------------------------------------- offer templates, "Connected, not used yet", coupon rules

/** Starter + Premium plans, the MSGCRM20 coupon and the Current offer, as the 2026_12_18 migration sets them up on live. */
function fuOffer(array $offer = []): array
{
    $starter = Plan::create(['name' => 'Starter Plan', 'price' => 599, 'currency' => 'INR', 'interval' => 'month', 'is_public' => true, 'is_active' => true, 'sort' => 1]);
    $premium = Plan::create(['name' => 'Premium Plan', 'price' => 799, 'currency' => 'INR', 'interval' => 'month', 'is_public' => true, 'is_active' => true, 'sort' => 2]);
    $coupon = Coupon::create(['code' => 'MSGCRM20', 'type' => 'percent', 'value' => 20, 'plan_ids' => [$starter->id, $premium->id], 'is_active' => true,
        'once_per_workspace' => true, 'new_customers_only' => true, 'valid_until' => Carbon::parse('2026-12-31 23:59:59', 'Asia/Kolkata')->utc()]);
    Settings::set(['followups.offer_enabled' => true, 'followups.offer_text' => '20% off your first month', 'followups.offer_coupon' => 'MSGCRM20',
        'followups.offer_ends_at' => Carbon::parse('2026-12-31 23:59:59', 'Asia/Kolkata')->utc()->toIso8601String(), ...$offer]);

    return [$starter, $premium, $coupon];
}

test('every template renders with sample data, follows the copy rules, and the new ones carry their links', function () {
    $this->travelTo(Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata')->utc());
    [$starter] = fuOffer();
    $u = fuUser(['name' => 'Ravi Sharma'], ['plan_expires_at' => now()->addHours(30), 'plan_id' => $starter->id]);
    Followups::sync();
    $p = fuPerson($u)->fill(['business' => null]);

    foreach (Stages::keys() as $key) {
        $r = Followups::render($p, $key);
        $all = $r['whatsapp']."\n".$r['subject']."\n".$r['email'];
        expect($all)->not->toContain('{{')->not->toContain('[')
            ->and(mb_strtolower($all))->not->toMatch('/\bcall(s|ed|ing)?\b|phone call|\bbulk\b|official api/');
        expect(trim($r['subject']))->not->toBe('')->and(trim($r['email']))->not->toBe('');
    }
    $c = Followups::render($p, 'connected_not_used');
    expect($c['whatsapp'])->toContain('*MsgCRM*')->toContain('/docs/campaigns')->toContain('/docs/flow-builder')->toStartWith('Hi Ravi');
    $d = Followups::render($p, 'trial_last_day');
    expect($d['whatsapp'])->toContain('ends tomorrow')->toContain('*₹599/month*')->toContain('/billing?ws='.$u->current_workspace_id.'&plan='.$starter->id)
        ->and($d['subject'])->toBe('Your MsgCRM trial ends tomorrow');
    $e = Followups::render($p, 'limited_offer');
    expect($e['whatsapp'])->toContain('*Limited-time offer for Ravi*') // {{business}} falls back to the name
        ->toContain('*20% off your first month*')->toContain('*MSGCRM20*')->toContain('*31 Dec*')
        ->toContain('/billing?ws='.$u->current_workspace_id.'&plan='.$starter->id.'&coupon=MSGCRM20')
        ->and($e['subject'])->toBe('20% off your first month on MsgCRM – ends 31 Dec')
        ->and(substr_count($e['whatsapp'], 'http'))->toBe(1);
    expect(Followups::render($p->fill(['business' => 'Sharma Clinic']), 'limited_offer')['whatsapp'])->toContain('for Sharma Clinic*');

    // Built in, editable and resettable like the others; the existing stage templates are untouched.
    expect(Stages::templates())->toHaveKeys(['connected_not_used', 'trial_last_day', 'limited_offer'])
        ->and(Stages::templates()['limited_offer'])->builtin->toBeTrue()->stages->toBe(['trial_ended', 'connected_no_plan', 'expired'])
        ->and(Stages::templates()['trial_active']['whatsapp'])->toContain('{{trial_days_left}} days left');
    $this->actingAs($this->admin)->put('/admin/followups/templates/limited_offer', ['enabled' => true, 'whatsapp' => 'Code *{{coupon_code}}*', 'subject' => 'S', 'email' => 'E'])->assertSessionHasNoErrors();
    expect(Stages::templates()['limited_offer']['custom'])->toBeTrue();
    $this->actingAs($this->admin)->delete('/admin/followups/templates/limited_offer')->assertRedirect();
    expect(Stages::templates()['limited_offer']['custom'])->toBeFalse();
});

test('offer templates are disabled when the offer is off, incomplete or expired, and never send an empty code', function () {
    $this->travelTo(Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata')->utc());
    fuOffer();
    $u = fuUser(['phone' => '919811100001'], ['plan_expires_at' => now()->subDay()]); // trial ended
    Followups::sync();
    $p = fuPerson($u);
    $p->forceFill(['optin' => 'in', 'optin_manual' => 'in'])->save();
    expect(Stages::templates()['limited_offer']['blocked'])->toBeNull()->and(Stages::applies(Stages::templates()['limited_offer'], $p))->toBeTrue();

    // Queued while on (bulk: waits for the queue run); the offer is switched off before it goes: cancelled, nothing sent.
    $queued = Followups::queue($p, 'whatsapp', 'limited_offer', 'Code MSGCRM20', null, $this->admin, null, true);
    expect($queued)->template->toBe('limited_offer')->stage->toBe('trial_ended');
    $this->actingAs($this->admin)->put('/admin/followups/offer', ['enabled' => false, 'text' => '20% off your first month', 'coupon' => 'MSGCRM20', 'ends_on' => '2026-12-31'])->assertSessionHasNoErrors();
    app(FollowupSender::class)->run();
    expect($queued->fresh())->status->toBe('cancelled')->error->toContain('Offer not available')->and(fuWaSent())->toBe([]);

    foreach ([
        'off' => ['followups.offer_enabled' => false],
        'no coupon' => ['followups.offer_enabled' => true, 'followups.offer_coupon' => null],
        'no text' => ['followups.offer_coupon' => 'MSGCRM20', 'followups.offer_text' => null],
    ] as $case => $set) {
        Settings::set($set);
        expect(Stages::templates()['limited_offer']['blocked'])->not->toBeNull($case);
        expect(fn () => Followups::render($p, 'limited_offer'))->toThrow(InvalidArgumentException::class);
        $this->actingAs($this->admin)->postJson('/admin/followups/people/'.$p->id.'/preview', ['template' => 'limited_offer'])->assertStatus(422);
        $this->actingAs($this->admin)->post('/admin/followups/people/'.$p->id.'/send', ['template' => 'limited_offer', 'channel' => 'whatsapp', 'body' => 'x'])->assertSessionHasErrors('channel');
        $this->actingAs($this->admin)->post('/admin/followups/bulk?show=now', ['confirm' => 1, 'template' => 'limited_offer'])->assertSessionHasErrors('template');
    }

    // Expired: past the end date (and the coupon's), even though it is still "on".
    Settings::set(['followups.offer_text' => '20% off your first month']);
    expect(Offer::active())->toBeTrue();
    $this->travelTo(Carbon::parse('2027-01-01 00:00:30', 'Asia/Kolkata')->utc());
    expect(Offer::problem())->toContain('ended on 31 Dec')->and(Offer::vars())->toBe(['coupon_code' => '', 'offer_text' => '', 'offer_ends' => '']);
    expect(fn () => Followups::render($p, 'limited_offer'))->toThrow(InvalidArgumentException::class);

    // Automation never picks it up either (automation itself is off by default; switched on here only for the test).
    Settings::set(['followups.automation' => true, 'followups.rules' => json_encode([['id' => 'offer', 'stage' => 'trial_ended', 'template' => 'limited_offer', 'wait_hours' => 0, 'channel' => 'whatsapp', 'repeats' => 0, 'every_days' => 1, 'enabled' => true]])]);
    expect(FollowupAutomation::run())->toBe(0);
    // ...but does once the offer is valid again.
    $this->travelTo(Carbon::parse('2026-12-20 11:00', 'Asia/Kolkata')->utc());
    expect(FollowupAutomation::run())->toBe(1)->and(FollowupMessage::latest('id')->first())->template->toBe('limited_offer')->body->toContain('MSGCRM20');
});

test('the Current offer card saves, and needs a coupon, text and a future end date when on', function () {
    $this->travelTo(Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata')->utc());
    fuOffer(['followups.offer_enabled' => false]);
    $this->actingAs($this->admin)->put('/admin/followups/offer', ['enabled' => true, 'text' => '', 'coupon' => null, 'ends_on' => null])->assertSessionHasErrors(['text', 'coupon', 'ends_on']);
    $this->actingAs($this->admin)->put('/admin/followups/offer', ['enabled' => true, 'text' => 'x', 'coupon' => 'NOPE', 'ends_on' => '2026-12-31'])->assertSessionHasErrors('coupon');
    $this->actingAs($this->admin)->put('/admin/followups/offer', ['enabled' => true, 'text' => 'x', 'coupon' => 'MSGCRM20', 'ends_on' => '2026-12-01'])->assertSessionHasErrors('ends_on');
    $this->actingAs($this->admin)->put('/admin/followups/offer', ['enabled' => true, 'text' => '20% off your first month', 'coupon' => 'msgcrm20', 'ends_on' => '2026-12-31'])->assertSessionHasNoErrors();
    expect(Offer::settings())->toMatchArray(['enabled' => true, 'coupon' => 'MSGCRM20'])
        ->and(Offer::endsAt()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'))->toBe('2026-12-31 23:59')
        ->and(Offer::vars()['offer_ends'])->toBe('31 Dec');
    $this->withoutVite()->actingAs($this->admin)->get('/admin/followups?tab=settings')->assertOk()
        ->assertInertia(fn ($page) => $page->where('offer.coupon', 'MSGCRM20')->where('offer.problem', null)->where('templates.limited_offer.blocked', null));
});

test('"Connected, not used yet" needs a number linked 24 h ago and no messages, campaigns, flows or imports', function () {
    $mk = function (int $linkedHoursAgo) {
        $u = fuUser();
        $ws = $u->currentWorkspace;
        $n = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id, 'first_linked_at' => now()->subHours($linkedHoursAgo)]));

        return [$u, $ws, $n];
    };
    [$fresh] = $mk(5);
    [$idle, $idleWs, $idleNum] = $mk(30);
    [$sent, $sentWs, $sentNum] = $mk(30);
    [$camp, $campWs] = $mk(48);
    [$flow, $flowWs] = $mk(48);
    [$imp, $impWs] = $mk(48);
    $run = fn ($ws, $fn) => app(CurrentWorkspace::class)->runAs($ws, $fn);
    $run($idleWs, fn () => Message::create(['wa_number_id' => $idleNum->id, 'direction' => 'out', 'type' => 'text', 'body' => '[warm-up]', 'remote_phone' => '919000000002', 'status' => 'sent', 'source' => 'warmup']));
    $run($sentWs, fn () => Message::create(['wa_number_id' => $sentNum->id, 'direction' => 'out', 'type' => 'text', 'body' => 'Hello', 'remote_phone' => '919000000003', 'status' => 'sent', 'source' => 'inbox']));
    $run($campWs, fn () => Campaign::create(['name' => 'Diwali', 'status' => 'draft', 'number_ids' => []]));
    $run($flowWs, fn () => Flow::create(['name' => 'Bot', 'status' => 'draft', 'trigger' => ['type' => 'keyword'], 'graph' => ['nodes' => [], 'edges' => []]]));
    $run($impWs, fn () => ContactImport::create(['file_path' => 'imports/x.csv', 'original_name' => 'x.csv', 'status' => 'completed', 'created_count' => 12]));

    Followups::sync();

    expect(fuPerson($idle)->stageKeys())->toContain('connected_not_used', 'connected_no_plan') // warm-up does not count as use
        ->and(fuPerson($fresh)->stageKeys())->not->toContain('connected_not_used')
        ->and(fuPerson($sent)->stageKeys())->not->toContain('connected_not_used')
        ->and(fuPerson($camp)->stageKeys())->not->toContain('connected_not_used')
        ->and(fuPerson($flow)->stageKeys())->not->toContain('connected_not_used')
        ->and(fuPerson($imp)->stageKeys())->not->toContain('connected_not_used')
        ->and(fuPerson($idle)->stage_since)->toHaveKey('connected_not_used');

    // It goes away by itself as soon as they use the product, and it is a stage filter.
    $this->withoutVite()->actingAs($this->admin)->get('/admin/followups?stages[]=connected_not_used&show=all')
        ->assertInertia(fn ($page) => $page->has('people.data', 1)->where('people.data.0.suggested', 'connected_not_used'));
    $run($idleWs, fn () => Message::create(['wa_number_id' => $idleNum->id, 'direction' => 'out', 'type' => 'text', 'body' => 'First!', 'remote_phone' => '919000000004', 'status' => 'sent', 'source' => 'manual']));
    Followups::sync();
    expect(fuPerson($idle)->stageKeys())->not->toContain('connected_not_used');
});

test('"Trial ends tomorrow" is suggested and sent only when one trial day is left', function () {
    $one = fuUser([], ['plan_expires_at' => now()->addHours(20)]);
    $five = fuUser([], ['plan_expires_at' => now()->addDays(5)]);
    Followups::sync();
    expect(fuPerson($one)->trial_days_left)->toBe(1)->and(Stages::suggest(fuPerson($one)))->toBe('trial_last_day')
        ->and(Stages::suggest(fuPerson($five)))->not->toBe('trial_last_day')
        ->and(Stages::applies(Stages::templates()['trial_last_day'], fuPerson($five)))->toBeFalse();
    // A picked template only goes to the people it fits.
    $n = Followups::bulk(collect([fuPerson($one), fuPerson($five)]), 'trial_last_day', 2, $this->admin);
    expect($n)->toMatchArray(['email' => 1, 'skipped' => 1])->and(FollowupMessage::where('template', 'trial_last_day')->count())->toBe(1);
    // A rule may only use a template meant for its stage.
    $this->actingAs($this->admin)->put('/admin/followups/rules', ['automation' => false, 'rules' => [['id' => 'x', 'stage' => 'lead_new', 'template' => 'trial_last_day', 'wait_hours' => 0, 'channel' => 'email', 'repeats' => 0, 'every_days' => 1, 'enabled' => true]]])->assertSessionHasErrors('rules');
    $this->actingAs($this->admin)->put('/admin/followups/rules', ['automation' => false, 'rules' => [['id' => 'x', 'stage' => 'trial_active', 'template' => 'trial_last_day', 'wait_hours' => 0, 'channel' => 'email', 'repeats' => 0, 'every_days' => 1, 'enabled' => true]]])->assertSessionHasNoErrors();
    expect(Settings::get('followups.automation'))->toBeFalse();
});

test('MSGCRM20: once per workspace, new customers only, Starter and Premium only', function () {
    $this->travelTo(Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata')->utc());
    [$starter, $premium, $coupon] = fuOffer();
    $other = Plan::create(['name' => 'Master Admin Plan', 'price' => 1999, 'currency' => 'INR', 'interval' => 'month', 'is_public' => true, 'is_active' => true]);
    $ws = fuUser()->currentWorkspace;
    $q = fn ($plan, $w = null) => Pricing::quote($w ?? $ws, ['purpose' => 'plan', 'plan_id' => $plan->id, 'coupon' => 'msgcrm20']);

    expect($q($starter))->coupon_error->toBeNull()->discount->toBe(119.8)
        ->and($q($premium))->coupon_error->toBeNull()->discount->toBe(159.8)
        ->and($q($other)['coupon_error'])->toBe('not_for_plan');

    // An abandoned checkout does not use it up; an approved payment does.
    $pending = Billing::create($ws, null, $q($starter), 'razorpay');
    expect($q($starter)['coupon_error'])->toBeNull();
    Billing::approve($pending);
    expect($coupon->fresh()->used)->toBe(1)->and($q($premium)['coupon_error'])->toBe('already_used');

    // A customer who paid before (without the coupon) cannot use it.
    $paid = fuUser()->currentWorkspace;
    fuPayment($paid);
    expect($q($starter, $paid)['coupon_error'])->toBe('not_new_customer');

    // Checkout re-validates it.
    $owner = fuUser();
    fuPayment($owner->currentWorkspace);
    Settings::set(['payments.upi.enabled' => true, 'payments.upi.vpa' => 'shop@okhdfcbank']);
    $this->actingAs($owner)->postJson('/billing/checkout', ['purpose' => 'plan', 'plan_id' => $starter->id, 'coupon' => 'MSGCRM20', 'method' => 'upi'])->assertStatus(422);

    // Expires at 23:59 IST on 31 Dec.
    $this->travelTo(Carbon::parse('2026-12-31 23:58', 'Asia/Kolkata')->utc());
    expect($q($starter, fuUser()->currentWorkspace)['coupon_error'])->toBeNull();
    $this->travelTo(Carbon::parse('2027-01-01 00:00:01', 'Asia/Kolkata')->utc());
    expect($q($starter, fuUser()->currentWorkspace)['coupon_error'])->toBe('expired');
});

test('the offer link opens checkout with the coupon filled in, in the person\'s own workspace', function () {
    $this->travelTo(Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata')->utc());
    [$starter] = fuOffer();
    $owner = fuUser([], ['plan_id' => $starter->id]);
    $own = $owner->currentWorkspace;
    $second = Workspace::factory()->create(['owner_id' => $owner->id]);
    $owner->switchWorkspace($second);
    $stranger = fuUser()->currentWorkspace;

    $this->withoutVite();
    $this->actingAs($owner)->get('/billing?ws='.$own->id.'&plan='.$starter->id.'&coupon=MSGCRM20')->assertRedirect('/billing?plan='.$starter->id.'&coupon=MSGCRM20');
    expect($owner->fresh()->current_workspace_id)->toBe($own->id);
    $this->actingAs($owner->fresh())->get('/billing?plan='.$starter->id.'&coupon=msgcrm20')->assertOk()
        ->assertInertia(fn ($page) => $page->component('billing/index')->where('prefill.plan', $starter->id)->where('prefill.coupon', 'MSGCRM20'));
    $this->actingAs($owner->fresh())->get('/billing?coupon=<script>')->assertInertia(fn ($page) => $page->where('prefill.coupon', null));

    // Someone else's workspace id is ignored.
    $this->actingAs($owner->fresh())->get('/billing?ws='.$stranger->id)->assertRedirect('/billing');
    expect($owner->fresh()->current_workspace_id)->toBe($own->id);
});

test('the same template never goes to the same person twice within 24 h unless "Send again anyway" is ticked', function () {
    $l = fuLead(['checks' => ['whatsapp_consent' => true], 'phone' => '919049009901']);
    $other = fuLead(['checks' => ['whatsapp_consent' => true]]);
    Followups::sync();
    $p = fuPerson($l);
    $send = fn (array $extra = []) => $this->actingAs($this->admin)->post('/admin/followups/people/'.$p->id.'/send', ['template' => 'lead_new', 'channel' => 'whatsapp', 'body' => 'Hi from MsgCRM', ...$extra]);

    $send()->assertSessionHasNoErrors();
    expect(fuWaSent())->toHaveCount(1);
    // Sent → it shows in the sender number's Live Chat with the contact.
    $chat = Conversation::withoutGlobalScopes()->where('wa_number_id', $this->sender->id)->where('phone', '919049009901')->sole();
    expect($chat)->workspace_id->toBe($this->hq->id)->status->toBe('open')->assigned_to->toBeNull()->last_message_preview->toBe('Hi from MsgCRM')
        ->and(Contact::withoutGlobalScopes()->where('workspace_id', $this->hq->id)->where('phone', '919049009901')->exists())->toBeTrue();

    // Again 4 minutes later: blocked, nothing queued.
    $this->travel(4)->minutes();
    $send()->assertSessionHasErrors('again');
    expect(FollowupMessage::where('followup_person_id', $p->id)->count())->toBe(1);

    // Bulk skips them too (the other person still gets it).
    $this->actingAs($this->admin)->post('/admin/followups/bulk?show=now&stages[]=lead_new', ['confirm' => 2, 'template' => 'lead_new'])->assertSessionHasNoErrors();
    expect(FollowupMessage::where('followup_person_id', $p->id)->count())->toBe(1)
        ->and(FollowupMessage::where('followup_person_id', fuPerson($other)->id)->count())->toBe(1);

    // While a follow-up waits in the queue, their Follow up button is off.
    $this->actingAs($this->admin)->get('/admin/followups?show=now')->assertInertia(fn ($page) => $page->where('people.data', fn ($rows) => collect($rows)->firstWhere('id', fuPerson($other)->id)['queued'] === true
        && collect($rows)->firstWhere('id', $p->id)['queued'] === false));

    // Ticked: it goes once more. A different template is not blocked. After 24 h it is allowed again.
    $send(['again' => true])->assertSessionHasNoErrors();
    expect(FollowupMessage::where('followup_person_id', $p->id)->count())->toBe(2)
        ->and(Followups::recentlySent($p, 'lead_new'))->not->toBeNull()
        ->and(Followups::recentlySent($p, 'limited_offer'))->toBeNull();
    $this->travel(25)->hours();
    expect(Followups::recentlySent($p, 'lead_new'))->toBeNull();
});
