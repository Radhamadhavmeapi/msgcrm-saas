<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ChatLabel extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name', 'color'];
}
