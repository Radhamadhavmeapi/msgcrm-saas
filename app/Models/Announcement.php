<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property string $level
 * @property list<int>|null $plan_ids
 */
class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'level', 'plan_ids', 'show_banner', 'starts_at', 'ends_at', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
            'show_banner' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /** Active right now. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function targets(?Workspace $workspace): bool
    {
        return $this->plan_ids === null || $this->plan_ids === [] || ($workspace && in_array($workspace->plan_id, $this->plan_ids, true));
    }
}
