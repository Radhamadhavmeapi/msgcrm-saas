<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A demo / partner request from the marketing site (platform level, not workspace scoped). */
class MarketingLead extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reasons' => 'array', 'interests' => 'array', 'services' => 'array', 'checks' => 'array',
            'signed_up_at' => 'datetime', 'paid_at' => 'datetime', 'paid_amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function capiEvents(): HasMany
    {
        return $this->hasMany(MetaCapiEvent::class);
    }

    public function isQualified(): bool
    {
        return $this->status === 'qualified';
    }
}
