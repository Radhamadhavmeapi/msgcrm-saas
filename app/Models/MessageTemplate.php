<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $type
 * @property string|null $body
 * @property array<string, mixed>|null $payload
 */
class MessageTemplate extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    public const TYPES = ['text', 'image', 'video', 'audio', 'document', 'location', 'contact', 'poll', 'buttons', 'cta', 'list'];

    public const MEDIA_TYPES = ['image', 'video', 'audio', 'document'];

    protected $fillable = ['workspace_id', 'name', 'type', 'body', 'media_id', 'payload', 'created_by'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'body' => $this->body,
            'payload' => (object) ($this->payload ?? []),
            'media' => $this->media?->toCard(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
