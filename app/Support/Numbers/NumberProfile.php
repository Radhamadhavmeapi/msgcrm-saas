<?php

namespace App\Support\Numbers;

use App\Jobs\RefreshNumberProfile;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The number's own WhatsApp profile (name, About, business or personal), read from the engine and
 * kept on wa_numbers.wa_profile so pages never wait for WhatsApp. Refreshed on every connect and
 * when the detail page finds it older than 6 hours.
 */
class NumberProfile
{
    public const MAX_AGE_HOURS = 6;

    public static function refreshLater(WaNumber $number): void
    {
        RefreshNumberProfile::dispatch($number->id)->delay(now()->addSeconds(10));
    }

    public static function stale(WaNumber $number): bool
    {
        $at = $number->wa_profile['fetched_at'] ?? null;

        return $number->isConnected() && (! $at || now()->diffInHours(Carbon::parse($at), true) >= self::MAX_AGE_HOURS);
    }

    public static function refresh(WaNumber $number, WhatsAppEngine $engine): void
    {
        if (! $number->isConnected()) {
            return;
        }

        try {
            $p = $engine->profile($number);
        } catch (Throwable) {
            return; // keep the last known profile
        }

        $number->forceFill(['wa_profile' => [
            'name' => isset($p['name']) ? mb_substr((string) $p['name'], 0, 100) : null,
            'about' => isset($p['about']) ? mb_substr((string) $p['about'], 0, 200) : null,
            'business' => isset($p['business']) ? (bool) $p['business'] : null,
            'category' => isset($p['category']) ? mb_substr((string) $p['category'], 0, 100) : null,
            'fetched_at' => now()->toIso8601String(),
        ]])->save();
    }
}
