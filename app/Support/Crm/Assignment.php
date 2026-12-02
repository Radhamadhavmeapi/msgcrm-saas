<?php

namespace App\Support\Crm;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Permissions\WorkspacePermissions;
use Illuminate\Support\Carbon;

/**
 * Round-robin: the member who can work Live Chat, is marked available, is inside their working
 * hours (workspace time zone) and was assigned least recently.
 */
class Assignment
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public static function next(Workspace $ws, ?\Carbon\CarbonInterface $at = null): ?User
    {
        $now = ($at ?? now())->copy()->setTimezone($ws->timezone ?: 'Asia/Kolkata');

        return $ws->users()->get()
            ->filter(fn (User $u) => (bool) ($u->pivot->available ?? true)
                && WorkspacePermissions::can($u, $ws, 'inbox', WorkspacePermissions::MANAGE)
                && self::working(self::hours($u->pivot->working_hours ?? null), $now))
            ->sortBy(fn (User $u) => $u->pivot->last_assigned_at ? Carbon::parse($u->pivot->last_assigned_at)->timestamp : 0)
            ->first();
    }

    public static function touch(Workspace $ws, int $userId): void
    {
        $ws->users()->updateExistingPivot($userId, ['last_assigned_at' => now()]);
    }

    /** @return array<string, array{0: string, 1: string}>|null */
    public static function hours(mixed $raw): ?array
    {
        $h = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($h) && $h ? $h : null;
    }

    /** null hours = always working; a day missing from the map = off that day. */
    public static function working(?array $hours, \Carbon\CarbonInterface $local): bool
    {
        if ($hours === null) {
            return true;
        }
        $day = self::DAYS[$local->dayOfWeekIso - 1];
        [$from, $to] = $hours[$day] ?? [null, null];
        if (! $from || ! $to) {
            return false;
        }
        $t = $local->format('H:i');

        return $t >= $from && $t < $to;
    }
}
