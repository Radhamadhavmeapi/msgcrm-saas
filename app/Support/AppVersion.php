<?php

namespace App\Support;

use Illuminate\Http\Request;

/** The Android app sends X-App-Version ("1.0.0+1" = version name + code) on every request. */
class AppVersion
{
    /** @return array{name: string, code: int}|null */
    public static function fromRequest(Request $request): ?array
    {
        $raw = trim((string) $request->header('X-App-Version'));
        if ($raw === '' || ! preg_match('/^(\d{1,3}(?:\.\d{1,3}){0,3})(?:\+(\d{1,9}))?$/', $raw, $m)) {
            return null;
        }

        return ['name' => $m[1], 'code' => isset($m[2]) ? (int) $m[2] : 0];
    }
}
