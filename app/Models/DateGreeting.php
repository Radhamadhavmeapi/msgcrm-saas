<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class DateGreeting extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name', 'field_key', 'wa_number_id', 'template_id', 'text', 'time', 'timezone', 'is_active', 'last_run_on', 'sent_total'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_run_on' => 'date'];
    }
}
