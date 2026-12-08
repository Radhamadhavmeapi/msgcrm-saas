<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The customer is typing / online / last seen (only for chats an agent has open). Not stored, just shown. */
class ChatPresence implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array{state: string, last_seen: ?string, at: string}  $presence */
    public function __construct(public int $workspaceId, public int $conversationId, public array $presence, public array $channels = []) {}

    public function broadcastOn(): array
    {
        return $this->channels ? array_map(fn ($c) => new PrivateChannel($c), $this->channels) : [new PrivateChannel('workspace.'.$this->workspaceId)];
    }

    public function broadcastAs(): string
    {
        return 'inbox.presence';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, ...$this->presence];
    }
}
