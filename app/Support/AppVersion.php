<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Android app identifies itself with X-App-Version ("1.0.0+1" = version name + code) on the requests its
 * JavaScript makes, and with "MsgCRMApp/1.0.0+1" at the end of the WebView's User-Agent on every request.
 */
class AppVersion
{
    private const PATTERN = '(\d{1,3}(?:\.\d{1,3}){0,3})(?:\+(\d{1,9}))?';

    /** @return array{name: string, code: int}|null */
    public static function fromRequest(Request $request): ?array
    {
        $raw = trim((string) $request->header('X-App-Version'));
        if ($raw !== '' && preg_match('/^'.self::PATTERN.'$/', $raw, $m)) {
            return ['name' => $m[1], 'code' => isset($m[2]) ? (int) $m[2] : 0];
        }
        if (preg_match('/\bMsgCRMApp\/'.self::PATTERN.'(?:\s|$)/', (string) $request->userAgent(), $m)) {
            return ['name' => $m[1], 'code' => isset($m[2]) ? (int) $m[2] : 0];
        }

        return null;
    }

    /** Remembers the version the signed-in user runs (Admin → Android App), at most once an hour per version. */
    public static function track(Request $request): void
    {
        $user = $request->user();
        $v = $user ? self::fromRequest($request) : null;
        if (! $v || ! Cache::add("app-seen:{$user->id}:{$v['code']}:{$v['name']}", 1, 3600)) {
            return;
        }
        DB::table('users')->where('id', $user->id)->update(['app_version_name' => $v['name'], 'app_version_code' => $v['code'], 'app_seen_at' => now()]);
    }
}
