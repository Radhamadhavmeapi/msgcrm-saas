<?php

namespace App\Events;

use App\Models\WaNumber;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Live number status for the workspace (Numbers page, dashboard). QR / pairing code ride along
 * while linking; only members of the workspace can subscribe (routes/channels.php).
 */
class NumberUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $extra  e.g. ['qr' => ..., 'expires_in' => 20] or ['pairing_code' => ...]
     */
    public function __construct(
        public WaNumber $number,
        public array $extra = [],
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('workspace.'.$this->number->workspace_id)];
    }

    public function broadcastAs(): string
    {
        return 'number.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['number' => $this->number->toCard(), ...$this->extra];
    }
}
