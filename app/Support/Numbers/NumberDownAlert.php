<?php

namespace App\Support\Numbers;

use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Notifications\NumberDownNotification;
use App\Support\Alerts\Watchdog;
use App\Support\Branding\BrandContext;
use App\Support\Platform\PlatformWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The ONE customer alert when a customer's number goes down (WhatsApp + e-mail + in-app, to the workspace owner):
 *  - logged out: at once; other drops: only after 30 minutes still down (short drops that reconnect: nothing);
 *  - at most once per number per day (IST), one per incident: no reminders, nothing after a reconnect;
 *  - only 09:00–21:00 IST; outside it, the next run after 09:00 sends it;
 *  - Platform sender numbers are the admin's business (admin alerts), never this.
 */
class NumberDownAlert
{
    public const TZ = 'Asia/Kolkata';

    public const FROM = '09:00';

    public const UNTIL = '21:00';

    public const DOWN_MINUTES = 30;

    public static function isPlatform(WaNumber $n): bool
    {
        return in_array($n->id, array_filter([PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()]), true);
    }

    public static function inWindow(?CarbonImmutable $at = null): bool
    {
        $t = ($at ?? CarbonImmutable::now())->setTimezone(self::TZ)->format('H:i');

        return $t >= self::FROM && $t < self::UNTIL;
    }

    /** Numbers whose owner should get the alert now, with the event that took them down. @return Collection<int, array{0: WaNumber, 1: WaNumberEvent}> */
    public static function due(): Collection
    {
        if (! self::inWindow()) {
            return collect();
        }
        $today = CarbonImmutable::now(self::TZ)->startOfDay();

        return WaNumber::withoutGlobalScopes()->with('workspace.owner')->whereNull('deleted_at')->whereNotNull('first_linked_at')
            ->whereIn('status', ['logged_out', 'disconnected', 'connecting'])
            ->get()
            ->reject(fn (WaNumber $n) => self::isPlatform($n) || ($n->down_alerted_at && $n->down_alerted_at->gte($today)))
            ->map(function (WaNumber $n) {
                $e = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $n->id)->whereNotIn('type', ['paused', 'resumed'])->latest('id')->first();
                if (! $e || ! in_array($e->type, WaNumberEvent::DOWN, true) || in_array($e->reason, Watchdog::INTENTIONAL, true)) {
                    return null;
                }
                // Already told about this incident (no reminders), or an old one (never a backlog).
                if (($n->down_alerted_at && $e->created_at->lte($n->down_alerted_at)) || $e->created_at->lt(now()->subDay())) {
                    return null;
                }
                $loggedOut = $n->status === 'logged_out';
                // Other drops: still down after 30 minutes (from the first drop of this incident).
                if (! $loggedOut && self::downSince($n)->gt(now()->subMinutes(self::DOWN_MINUTES))) {
                    return null;
                }

                return [$n, $e];
            })->filter()->values();
    }

    /** When the current outage started: the first down event after the last time it was connected. */
    public static function downSince(WaNumber $n): CarbonImmutable
    {
        $up = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $n->id)->where('type', 'connected')->max('created_at');
        $first = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $n->id)->whereIn('type', WaNumberEvent::DOWN)
            ->when($up, fn ($q) => $q->where('created_at', '>', $up))->min('created_at');

        return CarbonImmutable::parse($first ?? now());
    }

    public static function send(WaNumber $n, WaNumberEvent $e): bool
    {
        $n->forceFill(['down_alerted_at' => now()])->save(); // once, even if sending fails
        $owner = $n->workspace?->owner;
        if (! $owner) {
            return false;
        }
        try {
            $notice = new NumberDownNotification($n, $n->status === 'logged_out', CarbonImmutable::parse($e->created_at));
            $n->workspace ? BrandContext::forWorkspace($n->workspace, fn () => $owner->notify($notice)) : $owner->notify($notice);
        } catch (Throwable $ex) {
            report($ex);

            return false;
        }

        return true;
    }
}
