<?php

use App\Http\Controllers\Admin\AdminAlertController;
use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\MarketingLead;
use App\Models\PartnerPlan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AdminAlertNotification;
use App\Services\WhatsAppEngine;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\AdminAlerts\AlertWhatsApp;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Marketing\LeadCrm;
use App\Support\Partners\Partners;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

// No real sends: e-mail uses the array mailer, the engine is faked (engine.test), Sleep is faked.
beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['engine.test/*' => Http::response(['wa_message_id' => 'X'], 202)]);
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->owner = User::factory()->withWorkspace('HQ')->create(['email' => 'superadmin@msgcrm.in']); // the master admin account owns the sender's workspace
    $this->hq = $this->owner->fresh()->currentWorkspace;
    $this->admin->workspaces()->attach($this->hq->id, ['role' => 'owner']);
    $this->sender = app(CurrentWorkspace::class)->runAs($this->hq, fn () => WaNumber::factory()->create(['workspace_id' => $this->hq->id, 'status' => 'connected', 'phone' => '919152346237']));
    app(CurrentWorkspace::class)->set(null);
    AdminAlertRecipient::query()->delete();
    $this->mailTo = AdminAlertRecipient::create(['channel' => 'email', 'address' => 'ops@example.com']);
    $this->waTo = AdminAlertRecipient::create(['channel' => 'whatsapp', 'address' => '919167696213']);
    Settings::set(['admin_alerts.sender_number_id' => $this->sender->id]);
    $this->mails = [];
    Event::listen(MessageSending::class, fn ($e) => $this->mails[] = [$e->message->getSubject(), $e->message->getTo()[0]->getAddress(), $e->message->getFrom()[0]->getName()]);
});

function waSent(): array
{
    return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (Request $r) => str_contains($r->url(), '/messages'))->map(fn (Request $r) => ['to' => $r['to'], 'text' => $r['text']])->values()->all();
}

function leadVars(array $over = []): array
{
    return ['business' => 'Sharma Clinic', 'city' => 'Thane', 'name' => 'Ravi', 'business_type' => 'Clinic', 'team' => '2-5 staff', 'phone' => '+91 98765 43210', 'source' => 'Meta ad "Biz - Never miss a customer"', 'result' => 'qualified', ...$over];
}

test('the event matrix decides the channels; defaults follow the spec; locked e-mail cannot be switched off', function () {
    $m = AdminAlerts::matrix();
    expect($m['lead_qualified'])->toBe(['email' => true, 'whatsapp' => true, 'inapp' => true, 'push' => true])
        ->and($m['lead_not_fit_digest'])->toBe(['email' => true, 'whatsapp' => false, 'inapp' => false, 'push' => false])
        ->and($m['subscription_ended']['whatsapp'])->toBeFalse()
        ->and($m['ssl']['whatsapp'])->toBeFalse()
        ->and($m['backup_failed']['whatsapp'])->toBeTrue()
        ->and($m['sender_disconnected'])->toBe(['email' => true, 'whatsapp' => false, 'inapp' => true, 'push' => true]);

    expect(AdminAlerts::fire('lead_qualified', leadVars(), [], '/admin/marketing-leads?lead=1'))->toBe(['email', 'whatsapp', 'inapp', 'push']);
    expect(waSent())->toHaveCount(1);

    $this->actingAs($this->admin)->put('/admin/admin-alerts/matrix', ['matrix' => ['lead_qualified' => ['email' => false, 'whatsapp' => false, 'inapp' => true, 'push' => false], 'sender_disconnected' => ['email' => false]]])->assertRedirect();
    expect(AdminAlerts::matrix()['sender_disconnected']['email'])->toBeTrue() // always on
        ->and(AdminAlerts::fire('lead_qualified', leadVars()))->toBe(['inapp'])
        ->and(AuditLog::where('action', 'admin_alerts.matrix_saved')->exists())->toBeTrue();

    // Support tickets: WhatsApp only when urgent.
    expect(AdminAlerts::fire('ticket_new', ['ref' => 'T-1', 'subject' => 'x', 'priority' => 'normal']))->not->toContain('whatsapp')
        ->and(AdminAlerts::fire('ticket_new', ['ref' => 'T-2', 'subject' => 'x', 'priority' => 'urgent'], [], null, ['urgent' => true]))->toContain('whatsapp');

    // Recipients choose groups.
    $this->mailTo->update(['groups' => ['system']]);
    expect(AdminAlerts::fire('payment_attention', ['state' => 'Payment failed']))->not->toContain('email');

    Settings::set(['alerts.enabled' => false]);
    expect(AdminAlerts::fire('backup_failed', ['title' => 'x']))->toBe([]);
});

test('the e-mail carries every field, the From name and an admin button; WhatsApp is short with one link', function () {
    $lead = MarketingLead::create(['form' => 'demo', 'status' => 'qualified', 'name' => 'Ravi Sharma', 'business_name' => 'Sharma Clinic', 'email' => 'ravi@clinic.example', 'phone' => '919876543210',
        'business_type' => 'clinic', 'team_size' => '2-5', 'monthly_customers' => '100-500', 'city' => 'Thane', 'message' => 'Need reminders', 'utm_source' => 'facebook', 'utm_campaign' => 'Clinics', 'ad_name' => 'Biz - Never miss a customer', 'page_url' => 'https://msgcrm.in/demo']);
    LeadCrm::alert($lead);

    expect($this->mails)->toBe([['New lead: Sharma Clinic (Thane) – qualified', 'ops@example.com', 'MsgCRM Alerts']]);
    $mail = AdminAlertDelivery::where('channel', 'email')->sole();
    expect($mail->status)->toBe('sent')
        ->and($mail->payload['fields'])->toContain(['Phone', '+91 98765 43210', 'https://wa.me/919876543210'])
        ->and($mail->body)->toContain('Email: ravi@clinic.example')->toContain('Message: Need reminders')->toContain('Qualification: Qualified')->toContain('Page: https://msgcrm.in/demo')
        ->toContain('Open in admin: https://');

    $wa = waSent();
    expect($wa)->toHaveCount(1)->and($wa[0]['to'])->toBe('919167696213')
        ->and($wa[0]['text'])->toStartWith("✅ *New demo lead*\n*Business:* Sharma Clinic (Clinic)\n*Name:* Ravi Sharma\n*Phone:* +91 98765 43210\n*Email:* ravi@clinic.example")
        ->toContain('*Qualification:* qualified')->toContain('*Source:* Meta ad "Biz - Never miss a customer"')
        ->and(substr_count($wa[0]['text'], 'https://'))->toBe(1);
    expect($this->admin->notifications()->value('data')['title'] ?? null)->toBe('New lead: Sharma Clinic (Thane) – qualified');
});

test('the recipient allow-list is enforced in code, not only in the form', function () {
    $wa = app(AlertWhatsApp::class);
    expect(fn () => $wa->sendTo($this->sender, '919000000001', 'hi'))->toThrow(RuntimeException::class, 'not an admin alert recipient')
        ->and(fn () => $wa->sendTo($this->sender, '919152346237', 'hi'))->toThrow(RuntimeException::class, 'cannot alert itself');
    $this->waTo->update(['enabled' => false]);
    expect(fn () => $wa->sendTo($this->sender, '919167696213', 'hi'))->toThrow(RuntimeException::class);
    expect(waSent())->toBe([]);

    // A row for a number that is not (or no longer) a recipient never goes out.
    $this->waTo->update(['enabled' => true]);
    AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'whatsapp', 'recipient' => '919000000001', 'status' => 'queued', 'body' => 'x', 'subject' => 'x']);
    $wa->process();
    expect(waSent())->toBe([])->and(AdminAlertDelivery::where('recipient', '919000000001')->value('error'))->toContain('not an admin alert recipient');

    // The form: formats validated, the sender cannot be a recipient.
    $this->actingAs($this->admin)->post('/admin/admin-alerts/recipients', ['channel' => 'whatsapp', 'address' => '9167696213'])->assertSessionHasErrors('address');
    $this->actingAs($this->admin)->post('/admin/admin-alerts/recipients', ['channel' => 'whatsapp', 'address' => '+91 91523 46237'])->assertSessionHasErrors('address');
    $this->actingAs($this->admin)->post('/admin/admin-alerts/recipients', ['channel' => 'email', 'address' => 'not-an-email'])->assertSessionHasErrors('address');
    $this->actingAs($this->admin)->post('/admin/admin-alerts/recipients', ['channel' => 'whatsapp', 'address' => '+44 7700 900123', 'groups' => ['system']])->assertSessionHasNoErrors();
    expect(AdminAlertRecipient::where('address', '447700900123')->value('groups'))->toBe(['system'])
        ->and(AuditLog::where('action', 'admin_alerts.recipient_added')->exists())->toBeTrue();
});

test('rate limits: 5 seconds apart, 30 an hour; more than 3 alerts in 2 minutes become one message', function () {
    foreach (range(1, 5) as $i) {
        AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'whatsapp', 'recipient' => '919167696213', 'status' => 'queued', 'subject' => "Alert {$i}", 'body' => "Alert {$i} body\nhttps://x"]);
    }
    expect(app(AlertWhatsApp::class)->process())->toBe(1);
    $wa = waSent();
    expect($wa)->toHaveCount(1)->and($wa[0]['text'])->toStartWith("*5 alerts*\n• Alert 1 body\n• Alert 2 body")
        ->and(AdminAlertDelivery::where('status', 'bundled')->count())->toBe(4)
        ->and(AdminAlertDelivery::where('status', 'sent')->count())->toBe(1);

    // Two separate alerts: sent one by one, with the 5-second gap.
    AdminAlertDelivery::query()->delete();
    Cache::forget('admin-alerts:whatsapp:last');
    $this->travel(5)->minutes();
    foreach ([1, 2] as $i) {
        AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'whatsapp', 'recipient' => '919167696213', 'status' => 'queued', 'subject' => "S{$i}", 'body' => "Single {$i}"]);
    }
    expect(app(AlertWhatsApp::class)->process())->toBe(2);
    Sleep::assertSleptTimes(1);

    // The hourly cap: nothing more goes out; the row waits.
    foreach (range(1, AlertWhatsApp::PER_HOUR) as $i) {
        AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'whatsapp', 'recipient' => '919167696213', 'status' => 'sent', 'sent_at' => now(), 'body' => 'x']);
    }
    $row = AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'whatsapp', 'recipient' => '919167696213', 'status' => 'queued', 'body' => 'waits']);
    expect(app(AlertWhatsApp::class)->process())->toBe(0)->and($row->fresh()->status)->toBe('queued');
});

test('quiet hours hold WhatsApp (not e-mail) until they end; critical events ignore them', function () {
    Settings::set(['admin_alerts.quiet_enabled' => true, 'admin_alerts.quiet_start' => '23:00', 'admin_alerts.quiet_end' => '07:00']);
    $this->travelTo(Carbon::parse('2026-12-03 23:30', 'Asia/Kolkata'));

    AdminAlerts::fire('lead_qualified', leadVars());
    $held = AdminAlertDelivery::where('channel', 'whatsapp')->sole();
    expect($held->send_after->equalTo(Carbon::parse('2026-12-04 07:00', 'Asia/Kolkata')))->toBeTrue()
        ->and(AdminAlertDelivery::where('channel', 'email')->value('status'))->toBe('sent')
        ->and(waSent())->toBe([]);

    AdminAlerts::fire('backup_failed', ['icon' => '🔴 Critical', 'title' => 'Off-server backup failed']);
    expect(AdminAlertDelivery::where('event', 'backup_failed')->where('channel', 'whatsapp')->value('send_after'))->toBeNull()
        ->and(waSent())->toHaveCount(1);

    // Outside the window: nothing is held; at 07:00 the held one goes.
    expect(AdminAlerts::quietUntil(Carbon::parse('2026-12-04 12:00', 'Asia/Kolkata')))->toBeNull()
        ->and(AdminAlerts::quietUntil(Carbon::parse('2026-12-04 06:59', 'Asia/Kolkata'))?->equalTo(Carbon::parse('2026-12-04 07:00', 'Asia/Kolkata')))->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-04 07:01', 'Asia/Kolkata'));
    app(AlertWhatsApp::class)->process();
    expect($held->fresh()->status)->toBe('sent');
});

test('fallback: sender disconnected, or a message failing twice, goes by e-mail and raises "sender disconnected" once', function () {
    $this->sender->forceFill(['status' => 'disconnected'])->save();
    Notification::fake();
    AdminAlerts::fire('partner_payout', ['partner' => 'Pixel Media', 'amount' => '₹2,400', 'method' => 'UPI']);

    $row = AdminAlertDelivery::where('channel', 'whatsapp')->sole();
    expect($row->status)->toBe('fallback')->and(waSent())->toBe([]);
    // ops@ already had this alert's e-mail, so no duplicate; the "sender disconnected" e-mail is always sent.
    expect(collect($this->mails)->pluck(0)->all())->toBe(['Payout requested: ₹2,400 by Pixel Media', '🔴 Alert sender number disconnected: +91 91523 46237']);
    AdminAlerts::fire('abuse', ['workspace' => 'X', 'signals' => 'y']);
    expect(collect($this->mails)->filter(fn ($m) => str_contains($m[0], 'sender number disconnected'))->count())->toBe(1);

    // Connected but the engine refuses twice: retried once, then e-mailed (to a recipient who did not get the e-mail).
    Cache::forget('admin-alerts:sender-down');
    $this->sender->forceFill(['status' => 'connected'])->save();
    $this->mock(WhatsAppEngine::class, fn ($m) => $m->shouldReceive('send')->andThrow(new RuntimeException('Engine said no')));
    AdminAlertRecipient::create(['channel' => 'email', 'address' => 'night@example.com', 'groups' => ['system']]);
    $this->mailTo->update(['groups' => ['system']]);
    $this->mails = [];
    AdminAlerts::fire('partner_charge_paid', ['partner' => 'Pixel Media', 'amount' => '₹29,499', 'what' => 'fee']);
    $row = AdminAlertDelivery::where('event', 'partner_charge_paid')->where('channel', 'whatsapp')->sole();
    expect($row->attempts)->toBe(1)->and($row->status)->toBe('queued');
    $this->travel(1)->minutes();
    app(AlertWhatsApp::class)->process();
    expect($row->fresh()->status)->toBe('fallback')->and($row->fresh()->attempts)->toBe(2)
        ->and(collect($this->mails)->pluck(0)->all())->toContain('[WhatsApp alert by e-mail] Partner paid: ₹29,499 from Pixel Media')
        ->and(collect($this->mails)->pluck(0)->all())->toContain('🔴 Alert sender number disconnected: +91 91523 46237');
});

test('templates render with variables, tidy empty parts, can be edited and reset; WhatsApp never shows e-mail addresses', function () {
    expect(AdminAlerts::render('New lead: {{business}} ({{city}}) – {{result}}', ['business' => 'Sharma Clinic', 'result' => 'qualified']))->toBe('New lead: Sharma Clinic – qualified')
        ->and(AdminAlerts::render("New lead ✅ {{business}}, {{city}} · {{business_type}} · {{team}} · Ph {{phone}} · from {{source}}\n{{link}}", ['business' => 'Shop', 'phone' => '+91 1']))->toBe('New lead ✅ Shop · Ph +91 1')
        ->and(AdminAlerts::whatsappText('Lead from a@b.example'))->toBe('Lead from [email hidden]');

    $this->actingAs($this->admin)->put('/admin/admin-alerts/templates/lead_qualified', ['subject' => 'Lead {{business}}!', 'email' => '', 'whatsapp' => 'WA {{business}} {{email}}', 'inapp' => ''])->assertRedirect();
    expect(AdminAlerts::templates('lead_qualified')['subject'])->toBe('Lead {{business}}!')
        ->and(AdminAlerts::templates('lead_qualified')['email'])->toBe('{{name}} from {{business}} asked for a demo.'); // empty = default
    AdminAlerts::fire('lead_qualified', [...leadVars(), 'email' => 'x@y.example']);
    expect(AdminAlertDelivery::where('channel', 'email')->value('subject'))->toBe('Lead Sharma Clinic!')
        ->and(waSent()[0]['text'])->toBe('WA Sharma Clinic x@y.example'); // lead / sign-up / payment alerts carry the e-mail by request (Dec 2026); others stay masked

    $this->actingAs($this->admin)->delete('/admin/admin-alerts/templates/lead_qualified')->assertRedirect();
    expect(AdminAlerts::templates('lead_qualified')['subject'])->toBe('New lead: {{business}} ({{city}}) – {{result}}')
        ->and(AuditLog::where('action', 'admin_alerts.template_reset')->exists())->toBeTrue();
});

test('the page is super admin only; senders are validated and audited; test sends report their result', function () {
    $this->withoutVite();
    $sub = User::factory()->create(['admin_role_id' => AdminRole::create(['name' => 'Ops', 'permissions' => ['system.manage', 'settings.manage']])->id]);
    $this->actingAs($sub)->get('/admin/admin-alerts')->assertForbidden();
    $this->actingAs($this->owner)->get('/admin/admin-alerts')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/admin-alerts')->assertOk()
        ->assertInertia(fn ($p) => $p->component('admin/admin-alerts')->where('sender.id', $this->sender->id)->has('events', 29)->has('recipients', 2));

    $base = ['alerts' => ['enabled' => true], 'admin_alerts' => ['mail_from_name' => 'MsgCRM Alerts', 'mail_reply_to' => 'help@example.com', 'quiet_enabled' => true, 'quiet_start' => '23:00', 'quiet_end' => '07:00']];
    $other = app(CurrentWorkspace::class)->runAs($this->hq, fn () => WaNumber::factory()->create(['workspace_id' => $this->hq->id, 'status' => 'disconnected', 'phone' => '919000000002']));
    $this->actingAs($this->admin)->put('/admin/admin-alerts/senders', array_merge_recursive($base, ['admin_alerts' => ['sender_number_id' => $other->id]]))->assertSessionHasErrors('admin_alerts.sender_number_id');
    $this->actingAs($this->admin)->put('/admin/admin-alerts/senders', array_merge_recursive($base, ['admin_alerts' => ['mail_from_address' => 'someone@else.example']]))->assertSessionHasErrors('admin_alerts.mail_from_address');
    $this->actingAs($this->admin)->put('/admin/admin-alerts/senders', array_merge_recursive($base, ['admin_alerts' => ['sender_number_id' => $this->sender->id]]))->assertSessionHasNoErrors();
    expect(Settings::get('admin_alerts.mail_reply_to'))->toBe('help@example.com')->and(AuditLog::where('action', 'admin_alerts.senders_saved')->exists())->toBeTrue();

    $this->travelTo(Carbon::parse('2026-12-03 12:00', 'Asia/Kolkata'));
    $this->actingAs($this->admin)->post('/admin/admin-alerts/test/email')->assertSessionHas('alertTest', fn ($r) => $r['ok'] && $r['results'][0]['status'] === 'sent');
    $this->actingAs($this->admin)->post('/admin/admin-alerts/test/whatsapp')->assertSessionHas('alertTest', fn ($r) => $r['ok'] && $r['results'][0]['recipient'] === '+919167696213');
    expect(waSent())->toHaveCount(1)->and(waSent()[0]['to'])->toBe('919167696213');

    // Retry a failed delivery.
    $d = AdminAlertDelivery::create(['event' => 'abuse', 'channel' => 'email', 'recipient' => 'ops@example.com', 'status' => 'failed', 'subject' => 'Retry me', 'payload' => ['intro' => 'x', 'fields' => [], 'link' => null]]);
    $this->actingAs($this->admin)->post("/admin/admin-alerts/deliveries/{$d->id}/retry")->assertRedirect();
    expect($d->fresh()->status)->toBe('sent');
});

test('no sender chosen: WhatsApp alerts are simply off', function () {
    Settings::set(['admin_alerts.sender_number_id' => null]);
    expect(AdminAlerts::fire('lead_qualified', leadVars()))->toBe(['email', 'inapp', 'push'])
        ->and(AdminAlertDelivery::where('channel', 'whatsapp')->count())->toBe(0);
});

test('sign-up alert: plan, partner ref, first touch and IP country; e-mail verified milestone', function () {
    Notification::fake();
    $r = Reseller::factory()->create(['name' => 'Pixel Media', 'commission_rate' => 0]);
    Partners::startPlan($r, PartnerPlan::where('slug', 'referral')->firstOrFail());
    $r->forceFill(['referral_code' => 'PXM4K2QR'])->save();
    $this->withCookie('first_touch', json_encode(['utm_source' => 'facebook', 'utm_campaign' => 'Diwali']))
        ->withHeader('CF-IPCountry', 'IN')
        ->post('/register', ['phone' => '9876543210', 'name' => 'Asha', 'email' => 'asha@shop.example', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'ref' => 'PXM4K2QR']);
    $user = User::where('email', 'asha@shop.example')->sole();
    $mail = AdminAlertDelivery::where('event', 'signup')->where('channel', 'email')->sole();
    expect($mail->subject)->toStartWith('New sign-up: Asha')
        ->and($mail->body)->toContain('Referred by: Partner: Pixel Media (PXM4K2QR)')->toContain('Source: Partner: Pixel Media (PXM4K2QR) · utm facebook / Diwali')->toContain('Country (IP): IN');
    expect(waSent()[0]['text'])->toContain("🎉 *New sign-up*\n*Name:* Asha")->toContain('*Email:* asha@shop.example (verified: no)');

    event(new Verified($user));
    expect(AdminAlertDelivery::where('event', 'signup_milestone')->where('channel', 'email')->value('subject'))->toBe("E-mail verified: Asha (Asha's workspace)");
});

test('not-fit leads: one summary e-mail, no WhatsApp, nothing when there are none', function () {
    expect(PlatformEvents::notFitDigest())->toBe(0);
    foreach (['Job Seekers Hub', 'Crypto Club'] as $i => $b) {
        MarketingLead::create(['form' => 'demo', 'status' => 'not_fit', 'reasons' => ['business_type:student'], 'name' => "N{$i}", 'business_name' => $b, 'email' => "n{$i}@x.example", 'phone' => '91980000000'.$i, 'business_type' => 'student']);
    }
    expect(PlatformEvents::notFitDigest())->toBe(2)
        ->and(collect($this->mails)->pluck(0)->all())->toBe(['Not-fit leads: 2 on '.now()->setTimezone('Asia/Kolkata')->format('j M Y')])
        ->and(waSent())->toBe([]);
});

test('admin alert bell goes to super admins only', function () {
    Notification::fake();
    AdminAlerts::fire('capacity', ['title' => 'WhatsApp capacity at 80%', 'detail' => 'x'], [], '/admin/partners?tab=capacity');
    Notification::assertSentTo($this->admin, AdminAlertNotification::class, fn ($n) => $n->title === 'WhatsApp capacity at 80%');
    Notification::assertNotSentTo($this->owner, AdminAlertNotification::class);
});

test('only numbers in the master admin account\'s workspaces can be the sender', function () {
    $other = User::factory()->withWorkspace('Owner shop')->create();
    $ws = $other->fresh()->currentWorkspace;
    $n = app(CurrentWorkspace::class)->runAs($ws, fn () => WaNumber::factory()->create(['workspace_id' => $ws->id, 'status' => 'connected', 'phone' => '919000000009']));
    expect(AdminAlertController::senderNumbers()->pluck('id'))->not->toContain($n->id)->toContain($this->sender->id);
    $this->actingAs($this->admin)->put('/admin/admin-alerts/senders', ['alerts' => ['enabled' => true], 'admin_alerts' => ['sender_number_id' => $n->id, 'mail_from_name' => 'MsgCRM Alerts', 'quiet_enabled' => false, 'quiet_start' => '23:00', 'quiet_end' => '07:00']])
        ->assertSessionHasErrors('admin_alerts.sender_number_id');
});
