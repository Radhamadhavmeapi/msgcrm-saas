<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelPost extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['text', 'image', 'video', 'link'];

    protected $fillable = ['workspace_id', 'wa_channel_id', 'type', 'text', 'media_id', 'repeat', 'scheduled_at', 'status', 'error', 'wa_message_id', 'sent_at', 'runs', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(WaChannel::class, 'wa_channel_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
