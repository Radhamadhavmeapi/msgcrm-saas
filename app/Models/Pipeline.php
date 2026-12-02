<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sales/support pipeline (e.g. Sales, Admissions) with its own ordered stages. */
class Pipeline extends Model
{
    use BelongsToWorkspace;

    /** Default stages: [name, colour, probability %, type]. */
    public const DEFAULT_STAGES = [
        ['New lead', '#0ea5e9', 10, 'open'], ['Qualified', '#6366f1', 30, 'open'], ['Proposal sent', '#8b5cf6', 60, 'open'],
        ['Negotiation', '#f59e0b', 80, 'open'], ['Won', '#10b981', 100, 'won'], ['Lost', '#64748b', 0, 'lost'],
    ];

    protected $fillable = ['workspace_id', 'name', 'sort', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class)->orderBy('sort')->orderBy('id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /** The workspace's pipelines, creating the default "Sales" pipeline on first use. */
    public static function ensureDefault(): self
    {
        if ($p = static::orderByDesc('is_default')->orderBy('sort')->orderBy('id')->first()) {
            return $p;
        }
        $p = static::create(['name' => __('Sales'), 'is_default' => true]);
        foreach (self::DEFAULT_STAGES as $i => [$name, $color, $prob, $type]) {
            $p->stages()->create(['name' => __($name), 'color' => $color, 'probability' => $prob, 'type' => $type, 'sort' => $i]);
        }

        return $p;
    }
}
