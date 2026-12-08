<?php

use App\Enums\WorkspaceRole;
use App\Jobs\CampaignTick;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Pipeline;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\Campaigns\CampaignRunner;
use App\Support\Crm\StageAutomations;
use App\Support\Engine\Signature;
use App\Support\Messaging\Interactive;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Ticks are driven by hand in these tests (the sync queue would run them inline).
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    $this->agent->switchWorkspace($this->workspace);
    legacyAgentPermissions($this->workspace);
    $this->sent = [];
    $this->engineReply = null;
    Http::fake(function (Request $r) {
        if ($this->engineReply) {
            return $this->engineReply;
        }
        if (str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages')) {
            $this->sent[] = $r->data();

            return Http::response(['wa_message_id' => 'WA'.count($this->sent)], 202);
        }

        return Http::response([], 200);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    // These tests cover the campaign mechanics; the Safety Shield's own floors are tested in SafetyShieldTest.
    Settings::set(['safety.window_start' => '00:00', 'safety.window_end' => '00:00', 'safety.min_gap' => 1, 'safety.max_gap' => 1, 'safety.batch_size' => 0, 'safety.break_min' => 0, 'safety.break_max' => 0,
        'safety.limit_day1_3' => 10000, 'safety.limit_day4_7' => 10000, 'safety.limit_week2' => 10000, 'safety.limit_after' => 10000, 'safety.min_sample' => 50]);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'name' => 'Sales']));
    $this->tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Hi', 'type' => 'text', 'body' => 'Hi {{first_name|there}}']));
    $this->contacts = ($this->ws)(fn () => collect([
        Contact::create(['phone' => '919800000001', 'name' => 'Asha Rao']),
        Contact::create(['phone' => '919800000002', 'name' => 'Bala K']),
        Contact::create(['phone' => '919800000003', 'name' => 'Opted Out', 'opted_out_at' => now()]),
    ]));
});

function tickCampaign($test, ?Campaign $c = null): ?int
{
    $c ??= Campaign::withoutGlobalScopes()->latest('id')->first();

    return app(CurrentWorkspace::class)->runAs($test->workspace, fn () => app(CampaignRunner::class)->tick($c->fresh()));
}

function launch($test, array $over = [])
{
    return $test->actingAs($test->owner)->post('/campaigns', array_replace_recursive([
        'name' => 'Diwali blast',
        'kind' => 'bulk',
        'audience' => ['type' => 'all'],
        'template_id' => $test->tpl->id,
        'number_ids' => [$test->number->id],
        'settings' => ['min_delay' => 3, 'max_delay' => 3, 'batch_size' => 0],
        'consent' => true,
    ], $over));
}

test('quick send: opt-outs skipped, personalised, paced, recorded', function () {
    $this->actingAs($this->agent)->post('/quick-send', [
        'number_id' => $this->number->id,
        'contact_ids' => $this->contacts->pluck('id')->all(),
        'phones' => "98000 00009\nnot-a-number",
        'template_id' => $this->tpl->id,
    ])->assertRedirect();

    $c = Campaign::withoutGlobalScopes()->first();
    expect($c)->kind->toBe('quick')->status->toBe('running')->total->toBe(4)->skipped->toBe(1);
    expect(CampaignRecipient::withoutGlobalScopes()->where('status', 'skipped')->value('error'))->toBe('opted_out');

    $wait = tickCampaign($this);
    expect($this->sent)->toHaveCount(1)->and($this->sent[0])->toMatchArray(['to' => '919800000001', 'type' => 'text', 'text' => 'Hi Asha']);
    expect($wait)->toBeGreaterThanOrEqual(5);

    // The number is still in its random gap: nothing more is sent.
    tickCampaign($this);
    expect($this->sent)->toHaveCount(1);

    $this->travel(20)->seconds();
    tickCampaign($this);
    $this->travel(20)->seconds();
    tickCampaign($this);
    $this->travel(20)->seconds();
    expect(tickCampaign($this))->toBeNull();

    expect(collect($this->sent)->pluck('to')->all())->toBe(['919800000001', '919800000002', '919800000009'])
        ->and(collect($this->sent)->pluck('text')->last())->toBe('Hi there');
    $c->refresh();
    expect($c)->status->toBe('completed')->sent->toBe(3)->skipped->toBe(1);
    expect(Message::withoutGlobalScopes()->where('campaign_id', $c->id)->where('source', 'quick_send')->count())->toBe(3);
    expect(AuditLog::where('action', 'quick_send.created')->exists())->toBeTrue();
});

test('agents cannot launch campaigns; managers can; plan campaign limit applies', function () {
    $this->actingAs($this->agent)->get('/campaigns/create')->assertForbidden();
    $this->actingAs($this->agent)->post('/campaigns', [])->assertForbidden();

    launch($this)->assertRedirect();
    expect(Campaign::withoutGlobalScopes()->first())->status->toBe('running')->total->toBe(3)->skipped->toBe(1);

    $plan = Plan::create(['name' => 'Tiny', 'price' => 0, 'max_campaigns_month' => 1, 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    launch($this)->assertSessionHasErrors('name');
});

test('an opt-out after launch is honoured at send time', function () {
    launch($this);
    $this->contacts[0]->forceFill(['opted_out_at' => now()])->save();

    tickCampaign($this);
    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['to'])->toBe('919800000002');
    expect(CampaignRecipient::withoutGlobalScopes()->where('phone', '919800000001')->value('status'))->toBe('skipped');
});

test('hourly cap, send window and plan message limit hold sending back', function () {
    $this->number->forceFill(['hourly_cap' => 1])->save();
    launch($this);
    tickCampaign($this);
    $this->travel(10)->seconds();
    expect(tickCampaign($this))->toBe(300);
    expect($this->sent)->toHaveCount(1);

    // Window closed now -> waits, sends nothing.
    $this->number->forceFill(['hourly_cap' => null])->save();
    $c = Campaign::withoutGlobalScopes()->first();
    $now = now('Asia/Kolkata');
    $c->forceFill(['settings' => [...$c->settings, 'window_start' => $now->copy()->addHours(2)->format('H:00'), 'window_end' => $now->copy()->addHours(3)->format('H:00')]])->save();
    expect(tickCampaign($this))->toBeGreaterThan(60);
    expect($c->fresh()->status_reason)->toBe('outside_window');

    // Monthly plan message limit pauses the campaign.
    $c->forceFill(['settings' => [...$c->settings, 'window_start' => null, 'window_end' => null]])->save();
    $plan = Plan::create(['name' => 'Tiny', 'price' => 0, 'max_messages_month' => 1, 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    expect(tickCampaign($this))->toBeNull();
    expect($c->fresh())->status->toBe('paused')->status_reason->toBe('plan_limit');
});

test('a number not connected yet holds only its own recipients; a disconnected number pauses the whole campaign', function () {
    $second = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connecting']));
    launch($this, ['number_ids' => [$this->number->id, $second->id]]);
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();

    tickCampaign($this);
    tickCampaign($this);
    expect(Message::withoutGlobalScopes()->pluck('wa_number_id')->unique()->all())->toBe([$this->number->id])
        ->and(CampaignRecipient::withoutGlobalScopes()->where('wa_number_id', $second->id)->value('status'))->toBe('pending'); // never moved

    // Engine says not connected mid-send -> the recipient goes back to its own number's queue.
    $second->forceFill(['status' => 'connected'])->save();
    $this->engineReply = Http::response(['error' => 'not_connected'], 409);
    tickCampaign($this);
    expect(CampaignRecipient::withoutGlobalScopes()->where('wa_number_id', $second->id)->value('status'))->toBe('pending');

    $this->number->forceFill(['status' => 'disconnected'])->save();
    expect(tickCampaign($this))->toBeNull()
        ->and($c->fresh())->status->toBe('paused')->status_reason->toBe('number_disconnected');
});

test('pause, resume, cancel and retry; stale tick jobs do nothing', function () {
    launch($this);
    $c = Campaign::withoutGlobalScopes()->first();
    $oldToken = $c->tick_token;

    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/pause")->assertSessionHas('success');
    expect($c->fresh())->status->toBe('paused')->tick_token->toBeNull();
    (new CampaignTick($c->id, $oldToken))->handle(app(CampaignRunner::class), app(CurrentWorkspace::class));
    expect($this->sent)->toBeEmpty();

    $this->actingAs($this->agent)->post("/campaigns/{$c->id}/resume")->assertForbidden();
    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/resume");
    expect($c->fresh()->status)->toBe('running');
    Bus::assertDispatched(CampaignTick::class, fn ($job) => $job->token === $c->fresh()->tick_token);
    tickCampaign($this);
    expect($this->sent)->toHaveCount(1);

    $this->engineReply = Http::response(['error' => 'media_fetch_failed_404'], 422);
    $this->travel(10)->seconds();
    tickCampaign($this);
    expect($c->fresh()->failed)->toBe(1);

    $this->engineReply = null;
    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/retry")->assertSessionHas('success');
    expect($c->fresh()->failed)->toBe(0);

    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/cancel");
    expect($c->fresh()->status)->toBe('cancelled');
    expect(CampaignRecipient::withoutGlobalScopes()->whereIn('status', ['pending', 'sending'])->count())->toBe(0);
});

test('receipts and replies roll up; drips step on and stop on reply', function () {
    $followUp = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Follow up', 'type' => 'text', 'body' => 'Still interested?']));
    launch($this, ['kind' => 'drip', 'steps' => [['template_id' => $followUp->id, 'delay_minutes' => 60]]]);
    $c = Campaign::withoutGlobalScopes()->first();
    expect($c->total)->toBe(5); // 2 recipients x 2 steps + 1 skipped

    tickCampaign($this);
    $r = CampaignRecipient::withoutGlobalScopes()->where('phone', '919800000001')->first();
    expect($r)->status->toBe('waiting')->step->toBe(1);

    $event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
    $event('message.status', ['wa_message_id' => 'WA1', 'status' => 'read']);
    expect($c->fresh())->delivered->toBe(1)->read->toBe(1);

    $event('message.incoming', ['wa_message_id' => 'IN1', 'from' => '919800000001', 'body' => 'Yes please', 'type' => 'text']);
    expect($r->fresh())->status->toBe('replied')->replied_at->not->toBeNull();
    expect($c->fresh())->replied->toBe(1)->total->toBe(4);

    // Bala's follow-up goes out after the delay; Asha's does not (she replied).
    $this->travel(10)->seconds();
    tickCampaign($this);
    $this->travel(61)->minutes();
    tickCampaign($this);
    $this->travel(30)->seconds();
    tickCampaign($this);
    expect(collect($this->sent)->where('to', '919800000001'))->toHaveCount(1)
        ->and(collect($this->sent)->where('to', '919800000002')->pluck('text')->all())->toBe(['Hi Bala', 'Still interested?']);
});

test('A/B variants split the audience and report per variant', function () {
    $b = ($this->ws)(fn () => MessageTemplate::create(['name' => 'B', 'type' => 'text', 'body' => 'Hello B']));
    launch($this, ['variant_template_id' => $b->id, 'variant_split' => 50]);
    $variants = CampaignRecipient::withoutGlobalScopes()->where('status', 'pending')->pluck('variant', 'phone');
    expect($variants->unique()->diff(['A', 'B']))->toBeEmpty();

    tickCampaign($this);
    $first = CampaignRecipient::withoutGlobalScopes()->where('status', 'sent')->first();
    expect($this->sent[0]['text'])->toBe($first->variant === 'B' ? 'Hello B' : 'Hi Asha');

    $c = Campaign::withoutGlobalScopes()->first();
    $this->actingAs($this->agent)->get("/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p->component('campaigns/show')->has('perVariant')->has('perNumber', 1));
});

test('campaigns are isolated and exportable; the watchdog re-arms stalled runs', function () {
    launch($this);
    $c = Campaign::withoutGlobalScopes()->first();
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/campaigns/{$c->id}")->assertNotFound();
    $this->actingAs($other)->post("/campaigns/{$c->id}/pause")->assertNotFound();

    $csv = $this->actingAs($this->owner)->get("/campaigns/{$c->id}/export")->assertOk()->streamedContent();
    expect($csv)->toContain('+919800000003')->toContain('opted_out');
    $this->actingAs($this->agent)->get("/campaigns/{$c->id}/export")->assertForbidden();

    $c->forceFill(['last_tick_at' => now()->subMinutes(10)])->save();
    $token = $c->tick_token;
    $this->artisan('campaigns:watchdog')->assertSuccessful();
    expect($c->fresh()->tick_token)->not->toBe($token);

    foreach (['/campaigns', '/campaigns/'.$c->id, '/quick-send'] as $url) {
        $this->actingAs($this->agent)->get($url)->assertOk();
    }
    $this->actingAs($this->owner)->get('/campaigns/create')->assertOk();
    $this->actingAs($this->owner)->postJson('/campaigns/estimate', ['type' => 'all'])->assertJson(['total' => 2, 'opted_out' => 1]);
});

test('status callbacks update the recipient row and the detail page agrees with the header', function () {
    launch($this);
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    tickCampaign($this);
    $this->travel(30)->seconds();
    tickCampaign($this);

    $event = function (array $data) {
        $body = json_encode(['event' => 'message.status', 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
    $event(['wa_message_id' => 'WA1', 'status' => 'delivered']);
    $event(['wa_message_id' => 'WA1', 'status' => 'read']);
    $event(['wa_message_id' => 'WA2', 'status' => 'failed']);

    $asha = CampaignRecipient::withoutGlobalScopes()->where('phone', '919800000001')->first();
    expect($asha)->status->toBe('read')->wa_number_id->toBe($this->number->id)
        ->and($asha->sent_at)->not->toBeNull()->and($asha->delivered_at)->not->toBeNull()->and($asha->read_at)->not->toBeNull();
    expect(CampaignRecipient::withoutGlobalScopes()->where('phone', '919800000002')->first())->status->toBe('failed')->error->toBe('delivery_failed');
    expect($c->fresh())->sent->toBe(1)->delivered->toBe(1)->read->toBe(1)->failed->toBe(1)->skipped->toBe(1);

    $this->actingAs($this->owner)->get("/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('campaign.sent', 1)->where('campaign.read', 1)->where('campaign.failed', 1)
        ->where('perNumber.0.id', $this->number->id)->where('perNumber.0.sent', 1)->where('perNumber.0.delivered', 1)->where('perNumber.0.read', 1)
        ->where('recipients.data.0.status', 'read')->where('recipients.data.0.number', 'Sales')
        ->where('statusCounts.read', 1)->where('statusCounts.failed', 1));
});

test('the detail page repairs drifted counters and the backfill fixes stale recipient rows', function () {
    launch($this);
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    tickCampaign($this);
    $msg = Message::withoutGlobalScopes()->where('campaign_id', $c->id)->first();
    // Old data: receipts reached the message but never the recipient row; header counters drifted.
    $msg->forceFill(['status' => 'read', 'delivered_at' => now(), 'read_at' => now()])->save();
    CampaignRecipient::withoutGlobalScopes()->where('message_id', $msg->id)->update(['status' => 'sending', 'wa_number_id' => null, 'sent_at' => null]);
    Campaign::withoutGlobalScopes()->whereKey($c->id)->update(['sent' => 7, 'delivered' => 0, 'read' => 0]);

    (require database_path('migrations/2026_12_03_000100_backfill_campaign_recipient_receipts.php'))->up();

    expect(CampaignRecipient::withoutGlobalScopes()->where('message_id', $msg->id)->first())
        ->status->toBe('read')->wa_number_id->toBe($this->number->id)->sent_at->not->toBeNull();
    expect($c->fresh())->sent->toBe(1)->delivered->toBe(1)->read->toBe(1);

    Campaign::withoutGlobalScopes()->whereKey($c->id)->update(['sent' => 9]);
    $this->actingAs($this->owner)->get("/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('campaign.sent', 1));
});

test('interactive templates (beta): validated, normalised, sent with an automatic text fallback', function () {
    $this->actingAs($this->owner)->post('/templates', ['name' => 'Too many', 'type' => 'buttons', 'body' => 'Pick', 'payload' => ['buttons' => [['title' => 'A'], ['title' => 'B'], ['title' => 'C'], ['title' => 'D']]]])->assertSessionHasErrors('payload.buttons');
    $this->actingAs($this->owner)->post('/templates', ['name' => 'Bad link', 'type' => 'cta', 'body' => 'Visit', 'payload' => ['buttons' => [['type' => 'url', 'title' => 'Go', 'url' => 'javascript:alert(1)']]]])->assertSessionHasErrors('payload.buttons.0.url');
    $rows = collect(range(1, 11))->map(fn ($i) => ['title' => "Row $i"])->all();
    $this->actingAs($this->owner)->post('/templates', ['name' => 'Long', 'type' => 'list', 'body' => 'Menu', 'payload' => ['button_text' => 'View', 'sections' => [['title' => 'A', 'rows' => array_slice($rows, 0, 6)], ['title' => 'B', 'rows' => array_slice($rows, 6)]]]])->assertSessionHasErrors('payload.sections');

    $this->actingAs($this->owner)->post('/templates', ['name' => 'Confirm', 'type' => 'buttons', 'body' => 'Hi {{first_name}}, confirm your order?', 'payload' => ['footer' => 'Patel Sweets', 'buttons' => [['title' => 'Yes'], ['title' => 'No']]]])->assertSessionHasNoErrors();
    $tpl = MessageTemplate::withoutGlobalScopes()->firstWhere('name', 'Confirm');
    expect($tpl->payload)->toBe(['footer' => 'Patel Sweets', 'buttons' => [['id' => '1', 'title' => 'Yes'], ['id' => '2', 'title' => 'No']]]);

    $this->actingAs($this->owner)->post('/templates', ['name' => 'Visit', 'type' => 'cta', 'body' => 'Order online or call us', 'payload' => ['buttons' => [['type' => 'url', 'title' => 'Order', 'url' => 'https://patelsweets.in'], ['type' => 'call', 'title' => 'Call', 'phone' => '+91 98765 43210']]]])->assertSessionHasNoErrors();
    expect(Interactive::fallback('cta', 'Order online or call us', MessageTemplate::withoutGlobalScopes()->firstWhere('name', 'Visit')->payload))
        ->toBe("Order online or call us\n\n🔗 Order: https://patelsweets.in\n📞 Call: +919876543210");

    $this->actingAs($this->owner)->post('/templates', ['name' => 'Menu', 'type' => 'list', 'body' => 'Our sweets', 'payload' => ['button_text' => 'View', 'sections' => [['title' => 'Bestsellers', 'rows' => [['title' => 'Kaju katli', 'description' => '₹900/kg'], ['title' => 'Rasgulla']]]]]])->assertSessionHasNoErrors();
    expect(Interactive::fallback('list', 'Our sweets', MessageTemplate::withoutGlobalScopes()->firstWhere('name', 'Menu')->payload))
        ->toBe("Our sweets\n\n*Bestsellers*\n1. Kaju katli – ₹900/kg\n2. Rasgulla\n\nReply with the number of your choice.");

    // Sending: the engine gets the interactive message AND its fallback; the message row shows the fallback.
    $this->actingAs($this->owner)->post('/quick-send', ['number_id' => $this->number->id, 'contact_ids' => [$this->contacts[0]->id], 'template_id' => $tpl->id])->assertRedirect();
    tickCampaign($this);
    expect($this->sent[0])->toMatchArray(['to' => '919800000001', 'type' => 'interactive'])
        ->and($this->sent[0]['interactive'])->toMatchArray(['kind' => 'buttons', 'body' => 'Hi Asha, confirm your order?', 'footer' => 'Patel Sweets'])
        ->and($this->sent[0]['fallback'])->toBe("Hi Asha, confirm your order?\n\n1. Yes\n2. No\n\nReply with the number of your choice.\n_Patel Sweets_");
    expect(Message::withoutGlobalScopes()->latest('id')->first()->body)->toStartWith('Hi Asha, confirm your order?');
});

test('a number with sending paused is skipped; the campaign uses the other number or waits', function () {
    $second = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'name' => 'Backup']));
    $this->number->forceFill(['sending_paused_at' => now()])->save();
    launch($this, ['number_ids' => [$this->number->id, $second->id]])->assertRedirect();

    tickCampaign($this);
    expect($this->sent)->toHaveCount(1);
    expect(Message::withoutGlobalScopes()->where('direction', 'out')->pluck('wa_number_id')->unique()->all())->toBe([$second->id]);

    $second->forceFill(['sending_paused_at' => now()])->save();
    $this->travel(20)->seconds();
    expect(tickCampaign($this))->toBe(60);
    expect(Campaign::withoutGlobalScopes()->latest('id')->first()->status_reason)->toBe('waiting_for_number');
    expect($this->sent)->toHaveCount(1);
});

test('written campaigns fill campaign-level {{coupon_code}} / {{offer_end_date}}; unknown variables are refused', function () {
    launch($this, ['template_id' => null, 'text' => 'Hi {{frist_name}}'])->assertSessionHasErrors('text');
    launch($this, ['template_id' => null, 'text' => 'Hi {{first_name}}, use {{coupon_code}} by {{offer_end_date}}', 'settings' => ['coupon_code' => 'DIWALI20', 'offer_end_date' => '2026-12-15']])->assertRedirect();

    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    expect($c->template_id)->toBeNull()->and($c->content['text'])->toContain('{{coupon_code}}')->and($c->settings['coupon_code'])->toBe('DIWALI20');
    tickCampaign($this);
    expect($this->sent[0]['text'])->toBe('Hi Asha, use DIWALI20 by 15 Dec 2026');
});

test('drip follow-ups can be written messages', function () {
    launch($this, ['kind' => 'drip', 'steps' => [['text' => 'Still interested, {{first_name|there}}?', 'delay_minutes' => 60], ['template_id' => $this->tpl->id, 'delay_minutes' => 120]]])->assertRedirect();
    $steps = CampaignStep::orderBy('position')->get();
    expect($steps[0]->template_id)->toBeNull()->and($steps[0]->text)->toBe('Still interested, {{first_name|there}}?')
        ->and($steps[1]->template_id)->toBe($this->tpl->id)->and($steps[1]->text)->toBeNull();
    launch($this, ['kind' => 'drip', 'steps' => [['text' => 'Hi {{nope}}', 'delay_minutes' => 60]]])->assertSessionHasErrors('steps.0.text');
});

test('quick send refuses unknown variables before sending', function () {
    $this->actingAs($this->agent)->post('/quick-send', ['number_id' => $this->number->id, 'contact_ids' => [$this->contacts[0]->id], 'text' => 'Hi {{firstname}}'])->assertSessionHasErrors('text');
    expect(Campaign::withoutGlobalScopes()->count())->toBe(0)->and($this->sent)->toBe([]);
});

test('pipeline stage "send WhatsApp message" fills deal variables', function () {
    $deal = ($this->ws)(function () {
        $p = Pipeline::create(['name' => 'Sales']);
        $st = $p->stages()->create(['name' => 'Quoted', 'sort' => 1, 'workspace_id' => $this->workspace->id]);

        return Deal::create(['pipeline_id' => $p->id, 'stage_id' => $st->id, 'contact_id' => $this->contacts[0]->id, 'title' => 'Wedding order', 'value' => 12500, 'currency' => 'INR', 'status' => 'open']);
    });
    $result = ($this->ws)(fn () => StageAutomations::sendMessage($deal, 'Hi {{first_name}}, {{deal_title}} is {{deal_value}}', $this->number->id));
    expect($result)->toBe('sent message')->and($this->sent[0]['text'])->toBe('Hi Asha, Wedding order is ₹12,500');
});

test('pasted numbers launch: saved as contacts, opted-out / not-on-WhatsApp skipped, breakdown explains the rest', function () {
    ($this->ws)(fn () => Contact::create(['phone' => '919800000014', 'on_whatsapp' => false]));
    $phones = "9800000011\n9800000012\n9800000003\n9800000014"; // 2 new, 1 opted out (fixture), 1 not on WhatsApp

    $b = $this->actingAs($this->owner)->postJson('/campaigns/estimate', ['type' => 'paste', 'phones' => $phones, 'number_ids' => [$this->number->id]])->assertOk();
    expect($b->json())->toMatchArray(['selected' => 4, 'opted_out' => 1, 'not_on_whatsapp' => 1, 'will_receive' => 2, 'total' => 2])
        ->and($b->json('lists.not_on_whatsapp.0.phone'))->toBe('919800000014');

    launch($this, ['audience' => ['type' => 'paste', 'phones' => $phones]])->assertSessionHasNoErrors()->assertRedirect();
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    expect($c->recipients()->where('status', 'pending')->count())->toBe(2)
        ->and($c->recipients()->where('status', 'skipped')->pluck('error')->sort()->values()->all())->toBe(['not_on_whatsapp', 'opted_out'])
        ->and(($this->ws)(fn () => Contact::where('phone', '919800000011')->value('source')))->toBe('campaign paste');

    launch($this, ['audience' => ['type' => 'paste', 'phones' => "9800000003\n9800000014"]])
        ->assertSessionHasErrors(['audience' => 'Nobody to message: 2 selected · 1 opted out · 1 not on WhatsApp · 0 will receive.']);
});
