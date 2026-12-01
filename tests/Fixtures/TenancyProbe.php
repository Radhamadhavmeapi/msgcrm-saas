<?php

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/**
 * Minimal tenant-owned model used to prove the BelongsToWorkspace scope (table created in the test).
 */
class TenancyProbe extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tenancy_probes';

    protected $fillable = ['workspace_id', 'label'];
}
