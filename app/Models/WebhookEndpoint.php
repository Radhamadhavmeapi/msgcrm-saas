<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    use BelongsToWorkspace;

    public const EVENTS = ['message.incoming', 'message.status', 'number.status', 'contact.created', 'campaign.completed', 'flow.completed', 'flow.handoff', 'form.submitted', 'deal.stage_changed', 'deal.won', 'deal.lost'];

    protected $fillable = ['workspace_id', 'url', 'secret', 'legacy_signature_header', 'events', 'is_active', 'failures', 'last_success_at', 'last_failure_at'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'legacy_signature_header' => 'boolean', 'events' => 'array', 'is_active' => 'boolean', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime'];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
