<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A direct MsgCRM person in Admin → Follow-ups (platform level, not workspace scoped). */
class FollowupPerson extends Model
{
    protected $table = 'followup_people';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'stages' => 'array', 'stage_since' => 'array', 'had_demo' => 'boolean', 'revenue' => 'decimal:2',
            'signed_up_at' => 'datetime', 'first_seen_at' => 'datetime', 'last_contacted_at' => 'datetime', 'first_followup_at' => 'datetime',
            'snoozed_until' => 'datetime', 'done_at' => 'datetime', 'replied_at' => 'datetime', 'auto_stopped_at' => 'datetime',
            'paid_at' => 'datetime', 'synced_at' => 'datetime',
            'wa_consent' => 'boolean', 'journey_started_at' => 'datetime', 'journey_wa_off_at' => 'datetime', 'email_unsub_at' => 'datetime',
            'journey_test' => 'boolean', 'journey' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(MarketingLead::class, 'marketing_lead_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FollowupMessage::class);
    }

    /** @return list<string> */
    public function stageKeys(): array
    {
        return array_values((array) $this->stages);
    }

    public function contactable(): bool
    {
        return ! $this->done_at && (! $this->snoozed_until || $this->snoozed_until->isPast());
    }
}
