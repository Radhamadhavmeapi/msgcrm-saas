<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Meta Conversions API event (Lead, QualifiedLead, CompleteRegistration, Purchase). */
class MetaCapiEvent extends Model
{
    protected $fillable = ['marketing_lead_id', 'event_name', 'event_id', 'status', 'attempts', 'http_status', 'events_received', 'fbtrace_id', 'error', 'test_event_code', 'payload', 'sent_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'sent_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(MarketingLead::class, 'marketing_lead_id');
    }
}
