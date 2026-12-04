<?php

use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\Contact;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\MarketingLead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Followups\Followups;
use App\Support\Followups\FollowupSender;
use App\Support\Followups\Stages;
use App\Support\Inbox\Inbox;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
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
