<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class GroupPost extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'wa_number_id', 'name', 'group_jids', 'template_id', 'text', 'media_id', 'repeat', 'delay_min', 'delay_max', 'scheduled_at', 'status', 'cursor', 'results', 'runs', 'created_by'];

    protected function casts(): array
    {
        return ['group_jids' => 'array', 'results' => 'array', 'scheduled_at' => 'datetime'];
    }
}
