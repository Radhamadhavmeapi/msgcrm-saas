<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class KnowledgeChunk extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'knowledge_source_id', 'content', 'embedding'];
}
