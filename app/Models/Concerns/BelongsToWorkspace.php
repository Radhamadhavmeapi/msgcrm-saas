<?php

namespace App\Models\Concerns;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Tenant-owned data. Reads are limited to the current workspace by a global scope, and new rows
 * get the current workspace_id. Cross-workspace access must say so explicitly:
 * Model::withoutGlobalScope(WorkspaceScope::class) (super admin tools only).
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::creating(function ($model) {
            $current = app(CurrentWorkspace::class)->id();

            if ($model->workspace_id === null) {
                $model->workspace_id = $current ?? throw new LogicException(
                    'Cannot create '.static::class.' without a current workspace.'
                );
            } elseif ($current !== null && (int) $model->workspace_id !== $current) {
                throw new LogicException('Cannot create '.static::class.' in another workspace.');
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
