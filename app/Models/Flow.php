<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array<string, mixed> $trigger
 * @property array<string, mixed> $graph
 * @property array<string, mixed>|null $published_graph
 */
class Flow extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    public const TRIGGERS = ['keyword', 'first_message', 'any_message', 'campaign_reply', 'button_reply', 'webhook'];

    protected $fillable = ['workspace_id', 'name', 'status', 'trigger', 'graph', 'published_graph', 'version', 'published_at', 'escape_keyword', 'timeout_minutes', 'webhook_token', 'entries', 'completions', 'handoffs', 'created_by'];

    protected function casts(): array
    {
        return ['trigger' => 'array', 'graph' => 'array', 'published_graph' => 'array', 'published_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FlowVersion::class)->orderByDesc('version');
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'trigger' => $this->trigger,
            'version' => $this->version,
            'published_at' => $this->published_at?->toIso8601String(),
            'entries' => $this->entries,
            'completions' => $this->completions,
            'handoffs' => $this->handoffs,
            'dirty' => $this->published_graph !== null && $this->published_graph != $this->graph,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
