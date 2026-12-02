<?php

namespace App\Support\Alerts;

use App\Models\PlatformAlert;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use App\Support\Push\WebPushSender;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Turns watchdog results into admin notifications, de-duplicated by key:
 *  - new problem → "pending"; notified on the next run if it is still there for checks that must be
 *    confirmed (site / engine / queue), at once for the rest;
 *  - still there → a reminder every alerts.remind_hours (0 = never);
 *  - gone → "resolved" message (only if we told anyone about it).
 * Channels: email (alerts.emails, else every super admin), WhatsApp from the "platform alerts"
 * number to alerts.whatsapp_to, and Web Push to super admins who allowed it.
 */
class AlertDispatcher
{
    /** @var list<array{event: string, alert: PlatformAlert}> */
    public array $sent = [];

    public function __construct(private readonly WhatsAppEngine $engine, private readonly WebPushSender $push) {}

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
        if (! Settings::get('alerts.enabled')) {
            return;
        }
        [$subject, $text] = self::message($event, $a);
        rescue(fn () => RuntimeConfig::applyMail(), null, false); // SMTP from Admin → Settings (CLI too)

        foreach (self::emails() as $to) {
            try {
                Mail::raw($text, fn ($m) => $m->to($to)->subject($subject));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $number = self::alertNumber();
        if ($number) {
            foreach (self::phones() as $phone) {
                try {
                    $this->engine->send($number, $phone, ['type' => 'text', 'text' => "*{$subject}*\n{$text}"], human: true);
                } catch (Throwable $e) {
                    report($e); // the engine may be the thing that is down: email and push still go
                }
            }
        }

        if (Settings::get('alerts.push')) {
            $admins = User::where('is_super_admin', true)->whereNull('suspended_at')->pluck('id');
            $subs = PushSubscription::whereIn('user_id', $admins)->get();
            try {
                $this->push->send($subs, ['title' => $subject, 'body' => mb_substr((string) ($a->detail ?? ''), 0, 180), 'url' => '/admin', 'tag' => 'alert-'.substr(md5($a->key), 0, 10)]);
            } catch (Throwable $e) {
                report($e);
            }
        }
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

    /** @return list<string> */
    public static function emails(): array
    {
        $list = array_values(array_filter(array_map('trim', explode(',', (string) Settings::get('alerts.emails'))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        return $list ?: User::where('is_super_admin', true)->whereNull('suspended_at')->pluck('email')->all();
    }

    /** @return list<string> digits */
    public static function phones(): array
    {
        return array_values(array_filter(array_map(fn ($p) => preg_replace('/\D/', '', $p), explode(',', (string) Settings::get('alerts.whatsapp_to'))), fn ($p) => strlen($p) >= 8 && strlen($p) <= 15));
    }

    public static function alertNumber(): ?WaNumber
    {
        $id = (int) Settings::get('alerts.whatsapp_number_id');

        return $id ? WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'connected')->find($id) : null;
    }
}
