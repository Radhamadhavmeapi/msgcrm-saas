<?php

use App\Enums\WorkspaceRole;
use App\Jobs\CampaignTick;
use App\Jobs\SendFlowWebhook;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\KeywordRule;
use App\Models\LifecycleStage;
use App\Models\NumberAutomation;
use App\Models\Tag;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Flows\SafeHttp;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->workspace->forceFill(['business' => ['name' => 'Radha Sweets']])->save();
    $this->agent = User::factory()->create(['name' => 'Asha Agent']);
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->sent = [];
    Http::fake(function (Request $r) {
        if (str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/messages')) {
            $this->sent[] = $r->data();
        }

        return Http::response(['wa_message_id' => 'OUT'.count($this->sent), 'ok' => true], 200);
    });
    SafeHttp::fakeResolver(fn () => ['93.184.216.34']);
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919152300000']));
    $this->in = function (string $body, string $from = '919811122233') {
        $payload = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => uniqid('IN'), 'from' => $from, 'push_name' => 'Ravi Kumar', 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    };
    $this->rule = fn (array $data) => $this->actingAs($this->owner)->post('/automation/rules', [
        'name' => 'Rule', 'trigger' => 'keyword', 'match_type' => 'contains', 'keywords' => ['price'], 'cooldown_minutes' => 0, 'stop_processing' => true, 'is_active' => true, ...$data,
    ]);
});

afterEach(fn () => SafeHttp::fakeResolver(null));

test('several THEN actions run in order with variables; IF conditions gate the rule', function () {
    [$vip, $hot] = ($this->ws)(fn () => [Tag::create(['name' => 'VIP', 'color' => '#f00']), Tag::create(['name' => 'Hot lead', 'color' => '#0f0'])]);
    $stage = ($this->ws)(fn () => LifecycleStage::create(['name' => 'Prospect', 'color' => '#00f', 'sort' => 1]));

    ($this->rule)([
        'conditions' => [['type' => 'not_tag', 'ids' => [$vip->id]]],
        'steps' => [
            ['type' => 'reply_text', 'text' => '{{greeting}} {{first_name|there}}, prices from {{business_name}}'],
            ['type' => 'add_tag', 'tag_ids' => [$hot->id]],
            ['type' => 'move_stage', 'stage_id' => $stage->id],
            ['type' => 'assign_agent', 'user_id' => $this->agent->id],
            ['type' => 'notify_me'],
            ['type' => 'webhook', 'url' => 'https://hooks.example.com/x'],
        ],
    ])->assertSessionHasNoErrors();

    Queue::fake([SendFlowWebhook::class]);
    ($this->in)('price?');
    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['text'])->toMatch('/^Good (morning|afternoon|evening) Ravi, prices from Radha Sweets$/');
    $contact = Contact::withoutGlobalScopes()->first();
    expect(($this->ws)(fn () => $contact->tags()->pluck('name')->all()))->toBe(['Hot lead'])
        ->and($contact->fresh()->lifecycle_stage_id)->toBe($stage->id)
        ->and(Conversation::withoutGlobalScopes()->first()->assigned_to)->toBe($this->agent->id)
        ->and($this->owner->notifications()->where('data->kind', 'automation')->count())->toBe(1);
    Queue::assertPushed(SendFlowWebhook::class, fn ($j) => $j->url === 'https://hooks.example.com/x' && $j->data['message'] === 'price?');

    // VIP contacts are excluded by the IF.
    ($this->ws)(fn () => $contact->tags()->attach($vip->id));
    ($this->in)('price again');
    expect($this->sent)->toHaveCount(1);

    $rule = KeywordRule::withoutGlobalScopes()->first();
    expect($rule->firedLast7Days())->toBe(1)->and($rule->last_hit_at)->not->toBeNull();
});

test('first-message and any-message triggers, business-hours condition, reply only once every', function () {
    ($this->rule)(['name' => 'Welcome', 'trigger' => 'first_message', 'stop_processing' => false, 'steps' => [['type' => 'reply_text', 'text' => 'Welcome!']]])->assertSessionHasNoErrors();
    ($this->ws)(fn () => NumberAutomation::for($this->number)->fill(['settings' => ['timezone' => 'UTC', 'hours' => array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], null)]])->save());
    ($this->rule)(['name' => 'Closed', 'trigger' => 'any_message', 'conditions' => [['type' => 'hours', 'value' => 'closed']], 'cooldown_minutes' => 360, 'steps' => [['type' => 'reply_text', 'text' => 'We are closed']]])->assertSessionHasNoErrors();

    ($this->in)('hello');
    ($this->in)('anyone?');
    expect(collect($this->sent)->pluck('text')->all())->toBe(['Welcome!', 'We are closed']); // closed reply once (6 h)
});

test('rules run in list order; "don\'t run other rules" stops the rest; reorder and duplicate', function () {
    ($this->rule)(['name' => 'A', 'stop_processing' => false, 'steps' => [['type' => 'reply_text', 'text' => 'A']]]);
    ($this->rule)(['name' => 'B', 'stop_processing' => true, 'steps' => [['type' => 'reply_text', 'text' => 'B']]]);
    ($this->rule)(['name' => 'C', 'steps' => [['type' => 'reply_text', 'text' => 'C']]]);
    [$a, $b, $c] = KeywordRule::withoutGlobalScopes()->orderBy('id')->get()->all();

    ($this->in)('price');
    expect(collect($this->sent)->pluck('text')->all())->toBe(['A', 'B']); // new rules go to the bottom; B stops C

    $this->actingAs($this->agent)->post('/automation/rules/reorder', ['ids' => [$c->id, $a->id, $b->id]])->assertForbidden();
    $this->actingAs($this->owner)->post('/automation/rules/reorder', ['ids' => [$c->id, $a->id, $b->id]])->assertRedirect();
    $this->sent = [];
    ($this->in)('price', '919800000001');
    expect(collect($this->sent)->pluck('text')->all())->toBe(['C']);

    $this->actingAs($this->owner)->post("/automation/rules/{$a->id}/duplicate")->assertRedirect();
    $copy = KeywordRule::withoutGlobalScopes()->latest('id')->first();
    expect($copy->name)->toBe('A (copy)')->and($copy->is_active)->toBeFalse()->and($copy->hits)->toBe(0)
        ->and($copy->priority)->toBeLessThan($a->fresh()->priority)->and($copy->priority)->toBeGreaterThan($b->fresh()->priority)
        ->and(AuditLog::where('action', 'automation.rules_reordered')->exists())->toBeTrue();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->post("/automation/rules/{$a->id}/duplicate")->assertNotFound();
});

test('validation: actions needed, unknown variables refused, workspace-owned records only', function () {
    ($this->rule)(['steps' => []])->assertSessionHasErrors('steps');
    ($this->rule)(['steps' => [['type' => 'reply_text', 'text' => 'Hi {{frist_name}}']]])->assertSessionHasErrors('steps.0.text');
    ($this->rule)(['keywords' => [], 'steps' => [['type' => 'opt_out']]])->assertSessionHasErrors('keywords');
    ($this->rule)(['steps' => [['type' => 'webhook', 'url' => 'http://127.0.0.1/hook']]])->assertSessionHasErrors('steps.0');

    $foreignTag = app(CurrentWorkspace::class)->runAs(User::factory()->withWorkspace('X')->create()->fresh()->currentWorkspace, fn () => Tag::create(['name' => 'Theirs', 'color' => '#000']));
    ($this->rule)(['steps' => [['type' => 'add_tag', 'tag_ids' => [$foreignTag->id]]]])->assertSessionHasErrors('steps.0');
    ($this->rule)(['steps' => [['type' => 'assign_agent', 'user_id' => User::factory()->create()->id]]])->assertSessionHasErrors('steps.0');
    expect(KeywordRule::withoutGlobalScopes()->count())->toBe(0);
});

test('"Test it" shows the rule that fires and the rendered reply without sending', function () {
    $contact = ($this->ws)(fn () => Contact::create(['phone' => '919811122233', 'name' => 'Priya Sharma']));
    ($this->rule)(['name' => 'Price', 'cooldown_minutes' => 60, 'steps' => [['type' => 'reply_text', 'text' => 'Hi {{first_name|there}} from {{business_name}}'], ['type' => 'add_tag', 'tag_ids' => [($this->ws)(fn () => Tag::create(['name' => 'Lead', 'color' => '#f00']))->id]]]]);

    $r = $this->actingAs($this->agent)->postJson('/automation/test', ['message' => 'PRICE?', 'contact_id' => $contact->id])->assertOk();
    expect($r->json('rules.0.name'))->toBe('Price')
        ->and($r->json('rules.0.actions.0.text'))->toBe('Hi Priya from Radha Sweets')
        ->and($r->json('rules.0.actions.1.label'))->toBe('Lead')
        ->and($this->sent)->toBe([])
        ->and(KeywordRule::withoutGlobalScopes()->first()->hits)->toBe(0)
        ->and(($this->ws)(fn () => $contact->tags()->count()))->toBe(0);

    $this->actingAs($this->agent)->postJson('/automation/test', ['message' => 'hello'])->assertOk()->assertJsonPath('rules', [])->assertJsonPath('note', 'Nothing would reply to this message.');

    // After a real reply, the test shows the "reply only once every" skip.
    ($this->in)('price');
    $this->actingAs($this->agent)->postJson('/automation/test', ['message' => 'price', 'contact_id' => $contact->id])->assertOk()->assertJsonPath('rules.0.actions.0.skipped', fn ($v) => str_contains($v, 'already replied'));

    ($this->ws)(fn () => $contact->optOut('test'));
    $this->actingAs($this->agent)->postJson('/automation/test', ['message' => 'price', 'contact_id' => $contact->id])->assertOk()->assertJsonPath('rules', []);
});

test('"chat resolved" rules ask for a review; only after a real conversation', function () {
    ($this->rule)(['name' => 'Review', 'trigger' => 'resolved', 'steps' => [['type' => 'reply_text', 'text' => 'Thanks {{first_name}}! Please review {{business_name}}']]])->assertSessionHasNoErrors();
    ($this->in)('hello');
    $c = Conversation::withoutGlobalScopes()->first();
    $this->sent = [];

    $this->actingAs($this->owner)->patch("/live-chat/{$c->id}", ['status' => 'resolved'])->assertSessionHasNoErrors();
    expect(collect($this->sent)->pluck('text')->all())->toBe(['Thanks Ravi! Please review Radha Sweets']);
});

test('rules saved before the builder are read as steps and keep working', function () {
    $id = DB::table('keyword_rules')->insertGetId(['workspace_id' => $this->workspace->id, 'name' => 'Legacy', 'match_type' => 'contains', 'keywords' => json_encode(['menu']), 'reply_type' => 'text', 'reply_text' => 'Our menu', 'actions' => json_encode(['assign_to' => $this->agent->id]), 'priority' => 0, 'cooldown_minutes' => 0, 'stop_processing' => 1, 'is_active' => 1, 'hits' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $rule = KeywordRule::withoutGlobalScopes()->find($id);
    expect($rule->actionSteps())->toBe([['type' => 'reply_text', 'text' => 'Our menu'], ['type' => 'assign_agent', 'user_id' => $this->agent->id]]);

    ($this->in)('menu please');
    expect($this->sent[0]['text'])->toBe('Our menu');

    $page = $this->actingAs($this->agent)->get('/automation/keywords')->assertOk();
    $page->assertInertia(fn ($p) => $p->where('rules.0.steps.0.type', 'reply_text')->where('rules.0.fired_7d', 1)->where('rules.0.trigger', 'keyword'));
});
