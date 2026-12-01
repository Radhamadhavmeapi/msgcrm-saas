<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat thread = one of our numbers x one customer phone.
 *
 * @property int $wa_number_id
 * @property string $phone
 */
class Conversation extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'wa_number_id', 'contact_id', 'phone', 'name', 'status', 'assigned_to', 'unread_count', 'last_message_at', 'last_message_preview', 'last_direction', 'awaiting_since', 'resolved_at', 'resolved_by'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'awaiting_since' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(ChatLabel::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ConversationNote::class);
    }

    /** All messages of this thread (campaign sends included). */
    public function messages(): Builder
    {
        return Message::query()->where('wa_number_id', $this->wa_number_id)->where('remote_phone', $this->phone);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'name' => $this->contact?->name ?: $this->name,
            'contact_id' => $this->contact_id,
            'number_id' => $this->wa_number_id,
            'number' => $this->number ? ($this->number->name ?: $this->number->phone) : null,
            'status' => $this->status,
            'assigned_to' => $this->assignee?->only(['id', 'name']),
            'unread' => $this->unread_count,
            'preview' => $this->last_message_preview,
            'last_direction' => $this->last_direction,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'awaiting_since' => $this->awaiting_since?->toIso8601String(),
            'labels' => $this->labels->map->only(['id', 'name', 'color'])->values(),
            'opted_out' => (bool) $this->contact?->opted_out_at,
        ];
    }
}
