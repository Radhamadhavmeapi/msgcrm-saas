<?php

namespace App\Events;

use App\Models\Campaign;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Live campaign progress for the workspace (campaign pages). */
class CampaignUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Campaign $campaign) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('workspace.'.$this->campaign->workspace_id)];
    }

    public function broadcastAs(): string
    {
        return 'campaign.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['campaign' => $this->campaign->toCard()];
    }
}
