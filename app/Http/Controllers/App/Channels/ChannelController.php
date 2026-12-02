<?php

namespace App\Http\Controllers\App\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\SendChannelPost;
use App\Models\ChannelPost;
use App\Models\Media;
use App\Models\WaChannel;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * WhatsApp Channels, limited to what WhatsApp Web (Baileys) supports: create or link a channel,
 * edit it, post now / scheduled / recurring (text, image, video, link), follower count, reactions.
 * WhatsApp does not give out follower lists, so they cannot be exported.
 */
class ChannelController extends Controller
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $numbers = WaNumber::orderBy('id')->get(['id', 'name', 'phone', 'status']);

        return Inertia::render('channels/index', [
            'numbers' => $numbers,
            'channels' => WaChannel::with('number:id,name,phone,status')->orderBy('name')->get()->map(fn (WaChannel $c) => [
                ...$c->only(['id', 'wa_number_id', 'jid', 'name', 'description', 'invite', 'followers', 'role', 'verified', 'followers_history']),
                'synced_at' => $c->synced_at?->toIso8601String(), 'can_post' => $c->canPost(),
                'number' => $c->number?->only(['id', 'name', 'phone', 'status']),
            ]),
            'posts' => ChannelPost::with('channel:id,name', 'media')->latest('id')->limit(50)->get()->map(fn (ChannelPost $p) => [
                ...$p->only(['id', 'wa_channel_id', 'type', 'text', 'repeat', 'status', 'error', 'runs']),
                'channel' => $p->channel?->name, 'media' => $p->media?->name,
                'scheduled_at' => $p->scheduled_at?->toIso8601String(), 'sent_at' => $p->sent_at?->toIso8601String(),
            ]),
            'timezone' => $current->get()->timezone,
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate(['number_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:2048']]);
        $n = $this->connected($data['number_id']);
        $meta = $this->engineCall(fn () => $this->engine->createChannel($n, $data['name'], $data['description'] ?? null));
        $channel = $this->save($n, $meta + ['role' => 'OWNER']);
        Audit::log('channel.created', $channel, ['name' => $channel->name]);

        return back()->with('success', __('Channel ":name" created.', ['name' => $channel->name]));
    }

    /** Link a channel that already exists (you must be its owner or admin to post). */
    public function link(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate(['number_id' => ['required', 'integer'], 'invite' => ['required', 'string', 'max:200']]);
        $n = $this->connected($data['number_id']);
        $meta = $this->engineCall(fn () => $this->engine->lookupChannel($n, $data['invite']), 'invite');
        $channel = $this->save($n, $meta);
        Audit::log('channel.linked', $channel, ['name' => $channel->name, 'role' => $channel->role]);

        return back()->with('success', $channel->canPost() ? __('Channel ":name" added.', ['name' => $channel->name]) : __('Channel ":name" added. This number is not an admin there, so you can see its follower count but not post.', ['name' => $channel->name]));
    }

    public function refresh(CurrentWorkspace $current, int $channel): RedirectResponse
    {
        $c = WaChannel::findOrFail($channel);
        $n = $this->connected($c->wa_number_id);
        $c->applyMeta($this->engineCall(fn () => $this->engine->channel($n, $c->jid)));
        $c->save();

        return back()->with('success', __('Channel refreshed: :n followers.', ['n' => number_format((int) $c->followers)]));
    }

    public function update(Request $request, CurrentWorkspace $current, int $channel): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $c = WaChannel::findOrFail($channel);
        abort_unless($c->canPost(), 403, __('Only channel admins can change this.'));
        $n = $this->connected($c->wa_number_id);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:2048'], 'photo_id' => ['nullable', 'integer']]);
        $changes = array_filter(['name' => $data['name'] ?? null, 'description' => $data['description'] ?? null], fn ($v) => $v !== null);
        if (! empty($data['photo_id'])) {
            $media = Media::where('kind', 'image')->findOrFail($data['photo_id']);
            $changes['photo'] = ['url' => $media->engineUrl(), 'mime' => $media->mime];
        }
        $this->engineCall(fn () => $this->engine->updateChannel($n, $c->jid, $changes));
        $c->fill(array_intersect_key($changes, array_flip(['name', 'description'])))->save();
        Audit::log('channel.updated', $c, ['fields' => array_keys($changes)]);

        return back()->with('success', __('Channel updated.'));
    }

    /** Stop managing it here (the channel itself stays on WhatsApp). */
    public function destroy(CurrentWorkspace $current, int $channel): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $c = WaChannel::findOrFail($channel);
        $c->delete();
        Audit::log('channel.unlinked', null, ['name' => $c->name]);

        return back()->with('success', __('Channel removed from this workspace. It still exists on WhatsApp.'));
    }

    public function reactions(int $channel): JsonResponse
    {
        $c = WaChannel::findOrFail($channel);
        $n = $this->connected($c->wa_number_id);
        $posts = $this->engineCall(fn () => $this->engine->channelReactions($n, $c->jid));

        return response()->json(['posts' => $posts]);
    }

    public function storePost(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'channel_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(ChannelPost::TYPES)],
            'text' => ['nullable', 'string', 'max:4096', 'required_if:type,text,link'],
            'media_id' => ['nullable', 'integer', 'required_if:type,image,video'],
            'repeat' => ['required', Rule::in(['none', 'daily', 'weekly'])],
            'schedule_at' => ['nullable', 'date'],
        ]);
        $c = WaChannel::findOrFail($data['channel_id']);
        if (! $c->canPost()) {
            throw ValidationException::withMessages(['channel_id' => __('This number is not an admin of the channel, so it cannot post.')]);
        }
        if ($data['type'] === 'link' && ! preg_match('~https?://\S+~i', (string) $data['text'])) {
            throw ValidationException::withMessages(['text' => __('Include the link (https://…) in the text.')]);
        }
        $media = null;
        if (in_array($data['type'], ['image', 'video'], true)) {
            $media = Media::where('kind', $data['type'])->find($data['media_id']);
            if (! $media) {
                throw ValidationException::withMessages(['media_id' => __('Choose a :type from your media library.', ['type' => __($data['type'])])]);
            }
        }
        $at = ! empty($data['schedule_at']) ? Carbon::parse($data['schedule_at'], $current->get()->timezone)->utc() : now();
        $post = ChannelPost::create([
            'wa_channel_id' => $c->id, 'type' => $data['type'], 'text' => $data['text'] ?? null, 'media_id' => $media?->id,
            'repeat' => $data['repeat'], 'scheduled_at' => $at, 'status' => $at->isFuture() ? 'scheduled' : 'sending', 'created_by' => $request->user()->id,
        ]);
        Audit::log('channel.post_created', $post, ['channel' => $c->id, 'type' => $post->type, 'repeat' => $post->repeat]);
        if ($post->status === 'sending') {
            SendChannelPost::dispatch($post->id);
        }

        return back()->with('success', $post->status === 'sending' ? __('Posting to the channel…') : __('Channel post scheduled.'));
    }

    public function cancelPost(CurrentWorkspace $current, int $post): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $p = ChannelPost::findOrFail($post);
        if (in_array($p->status, ['scheduled', 'sending'], true)) {
            $p->forceFill(['status' => 'cancelled'])->save();
        }

        return back();
    }

    /** @param array<string, mixed> $meta */
    private function save(WaNumber $n, array $meta): WaChannel
    {
        if (! preg_match('/^\d{5,30}@newsletter$/', (string) ($meta['id'] ?? ''))) {
            throw ValidationException::withMessages(['invite' => __('WhatsApp did not return a channel.')]);
        }
        $channel = WaChannel::firstOrNew(['wa_number_id' => $n->id, 'jid' => $meta['id']]);
        $channel->name ??= (string) ($meta['name'] ?? 'Channel');
        $channel->applyMeta($meta);
        $channel->save();

        return $channel;
    }

    private function connected(int $numberId): WaNumber
    {
        $n = WaNumber::findOrFail($numberId);
        if ($n->status !== 'connected') {
            throw ValidationException::withMessages(['number_id' => __('This number is not connected.')]);
        }

        return $n;
    }

    private function engineCall(callable $fn, string $field = 'number_id'): mixed
    {
        try {
            return $fn();
        } catch (EngineException $e) {
            throw ValidationException::withMessages([$field => match ($e->getCode()) {
                409 => __('This number is not connected.'),
                404 => __('No channel found for that link.'),
                422 => __('That does not look like a channel link.'),
                403 => __('WhatsApp refused: this number is not allowed to do that in the channel.'),
                default => __('WhatsApp did not respond (:reason).', ['reason' => $e->getMessage()]),
            }]);
        }
    }
}
