<?php

use App\Enums\WorkspaceRole;
use App\Jobs\CampaignTick;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\CustomField;
use App\Models\KeywordRule;
use App\Models\NumberAutomation;
use App\Models\ScheduledMessage;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->sent = [];
    $this->engine = [];
    Http::fake(function (Request $r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        $this->engine[] = $path;
        if (str_ends_with($path, '/messages')) {
            $this->sent[] = $r->data();
        }

        return Http::response(['wa_message_id' => 'OUT'.count($this->engine), 'ok' => true], 200);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->in = function (string $body, string $from = '919811122233', ?string $id = null) {
        $payload = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => $id ?? uniqid('IN'), 'from' => $from, 'push_name' => 'Ravi', 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    };
});

test('keyword rules reply, tag, set stage and assign; priority, cooldown and stop', function () {
    $tag = ($this->ws)(fn () => Tag::create(['name' => 'Lead', 'color' => '#ff0000']));
    $this->actingAs($this->agent)->post('/automation/rules', [])->assertForbidden();
    $this->actingAs($this->owner)->post('/automation/rules', [
        'name' => 'Price', 'match_type' => 'contains', 'keywords' => ['price', 'rate'], 'reply_type' => 'text', 'reply_text' => 'Hi {{first_name|there}}, prices: ...',
        'actions' => ['tag_ids' => [$tag->id], 'assign_to' => $this->agent->id], 'priority' => 5, 'cooldown_minutes' => 60, 'stop_processing' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/automation/rules', ['name' => 'Bad', 'match_type' => 'regex', 'keywords' => ['(unclosed'], 'reply_type' => 'none'])->assertSessionHasErrors('keywords.0');

    ($this->in)('What is the PRICE of kaju katli?');
    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toBe('Hi Ravi, prices: ...');
    $contact = Contact::withoutGlobalScopes()->first();
    expect(($this->ws)(fn () => $contact->tags()->pluck('name')->all()))->toBe(['Lead'])
        ->and(Conversation::withoutGlobalScopes()->first()->assigned_to)->toBe($this->agent->id)
        ->and(KeywordRule::withoutGlobalScopes()->first()->hits)->toBe(1);

    ($this->in)('rate please');
    expect($this->sent)->toHaveCount(1); // cooldown
});

test('regex rules are safe and only fire on chosen numbers', function () {
    ($this->ws)(fn () => KeywordRule::create(['name' => 'Order', 'match_type' => 'regex', 'keywords' => ['^order\s*#?\d+'], 'reply_type' => 'text', 'reply_text' => 'Checking your order', 'number_ids' => [$this->number->id + 99]]));
    ($this->in)('order #123');
    expect($this->sent)->toBeEmpty();

    KeywordRule::withoutGlobalScopes()->update(['number_ids' => null]);
    ($this->in)('Order 456', '919811100000');
    expect($this->sent)->toHaveCount(1);
    expect(KeywordRule::safeRegex('(a+)+$', str_repeat('a', 5000).'b'))->toBeFalse();
});

test('welcome on first message, away outside hours (cooldown), holiday mode', function () {
    $this->actingAs($this->owner)->put("/automation/numbers/{$this->number->id}", [
        ...NumberAutomation::DEFAULTS, 'welcome_enabled' => true, 'away_enabled' => true, 'timezone' => 'UTC',
        'hours' => ['mon' => null, 'tue' => null, 'wed' => null, 'thu' => null, 'fri' => null, 'sat' => null, 'sun' => null],
    ])->assertSessionHasNoErrors();

    ($this->in)('Hello');
    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toContain('Thanks for messaging us');

    ($this->in)('Anyone there?');
    ($this->in)('Hello??');
    expect($this->sent)->toHaveCount(2)->and($this->sent[1]['text'])->toContain('closed'); // away once (cooldown)

    $auto = NumberAutomation::withoutGlobalScopes()->first();
    $auto->update(['settings' => [...$auto->settings, 'holiday_enabled' => true, 'holiday_until' => now()->addDay()->toDateString()]]);
    ($this->in)('hi', '919800000077');
    ($this->in)('hi again', '919800000077');
    expect(collect($this->sent)->where('to', '919800000077')->pluck('text')->last())->toContain('holiday');

    expect($auto->isOpen(CarbonImmutable::parse('2026-12-07 10:00', 'UTC')))->toBeFalse();
});

test('STOP opts out (no auto replies after), START opts back in', function () {
    ($this->ws)(fn () => KeywordRule::create(['name' => 'Any', 'match_type' => 'contains', 'keywords' => ['hi'], 'reply_type' => 'text', 'reply_text' => 'Hello!']));
    ($this->in)('STOP');
    ($this->in)('hi');
    expect($this->sent)->toBeEmpty();

    ($this->in)('start');
    expect(Contact::withoutGlobalScopes()->first()->opted_out_at)->toBeNull();
    ($this->in)('hi');
    expect($this->sent)->toHaveCount(1);
});

test('missed calls are rejected and answered once', function () {
    $auto = ($this->ws)(fn () => NumberAutomation::create(['wa_number_id' => $this->number->id, 'settings' => ['missed_call_enabled' => true, 'missed_call_reject' => true]]));
    $call = function (string $id) {
        $payload = json_encode(['event' => 'call.incoming', 'number_id' => $this->number->id, 'data' => ['call_id' => $id, 'from' => '919811122233', 'from_jid' => '919811122233@s.whatsapp.net']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    };
    $call('C1');
    $call('C2');
    expect(collect($this->engine)->filter(fn ($p) => str_ends_with($p, '/reject-call')))->toHaveCount(2)
        ->and($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toContain('missed your call');
});

test('scheduled and recurring messages compute their next run and launch campaigns', function () {
    $c1 = ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha']));
    $seg = ($this->ws)(fn () => Segment::create(['name' => 'All', 'type' => 'static']));
    $seg->contacts()->attach($c1->id);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00', 'Asia/Kolkata')); // a Monday
    $this->actingAs($this->owner)->post('/automation/scheduled', [
        'name' => 'Monday offers', 'audience' => ['type' => 'segment', 'segment_id' => $seg->id], 'text' => 'Hi {{first_name}}, offers!',
        'recurrence' => 'weekly', 'weekday' => 1, 'time' => '10:00', 'start_date' => '2026-12-01', 'timezone' => 'Asia/Kolkata',
    ])->assertSessionHasNoErrors();
    $s = ScheduledMessage::withoutGlobalScopes()->first();
    expect($s->next_run_at->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'))->toBe('2026-12-07 10:00');

    $this->artisan('automation:run');
    expect(Campaign::withoutGlobalScopes()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:01', 'Asia/Kolkata'));
    $this->artisan('automation:run');
    $camp = Campaign::withoutGlobalScopes()->first();
    expect($camp)->kind->toBe('auto')->status->toBe('running')->total->toBe(1);
    expect($s->fresh()->next_run_at->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'))->toBe('2026-12-14 10:00')->and($s->fresh()->runs)->toBe(1);

    $once = new ScheduledMessage(['recurrence' => 'once', 'time' => '08:00', 'start_date' => '2026-12-07', 'timezone' => 'Asia/Kolkata']);
    expect($once->computeNext())->toBeNull(); // already past
});

test('birthday greetings go out once a day to matching contacts', function () {
    ($this->ws)(fn () => CustomField::create(['key' => 'birthday', 'label' => 'Birthday', 'type' => 'date']));
    ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha', 'custom_fields' => ['birthday' => '1990-12-07']]));
    ($this->ws)(fn () => Contact::create(['phone' => '919800000002', 'name' => 'Bala', 'custom_fields' => ['birthday' => '1991-03-02']]));
    ($this->ws)(fn () => Contact::create(['phone' => '919800000003', 'name' => 'Out', 'custom_fields' => ['birthday' => '1985-12-07'], 'opted_out_at' => now()]));

    $this->actingAs($this->owner)->post('/automation/greetings', ['name' => 'Birthdays', 'field_key' => 'birthday', 'text' => 'Happy birthday {{first_name}}!', 'time' => '10:00', 'timezone' => 'Asia/Kolkata', 'is_active' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/automation/greetings', ['name' => 'X', 'field_key' => 'nope', 'text' => 'x', 'time' => '10:00', 'timezone' => 'Asia/Kolkata'])->assertSessionHasErrors('field_key');

    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:05', 'Asia/Kolkata'));
    $this->artisan('automation:run');
    $this->artisan('automation:run');
    expect(Campaign::withoutGlobalScopes()->count())->toBe(1)
        ->and(CampaignRecipient::withoutGlobalScopes()->pluck('phone')->all())->toBe(['919800000001']);
});

test('automation pages render; other workspaces cannot edit', function () {
    foreach (['/automation', '/automation/keywords', '/automation/welcome', '/automation/schedules', '/automation/flows', '/automation/recipes'] as $url) {
        $this->actingAs($this->agent)->get($url)->assertOk();
    }
    // Old tab names still work.
    $this->actingAs($this->agent)->get('/automation/replies')->assertRedirect('/automation/welcome');
    $this->actingAs($this->agent)->get('/automation/greetings')->assertRedirect('/automation/schedules');
    $rule = ($this->ws)(fn () => KeywordRule::create(['name' => 'R', 'match_type' => 'exact', 'keywords' => ['x'], 'reply_type' => 'none']));
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->delete("/automation/rules/{$rule->id}")->assertNotFound();
    $this->actingAs($other)->put("/automation/numbers/{$this->number->id}", ['timezone' => 'UTC'])->assertNotFound();
});
