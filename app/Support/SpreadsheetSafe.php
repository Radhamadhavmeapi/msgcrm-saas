<?php

namespace App\Support;

/**
 * CSV / Excel formula-injection guard: a cell starting with = + - @ (or tab / CR) gets a leading
 * apostrophe so spreadsheet apps show it as text instead of running it. Plain numbers and phone
 * numbers ("+91 98765 43210", "-12.5") can't run anything, so they are left as they are.
 */
class SpreadsheetSafe
{
    public static function cell(mixed $v): mixed
    {
        if (! is_string($v) || ! preg_match('/^[=+\-@\t\r]/', $v)) {
            return $v;
        }
        if (preg_match('/^[+\-]?\d[\d ().\-]*$/', $v)) {
            return $v;
        }

        return "'".$v;
    }

    /** @param array<int|string, mixed> $row @return array<int|string, mixed> */
    public static function row(array $row): array
    {
        return array_map(self::cell(...), $row);
    }
}
