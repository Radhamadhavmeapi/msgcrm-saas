<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group of numbers (e.g. "Ahmedabad", "Mumbai"); members can be limited to one branch. */
class Branch extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name'];

    public function numbers(): HasMany
    {
        return $this->hasMany(WaNumber::class);
    }
}
