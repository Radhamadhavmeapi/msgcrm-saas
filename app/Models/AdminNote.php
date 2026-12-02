<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Internal note by platform staff on a user, workspace or reseller (never shown to customers). */
class AdminNote extends Model
{
    protected $fillable = ['notable_type', 'notable_id', 'user_id', 'body', 'pinned'];

    protected function casts(): array
    {
        return ['pinned' => 'boolean'];
    }

    public function notable(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return ['id' => $this->id, 'body' => $this->body, 'pinned' => $this->pinned, 'author' => $this->author?->name, 'created_at' => $this->created_at?->toIso8601String()];
    }
}
