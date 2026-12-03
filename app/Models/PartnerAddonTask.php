<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fulfilment of a one-time partner add-on (landing page, user guide, Android app). Never blocks the panel or domain. */
class PartnerAddonTask extends Model
{
    protected $fillable = ['reseller_id', 'partner_charge_id', 'addon', 'status', 'note', 'assigned_to'];

    public const STATUSES = ['new', 'in_progress', 'done', 'cancelled'];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(PartnerCharge::class, 'partner_charge_id');
    }
}
