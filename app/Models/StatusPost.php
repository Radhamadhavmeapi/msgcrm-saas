<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class StatusPost extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'wa_number_id', 'type', 'text', 'media_id', 'background', 'tag_id', 'scheduled_at', 'status', 'audience', 'error', 'sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
