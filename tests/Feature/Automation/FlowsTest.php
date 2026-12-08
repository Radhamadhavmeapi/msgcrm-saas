<?php

use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Flows\FlowTemplates;
use App\Support\Flows\FlowValidator;
use App\Support\Flows\SafeHttp;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->sent = [];
    $this->external = [];
    Http::fake(function (Request $r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        if (str_contains($r->url(), 'engine.test')) {
            str_ends_with($path, '/messages') && $this->sent[] = $r->data()['text'] ?? $r->data()['fallback'] ?? $r->data()['type'];

            return Http::response(['wa_message_id' => uniqid('W'), 'ok' => true]);
        }
        $this->external[] = $r->url();

        return Http::response(['status' => 'Shipped']);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    $this->in = function (string $body, string $from = '919811122233') {
        $payload = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => ['wa_message_id' => uniqid('IN'), 'from' => $from, 'push_name' => 'Ravi', 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    };
    $this->publish = function (string $template) {
        $this->actingAs($this->owner)->post('/flows', ['name' => 'Bot', 'template' => $template])->assertRedirect();
        $flow = Flow::withoutGlobalScopes()->latest('id')->first();
        $this->actingAs($this->owner)->post("/flows/{$flow->id}/publish")->assertSessionHasNoErrors();

        return $flow->fresh();
    };
});

test('lead capture: questions with validation save to the contact, then hand over', function () {
    $flow = ($this->publish)('lead');
    expect($flow)->status->toBe('active')->version->toBe(1);

    ($this->in)('I want info please');
    expect($this->sent)->toHaveCount(2)->and($this->sent[1])->toBe('What is your name?');

    ($this->in)('Asha Rao');
    ($this->in)('not-an-email');
    expect(end($this->sent))->toBe('Please send a valid email, e.g. name@example.com');
    ($this->in)('asha@example.com');
    ($this->in)('Diwali hampers');

    $contact = Contact::withoutGlobalScopes()->first();
    expect($contact)->name->toBe('Asha Rao')->email->toBe('asha@example.com');
    expect(FlowSession::withoutGlobalScopes()->first())->status->toBe('handoff')->state->vars->need->toBe('Diwali hampers');
    expect($flow->fresh())->entries->toBe(1)->handoffs->toBe(1);
    expect(DB::table('flow_node_hits')->where('flow_id', $flow->id)->where('node_id', 'q_email')->value('hits'))->toBe(1);
});

test('faq menu: number or text picks a branch; invalid twice falls back; escape keyword hands over', function () {
    ($this->publish)('faq');
    ($this->in)('menu');
    expect(end($this->sent))->toContain("1. Opening hours\n2. Where are you?");

    ($this->in)('1');
    expect(array_slice($this->sent, -2))->toBe(['We are open Monday to Saturday, 9 am to 8 pm. 🕘', 'Anything else? Type *menu* to see the options again.']);

    ($this->in)('menu', '919800000001');
    ($this->in)('delivery', '919800000001');
    expect(collect($this->sent)->contains('We deliver across the city within 24 hours. 🚚'))->toBeTrue();

    ($this->in)('help', '919800000002');
    ($this->in)('agent', '919800000002');
    expect(FlowSession::withoutGlobalScopes()->where('phone', '919800000002')->value('status'))->toBe('handoff')
        ->and(Conversation::withoutGlobalScopes()->where('phone', '919800000002')->value('status'))->toBe('open');
});

test('http node saves response fields; private addresses are refused', function () {
    ($this->publish)('order');
    ($this->in)('track my order');
    ($this->in)('A123');
    expect($this->external)->toBe(['https://example.com/api/orders/A123'])
        ->and(end($this->sent))->toBe('Order A123 is: *Shipped*. 📦');

    expect(SafeHttp::allowed('http://127.0.0.1/admin'))->toBeFalse()
        ->and(SafeHttp::allowed('http://169.254.169.254/latest'))->toBeFalse()
        ->and(SafeHttp::allowed('http://10.0.0.5/'))->toBeFalse()
        ->and(SafeHttp::allowed('file:///etc/passwd'))->toBeFalse()
        ->and(SafeHttp::allowed('https://8.8.8.8/'))->toBeTrue();
});

test('test mode simulates without sending; publishing validates the graph', function () {
    $this->actingAs($this->owner)->post('/flows', ['name' => 'Bot', 'template' => 'faq']);
    $flow = Flow::withoutGlobalScopes()->first();

    $r = $this->actingAs($this->agent)->postJson("/flows/{$flow->id}/simulate", ['action' => 'start'])->assertOk()->json();
    expect($r['state']['wait'])->toBe('menu')->and($r['out'][0]['text'])->toContain('How can we help?');
    $r2 = $this->actingAs($this->agent)->postJson("/flows/{$flow->id}/simulate", ['action' => 'input', 'state' => $r['state'], 'input' => '4'])->assertOk()->json();
    expect($r2['state']['done'])->toBe('handoff');
    expect($this->sent)->toBeEmpty();

    $this->actingAs($this->owner)->patchJson("/flows/{$flow->id}", ['graph' => ['nodes' => [['id' => 'start', 'type' => 'start', 'position' => ['x' => 0, 'y' => 0], 'data' => []], ['id' => 'm', 'type' => 'menu', 'position' => ['x' => 0, 'y' => 100], 'data' => ['text' => 'Q', 'options' => [['id' => 'a', 'label' => 'A']]]]], 'edges' => []]])->assertOk();
    $this->actingAs($this->owner)->post("/flows/{$flow->id}/publish")->assertSessionHasErrors('publish');
    $this->actingAs($this->agent)->patchJson("/flows/{$flow->id}", ['name' => 'x'])->assertForbidden();
});

test('first-message trigger, timeouts and jump between flows', function () {
    $this->actingAs($this->owner)->post('/flows', ['name' => 'Welcome', 'template' => null]);
    $welcome = Flow::withoutGlobalScopes()->first();
    $faq = ($this->publish)('faq');
    $this->actingAs($this->owner)->patchJson("/flows/{$welcome->id}", [
        'trigger' => ['type' => 'first_message'],
        'graph' => ['nodes' => [
            ['id' => 'start', 'type' => 'start', 'position' => ['x' => 0, 'y' => 0], 'data' => []],
            ['id' => 'hi', 'type' => 'message', 'position' => ['x' => 0, 'y' => 100], 'data' => ['text' => 'Welcome {{first_name|friend}}!']],
            ['id' => 'go', 'type' => 'jump', 'position' => ['x' => 0, 'y' => 200], 'data' => ['flow_id' => $faq->id]],
        ], 'edges' => [['id' => 'e1', 'source' => 'start', 'sourceHandle' => 'next', 'target' => 'hi'], ['id' => 'e2', 'source' => 'hi', 'sourceHandle' => 'next', 'target' => 'go']]],
    ])->assertOk();
    $this->actingAs($this->owner)->post("/flows/{$welcome->id}/publish")->assertSessionHasNoErrors();

    ($this->in)('yo');
    expect($this->sent[0])->toBe('Welcome Ravi!')->and($this->sent[1])->toContain('How can we help?');
    expect(FlowSession::withoutGlobalScopes()->where('status', 'active')->first()->flow_id)->toBe($faq->id);

    $this->travel(2)->hours();
    $this->artisan('flows:expire');
    expect(FlowSession::withoutGlobalScopes()->where('flow_id', $faq->id)->value('status'))->toBe('timeout');
});

test('webhook trigger starts a flow for a phone; plan gating and isolation', function () {
    $flow = ($this->publish)('faq');
    $this->actingAs($this->owner)->patchJson("/flows/{$flow->id}", ['trigger' => ['type' => 'webhook']])->assertOk();
    $token = $flow->fresh()->webhook_token;
    expect(strlen($token))->toBe(40);

    $this->postJson('/hooks/flows/'.str_repeat('x', 40), ['phone' => '9876543210'])->assertNotFound();
    $this->postJson("/hooks/flows/{$token}", ['phone' => '98765 43210', 'vars' => ['order' => '7']])->assertStatus(202);
    expect(FlowSession::withoutGlobalScopes()->first())->phone->toBe('919876543210')->state->vars->order->toBe('7');

    $plan = Plan::create(['name' => 'Basic', 'price' => 0, 'features' => ['webhooks'], 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    $this->actingAs($this->owner)->post('/flows', ['name' => 'Nope'])->assertForbidden();
    $this->actingAs($this->owner)->get('/flows')->assertInertia(fn (Assert $p) => $p->component('flows/index')->where('allowed', false));

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/flows/{$flow->id}")->assertNotFound();
    $this->actingAs($this->agent)->get("/flows/{$flow->id}")->assertOk();
});

test('every template publishes cleanly', function () {
    foreach (array_keys(FlowTemplates::all()) as $key) {
        expect(FlowValidator::problems(FlowTemplates::all()[$key]['graph']))->toBe([]);
    }
});
