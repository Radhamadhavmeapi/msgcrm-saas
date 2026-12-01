<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $reseller_id
 * @property string $domain
 * @property string $verification_token
 * @property Carbon|null $verified_at
 * @property string $ssl_status
 */
class ResellerDomain extends Model
{
    protected $fillable = ['reseller_id', 'domain', 'verification_token', 'verified_at', 'ssl_status', 'last_checked_at', 'last_error'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $domain) {
            $domain->domain = Str::lower($domain->domain);
            $domain->verification_token ??= Str::random(32);
        });
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /** DNS TXT record the reseller adds to prove they own the domain. */
    public function txtRecordName(): string
    {
        return '_msgcrm-verify.'.$this->domain;
    }
}
