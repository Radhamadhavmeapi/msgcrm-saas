<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuickReply extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'shortcut', 'title', 'body', 'media_id'];

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
