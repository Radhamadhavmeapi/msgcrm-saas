<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaFolder extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name'];

    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'folder_id');
    }
}
