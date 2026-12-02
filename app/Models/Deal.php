<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A deal (opportunity) in a pipeline. Separate from contacts: one contact can have several deals.
 *
 * @property string $status open | won | lost (follows the stage type)
 * @property Carbon|null $expected_close_on
 */
class Deal extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    protected $fillable = [
        'workspace_id', 'pipeline_id', 'stage_id', 'contact_id', 'company_id', 'owner_id', 'title', 'value', 'currency', 'expected_close_on',
        'probability', 'source', 'status', 'close_reason', 'closed_at', 'stage_entered_at', 'last_activity_at', 'position', 'created_by',
    ];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'expected_close_on' => 'date', 'closed_at' => 'datetime', 'stage_entered_at' => 'datetime', 'last_activity_at' => 'datetime', 'probability' => 'integer'];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class)->orderBy('sort')->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DealActivity::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ContactTask::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ContactNote::class)->latest('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DealFile::class)->latest('id');
    }

    /** Probability used for the weighted value: the deal's own, else its stage's. */
    public function effectiveProbability(): int
    {
        return $this->status === 'won' ? 100 : ($this->status === 'lost' ? 0 : ($this->probability ?? $this->stage?->probability ?? 0));
    }

    public function weightedValue(): float
    {
        return round((float) $this->value * $this->effectiveProbability() / 100, 2);
    }

    /** Record an activity on the deal's timeline. */
    public function log(string $type, array $data = [], ?int $userId = null): DealActivity
    {
        $this->forceFill(['last_activity_at' => now()])->saveQuietly();

        return DealActivity::create(['workspace_id' => $this->workspace_id, 'deal_id' => $this->id, 'user_id' => $userId ?? auth()->id(), 'type' => $type, 'data' => $data ?: null]);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        $this->loadMissing(['contact', 'owner:id,name', 'stage', 'tags']);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'value' => (float) $this->value,
            'weighted' => $this->weightedValue(),
            'currency' => $this->currency,
            'pipeline_id' => $this->pipeline_id,
            'stage_id' => $this->stage_id,
            'stage' => $this->stage?->only(['id', 'name', 'color', 'type']),
            'status' => $this->status,
            'probability' => $this->effectiveProbability(),
            'expected_close_on' => $this->expected_close_on?->toDateString(),
            'owner' => $this->owner?->only(['id', 'name']),
            'source' => $this->source,
            'close_reason' => $this->close_reason,
            'contact' => $this->contact ? ['id' => $this->contact->id, 'name' => $this->contact->name, 'phone' => $this->contact->phone, 'score' => $this->contact->score, 'last_message_at' => $this->contact->last_message_at?->toIso8601String()] : null,
            'tags' => $this->tags->map->only(['id', 'name', 'color'])->values(),
            'overdue_tasks' => (int) ($this->overdue_tasks_count ?? 0),
            'open_tasks' => (int) ($this->open_tasks_count ?? 0),
            'created_at' => $this->created_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
