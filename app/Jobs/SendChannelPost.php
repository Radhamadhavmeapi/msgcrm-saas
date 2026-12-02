<?php

namespace App\Jobs;

use App\Models\ChannelPost;
use App\Models\Workspace;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Posts one channel update; recurring posts reschedule themselves. */
class SendChannelPost implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $postId) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $lock = Cache::lock('channel-post:'.$this->postId, 60);
        if (! $lock->get()) {
            return;
        }
        try {
            $post = ChannelPost::withoutGlobalScopes()->find($this->postId);
            if (! $post || ! in_array($post->status, ['scheduled', 'sending'], true)) {
                return;
            }
            $current->runAs(Workspace::findOrFail($post->workspace_id), fn () => $this->send($post, $engine));
        } finally {
            $lock->release();
        }
    }

    private function send(ChannelPost $post, WhatsAppEngine $engine): void
    {
        $channel = $post->channel()->with('number')->first();
        $error = null;
        $id = null;
        if (! $channel || ! $channel->number || $channel->number->status !== 'connected') {
            $error = 'number_not_connected';
        } else {
            // Link posts are text: WhatsApp builds the preview from the URL.
            $payload = OutboundPayload::text((string) $post->text, null, in_array($post->type, ['image', 'video'], true) ? $post->media : null, ['number' => $channel->number]);
            try {
                $id = $engine->sendToChannel($channel->number, $channel->jid, $payload);
            } catch (EngineException $e) {
                $error = Str::limit($e->getMessage(), 190);
            }
        }

        $next = $error === null ? match ($post->repeat) {
            'daily' => $post->scheduled_at?->copy()->addDay(),
            'weekly' => $post->scheduled_at?->copy()->addWeek(),
            default => null,
        } : null;
        while ($next && $next->isPast()) {
            $next = $post->repeat === 'daily' ? $next->addDay() : $next->addWeek();
        }

        $post->forceFill([
            'status' => $error ? 'failed' : ($next ? 'scheduled' : 'sent'),
            'error' => $error, 'wa_message_id' => $id ?? $post->wa_message_id, 'sent_at' => $error ? $post->sent_at : now(),
            'scheduled_at' => $next ?? $post->scheduled_at, 'runs' => $post->runs + ($error ? 0 : 1),
        ])->save();
    }
}
