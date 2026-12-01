<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlowSession extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'flow_id', 'wa_number_id', 'contact_id', 'phone', 'status', 'state', 'node', 'expires_at'];

    protected function casts(): array
    {
        return ['state' => 'array', 'expires_at' => 'datetime'];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class)->withTrashed();
    }
}
