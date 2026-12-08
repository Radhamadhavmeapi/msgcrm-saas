<?php

use App\Enums\WorkspaceRole;
use App\Jobs\IngestKnowledge;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Models\NumberAutomation;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Ai\Ai;
use App\Support\Engine\Signature;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
    $this->ai = []; // requests to the AI provider
    $this->sent = [];
    $this->aiReply = '{"reply": "Kaju katli is ₹900/kg.", "confidence": 0.92}';
    Http::fake(function (Request $r) {
        if (str_contains($r->url(), 'anthropic.com')) {
            $this->ai[] = $r;

            return Http::response(['content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => $this->aiReply]], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 120, 'output_tokens' => 30]]);
        }
        if (str_contains($r->url(), 'engine.test')) {
            str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') && $this->sent[] = $r->data()['text'] ?? '';

            return Http::response(['wa_message_id' => uniqid('W'), 'ok' => true]);
        }

        return Http::response('<html><body><h1>Prices</h1><p>Kaju katli costs 900 rupees per kg. Delivery is free above 999.</p><script>x()</script></body></html>', 200, ['Content-Type' => 'text/html']);
    });
    Settings::set(['ai.provider' => 'anthropic', 'ai.api_key' => 'sk-test', 'ai.default_monthly_tokens' => 1000]);
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
});

test('anthropic calls use the documented shape and usage is metered against the plan', function () {
    $this->actingAs($this->agent)->postJson('/ai/assist', ['action' => 'hinglish', 'text' => 'Your order is ready'])->assertOk()->assertJsonPath('text', '{"reply": "Kaju katli is ₹900/kg.", "confidence": 0.92}');
    $r = $this->ai[0];
    expect($r->url())->toBe('https://api.anthropic.com/v1/messages')
        ->and($r->header('x-api-key')[0])->toBe('sk-test')
        ->and($r->header('anthropic-version')[0])->toBe('2026-10-21')
        ->and($r['model'])->toBe('claude-opus-5-5')
        ->and($r->data())->not->toHaveKey('temperature');
    expect(DB::table('ai_usage')->sum('input_tokens'))->toBe(120);

    // Over the monthly allowance -> refused without calling the provider.
    DB::table('ai_usage')->insert(['workspace_id' => $this->workspace->id, 'purpose' => 'assist', 'model' => 'x', 'input_tokens' => 2000, 'output_tokens' => 0, 'created_at' => now()]);
    $this->actingAs($this->agent)->postJson('/ai/assist', ['action' => 'shorten', 'text' => 'x'])->assertUnprocessable();
    expect($this->ai)->toHaveCount(1);

    $plan = Plan::create(['name' => 'Basic', 'price' => 0, 'features' => ['webhooks'], 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    $this->actingAs($this->agent)->postJson('/ai/assist', ['action' => 'shorten', 'text' => 'x'])->assertUnprocessable()->assertJsonPath('message', 'AI is not included in your plan.');
});

test('knowledge base: text, web pages (public only) and files are chunked; retrieval finds passages', function () {
    $this->actingAs($this->agent)->post('/ai/knowledge', ['type' => 'text', 'text' => 'x'])->assertForbidden();
    $this->actingAs($this->owner)->post('/ai/knowledge', ['type' => 'text', 'name' => 'Delivery', 'text' => "We deliver across Mumbai within 24 hours.\nOrders above 999 rupees ship free."])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/ai/knowledge', ['type' => 'url', 'url' => 'https://8.8.8.8/prices'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/ai/knowledge', ['type' => 'url', 'url' => 'http://127.0.0.1/admin'])->assertSessionHasErrors('url');

    expect(KnowledgeSource::withoutGlobalScopes()->pluck('status')->all())->toBe(['ready', 'ready']);
    $page = KnowledgeChunk::withoutGlobalScopes()->where('knowledge_source_id', KnowledgeSource::withoutGlobalScopes()->where('type', 'url')->value('id'))->value('content');
    expect($page)->toContain('Kaju katli costs 900')->not->toContain('x()');

    $found = ($this->ws)(fn () => app(Ai::class)->retrieve($this->workspace, 'how much is kaju katli?'));
    expect($found[0])->toContain('Kaju katli');
    expect(IngestKnowledge::chunk(str_repeat('Sentence number one is here. ', 200)))->not->toBeEmpty();
});

test('AI auto-reply answers confidently, hands over when unsure, and stays quiet after a human reply', function () {
    $number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
    ($this->ws)(fn () => NumberAutomation::create(['wa_number_id' => $number->id, 'settings' => ['ai_enabled' => true, 'ai_threshold' => 0.7]]));
    $in = function (string $body) use ($number) {
        $payload = json_encode(['event' => 'message.incoming', 'number_id' => $number->id, 'data' => ['wa_message_id' => uniqid('IN'), 'from' => '919811122233', 'push_name' => 'Ravi', 'body' => $body, 'type' => 'text']]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $payload);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $payload)->assertOk();
    };

    $in('Kaju katli price?');
    expect($this->sent)->toBe(['Kaju katli is ₹900/kg.']);

    $this->aiReply = '{"reply": "Maybe 500?", "confidence": 0.3}';
    $in('Can I get a refund?');
    expect($this->sent)->toHaveCount(2)->and($this->sent[1])->toContain('team member');
    expect(Conversation::withoutGlobalScopes()->first()->awaiting_since)->not->toBeNull();

    $c = Conversation::withoutGlobalScopes()->first();
    $this->actingAs($this->agent)->postJson("/live-chat/{$c->id}/messages", ['text' => 'Hi Ravi, I will check.'])->assertOk();
    $calls = count($this->ai);
    $in('ok thanks');
    expect(count($this->ai))->toBe($calls);
});

test('contact summary, playground and AI page; workspaces are isolated', function () {
    $contact = ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha']));
    $this->actingAs($this->agent)->postJson("/contacts/{$contact->id}/ai-summary")->assertUnprocessable(); // no messages yet

    $this->aiReply = '{"reply": "We are open 9-8.", "confidence": 0.8}';
    $this->actingAs($this->agent)->postJson('/ai/test', ['question' => 'When are you open?'])->assertOk()->assertJsonPath('reply', 'We are open 9-8.');
    $this->actingAs($this->agent)->get('/ai')->assertInertia(fn (Assert $p) => $p->component('ai/index')->where('status.configured', true)->where('usage.limit', 1000));

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->postJson("/contacts/{$contact->id}/ai-summary")->assertNotFound();
    $src = ($this->ws)(fn () => KnowledgeSource::create(['name' => 'x', 'type' => 'text', 'status' => 'ready']));
    $this->actingAs($other)->delete("/ai/knowledge/{$src->id}")->assertNotFound();
});
