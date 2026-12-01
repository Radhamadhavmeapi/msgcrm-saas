<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;

/** Phone normalisation: any human input -> E.164 digits without "+" (default region India). */
class Phone
{
    public static function normalize(?string $raw, string $region = 'IN'): ?string
    {
        $raw = trim((string) $raw);

        if ($raw === '' || ! preg_match('/\d/', $raw)) {
            return null;
        }

        // "0091…" / "91…" without "+" are common in Indian spreadsheets.
        $clean = preg_replace('/[^\d+]/', '', $raw);
        if (str_starts_with($clean, '00')) {
            $clean = '+'.substr($clean, 2);
        } elseif (! str_starts_with($clean, '+') && strlen($clean) > 10 && ! str_starts_with($clean, '0')) {
            $clean = '+'.$clean;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($clean, $region);
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isPossibleNumber($number)) {
            return null;
        }

        return $number->getCountryCode().$number->getNationalNumber();
    }
}
