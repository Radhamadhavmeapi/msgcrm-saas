<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Team\MemberAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $kind
 * @property string $status
 * @property array<int, int> $number_ids
 * @property array<string, mixed>|null $settings
 * @property array<string, mixed>|null $content
 * @property array<int, array<string, mixed>>|null $variants
 */
class Campaign extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    public const DEFAULTS = [
        'min_delay' => 8, 'max_delay' => 20,           // seconds between messages per number
        'per_number_hourly' => null, 'per_number_daily' => null,
        'batch_size' => 50, 'batch_pause' => 5,      // pause minutes after every batch_size sends
        'window_start' => null, 'window_end' => null, // "09:00" - "20:00"
        'timezone' => 'Asia/Kolkata',
        'stop_on_reply' => true,
    ];

    public const COUNTERS = ['total', 'sent', 'delivered', 'read', 'replied', 'failed', 'skipped'];

    protected $fillable = [
        'workspace_id', 'name', 'kind', 'status', 'status_reason', 'template_id', 'content', 'variants', 'number_ids', 'settings', 'audience',
        'scheduled_at', 'started_at', 'completed_at', 'paused_until', 'tick_token', 'last_tick_at', 'sent_since_pause', 'created_by',
    ];

    /** Campaigns a member limited to some numbers may see: those sending from at least one of their numbers. */
    public function scopeVisible(Builder $q): void
    {
        $ids = app(MemberAccess::class)->numberIds();
        if ($ids !== null) {
            $visible = static::query()->get(['id', 'number_ids'])->filter(fn ($c) => array_intersect(array_map('intval', $c->number_ids ?? []), $ids))->pluck('id')->all();
            $q->whereIn($q->qualifyColumn('id'), $visible ?: [0]);
        }
    }

    protected function casts(): array
    {
        return [
            'content' => 'array', 'variants' => 'array', 'number_ids' => 'array', 'settings' => 'array', 'audience' => 'array',
            'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'paused_until' => 'datetime', 'last_tick_at' => 'datetime',
        ];
    }

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(CampaignStep::class)->orderBy('position');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Recompute the delivery counters from the rows they summarise, so the header, the recipient
     * table and the per-number report can never disagree: sent/delivered/read come from the
     * campaign's messages, failed/skipped/replied from its recipients. `total` is the plan and is kept.
     */
    public function recount(): static
    {
        $m = Message::withoutGlobalScopes()->where('campaign_id', $this->id)->where('direction', 'out')
            ->selectRaw("sum(status <> 'failed') as sent, sum(delivered_at is not null) as delivered, sum(read_at is not null) as `read`")->first();
        $r = CampaignRecipient::withoutGlobalScopes()->where('campaign_id', $this->id)
            ->selectRaw("sum(status = 'failed') as failed, sum(status = 'skipped') as skipped, sum(replied_at is not null) as replied")->first();
        $counts = [
            'sent' => (int) $m?->sent, 'delivered' => (int) $m?->delivered, 'read' => (int) $m?->read,
            'failed' => (int) $r?->failed, 'skipped' => (int) $r?->skipped, 'replied' => (int) $r?->replied,
        ];

        if ($counts !== array_map('intval', $this->only(array_keys($counts)))) {
            static::withoutGlobalScopes()->whereKey($this->id)->update($counts);
            $this->forceFill($counts)->syncOriginalAttributes(array_keys($counts));
        }

        return $this;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['scheduled', 'running', 'paused'], true);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'status' => $this->status,
            'status_reason' => $this->status_reason,
            ...$this->only(self::COUNTERS),
            'pending' => max(0, $this->total - $this->sent - $this->failed - $this->skipped),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'paused_until' => $this->paused_until?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
