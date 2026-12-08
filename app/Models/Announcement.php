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
    protected $fillable = ['title', 'body', 'level', 'plan_ids', 'reseller_ids', 'roles', 'show_banner', 'display', 'in_changelog', 'starts_at', 'ends_at', 'is_active', 'created_by'];

    public const ROLES = ['owner', 'admin', 'manager', 'agent', 'viewer'];

    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
            'reseller_ids' => 'array',
            'roles' => 'array',
            'in_changelog' => 'boolean',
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

    /**
     * Who sees it: plan (any listed), reseller (listed ids; 0 = direct customers) and the member's role.
     * Empty lists mean everyone.
     */
    public function targets(?Workspace $workspace, ?string $role = null): bool
    {
        $planOk = empty($this->plan_ids) || ($workspace && in_array($workspace->plan_id, $this->plan_ids, true));
        $resellerOk = empty($this->reseller_ids) || ($workspace && in_array((int) ($workspace->reseller_id ?? 0), array_map('intval', $this->reseller_ids), true));
        $roleOk = empty($this->roles) || ($role !== null && in_array($role, $this->roles, true));

        return $planOk && $resellerOk && $roleOk;
    }
}
