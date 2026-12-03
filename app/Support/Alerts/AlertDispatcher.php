<?php

namespace App\Support\Alerts;

use App\Models\PlatformAlert;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Settings\Settings;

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
            if ($a->status === 'pending' && (! $confirmTwice || $a->checks >= 2)) {
                $a->forceFill(['status' => 'active', 'notified_at' => now()])->save();
                $this->notify('alert', $a);
            } elseif ($a->status === 'active' && ($hours = (int) Settings::get('alerts.remind_hours')) > 0
                && ($a->reminded_at ?? $a->notified_at)?->lt(now()->subHours($hours))) {
                $a->forceFill(['reminded_at' => now()])->save();
                $this->notify('reminder', $a);
            }
        }

        foreach ($open as $key => $a) {
            if (isset($problems[$key])) {
                continue;
            }
            if ($a->status === 'pending') {
                $a->delete(); // a blip nobody was told about

                continue;
            }
            $a->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
            $this->notify('resolved', $a);
        }
    }

    public function notify(string $event, PlatformAlert $a): void
    {
        $this->sent[] = ['event' => $event, 'alert' => $a];
        [$subject, $text] = self::message($event, $a);
        $icon = trim(explode(':', $subject, 2)[0]);
        $alertEvent = self::eventFor($a->key);
        $detail = $event === 'resolved' ? explode("\n", $text)[0] : (string) $a->detail;
        $vars = ['icon' => $icon, 'title' => $a->title, 'detail' => $detail];
        if ($alertEvent === 'sender_disconnected') {
            $vars = ['number' => $event === 'resolved' ? $a->title.' (back online ✅)' : $a->title, 'detail' => $detail];
        }
        AdminAlerts::fire($alertEvent, $vars, [['Status', $icon], ['Problem', $a->title], ['Detail', $detail], ['First seen', $a->first_seen_at?->setTimezone((string) (Settings::get('general.timezone') ?: 'Asia/Kolkata'))->format('d M Y H:i T')]],
            '/admin/system', ['tag' => 'alert-'.substr(md5($a->key), 0, 10)]);
    }

    /** Which Admin alerts event a watchdog problem belongs to. */
    public static function eventFor(string $key): string
    {
        $prefix = strtok($key, ':');
        if ($prefix === 'number_down' && (int) substr($key, 12) === (int) Settings::get('admin_alerts.sender_number_id')) {
            return 'sender_disconnected';
        }

        return match ($prefix) {
            'backup_local', 'backup_remote_failed', 'backup_remote_stale' => 'backup_failed',
            'ssl' => 'ssl',
            'failed_jobs' => 'queue_failures',
            'disk', 'memory' => 'resources',
            'number_down' => 'numbers_down',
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
        $tz = (string) (Settings::get('general.timezone') ?: 'Asia/Kolkata');
        $lines = [
            $event === 'resolved' ? "Back to normal at {$a->resolved_at?->setTimezone($tz)->format('d M H:i')} (down for {$a->first_seen_at->diffForHumans($a->resolved_at, true)})." : (string) $a->detail,
            'First seen: '.$a->first_seen_at->setTimezone($tz)->format('d M Y H:i T'),
            "Server: {$app} · Admin: https://".config('msgsaas.platform_host').'/admin',
        ];

        return [$subject, implode("\n", array_filter($lines))];
    }
}
