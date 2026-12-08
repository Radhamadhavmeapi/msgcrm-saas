<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A conversation changed (new message, status, assignment, receipt) — Live Chat updates live. */
class InboxUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $conversation
     * @param  array<string, mixed>|null  $message
     */
    public function __construct(public int $workspaceId, public array $conversation, public ?array $message = null, public array $channels = []) {}

    /** The workspace channel (full-access members), or the given personal channels of agents limited to some numbers. */
    public function broadcastOn(): array
    {
        return $this->channels ? array_map(fn ($c) => new PrivateChannel($c), $this->channels) : [new PrivateChannel('workspace.'.$this->workspaceId)];
    }

    public function broadcastAs(): string
    {
        return 'inbox.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['conversation' => $this->conversation, 'message' => $this->message];
    }
}
