<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $type open | won | lost
 * @property list<array<string, mixed>>|null $automations actions run when a deal enters the stage
 */
class PipelineStage extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['open', 'won', 'lost'];

    protected $fillable = ['workspace_id', 'pipeline_id', 'name', 'color', 'probability', 'type', 'sort', 'automations'];

    protected function casts(): array
    {
        return ['automations' => 'array', 'probability' => 'integer'];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }
}
