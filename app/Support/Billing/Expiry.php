<?php

namespace App\Support\Billing;

use Carbon\CarbonInterface;

/** Days left on a plan, counted in whole calendar days in India time (0 = expires today, negative = expired). */
class Expiry
{
    public const TZ = 'Asia/Kolkata';

    public static function daysLeft(?CarbonInterface $expiresAt): ?int
    {
        if (! $expiresAt) {
            return null;
        }

        return (int) now(self::TZ)->startOfDay()->diffInDays($expiresAt->copy()->setTimezone(self::TZ)->startOfDay(), false);
    }

    /** green > 7 days, amber <= 7, red <= 3, grey expired. */
    public static function tone(?int $days): ?string
    {
        return match (true) {
            $days === null => null,
            $days < 0 => 'expired',
            $days <= 3 => 'red',
            $days <= 7 => 'amber',
            default => 'green',
        };
    }
}
