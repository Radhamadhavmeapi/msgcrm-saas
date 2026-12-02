<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A follow-up step of a drip campaign (step 0 is the campaign's own template). */
class CampaignStep extends Model
{
    protected $fillable = ['campaign_id', 'position', 'template_id', 'text', 'delay_minutes'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class)->withoutGlobalScopes();
    }
}
