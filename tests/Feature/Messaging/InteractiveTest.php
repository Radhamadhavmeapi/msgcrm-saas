<?php

use App\Http\Controllers\Admin\SystemController;
use App\Models\Conversation;
use App\Models\InteractiveSend;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\Interactive;
use App\Support\Messaging\SendRefused;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Interactive buttons / list / CTA: delivery modes, text fallback, logging, auto-switch, rendering data. Engine faked.
beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    $this->delivery = 'native';
    Http::fake(function (Request $r) {
        $this->calls[] = $r->data();
        if (($r->data()['type'] ?? null) === 'interactive' && $this->delivery === 'refuse') {
            return Http::response(['error' => 'interactive_failed'], 502);
        }

        return Http::response(['wa_message_id' => 'W'.Str::random(10), ...(($r->data()['type'] ?? null) === 'interactive' ? ['delivery' => $this->delivery] : [])], 202);
    });
    // These tests cover native delivery: the workspace opts in to Auto (the default is text menus).
    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['interactive' => 'auto']]])->save();
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919152346237']));
    $this->send = fn (array $payload) => ($this->ws)(fn () => app(DirectSender::class)->send($this->number, '919811100001', $payload, 'quick_send'));
    $this->buttons = Interactive::payload('buttons', 'Which plan?', Interactive::normalise('buttons', ['buttons' => [['title' => 'Starter'], ['title' => 'Premium']]]));
    $this->event = function (array $data) {
        $body = json_encode(['event' => 'message.incoming', 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
});

test('text fallback numbers the choices, lists links and copy codes; chatbot menus pick buttons, list or text', function () {
    expect($this->buttons['fallback'])->toBe("Which plan?\n\n1. Starter\n2. Premium\n\nReply with the number of your choice.");
    $cta = Interactive::payload('cta', 'Your offer', Interactive::normalise('cta', ['buttons' => [['type' => 'url', 'title' => 'Buy', 'url' => 'https://x.in/buy'], ['type' => 'copy', 'title' => 'Copy code', 'code' => 'MSGCRM20']]]));
    expect($cta['fallback'])->toContain('🔗 Buy: https://x.in/buy')->toContain('📋 Copy code: MSGCRM20')
        ->and($cta['interactive']['buttons'][1])->toBe(['type' => 'copy', 'title' => 'Copy code', 'code' => 'MSGCRM20']);

    expect(Interactive::menu('Pick', ['Yes', 'No'])['interactive']['kind'])->toBe('buttons')
        ->and(Interactive::menu('Pick', ['A', 'B', 'C', 'D'])['interactive']['kind'])->toBe('list')
        ->and(Interactive::menu('Pick', range(1, 11))['type'])->toBe('text');
    $long = Interactive::menu('Pick', ['A very long option label that does not fit', 'B', 'C', 'D']);
    expect($long['interactive']['sections'][0]['rows'][0]['title'])->toBe('A very long option labe…')->and($long['fallback'])->toContain('1. A very long option label that does not fit');

    // The native choice, its number or its title: the same option.
    $opts = ['Starter', 'Premium', 'A very long option label that does not fit'];
    expect(Interactive::choice('Premium (2)', $opts))->toBe(1)->and(Interactive::choice('2', $opts))->toBe(1)->and(Interactive::choice('premium', $opts))->toBe(1)
        ->and(Interactive::choice('A very long option labe… (3)', $opts))->toBe(2)->and(Interactive::choice('Starter', $opts))->toBe(0)
        ->and(Interactive::choice('maybe', $opts))->toBeNull();
});

test('auto: native when accepted, the text menu when refused; logged, and the message keeps its structure', function () {
    $m = ($this->send)($this->buttons);
    expect(collect($this->calls)->last()['interactive_mode'])->toBe('auto')
        ->and($m->fresh()->interactive)->toMatchArray(['kind' => 'buttons', 'body' => 'Which plan?', 'delivery' => 'native'])
        ->and(Inbox::messageCard($m->fresh())['interactive']['buttons'][1]['title'])->toBe('Premium');

    $this->delivery = 'fallback';
    $m2 = ($this->send)($this->buttons);
    expect($m2->fresh()->interactive['delivery'])->toBe('fallback')->and($m2->body)->toContain('1. Starter')
        ->and(InteractiveSend::pluck('result')->all())->toBe(['native', 'fallback']);

    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['interactive' => 'text']]])->save();
    ($this->send)($this->buttons);
    expect(collect($this->calls)->last()['interactive_mode'])->toBe('text');
});

test('3 native failures in a row switch the number to text menus for 24 h and alert the admins', function () {
    $this->delivery = 'fallback';
    ($this->send)($this->buttons);
    ($this->send)($this->buttons);
    expect($this->number->fresh()->interactive_text_until)->toBeNull();
    ($this->send)($this->buttons);
    expect($this->number->fresh()->interactive_text_until?->isFuture())->toBeTrue();

    ($this->send)($this->buttons);
    expect(collect($this->calls)->last()['interactive_mode'])->toBe('text');

    $this->travel(25)->hours();
    ($this->send)($this->buttons);
    expect(collect($this->calls)->last()['interactive_mode'])->toBe('auto');

    // Native mode: a refusal is an error (logged as failed); a native success resets the streak.
    $this->workspace->forceFill(['crm_settings' => ['whatsapp' => ['interactive' => 'native']]])->save();
    $this->delivery = 'refuse';
    expect(fn () => ($this->send)($this->buttons))->toThrow(SendRefused::class);
    expect(InteractiveSend::latest('id')->value('result'))->toBe('failed');

    $stats = SystemController::interactiveStats();
    expect($stats['kinds'][0])->toMatchArray(['kind' => 'buttons', 'native' => 0, 'failed' => 1])->and($stats['kinds'][0]['fallback'])->toBeGreaterThanOrEqual(3);
});

test('Live Chat composer sends buttons, lists and CTA; invalid ones are refused', function () {
    $chat = ($this->ws)(fn () => Inbox::outgoing(($this->send)(['type' => 'text', 'text' => 'Hi'])));
    $url = '/live-chat/'.$chat->id.'/messages';
    $this->actingAs($this->owner)->postJson($url, ['interactive' => ['kind' => 'buttons', 'body' => 'Pick one', 'buttons' => [['title' => 'Yes'], ['title' => 'No']]]])->assertOk()
        ->assertJsonPath('message.type', 'interactive')->assertJsonPath('message.interactive.kind', 'buttons')->assertJsonPath('message.interactive.delivery', 'native');
    expect(collect($this->calls)->last()['interactive']['buttons'])->toBe([['id' => '1', 'title' => 'Yes'], ['id' => '2', 'title' => 'No']]);

    $this->actingAs($this->owner)->postJson($url, ['interactive' => ['kind' => 'list', 'body' => 'Menu', 'button_text' => 'View', 'sections' => [['title' => 'Plans', 'rows' => [['title' => 'Starter'], ['title' => 'Premium', 'description' => '₹999']]]]]])->assertOk();
    $this->actingAs($this->owner)->postJson($url, ['interactive' => ['kind' => 'cta', 'body' => 'Offer', 'buttons' => [['type' => 'url', 'title' => 'Buy', 'url' => 'https://x.in'], ['type' => 'copy', 'title' => 'Copy', 'code' => 'SAVE20']]]])->assertOk();

    $this->actingAs($this->owner)->postJson($url, ['interactive' => ['kind' => 'buttons', 'body' => 'x', 'buttons' => [['title' => 'A'], ['title' => 'B'], ['title' => 'C'], ['title' => 'D']]]])->assertUnprocessable();
    $this->actingAs($this->owner)->postJson($url, ['interactive' => ['kind' => 'cta', 'body' => 'x', 'buttons' => [['type' => 'copy', 'title' => 'Copy']]]])->assertUnprocessable();
});

test('a customer\'s menu choice quotes our message and keeps the chosen title; received menus keep their structure', function () {
    $ours = ($this->send)($this->buttons);
    ($this->event)(['wa_message_id' => 'IN1', 'from' => '919811100001', 'type' => 'buttonsResponse', 'body' => 'Premium (2)', 'quoted_id' => $ours->wa_message_id,
        'interactive' => ['kind' => 'reply', 'choice' => ['title' => 'Premium', 'id' => '2']]]);
    $reply = Message::withoutGlobalScopes()->where('wa_message_id', 'IN1')->sole();
    expect($reply->reply_to_message_id)->toBe($ours->id)->and(Inbox::messageCard($reply)['interactive']['choice']['title'])->toBe('Premium');

    ($this->event)(['wa_message_id' => 'IN2', 'from' => '919811100002', 'type' => 'list', 'body' => "Menu\n• A",
        'interactive' => ['kind' => 'list', 'body' => 'Menu', 'button_text' => 'Open', 'sections' => [['title' => 'X', 'rows' => [['id' => 'a', 'title' => 'A']]]]]]);
    $list = Message::withoutGlobalScopes()->where('wa_message_id', 'IN2')->sole();
    expect($list->interactive['sections'][0]['rows'][0]['title'])->toBe('A')
        ->and(Conversation::withoutGlobalScopes()->where('phone', '919811100002')->exists())->toBeTrue();
});

test('by default menus go as numbered text (native menus are opt-in)', function () {
    $this->workspace->forceFill(['crm_settings' => null])->save();
    ($this->send)($this->buttons);
    expect(collect($this->calls)->last()['interactive_mode'])->toBe('text');
});
