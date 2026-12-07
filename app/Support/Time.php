<?php

namespace App\Support;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Every time a person sees. The database keeps UTC; we show:
 *  - admin alerts / admin panel: always IST (Asia/Kolkata);
 *  - customer screens, e-mails, exports: the workspace's own time zone (IST when none is set).
 * One format everywhere: "7 Dec 2026, 11:16 PM IST". Relative time ("14 min ago") only next to it.
 */
class Time
{
    public const ADMIN_TZ = 'Asia/Kolkata';

    public static function zone(?Workspace $workspace = null): string
    {
        $tz = $workspace?->timezone;
        if (! $tz) {
            try {
                $tz = app(CurrentWorkspace::class)->get()?->timezone;
            } catch (Throwable) {
                $tz = null;
            }
        }

        return self::valid($tz) ? $tz : self::ADMIN_TZ;
    }

    public static function valid(?string $tz): bool
    {
        return $tz !== null && $tz !== '' && in_array($tz, DateTimeZone::listIdentifiers(), true);
    }

    /** "7 Dec 2026, 11:16 PM IST" (null for null). */
    public static function full(CarbonInterface|string|null $at, ?string $tz = null): ?string
    {
        if ($at === null || $at === '') {
            return null;
        }
        $at = ($at instanceof CarbonInterface ? $at->copy() : Carbon::parse($at))->setTimezone($tz ?: self::zone());

        return $at->format('j M Y, g:i A ').self::abbr($at);
    }

    /** "7 Dec 2026" in the given zone. */
    public static function date(CarbonInterface|string|null $at, ?string $tz = null): ?string
    {
        if ($at === null || $at === '') {
            return null;
        }

        return ($at instanceof CarbonInterface ? $at->copy() : Carbon::parse($at))->setTimezone($tz ?: self::zone())->format('j M Y');
    }

    /** "7 Dec 2026, 11:16 PM IST (14 min ago)". */
    public static function withAgo(CarbonInterface|string|null $at, ?string $tz = null): ?string
    {
        if ($at === null || $at === '') {
            return null;
        }
        $c = $at instanceof CarbonInterface ? $at : Carbon::parse($at);

        return self::full($c, $tz).' ('.$c->diffForHumans().')';
    }

    /** Admin-facing: always IST. */
    public static function admin(CarbonInterface|string|null $at, bool $ago = false): ?string
    {
        return $ago ? self::withAgo($at, self::ADMIN_TZ) : self::full($at, self::ADMIN_TZ);
    }

    /** For CSV exports: unambiguous, in the workspace zone, e.g. "2026-12-07 23:16:00 IST". */
    public static function export(CarbonInterface|string|null $at, ?string $tz = null): ?string
    {
        if ($at === null || $at === '') {
            return null;
        }
        $at = ($at instanceof CarbonInterface ? $at->copy() : Carbon::parse($at))->setTimezone($tz ?: self::zone());

        return $at->format('Y-m-d H:i:s ').self::abbr($at);
    }

    /** Zone abbreviation; PHP has none for some zones ("+04"), then use "GMT+4". */
    private static function abbr(CarbonInterface $at): string
    {
        if ($at->getTimezone()->getName() === self::ADMIN_TZ) {
            return 'IST';
        }
        $t = $at->format('T');

        return preg_match('/^[+-]\d+$/', $t) ? 'GMT'.$at->format('P') : $t;
    }
}
