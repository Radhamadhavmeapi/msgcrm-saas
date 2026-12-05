<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Push\ChatAlerts;
use App\Support\Push\WebPushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Web Push for Live Chat: a new incoming message (members whose scope matches) or an @mention in an
 * internal note (the mentioned members). Only members who can view Live Chat, never the author.
 */
class SendChatPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    /** @param list<int> $mentioned */
    public function __construct(public int $conversationId, public string $kind, public string $preview, public array $mentioned = [], public ?int $authorId = null) {}

    public function handle(WebPushSender $sender): void
    {
        if (! WebPushSender::configured()) {
            return;
        }
        $c = Conversation::withoutGlobalScopes()->with(['contact', 'workspace', 'number' => fn ($q) => $q->withoutGlobalScopes()])->find($this->conversationId);
        if (! $c || ! $c->workspace || ($this->kind === 'incoming' && $c->muted_until?->isFuture())) {
            return; // muted chat: no push for new messages (mentions still notify)
        }

        $users = $c->workspace->users()->get()->filter(function (User $u) use ($c) {
            if ($u->id === $this->authorId || ! ChatAlerts::for($u)['push'] || ! WorkspacePermissions::can($u, $c->workspace, 'inbox')) {
                return false;
            }

            return $this->kind === 'mention' ? in_array($u->id, $this->mentioned, true) : ChatAlerts::wantsIncoming($u, $c->assigned_to);
        });
        if ($users->isEmpty()) {
            return;
        }

        $name = $c->contact?->name ?: $c->name ?: '+'.$c->phone;
        $sender->send(PushSubscription::whereIn('user_id', $users->pluck('id'))->get(), [
            'title' => $this->kind === 'mention' ? __(':name mentioned you', ['name' => $name])
                : ($c->number ? __('New message on :number from :name', ['number' => $c->number->tag(), 'name' => $name]) : $name),
            'body' => mb_substr($this->preview, 0, 160),
            'url' => '/live-chat?c='.$c->id,
            'tag' => 'conv-'.$c->id,
            'workspace' => $c->workspace_id,
        ]);
    }
}
