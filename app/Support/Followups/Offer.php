<?php

namespace App\Support\Followups;

use App\Models\Coupon;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Follow-ups → Settings → "Current offer": offer text, a platform coupon, an end date and on/off. Fills
 * {{offer_text}}, {{coupon_code}} and {{offer_ends}}. A template that uses any of them is disabled (and never
 * sent) while the offer is off, incomplete, past its end date, or its coupon can no longer be used.
 */
class Offer
{
    public const VARS = ['coupon_code', 'offer_text', 'offer_ends'];

    /** @return array{enabled: bool, text: string, coupon: string, ends_at: ?string} */
    public static function settings(): array
    {
        return [
            'enabled' => (bool) Settings::get('followups.offer_enabled'),
            'text' => trim((string) Settings::get('followups.offer_text')),
            'coupon' => strtoupper(trim((string) Settings::get('followups.offer_coupon'))),
            'ends_at' => self::endsAt()?->toIso8601String(),
        ];
    }

    public static function endsAt(): ?CarbonImmutable
    {
        $raw = trim((string) Settings::get('followups.offer_ends_at'));
        try {
            return $raw === '' ? null : CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    public static function coupon(): ?Coupon
    {
        $code = self::settings()['coupon'];

        return $code === '' ? null : Coupon::whereNull('reseller_id')->where('code', $code)->first();
    }

    /** Null while the offer can be used; otherwise why offer templates are disabled. */
    public static function problem(): ?string
    {
        $s = self::settings();
        $ends = self::endsAt();
        $coupon = self::coupon();

        return match (true) {
            ! $s['enabled'] => __('The current offer is switched off.'),
            $s['text'] === '' => __('The current offer has no offer text.'),
            $s['coupon'] === '' => __('The current offer has no coupon.'),
            ! $coupon => __('Coupon :code does not exist.', ['code' => $s['coupon']]),
            ! $ends => __('The current offer has no end date.'),
            $ends->isPast() => __('The current offer ended on :date.', ['date' => self::label($ends)]),
            ! $coupon->is_active => __('Coupon :code is switched off.', ['code' => $coupon->code]),
            $coupon->valid_until && $coupon->valid_until->isPast() => __('Coupon :code has expired.', ['code' => $coupon->code]),
            $coupon->max_uses !== null && $coupon->used >= $coupon->max_uses => __('Coupon :code is used up.', ['code' => $coupon->code]),
            default => null,
        };
    }

    public static function active(): bool
    {
        return self::problem() === null;
    }

    /** @return array{coupon_code: string, offer_text: string, offer_ends: string} empty strings unless the offer is active */
    public static function vars(): array
    {
        if (! self::active()) {
            return array_fill_keys(self::VARS, '');
        }
        $s = self::settings();

        return ['coupon_code' => $s['coupon'], 'offer_text' => $s['text'], 'offer_ends' => self::label(self::endsAt())];
    }

    /** Values for template previews: the real offer when it is set, otherwise placeholders. */
    public static function sampleVars(): array
    {
        $s = self::settings();
        $ends = self::endsAt();

        return ['coupon_code' => $s['coupon'] ?: 'CODE20', 'offer_text' => $s['text'] ?: '20% off your first month', 'offer_ends' => $ends ? self::label($ends) : '31 Dec'];
    }

    /** "31 Dec" in the platform's time zone. */
    public static function label(?CarbonImmutable $at): string
    {
        return $at ? $at->setTimezone(Followups::tz())->format('j M') : '';
    }

    /** Does this text use an offer variable? */
    public static function uses(string ...$texts): bool
    {
        return (bool) preg_match('/\{\{\s*('.implode('|', self::VARS).')\s*\}\}/', implode("\n", $texts));
    }
}
