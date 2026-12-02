<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A WhatsApp Channel this workspace manages (created here, or linked by invite link). */
class WaChannel extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'wa_number_id', 'jid', 'name', 'description', 'invite', 'followers', 'role', 'verified', 'followers_history', 'synced_at'];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'followers_history' => 'array', 'synced_at' => 'datetime'];
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(ChannelPost::class, 'wa_channel_id');
    }

    /** Owners and admins can post and edit. */
    public function canPost(): bool
    {
        return in_array($this->role, ['OWNER', 'ADMIN'], true);
    }

    /** @param array<string, mixed> $meta engine summary */
    public function applyMeta(array $meta): void
    {
        $history = $this->followers_history ?? [];
        if (isset($meta['subscribers']) && $meta['subscribers'] !== null) {
            $history[now()->toDateString()] = (int) $meta['subscribers'];
            $history = array_slice($history, -60, null, true);
        }
        $this->fill([
            'name' => mb_substr((string) ($meta['name'] ?? $this->name), 0, 120) ?: $this->name,
            'description' => $meta['description'] ?? $this->description,
            'invite' => $meta['invite'] ?? $this->invite,
            'followers' => isset($meta['subscribers']) ? (int) $meta['subscribers'] : $this->followers,
            'role' => $meta['role'] ?? $this->role,
            'verified' => (bool) ($meta['verified'] ?? $this->verified),
            'followers_history' => $history,
            'synced_at' => now(),
        ]);
    }
}
