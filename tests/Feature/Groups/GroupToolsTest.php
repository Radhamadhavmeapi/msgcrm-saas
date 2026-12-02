<?php

use App\Jobs\HandleGroupMessage;
use App\Jobs\RunExport;
use App\Jobs\SendGroupPost;
use App\Jobs\SendGroupWelcome;
use App\Models\GroupDailyStat;
use App\Models\GroupMemberEvent;
use App\Models\GroupModerationLog;
use App\Models\GroupPost;
use App\Models\KeywordRule;
use App\Models\Message;
use App\Models\User;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    Http::fake(function (Request $r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        $this->calls[] = [$r->method(), $path, $r->data()];

        return match (true) {
            str_ends_with($path, '/participants') => Http::response(['results' => []]),
            str_ends_with($path, '/messages') => Http::response(['wa_message_id' => uniqid('G')], 202),
            str_ends_with($path, '/watch') => Http::response(['watching' => count($r->data()['jids'] ?? [])]),
            (bool) preg_match('#/groups/[\d-]+@g\.us$#', $path) => Http::response(['id' => 'x', 'is_admin' => true, 'participants' => [
                ['phone' => '919999999999', 'jid' => '919999999999@s.whatsapp.net', 'admin' => 'superadmin'],
                ['phone' => '919800000001', 'jid' => '111@lid', 'admin' => 'admin'],
                ['phone' => '919800000002', 'jid' => '222@lid', 'admin' => null],
            ]]),
            default => Http::response(['ok' => true]),
        };
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919999999999']));
    $this->group = ($this->ws)(fn () => WaGroup::create(['wa_number_id' => $this->number->id, 'jid' => '120363000000000001@g.us', 'subject' => 'Customers', 'size' => 10, 'is_admin' => true]));
    $this->event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);

        return $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body);
    };
    $this->sent = fn (string $suffix) => collect($this->calls)->filter(fn ($c) => str_ends_with($c[1], $suffix))->values();
});

test('joins and leaves are tracked with daily stats; joins are welcomed together with mentions', function () {
    Queue::fake();
    $this->group->update(['welcome_enabled' => true, 'welcome_text' => 'Hi {{members}}, welcome to {{group}}!']);
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'add', 'members' => [['phone' => '919800000005', 'jid' => '919800000005@s.whatsapp.net']], 'includes_me' => false])->assertOk();
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'add', 'members' => [['phone' => null, 'jid' => '555@lid']], 'includes_me' => false])->assertOk();
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'remove', 'members' => [['phone' => '919800000009', 'jid' => '919800000009@s.whatsapp.net']], 'includes_me' => false])->assertOk();

    expect(GroupMemberEvent::withoutGlobalScopes()->pluck('action')->all())->toBe(['join', 'join', 'leave']);
    $stat = GroupDailyStat::withoutGlobalScopes()->first();
    expect([$stat->joins, $stat->leaves, $stat->size])->toBe([2, 1, 11])->and($this->group->fresh()->size)->toBe(11);
    Queue::assertPushed(SendGroupWelcome::class, 1); // debounced: one welcome for both joins

    (new SendGroupWelcome($this->group->id))->handle(app(CurrentWorkspace::class), app(\App\Services\WhatsAppEngine::class));
    $msg = ($this->sent)('/messages')->last();
    expect($msg[2]['text'])->toBe('Hi @919800000005, @555, welcome to Customers!')->and($msg[2]['mentions'])->toBe(['919800000005@s.whatsapp.net', '555@lid']);
});

test('our number being promoted or removed updates the group', function () {
    $this->group->update(['is_admin' => false]);
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'promote', 'members' => [['phone' => '919999999999', 'jid' => '919999999999@s.whatsapp.net']], 'includes_me' => true]);
    expect($this->group->fresh()->is_admin)->toBeTrue();
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'remove', 'members' => [['phone' => '919999999999', 'jid' => '919999999999@s.whatsapp.net']], 'includes_me' => true]);
    expect(WaGroup::withoutGlobalScopes()->find($this->group->id))->toBeNull();
});

test('moderation: links outside the allow-list are deleted; spam warns then removes; admins are exempt', function () {
    $this->group->update(['moderation' => ['enabled' => true, 'links' => true, 'allow_domains' => ['myshop.in'], 'spam' => true, 'spam_keywords' => ['crypto'], 'max_warnings' => 1]]);
    $msg = fn (string $body, string $jid = '222@lid', string $phone = '919800000002') => ['group_jid' => $this->group->jid, 'wa_message_id' => uniqid('M'), 'from' => $phone, 'participant_jid' => $jid, 'push_name' => 'Ravi', 'type' => 'text', 'body' => $body];

    ($this->event)('group.message', $msg('see https://myshop.in/sale and shop.myshop.in'))->assertOk(); // allowed
    expect(($this->sent)('/delete'))->toHaveCount(0);
    ($this->event)('group.message', $msg('cheap deals at bit.ly/xyz'));
    expect(($this->sent)('/delete'))->toHaveCount(1);
    ($this->event)('group.message', $msg('free CRYPTO tips'));  // warning 1
    expect(($this->sent)('/messages')->last()[2]['text'])->toContain('@222')->toContain('1 of 1');
    ($this->event)('group.message', $msg('more crypto!'));      // removed
    expect(($this->sent)('/participants')->last()[2])->toMatchArray(['action' => 'remove', 'jids' => ['222@lid']]);
    ($this->event)('group.message', $msg('admin posts https://anything.com', '111@lid', '919800000001')); // admin: exempt

    expect(GroupModerationLog::withoutGlobalScopes()->orderBy('id')->pluck('action')->all())->toBe(['deleted', 'deleted', 'warned', 'deleted', 'removed']);
    expect(GroupDailyStat::withoutGlobalScopes()->first()->moderated)->toBe(3);
});

test('link and spam detection', function () {
    expect(HandleGroupMessage::hasBlockedLink('Visit www.example.com now', []))->toBeTrue()
        ->and(HandleGroupMessage::hasBlockedLink('Price is 3.5 lakh, photo.jpg attached', []))->toBeFalse()
        ->and(HandleGroupMessage::hasBlockedLink('join chat.whatsapp.com/ABC', ['whatsapp.com']))->toBeFalse()
        ->and(HandleGroupMessage::hasSpam('Bitcoin cryptocurrency', ['crypto']))->toBeFalse()
        ->and(HandleGroupMessage::hasSpam('लोन चाहिए? call now', ['लोन']))->toBeTrue();
});

test('keyword auto-replies answer in opted-in groups only, once per rule per 5 minutes', function () {
    ($this->ws)(fn () => KeywordRule::create(['name' => 'Price', 'match_type' => 'contains', 'keywords' => ['price'], 'reply_type' => 'text', 'reply_text' => 'Price list: example', 'priority' => 1, 'is_active' => true]));
    $msg = ['group_jid' => $this->group->jid, 'wa_message_id' => 'X1', 'from' => '919800000002', 'participant_jid' => '222@lid', 'type' => 'text', 'body' => 'what is the price?'];

    ($this->event)('group.message', $msg);
    expect(($this->sent)('/messages'))->toHaveCount(0); // not opted in (and not watched)

    $this->group->update(['auto_reply' => true]);
    ($this->event)('group.message', $msg);
    ($this->event)('group.message', [...$msg, 'wa_message_id' => 'X2']);
    expect(($this->sent)('/messages'))->toHaveCount(1)->and(($this->sent)('/messages')->first()[2]['text'])->toBe('Price list: example');
    expect(($this->ws)(fn () => Message::where('source', 'group')->count()))->toBe(1);
});

test('automation settings: moderation needs admin; saving updates the engine watch list', function () {
    $member = ($this->ws)(fn () => WaGroup::create(['wa_number_id' => $this->number->id, 'jid' => '120363000000000002@g.us', 'subject' => 'Family', 'is_admin' => false]));
    $this->actingAs($this->owner)->patch("/groups/{$member->id}/automation", ['moderation' => ['enabled' => true]])->assertSessionHasErrors('moderation');

    $this->actingAs($this->owner)->patch("/groups/{$this->group->id}/automation", [
        'welcome_enabled' => true, 'auto_reply' => false,
        'moderation' => ['enabled' => true, 'links' => true, 'allow_domains' => ['https://www.MyShop.in/'], 'spam' => false, 'spam_keywords' => [], 'max_warnings' => 2],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $g = $this->group->fresh();
    expect($g->welcome_enabled)->toBeTrue()->and($g->moderation['allow_domains'])->toBe(['myshop.in'])->and($g->moderates())->toBeTrue();
    expect(($this->sent)('/watch')->last()[2]['jids'])->toBe(['120363000000000001@g.us']);
});

test('promote / demote / remove members and change group settings (admins only)', function () {
    $this->actingAs($this->owner)->post("/groups/{$this->group->id}/member", ['action' => 'promote', 'phone' => '919800000002'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post("/groups/{$this->group->id}/member", ['action' => 'remove', 'jid' => '333@lid'])->assertRedirect();
    $this->actingAs($this->owner)->post("/groups/{$this->group->id}/member", ['action' => 'remove', 'phone' => '919999999999'])->assertSessionHasErrors('phone');
    expect(($this->sent)('/participants')->pluck(2)->all())->toBe([['action' => 'promote', 'phones' => ['919800000002'], 'jids' => []], ['action' => 'remove', 'phones' => [], 'jids' => ['333@lid']]]);

    $this->actingAs($this->owner)->post("/groups/{$this->group->id}/settings", ['announce' => true])->assertRedirect();
    expect(($this->sent)('/settings')->last()[2])->toBe(['announce' => true])->and($this->group->fresh()->announce)->toBeTrue();

    $this->group->update(['is_admin' => false]);
    $this->actingAs($this->owner)->post("/groups/{$this->group->id}/settings", ['locked' => true])->assertForbidden();
});

test('analytics returns 30 days with growth, events and the moderation log', function () {
    ($this->event)('group.participants', ['group_jid' => $this->group->jid, 'action' => 'add', 'members' => [['phone' => '919800000005', 'jid' => '919800000005@s.whatsapp.net']], 'includes_me' => false]);
    $r = $this->actingAs($this->owner)->getJson("/groups/{$this->group->id}/analytics")->assertOk();
    expect($r->json('series'))->toHaveCount(30)->and($r->json('totals.joins'))->toBe(1)->and($r->json('events.0.action'))->toBe('join');
});

test('group posts use the chosen random pause and pause at the group daily cap', function () {
    Queue::fake();
    $this->number->forceFill(['group_daily_cap' => 1])->save();
    $this->actingAs($this->owner)->post('/group-posts', ['number_id' => $this->number->id, 'name' => 'Deal', 'group_ids' => [$this->group->id], 'text' => 'Hi', 'repeat' => 'none', 'delay_min' => 60, 'delay_max' => 30])->assertSessionHasErrors('delay_max');
    $this->actingAs($this->owner)->post('/group-posts', ['number_id' => $this->number->id, 'name' => 'Deal', 'group_ids' => [$this->group->id], 'text' => 'Hi', 'repeat' => 'none', 'delay_min' => 30, 'delay_max' => 90])->assertSessionHasNoErrors();
    $post = GroupPost::withoutGlobalScopes()->first();
    expect([$post->delay_min, $post->delay_max])->toBe([30, 90]);

    ($this->ws)(fn () => Message::create(['wa_number_id' => $this->number->id, 'direction' => 'out', 'type' => 'text', 'body' => 'x', 'remote_phone' => '1', 'status' => 'sent', 'source' => 'group']));
    (new SendGroupPost($post->id))->handle(app(CurrentWorkspace::class), app(\App\Services\WhatsAppEngine::class));
    $post->refresh();
    expect($post->status)->toBe('scheduled')->and($post->scheduled_at->isFuture())->toBeTrue()->and($post->cursor)->toBe(0);
});

test('export all members runs in the background, deduplicated with a groups column', function () {
    Queue::fake();
    ($this->ws)(fn () => WaGroup::create(['wa_number_id' => $this->number->id, 'jid' => '120363000000000002@g.us', 'subject' => 'Family', 'size' => 3]));
    $this->actingAs($this->owner)->from('/groups')->get('/groups/export-all?format=csv')->assertRedirect('/groups');
    $export = \App\Models\Export::first();
    Queue::assertPushed(RunExport::class);
    (new RunExport($export->id))->handle(app(CurrentWorkspace::class));
    $csv = Storage::disk('local')->get($export->fresh()->file_path);
    expect($csv)->toContain('phone,name,groups,group_count,admin_in')->toContain('+919800000001,,"Customers; Family",2,"Customers; Family"')->not->toContain('+919999999999')
        ->and(substr_count($csv, '+919800000002'))->toBe(1);
});
