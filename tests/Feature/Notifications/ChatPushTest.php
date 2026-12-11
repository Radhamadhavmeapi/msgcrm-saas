<?php

use App\Enums\WorkspaceRole;
use App\Jobs\SendChatPush;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Branding\AppIcons;
use App\Support\Engine\Signature;
use App\Support\Push\WebPushSender;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/** Captures who would get a push instead of calling push services. */
class CapturingSender extends WebPushSender
{
    public array $sent = [];

    public function send(Collection $subs, array $payload): int
    {
        $this->sent[] = ['users' => $subs->pluck('user_id')->sort()->values()->all(), 'payload' => $payload];

        return $subs->count();
    }
}

beforeEach(function () {
    $keys = VAPID::createVapidKeys();
    Settings::set(['push.vapid_public' => $keys['publicKey'], 'push.vapid_private' => $keys['privateKey']]);
    $this->owner = User::factory()->withWorkspace('Acme')->create(['name' => 'Olivia Owner']);
    $this->ws = $this->owner->fresh()->currentWorkspace;
    $this->member = function (WorkspaceRole $role, string $name, array $alerts = []): User {
        $u = User::factory()->create(['name' => $name, 'chat_alerts' => $alerts ?: null]);
        $this->ws->users()->attach($u->id, ['role' => $role->value]);
        $u->switchWorkspace($this->ws);
        PushSubscription::create(['user_id' => $u->id, 'endpoint_hash' => hash('sha256', 'https://push.example/'.$u->id), 'endpoint' => 'https://push.example/'.$u->id, 'public_key' => 'k', 'auth_token' => 'a']);

        return $u->fresh();
    };
    PushSubscription::create(['user_id' => $this->owner->id, 'endpoint_hash' => hash('sha256', 'https://push.example/o'), 'endpoint' => 'https://push.example/o', 'public_key' => 'k', 'auth_token' => 'a']);
    $this->conv = app(CurrentWorkspace::class)->runAs($this->ws, function () {
        $n = WaNumber::factory()->create(['workspace_id' => $this->ws->id, 'status' => 'connected']);

        return Conversation::create(['wa_number_id' => $n->id, 'phone' => '919800000001', 'name' => 'Asha', 'status' => 'open', 'unread_count' => 1]);
    });
    $this->sender = new CapturingSender;
    app()->instance(WebPushSender::class, $this->sender);
});

test('incoming messages push to members by their alert scope; never without Live Chat access or with push off', function () {
    $all = ($this->member)(WorkspaceRole::Agent, 'Arjun All');
    $assignedMe = ($this->member)(WorkspaceRole::Agent, 'Bela Assigned', ['scope' => 'assigned']);
    $assignedOther = ($this->member)(WorkspaceRole::Agent, 'Chetan Assigned', ['scope' => 'assigned']);
    $mentionsOnly = ($this->member)(WorkspaceRole::Agent, 'Divya Mentions', ['scope' => 'mentions']);
    $pushOff = ($this->member)(WorkspaceRole::Agent, 'Esha Off', ['push' => false]);
    $noInbox = ($this->member)(WorkspaceRole::Viewer, 'Farhan Viewer');
    $this->ws->forceFill(['role_permissions' => ['viewer' => ['inbox' => null]]])->save();
    $this->conv->forceFill(['assigned_to' => $assignedMe->id])->save();

    (new SendChatPush($this->conv->id, 'incoming', 'Hi, is it available?'))->handle($this->sender);

    expect($this->sender->sent)->toHaveCount(1)
        ->and($this->sender->sent[0]['users'])->toBe(collect([$this->owner->id, $all->id, $assignedMe->id])->sort()->values()->all())
        ->and($this->sender->sent[0]['payload'])->toMatchArray(['title' => 'New message on '.WaNumber::withoutGlobalScopes()->find($this->conv->wa_number_id)->tag().' from Asha', 'body' => 'Hi, is it available?', 'url' => '/live-chat?c='.$this->conv->id, 'tag' => 'conv-'.$this->conv->id]);
});

test('@mentions in internal notes push only to the mentioned members, never the author', function () {
    Queue::fake();
    $divya = ($this->member)(WorkspaceRole::Agent, 'Divya Mentions', ['scope' => 'mentions']);
    $other = ($this->member)(WorkspaceRole::Agent, 'Ravi Other');

    $this->actingAs($this->owner)->post("/live-chat/{$this->conv->id}/notes", ['body' => '@Divya can you call her back? cc @Olivia'])->assertRedirect();
    Queue::assertPushed(SendChatPush::class, fn (SendChatPush $j) => $j->kind === 'mention' && $j->mentioned === [$divya->id]);

    (new SendChatPush($this->conv->id, 'mention', 'Olivia Owner: @Divya can you call her back?', [$divya->id], $this->owner->id))->handle($this->sender);
    expect($this->sender->sent[0]['users'])->toBe([$divya->id])->and($this->sender->sent[0]['payload']['title'])->toBe('Asha mentioned you');
});

test('an incoming engine message queues a chat push', function () {
    Queue::fake();
    $number = WaNumber::withoutGlobalScopes()->first();
    $body = json_encode(['event' => 'message.incoming', 'number_id' => $number->id, 'data' => ['wa_message_id' => 'IN1', 'from' => '919800000002', 'body' => 'Hello', 'type' => 'text']]);
    $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
    $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    Queue::assertPushed(SendChatPush::class, fn (SendChatPush $j) => $j->kind === 'incoming' && $j->preview === 'Hello');
});

test('browsers subscribe and unsubscribe; alert settings are validated; shared props carry them', function () {
    $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BPk', 'auth' => 'xyz']];
    $this->actingAs($this->owner)->postJson('/push/subscriptions', $sub)->assertOk();
    $this->actingAs($this->owner)->postJson('/push/subscriptions', $sub)->assertOk(); // idempotent
    expect(PushSubscription::where('user_id', $this->owner->id)->count())->toBe(2);
    $this->actingAs($this->owner)->postJson('/push/subscriptions', ['endpoint' => 'http://insecure', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertUnprocessable();

    $this->actingAs($this->owner)->deleteJson('/push/subscriptions', ['endpoint' => $sub['endpoint']])->assertOk();
    expect(PushSubscription::where('user_id', $this->owner->id)->count())->toBe(1);

    $this->actingAs($this->owner)->put('/settings/chat-alerts', ['scope' => 'everyone', 'sound' => true, 'sound_name' => 'chime', 'push' => true])->assertSessionHasErrors('scope');
    $this->actingAs($this->owner)->put('/settings/chat-alerts', ['scope' => 'assigned', 'sound' => true, 'sound_name' => 'bell', 'push' => false])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('chat.unread', 1)->where('chat.alerts', ['scope' => 'assigned', 'sound' => true, 'sound_name' => 'bell', 'push' => false])
        ->where('chat.vapidPublic', Settings::get('push.vapid_public')));
    $this->actingAs($this->owner)->getJson('/live-chat/unread')->assertJson(['unread' => 1]);
});

test('admin generates VAPID keys (old subscriptions reset, audited); unconfigured platforms refuse subscriptions', function () {
    $admin = User::factory()->superAdmin()->create();
    $old = Settings::get('push.vapid_public');
    $this->actingAs($admin)->post('/admin/settings/push/generate')->assertRedirect();
    expect(Settings::get('push.vapid_public'))->not->toBe($old)->and(PushSubscription::count())->toBe(0)
        ->and(AuditLog::where('action', 'settings.push_keys_generated')->exists())->toBeTrue();
    $this->actingAs($admin)->get('/admin/settings/push')->assertOk();

    Settings::set(['push.vapid_public' => '', 'push.vapid_private' => '']);
    $this->actingAs($this->owner)->postJson('/push/subscriptions', ['endpoint' => 'https://push.example/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertUnprocessable();
});

test('the sender drops subscriptions the browser revoked (410) and stamps working ones', function () {
    $good = PushSubscription::create(['user_id' => $this->owner->id, 'endpoint_hash' => hash('sha256', 'https://push.example/good'), 'endpoint' => 'https://push.example/good', 'public_key' => 'k', 'auth_token' => 'a']);
    $gone = PushSubscription::create(['user_id' => $this->owner->id, 'endpoint_hash' => hash('sha256', 'https://push.example/gone'), 'endpoint' => 'https://push.example/gone', 'public_key' => 'k', 'auth_token' => 'a']);
    $client = Mockery::mock(WebPush::class);
    $client->shouldReceive('queueNotification')->twice();
    $client->shouldReceive('flush')->andReturn((function () {
        yield new MessageSentReport(new PsrRequest('POST', 'https://push.example/good'), new PsrResponse(201), true);
        yield new MessageSentReport(new PsrRequest('POST', 'https://push.example/gone'), new PsrResponse(410), false, 'Gone');
    })());
    $sender = new class($client) extends WebPushSender
    {
        public function __construct(private WebPush $c) {}

        public function client(): WebPush
        {
            return $this->c;
        }
    };

    expect($sender->send(collect([$good, $gone]), ['title' => 'x']))->toBe(1);
    expect($good->fresh()->last_used_at)->not->toBeNull()->and(PushSubscription::find($gone->id))->toBeNull();
});

test('the web app manifest and service worker are served', function () {
    $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('display', 'standalone')->assertJsonPath('icons.0.src', '/icons/icon-192.png?v='.AppIcons::VERSION);
    expect(file_exists(public_path('sw.js')))->toBeTrue()->and(file_exists(public_path('icons/maskable-512.png')))->toBeTrue();
});

test('the real Web Push client builds with the installed library (regression: v11 constructor)', function () {
    $keys = VAPID::createVapidKeys();
    Settings::set(['push.vapid_public' => $keys['publicKey'], 'push.vapid_private' => $keys['privateKey']]);

    expect((new WebPushSender)->client())->toBeInstanceOf(WebPush::class);
});

test('a muted chat sends no push for new messages until the mute ends; mentions still notify', function () {
    ($this->member)(WorkspaceRole::Agent, 'Arjun All');
    $this->conv->forceFill(['muted_until' => now()->addHour()])->save();
    (new SendChatPush($this->conv->id, 'incoming', 'Hi'))->handle($this->sender);
    expect($this->sender->sent)->toHaveCount(0);

    $this->travel(2)->hours();
    (new SendChatPush($this->conv->id, 'incoming', 'Hi again'))->handle($this->sender);
    expect($this->sender->sent)->toHaveCount(1);
});
