<?php

use App\Enums\WorkspaceRole;
use App\Jobs\SendChannelPost;
use App\Models\ChannelPost;
use App\Models\Media;
use App\Models\User;
use App\Models\WaChannel;
use App\Models\WaNumber;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    $this->fail = false;
    Http::fake(function (Request $r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        $this->calls[] = [$r->method(), $path, $r->data()];
        if ($this->fail) {
            return Http::response(['error' => 'boom'], 502);
        }

        return match (true) {
            str_ends_with($path, '/channels') => Http::response(['id' => '120363222222222222@newsletter', 'name' => $r->data()['name'], 'description' => $r->data()['description'], 'invite' => 'NewInvite12345', 'subscribers' => 0, 'role' => 'OWNER'], 201),
            str_ends_with($path, '/channels/lookup') => str_contains($r->data()['invite'], 'missing') ? Http::response(['error' => 'channel_not_found'], 404)
                : Http::response(['id' => '120363111111111111@newsletter', 'name' => 'Big Brand', 'invite' => 'AbCdEfGhIj1234', 'subscribers' => 98000, 'role' => 'SUBSCRIBER', 'verified' => true]),
            str_ends_with($path, '/reactions') => Http::response(['posts' => [['server_id' => '101', 'reactions' => [['code' => '❤️', 'count' => 12]], 'views' => 400]]]),
            str_ends_with($path, '/messages') => Http::response(['wa_message_id' => 'CH1'], 202),
            (bool) preg_match('#/channels/\d+@newsletter$#', $path) => Http::response(['id' => '120363222222222222@newsletter', 'name' => 'My shop', 'subscribers' => 1520, 'role' => 'OWNER']),
            default => Http::response(['ok' => true]),
        };
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected']));
});

test('create a channel, add an existing one by link, refresh followers, see reactions', function () {
    $this->actingAs($this->owner)->post('/channels', ['number_id' => $this->number->id, 'name' => 'My shop', 'description' => 'News'])->assertSessionHas('success');
    $mine = WaChannel::withoutGlobalScopes()->first();
    expect($mine->role)->toBe('OWNER')->and($mine->canPost())->toBeTrue()->and($mine->invite)->toBe('NewInvite12345');

    $this->actingAs($this->owner)->post('/channels/link', ['number_id' => $this->number->id, 'invite' => 'https://whatsapp.com/channel/AbCdEfGhIj1234'])->assertSessionHas('success');
    $theirs = WaChannel::withoutGlobalScopes()->where('name', 'Big Brand')->first();
    expect($theirs->canPost())->toBeFalse()->and($theirs->followers)->toBe(98000)->and($theirs->verified)->toBeTrue();
    $this->actingAs($this->owner)->post('/channels/link', ['number_id' => $this->number->id, 'invite' => 'https://whatsapp.com/channel/missing'])->assertSessionHasErrors('invite');

    $this->actingAs($this->owner)->post("/channels/{$mine->id}/refresh")->assertSessionHas('success');
    expect($mine->fresh()->followers)->toBe(1520)->and($mine->fresh()->followers_history)->toHaveKey(now()->toDateString());
    $this->actingAs($this->owner)->getJson("/channels/{$mine->id}/reactions")->assertOk()->assertJsonPath('posts.0.reactions.0.count', 12);

    $this->actingAs($this->owner)->get('/channels')->assertOk()->assertInertia(fn (Assert $p) => $p->component('channels/index')->has('channels', 2));
});

test('posts: now, scheduled and recurring; only channels you administer; link posts need a URL', function () {
    $mine = ($this->ws)(fn () => WaChannel::create(['wa_number_id' => $this->number->id, 'jid' => '120363222222222222@newsletter', 'name' => 'My shop', 'role' => 'OWNER']));
    $theirs = ($this->ws)(fn () => WaChannel::create(['wa_number_id' => $this->number->id, 'jid' => '120363111111111111@newsletter', 'name' => 'Big Brand', 'role' => 'SUBSCRIBER']));

    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $theirs->id, 'type' => 'text', 'text' => 'Hi', 'repeat' => 'none'])->assertSessionHasErrors('channel_id');
    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'link', 'text' => 'no link here', 'repeat' => 'none'])->assertSessionHasErrors('text');
    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'image', 'repeat' => 'none'])->assertSessionHasErrors('media_id');

    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'link', 'text' => 'Sale 👉 https://shop.example', 'repeat' => 'none'])->assertSessionHas('success');
    $sent = ChannelPost::withoutGlobalScopes()->first();
    expect($sent->status)->toBe('sent')->and($sent->wa_message_id)->toBe('CH1');
    expect(collect($this->calls)->last()[2])->toMatchArray(['type' => 'text', 'text' => 'Sale 👉 https://shop.example']);

    $at = now()->setTimezone($this->workspace->timezone)->addHour()->format('Y-m-d\TH:i');
    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'text', 'text' => 'Good morning', 'repeat' => 'daily', 'schedule_at' => $at])->assertSessionHas('success');
    $daily = ChannelPost::withoutGlobalScopes()->latest('id')->first();
    expect($daily->status)->toBe('scheduled');

    $this->travel(2)->hours();
    $this->artisan('automation:run')->assertSuccessful();
    $daily->refresh();
    expect($daily->status)->toBe('scheduled')->and($daily->runs)->toBe(1)->and($daily->scheduled_at->isFuture())->toBeTrue();

    $this->fail = true;
    $this->travel(1)->days();
    $this->artisan('automation:run')->assertSuccessful();
    expect($daily->fresh()->status)->toBe('failed');
});

test('image posts carry the media; channels are isolated and managers only', function () {
    $mine = ($this->ws)(fn () => WaChannel::create(['wa_number_id' => $this->number->id, 'jid' => '120363222222222222@newsletter', 'name' => 'My shop', 'role' => 'ADMIN']));
    $img = ($this->ws)(fn () => Media::create(['disk' => 'public', 'path' => 'media/x.jpg', 'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'kind' => 'image', 'size' => 100]));
    $this->actingAs($this->owner)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'image', 'media_id' => $img->id, 'text' => 'New stock', 'repeat' => 'none'])->assertSessionHas('success');
    expect(collect($this->calls)->last()[2])->toMatchArray(['type' => 'image', 'caption' => 'New stock']);

    $agent = User::factory()->create();
    $this->workspace->users()->attach($agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $agent->switchWorkspace($this->workspace);
    $this->actingAs($agent)->get('/channels')->assertOk();
    $this->actingAs($agent)->post('/channel-posts', ['channel_id' => $mine->id, 'type' => 'text', 'text' => 'x', 'repeat' => 'none'])->assertForbidden();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->post("/channels/{$mine->id}/refresh")->assertNotFound();
});
