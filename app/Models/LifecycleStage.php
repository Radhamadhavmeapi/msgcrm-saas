<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class LifecycleStage extends Model
{
    use BelongsToWorkspace;

    public const DEFAULTS = [['Lead', '#0ea5e9'], ['Prospect', '#8b5cf6'], ['Customer', '#10b981'], ['Inactive', '#64748b']];

    protected $fillable = ['workspace_id', 'name', 'color', 'sort'];

    /** The current workspace's stages, seeding the four defaults the first time. */
    public static function ordered(): Collection
    {
        $stages = static::query()->orderBy('sort')->orderBy('id')->get();

        if ($stages->isEmpty()) {
            foreach (self::DEFAULTS as $i => [$name, $color]) {
                static::create(['name' => $name, 'color' => $color, 'sort' => $i]);
            }
            $stages = static::query()->orderBy('sort')->orderBy('id')->get();
        }

        return $stages;
    }
}
