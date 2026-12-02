<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    protected $fillable = ['support_ticket_id', 'user_id', 'side', 'internal', 'body', 'attachments'];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'attachments' => 'array'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, mixed> */
    public function toCard(string $downloadBase): array
    {
        return [
            'id' => $this->id, 'side' => $this->side, 'internal' => $this->internal, 'body' => $this->body, 'author' => $this->author?->name,
            'attachments' => collect($this->attachments ?? [])->values()->map(fn ($a, $i) => ['name' => $a['name'], 'size' => $a['size'] ?? null, 'url' => "{$downloadBase}/messages/{$this->id}/files/{$i}"])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
