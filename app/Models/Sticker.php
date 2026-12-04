<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sticker extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'media_id', 'hash', 'animated', 'tag', 'favourite', 'source', 'use_count', 'last_used_at'];

    protected function casts(): array
    {
        return ['animated' => 'boolean', 'favourite' => 'boolean', 'last_used_at' => 'datetime'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** Is this library file a sticker (so it goes out as a sticker from quick replies, flows and templates)? */
    public static function isSticker(?Media $media): bool
    {
        return $media !== null && $media->mime === 'image/webp' && static::withoutGlobalScopes()->where('media_id', $media->id)->exists();
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id, 'media_id' => $this->media_id, 'url' => $this->media ? route('media.file', $this->media_id) : null,
            'animated' => $this->animated, 'tag' => $this->tag, 'favourite' => $this->favourite, 'source' => $this->source,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}
