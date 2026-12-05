<?php

use App\Jobs\SendChatPush;
use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Push\WebPushSender;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// Multi-number clarity in Live Chat: nickname + colour per number, badges, the number filter, "Also chatting on",
// replies from the chat's own number, the number in push titles. Engine faked; nothing is sent.
beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->urls = [];
    Http::fake(function (Request $r) {
        $this->urls[] = $r->url();

        return Http::response(['wa_message_id' => 'W'.Str::random(8)], 202);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->sales = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919800005202', 'name' => 'Sales desk', 'nickname' => 'Sales']));
    $this->support = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919800007777', 'name' => 'Support']));
    $this->chat = fn (WaNumber $n, string $phone, int $unread = 0) => ($this->ws)(fn () => Conversation::create(['wa_number_id' => $n->id, 'phone' => $phone, 'name' => 'Rajesh', 'status' => 'open', 'unread_count' => $unread, 'last_message_at' => now()]));
});

test('numbers get different colours; nickname falls back to the name; badge is "nickname ·last4"', function () {
    expect($this->sales->color)->not->toBe($this->support->color)
        ->and($this->sales->tag())->toBe('Sales ·5202')
        ->and($this->support->badge())->toMatchArray(['nickname' => 'Support', 'last4' => '7777', 'color' => $this->support->color]);
});

test('nickname and colour are editable on the number page; only preset colours', function () {
    $this->actingAs($this->owner)->patch("/numbers/{$this->support->id}", ['nickname' => 'Help', 'color' => 'rose'])->assertSessionHasNoErrors();
    expect($this->support->fresh()->only(['nickname', 'color']))->toBe(['nickname' => 'Help', 'color' => 'rose']);
    $this->actingAs($this->owner)->patch("/numbers/{$this->support->id}", ['color' => 'black'])->assertSessionHasErrors('color');
});

test('every chat row has its number badge; the number filter is multi-select, remembered, and shows unread per number', function () {
    $a = ($this->chat)($this->sales, '919811100001', 2);
    $b = ($this->chat)($this->support, '919811100002', 1);
    ($this->chat)($this->support, '919811100003', 3);

    $this->actingAs($this->owner)->get('/live-chat')->assertInertia(fn (Assert $p) => $p
        ->has('conversations.data', 3)
        ->where('conversations.data.0.number_badge.nickname', fn ($v) => in_array($v, ['Sales', 'Support'], true))
        ->where('numbers', fn ($n) => collect($n)->firstWhere('id', $this->support->id)['unread'] === 2 && collect($n)->firstWhere('id', $this->sales->id)['unread'] === 1));

    // Choose one number: only its chats; a plain visit later keeps the choice; "all" clears it.
    $this->actingAs($this->owner)->get('/live-chat?numbers='.$this->sales->id)->assertInertia(fn (Assert $p) => $p->has('conversations.data', 1)->where('conversations.data.0.id', $a->id)->where('filters.numbers', [$this->sales->id]));
    $this->actingAs($this->owner)->get('/live-chat')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 1));
    $this->actingAs($this->owner)->get('/live-chat?numbers='.$this->sales->id.','.$this->support->id)->assertInertia(fn (Assert $p) => $p->has('conversations.data', 3));
    $this->actingAs($this->owner)->get('/live-chat?numbers=all')->assertInertia(fn (Assert $p) => $p->has('conversations.data', 3)->where('filters.numbers', []));
    expect($b->id)->toBeInt();
});

test('the open chat lists the same person on other numbers; replies always go from the chat\'s own number', function () {
    $onSales = ($this->chat)($this->sales, '919811100001');
    $onSupport = ($this->chat)($this->support, '919811100001', 4);

    $this->actingAs($this->owner)->get('/live-chat?c='.$onSales->id)->assertInertia(fn (Assert $p) => $p
        ->where('active.number_badge.nickname', 'Sales')
        ->has('active.other_chats', 1)->where('active.other_chats.0.id', $onSupport->id)->where('active.other_chats.0.unread', 4)->where('active.other_chats.0.number_badge.last4', '7777'));

    // A number id in the request is ignored: the chat's own number sends.
    $this->actingAs($this->owner)->post("/live-chat/{$onSales->id}/messages", ['text' => 'Hello', 'wa_number_id' => $this->support->id, 'number_id' => $this->support->id])->assertSessionHasNoErrors();
    expect(collect($this->urls)->filter(fn ($u) => str_ends_with($u, '/messages'))->values()->all())->toBe(["http://engine.test/numbers/{$this->sales->id}/messages"]);
});

test('push titles name the number: "New message on Sales ·5202 from Rajesh"', function () {
    $c = ($this->chat)($this->sales, '919811100001', 1);
    $sender = new class extends WebPushSender
    {
        public array $payloads = [];

        public function send(Collection $subs, array $payload): int
        {
            $this->payloads[] = $payload;

            return 1;
        }
    };
    Settings::set(['push.vapid_public' => 'x', 'push.vapid_private' => 'y']);
    PushSubscription::create(['user_id' => $this->owner->id, 'endpoint_hash' => hash('sha256', 'e'), 'endpoint' => 'https://push.example/e', 'public_key' => 'k', 'auth_token' => 'a']);
    (new SendChatPush($c->id, 'incoming', 'Hi'))->handle($sender);
    expect($sender->payloads[0]['title'] ?? null)->toBe('New message on Sales ·5202 from Rajesh');
});
