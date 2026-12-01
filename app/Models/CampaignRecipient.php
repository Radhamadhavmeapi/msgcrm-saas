<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignRecipient extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['campaign_id', 'workspace_id', 'contact_id', 'phone', 'variant', 'wa_number_id', 'status', 'step', 'next_at', 'error', 'message_id', 'sent_at', 'delivered_at', 'read_at', 'replied_at'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime', 'replied_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }
}
