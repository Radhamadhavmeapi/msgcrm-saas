<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $wa_number_id
 * @property string $direction
 * @property string $status
 * @property string|null $body
 * @property string|null $wa_message_id
 */
class Message extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id', 'wa_number_id', 'contact_id', 'campaign_id', 'direction', 'type', 'body', 'media_id',
        'wa_message_id', 'remote_phone', 'remote_name', 'status', 'source', 'sent_by', 'reply_to_message_id', 'response_seconds', 'sent_at', 'delivered_at', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class)->withTrashed();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }
}
