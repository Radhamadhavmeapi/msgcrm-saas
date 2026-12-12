<?php

namespace App\Support\Alerts;

use App\Models\PlatformAlert;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Support\Facades\Log;

/**
 * Turns watchdog results into admin notifications, de-duplicated by key:
 *  - new problem → "pending"; notified on the next run if it is still there for checks that must be
 *    confirmed (site / engine / queue), at once for the rest;
 *  - still there → a reminder every alerts.remind_hours (0 = never);
 *  - gone → "resolved" message (only if we told anyone about it).
 * Delivery goes through the Admin alerts module (AdminAlerts::fire): recipients, channels per event,
 * quiet hours and the protected WhatsApp queue are set in Admin → System → Admin alerts.
 */
class AlertDispatcher
{
    /** Customer numbers: one reminder an hour at most while the incident lasts. */
    public const NUMBER_REMIND_MINUTES = 60;

    /** Customer numbers: connected this long before "back online" is sent (and the incident closes). */
    public const NUMBER_STABLE_MINUTES = 5;

    public static function remindMinutes(string $key): int
    {
        if (str_starts_with($key, 'number_down:')) {
            return self::NUMBER_REMIND_MINUTES;
        }
        if (self::settles($key)) {
            return 0; // one alert per incident
        }

        return max(0, (int) Settings::get('alerts.remind_hours')) * 60;
    }

    /** Admin alerts events raised by the watchdog: the master admin's "Admin system alerts" notification switches apply. */
    public const SYSTEM_EVENTS = ['platform_down', 'sender_disconnected', 'sender_silent', 'numbers_down', 'resources', 'backup_failed', 'ssl', 'queue_failures'];

    /** @var list<array{event: string, alert: PlatformAlert}> */
    public array $sent = [];

    /** @param array<string, array{level: string, title: string, detail: ?string}> $problems */
    public function apply(array $problems): void
    {
        $open = PlatformAlert::whereIn('status', ['pending', 'active'])->get()->keyBy('key');

        foreach ($problems as $key => $p) {
            $a = $open[$key] ?? null;
            if (! $a) {
                $a = PlatformAlert::create(['key' => $key, 'level' => $p['level'], 'title' => mb_substr($p['title'], 0, 200), 'detail' => $p['detail'] ? mb_substr($p['detail'], 0, 1000) : null,
                    'status' => 'pending', 'checks' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);
            } else {
                $a->fill(['level' => $p['level'], 'title' => mb_substr($p['title'], 0, 200), 'detail' => $p['detail'] ? mb_substr($p['detail'], 0, 1000) : null, 'last_seen_at' => now(), 'checks' => $a->checks + 1])->save();
            }

            $confirmTwice = in_array(strtok($key, ':'), Watchdog::CONFIRM_TWICE, true);
            $settling = self::settles($key) && $a->first_seen_at->gt(now()->subMinutes(Watchdog::SETTLE_MINUTES));
            if ($a->status === 'pending' && ! $settling && (! $confirmTwice || $a->checks >= 2)) {
                $a->forceFill(['status' => 'active', 'notified_at' => now()])->save();
                $this->notify('alert', $a);
            } elseif ($a->status === 'active' && ($minutes = self::remindMinutes($key)) > 0
                && ($a->reminded_at ?? $a->notified_at)?->lt(now()->subMinutes($minutes))) {
                $a->forceFill(['reminded_at' => now()])->save();
                $this->notify('reminder', $a);
            }
        }

        foreach ($open as $key => $a) {
            if (isset($problems[$key])) {
                continue;
            }
            if ($a->status === 'pending') {
                if (self::settles($key)) {
                    Log::info('alert: incident over in under '.Watchdog::SETTLE_MINUTES.' min, nothing sent', ['key' => $key, 'title' => $a->title, 'first_seen_at' => (string) $a->first_seen_at]);
                }
                $a->delete(); // a blip nobody was told about

                continue;
            }
            // A number must stay up for 5 minutes before it is "back online": repeat drops are one incident.
            if ((str_starts_with($key, 'number_down:') || self::settles($key)) && $a->last_seen_at?->gt(now()->subMinutes(self::NUMBER_STABLE_MINUTES))) {
                continue;
            }
            $a->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
            $this->notify('resolved', $a);
        }
    }

    public static function settles(string $key): bool
    {
        return in_array(strtok($key, ':'), Watchdog::SETTLE, true);
    }

    public function notify(string $event, PlatformAlert $a): void
    {
        // Only what needs the master admin (Watchdog::FOR_ADMIN, the Platform sender numbers); customer numbers never:
        // their owner gets their own alert (NumberDownAlert).
        if (! self::forAdmin($a->key) || str_starts_with($a->key, 'abuse:')) {
            return; // abuse: already sent once by PlatformEvents ("abuse" event); here only the banner
        }
        $this->sent[] = ['event' => $event, 'alert' => $a];
        [$subject, $text] = self::message($event, $a);
        [$icon, $title] = array_map('trim', explode(':', $subject, 2) + [1 => $a->title]);
        $alertEvent = self::eventFor($a->key);
        $detail = $event === 'resolved' ? explode("\n", $text)[0] : (string) $a->detail;
        $vars = ['icon' => $icon, 'title' => $title, 'detail' => $detail];
        if ($alertEvent === 'sender_disconnected') {
            $vars = ['number' => $event === 'resolved' ? $a->title.' (back online ✅)' : $a->title, 'detail' => $detail];
        }
        AdminAlerts::fire($alertEvent, $vars, [['Status', $icon], ['Problem', $a->title], ['Detail', $detail], ['First seen', Time::admin($a->first_seen_at, true)]],
            '/admin/system', ['tag' => 'alert-'.substr(md5($a->key), 0, 10)]);
    }

    public static function forAdmin(string $key): bool
    {
        $prefix = strtok($key, ':');

        return $prefix === 'number_down' ? ! self::customerNumber($key) : in_array($prefix, Watchdog::FOR_ADMIN, true);
    }

    /** A "number_down:<id>" incident of a customer number (not the Platform sender or its fallback). */
    public static function customerNumber(string $key): bool
    {
        return str_starts_with($key, 'number_down:') && ! in_array((int) substr($key, 12), array_filter([PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()]), true);
    }

    /** Which Admin alerts event a watchdog problem belongs to. */
    public static function eventFor(string $key): string
    {
        $prefix = strtok($key, ':');
        if ($prefix === 'number_down' && in_array((int) substr($key, 12), array_filter([PlatformWhatsApp::mainId(), PlatformWhatsApp::fallbackId()]), true)) {
            return 'sender_disconnected';
        }

        return match ($prefix) {
            'backup_local', 'backup_remote_failed', 'backup_remote_stale' => 'backup_failed',
            'ssl' => 'ssl',
            'failed_jobs' => 'queue_failures',
            'disk', 'memory' => 'resources',
            'number_down', 'numbers_mass_drop' => 'numbers_down',
            'number_silent' => 'sender_silent',
            default => 'platform_down', // site_down, engine_down, queue_stuck, test
        };
    }

    /** @return array{0: string, 1: string} subject, plain text */
    public static function message(string $event, PlatformAlert $a): array
    {
        $app = config('msgsaas.platform_host') ?: 'MsgCRM';
        $icon = match ($event) {
            'resolved' => '✅ Resolved',
            'reminder' => ($a->level === 'critical' ? '🔴' : '🟠').' Still failing',
            default => $a->level === 'critical' ? '🔴 Critical' : '🟠 Warning',
        };
        $subject = "{$icon}: {$a->title}";
        $number = str_starts_with($a->key, 'number_down:');
        if ($number && $event === 'resolved') {
            $subject = '✅ Back online: '.preg_replace('/ disconnected$/', '', $a->title);
        }
        $lines = [
            $event === 'resolved' ? ($number ? 'Back online' : 'Back to normal').' at '.Time::admin($a->resolved_at)." (down for {$a->first_seen_at->diffForHumans($a->resolved_at, true)})." : (string) $a->detail,
            'First seen: '.Time::admin($a->first_seen_at, true),
            "Server: {$app} · Admin: https://".config('msgsaas.platform_host').'/admin',
        ];

        return [$subject, implode("\n", array_filter($lines))];
    }
}
