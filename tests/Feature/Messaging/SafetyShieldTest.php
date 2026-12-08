<?php

use App\Jobs\CampaignTick;
use App\Jobs\SendAutoReply;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AppNotification;
use App\Services\Campaigns\CampaignRunner;
use App\Services\WhatsAppEngine;
use App\Support\Engine\Signature;
use App\Support\Numbers\NumberSafety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/** Number Safety Shield, with the real defaults: 20/day on day 1, 8-20 s gaps, 09:00-20:00 IST. */
beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    Notification::fake();
    Http::fake(fn () => Http::response(['wa_message_id' => 'WA'.uniqid()], 202)); // no real WhatsApp anywhere
    $this->travelTo(Carbon::parse('2026-12-08 05:00:00', 'UTC')); // 10:30 IST, inside the send window
    $this->owner = User::factory()->withWorkspace('Radha Sweets')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->mkNumber = fn (string $name, string $phone) => ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'name' => $name, 'phone' => $phone, 'first_linked_at' => now()]));
    $this->a = ($this->mkNumber)('Shop A', '919000000101');
    $this->b = ($this->mkNumber)('Shop B', '919000000102');
    $this->tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Offer', 'type' => 'text', 'body' => 'Radha Sweets: new sweets are in!']));
    $this->contacts = fn (int $n, int $from = 1) => ($this->ws)(fn () => collect(range($from, $from + $n - 1))->map(fn ($i) => Contact::create(['phone' => '9198'.str_pad((string) $i, 8, '0', STR_PAD_LEFT), 'name' => "C$i"])));
    $this->launch = fn (array $numbers) => $this->actingAs($this->owner)->post('/campaigns', [
        'name' => 'Offer', 'kind' => 'bulk', 'audience' => ['type' => 'all'], 'template_id' => $this->tpl->id,
        'number_ids' => array_map(fn ($n) => $n->id, $numbers), 'settings' => ['min_delay' => 3, 'max_delay' => 3, 'batch_size' => 0], 'consent' => true,
    ])->assertSessionHasNoErrors();
    // One tick, then let every number's random gap pass.
    $this->tick = function () {
        $c = Campaign::withoutGlobalScopes()->latest('id')->first();
        $wait = ($this->ws)(fn () => app(CampaignRunner::class)->tick($c->fresh()));
        $this->travel(21)->seconds();

        return $wait;
    };
});

test('sticky: a contact goes to the number they last chatted with, the rest are spread evenly, and nothing moves later', function () {
    $people = ($this->contacts)(5);
    // C1 chatted with Shop B before.
    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->b->id, 'contact_id' => $people[0]->id, 'direction' => 'in', 'type' => 'text', 'body' => 'Hi', 'remote_phone' => $people[0]->phone, 'status' => 'received', 'source' => 'whatsapp', 'wa_message_id' => 'OLD1']));
    ($this->launch)([$this->a, $this->b]);

    $rows = CampaignRecipient::withoutGlobalScopes()->pluck('wa_number_id', 'phone');
    expect($rows[$people[0]->phone])->toBe($this->b->id)
        ->and($rows->countBy()->all())->toEqual([$this->a->id => 3, $this->b->id => 2]); // 5 people: B already had C1

    ($this->tick)();
    ($this->tick)();
    ($this->tick)();
    // Every message went out from the recipient's own number.
    CampaignRecipient::withoutGlobalScopes()->whereNotNull('message_id')->get()->each(
        fn ($r) => expect(Message::withoutGlobalScopes()->find($r->message_id)->wa_number_id)->toBe($r->wa_number_id)
    );
    expect(Message::withoutGlobalScopes()->where('remote_phone', $people[0]->phone)->where('direction', 'out')->value('wa_number_id'))->toBe($this->b->id);
});

test('no daily limit by default (the recommendation is only shown); a limit the customer turns on holds the rest until tomorrow 09:00 with a banner', function () {
    ($this->contacts)(25);
    ($this->launch)([$this->a]);
    for ($i = 0; $i < 30; $i++) {
        ($this->tick)();
    }
    expect(Message::withoutGlobalScopes()->where('direction', 'out')->count())->toBe(25) // day 1 recommends 20, but no limit is set
        ->and(NumberSafety::health($this->a->fresh())['daily_limit'])->toBeNull()->and(NumberSafety::health($this->a->fresh())['recommended_today'])->toBe(20);

    // Turning a limit on at (or below) the recommendation needs no risk tick.
    $this->actingAs($this->owner)->put('/settings/sending-safety', ['daily_limit' => 20, 'gap_min' => 8, 'gap_max' => 20, 'batch_size' => 25, 'break_min' => 3, 'break_max' => 5, 'window_start' => '09:00', 'window_end' => '20:00', 'auto_pause' => true])->assertSessionHasNoErrors();
    expect($this->workspace->fresh()->crm_settings['sending_safety'])->toBe(['daily_limit' => 20]);

    $this->travelTo(Carbon::parse('2026-12-08 07:00:00', 'UTC')); // same day, 12:30 IST: 25 already sent today
    ($this->contacts)(5, 200);
    ($this->launch)([$this->a]);
    ($this->tick)();
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    expect($c->status_reason)->toBe('daily_limit')->and(Message::withoutGlobalScopes()->where('direction', 'out')->count())->toBe(25);
    $this->actingAs($this->owner)->get("/campaigns/{$c->id}")->assertInertia(fn ($p) => $p->where('campaign.hold.reason', 'daily_limit')
        ->where('campaign.hold.resume_at', fn ($at) => Carbon::parse($at)->setTimezone('Asia/Kolkata')->format('Y-m-d H:i') === '2026-12-09 09:00'));
});

test('auto-pause: over 10% failed in the last sends pauses the number and the WHOLE campaign; Resume clears it', function () {
    ($this->contacts)(44); // 22 each; rates count once a number has sent 20
    ($this->launch)([$this->a, $this->b]);
    for ($i = 0; $i < 12; $i++) {
        ($this->tick)();
    }
    expect(Message::withoutGlobalScopes()->where('wa_number_id', $this->a->id)->count())->toBe(12);

    // Delivery reports come back failed for 3 of Shop A's sends (3/20 = 15% > 10% once 20 are sent).
    CampaignRecipient::withoutGlobalScopes()->where('wa_number_id', $this->a->id)->whereNotNull('sent_at')->limit(3)->update(['status' => 'failed', 'error' => 'failed']);
    for ($i = 0; $i < 12; $i++) {
        ($this->tick)();
        $this->travel(30)->seconds(); // also clears the 3-5 min break after every 25 messages
        if ($i % 4 === 3) {
            $this->travel(5)->minutes();
        }
    }
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    expect($this->a->fresh())->safety_paused_at->not->toBeNull()->safety_reason->toBe('failed_rate')
        ->and($c)->status->toBe('paused')->status_reason->toBe('number_safety')
        ->and($this->b->fresh()->safety_paused_at)->toBeNull()
        ->and(CampaignRecipient::withoutGlobalScopes()->where('wa_number_id', $this->b->id)->where('status', 'pending')->exists())->toBeTrue() // B's load is not taken over
        ->and(AuditLog::where('action', 'number.safety_paused')->count())->toBe(1);
    Notification::assertSentTo($this->owner, AppNotification::class, fn ($n) => $n->kind === 'campaign_paused');

    $sent = Message::withoutGlobalScopes()->count();
    ($this->tick)();
    expect(Message::withoutGlobalScopes()->count())->toBe($sent); // paused means nothing goes out

    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/resume")->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe('running')->and($this->a->fresh())->safety_paused_at->toBeNull()->safety_since->not->toBeNull();
});

test('opt-out: "Band karo!" puts the contact on the do-not-message list, skipped by every number and campaign', function () {
    $people = ($this->contacts)(2);
    $body = json_encode(['event' => 'message.incoming', 'number_id' => $this->a->id, 'data' => ['wa_message_id' => 'IN9', 'from' => $people[0]->phone, 'body' => ' Band  karo! ', 'type' => 'text']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    expect($people[0]->fresh()->opted_out_at)->not->toBeNull();

    // A campaign on the OTHER number skips them too.
    ($this->launch)([$this->b]);
    for ($i = 0; $i < 3; $i++) {
        ($this->tick)();
    }
    expect(Message::withoutGlobalScopes()->where('direction', 'out')->where('remote_phone', $people[0]->phone)->exists())->toBeFalse()
        ->and(Message::withoutGlobalScopes()->where('direction', 'out')->where('remote_phone', $people[1]->phone)->exists())->toBeTrue()
        ->and(CampaignRecipient::withoutGlobalScopes()->where('phone', $people[0]->phone)->value('error'))->toBe('opted_out');
});

test('automations: no auto-reply to a STOP, but replying to the opted-out contact\'s own new message is allowed', function () {
    $c = ($this->contacts)(1)[0];
    $c->optOut('keyword:STOP');
    $in = fn (string $body, string $id) => ($this->ws)(fn () => Message::create(['wa_number_id' => $this->a->id, 'contact_id' => $c->id, 'direction' => 'in', 'type' => 'text', 'body' => $body, 'remote_phone' => $c->phone, 'status' => 'received', 'source' => 'whatsapp', 'wa_message_id' => $id]));
    $reply = fn () => (new SendAutoReply($this->workspace->id, $this->a->id, $c->phone, ['type' => 'text', 'text' => 'Thanks!']))->handle(app(CurrentWorkspace::class), app(WhatsAppEngine::class));
    $outs = fn () => Message::withoutGlobalScopes()->where('direction', 'out')->where('remote_phone', $c->phone)->count();

    $this->travel(1)->minutes();
    $in('STOP', 'IN1');
    $reply();
    expect($outs())->toBe(0);

    $this->travel(1)->minutes();
    $in('Hi, what are your timings?', 'IN2'); // they wrote again: a reply is allowed
    $reply();
    expect($outs())->toBe(1);

    $this->travel(2)->days(); // a reply, not a new conversation: after 24 h the list applies again
    $reply();
    expect($outs())->toBe(1);
});

test('owner settings: riskier than recommended needs the risk tick, is audit-logged, and the runner follows it', function () {
    $form = ['daily_limit' => 60, 'gap_min' => 8, 'gap_max' => 20, 'batch_size' => 25, 'break_min' => 3, 'break_max' => 5, 'window_start' => '09:00', 'window_end' => '20:00', 'auto_pause' => true];
    $this->actingAs($this->owner)->put('/settings/sending-safety', $form)->assertSessionHasErrors('risk_ack');
    $this->actingAs($this->owner)->put('/settings/sending-safety', $form + ['risk_ack' => true])->assertSessionHasNoErrors();

    expect($this->workspace->fresh()->crm_settings['sending_safety'])->toBe(['daily_limit' => 60]) // only what differs from the recommendation
        ->and(AuditLog::where('action', 'workspace.sending_safety_updated')->sole()->metadata)->toMatchArray(['risk' => 'red', 'risky' => ['daily_limit']]);

    ($this->contacts)(30);
    ($this->launch)([$this->a]);
    for ($i = 0; $i < 32; $i++) {
        ($this->tick)();
        if ($i === 25) {
            $this->travel(6)->minutes(); // the break after 25
        }
    }
    expect(Message::withoutGlobalScopes()->where('direction', 'out')->count())->toBe(30); // over the 20 recommended for day 1
});
