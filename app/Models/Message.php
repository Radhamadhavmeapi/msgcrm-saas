<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Scopes\NumberAccessScope;
use App\Support\Messaging\Interactive;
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
        'workspace_id', 'wa_number_id', 'contact_id', 'campaign_id', 'direction', 'type', 'body', 'interactive', 'media_id', 'starred_at', 'hidden_at', 'reactions', 'meta',
        'wa_message_id', 'remote_phone', 'remote_name', 'status', 'source', 'sent_by', 'reply_to_message_id', 'response_seconds', 'sent_at', 'delivered_at', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'interactive' => 'array',
            'reactions' => 'array',
            'meta' => 'array',
            'starred_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new NumberAccessScope('wa_number_id'));
        // An interactive message we just sent: its structure and delivery (native / fallback / text) were noted by
        // WhatsAppEngine::send under its WhatsApp id; every sender stores the row itself, so attach them here.
        static::creating(function (Message $m) {
            if ($m->direction === 'out' && $m->type === 'interactive' && $m->interactive === null && $m->wa_message_id) {
                $m->interactive = Interactive::pullSent((string) $m->wa_message_id);
            }
        });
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

    /**
     * What to show when a message has no text: menus, replies and votes from before the engine read their content
     * (Dec 2026), or types we do not read. Messages with text show the text.
     */
    public function label(): string
    {
        $body = trim((string) $this->body);
        if ($body !== '') {
            return $body;
        }

        return match ($this->type) {
            'list' => __('List menu (content not saved)'),
            'interactive', 'buttons' => __('Buttons message (content not saved)'),
            'template' => __('Template message (content not saved)'),
            'listResponse', 'buttonsResponse', 'templateButtonReply', 'interactiveResponse' => __('Menu reply (choice not saved)'),
            'pollUpdate' => __('Poll vote'),
            'image' => __('Photo'), 'video' => __('Video'), 'audio', 'ptt' => __('Voice message'), 'document' => __('Document'), 'sticker' => __('Sticker'),
            'location' => __('Location'), 'contact' => __('Contact card'), 'reaction' => __('Reaction'),
            default => '['.$this->type.']',
        };
    }
}
