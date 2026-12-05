<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * One alert to one recipient on one channel (Admin → System → Admin alerts → Delivery log). Kept 90 days.
 *
 * @property int $id
 * @property string $event
 * @property string $channel
 * @property string $recipient
 * @property string $status queued | sent | failed | bundled | fallback | skipped
 * @property ?string $subject
 * @property ?string $body
 * @property ?array<string, mixed> $payload
 * @property bool $critical
 * @property int $attempts
 * @property ?string $error
 * @property ?int $bundle_id
 * @property ?Carbon $send_after
 * @property ?Carbon $sent_at
 * @property Carbon $created_at
 */
class AdminAlertDelivery extends Model
{
    use Prunable;

    protected $fillable = ['event', 'channel', 'recipient', 'status', 'subject', 'body', 'payload', 'critical', 'attempts', 'error', 'bundle_id', 'send_after', 'sent_at', 'sender_number_id', 'wa_message_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'critical' => 'boolean', 'send_after' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(90));
    }
}
