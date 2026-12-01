<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeSource extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name', 'type', 'location', 'status', 'error', 'chunks', 'characters'];

    public function pieces(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }
}
