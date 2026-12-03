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
 * @property Carbon|null $ssl_valid_until
 * @property Carbon|null $ssl_checked_at
 * @property string|null $ssl_check_error
 */
class ResellerDomain extends Model
{
    protected $fillable = ['reseller_id', 'domain', 'verification_token', 'verified_at', 'ssl_status', 'ssl_valid_until', 'ssl_checked_at', 'ssl_check_error', 'last_checked_at', 'last_error'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'ssl_valid_until' => 'datetime',
            'ssl_checked_at' => 'datetime',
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

    /** Days a certificate must still be valid for us to point emails at this domain. */
    public const SSL_MIN_DAYS = 7;

    /**
     * Safe to put in emails: DNS-verified, certificate provisioned, and a real TLS check found a
     * valid certificate with at least SSL_MIN_DAYS left (failing renewals fall back in time).
     */
    public function servesHttps(): bool
    {
        return $this->verified_at !== null
            && ! $this->reseller?->domainSleeping()
            && $this->ssl_status === 'active'
            && $this->ssl_valid_until !== null
            && $this->ssl_valid_until->isAfter(now()->addDays(self::SSL_MIN_DAYS));
    }

    /** DNS TXT record the reseller adds to prove they own the domain (brand-neutral name). */
    public function txtRecordName(): string
    {
        return '_domain-verify.'.$this->domain;
    }

    /** The old record name, still accepted so domains set up before 2026-12-13 keep verifying. */
    public function legacyTxtRecordName(): string
    {
        return '_msgcrm-verify.'.$this->domain;
    }
}
