<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class WaGroup extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'wa_number_id', 'jid', 'subject', 'description', 'size', 'is_admin', 'announce', 'synced_at'];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'announce' => 'boolean', 'synced_at' => 'datetime'];
    }
}
