<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['flow_id', 'version', 'graph', 'created_by'];

    protected function casts(): array
    {
        return ['graph' => 'array'];
    }
}
