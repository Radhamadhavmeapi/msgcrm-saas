<?php

namespace App\Support\AdminAlerts;

use App\Jobs\DeliverAdminAlert;
use App\Jobs\ProcessAdminAlertWhatsApp;
use App\Models\AdminAlertDelivery;
use App\Models\AdminAlertRecipient;
use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AdminAlertNotification;
use App\Support\Alerts\AlertDispatcher;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Time;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin alerts (Admin → System → Admin alerts): one place that tells the platform admins about leads, sign-ups,
 * payments, partners, tickets, abuse and outages. AdminAlerts::fire() decides the channels from the event matrix,
 * renders the templates and logs one delivery per recipient and channel:
 *  - email: queued job, from the alerts sender (name / address / reply-to);
 *  - WhatsApp: the dedicated, throttled queue (AlertWhatsApp): 1 message / 5 s, 30 / hour, bursts bundled,
 *    quiet hours, e-mail fallback, and only to the configured recipient numbers;
 *  - in-app bell and browser push: every active super admin.
 */
class AdminAlerts
{
    /** @var list<array{event: string, channels: list<string>}> for tests and the "send test" result */
    public static array $fired = [];

    public static function enabled(): bool
    {
        return (bool) Settings::get('alerts.enabled');
    }

    /** @return array<string, array<string, bool>> event => channel => on */
    public static function matrix(): array
    {
        $saved = self::json('admin_alerts.matrix');
        $out = [];
        foreach (AlertEvents::all() as $key => $e) {
            foreach (AlertEvents::CHANNELS as $ch) {
                $available = in_array($ch, $e['channels'], true);
                $on = $saved[$key][$ch] ?? in_array($ch, $e['defaults'], true);
                $out[$key][$ch] = $available && ((bool) $on || in_array($ch, $e['locked'] ?? [], true));
            }
        }

        return $out;
    }

    /** @return array{subject: string, email: string, whatsapp: string, inapp: string} */
    public static function templates(string $event): array
    {
        $saved = self::json('admin_alerts.templates')[$event] ?? [];
        $defaults = AlertEvents::get($event)['templates'];

        return collect($defaults)->map(fn ($d, $k) => is_string($saved[$k] ?? null) && trim($saved[$k]) !== '' ? $saved[$k] : $d)->all();
    }

    /**
     * Fill {{variables}}; unknown ones become empty. Lines are tidied: empty " · " parts, empty brackets and
     * trailing separators go, so "{{city}}" missing doesn't leave "() ·".
     *
     * @param  array<string, mixed>  $vars
     */
    public static function render(string $template, array $vars): string
    {
        $text = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => trim((string) ($vars[$m[1]] ?? '')), $template) ?? '';
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $parts = array_filter(array_map('trim', explode(' · ', $line)), fn ($p) => $p !== '' && ! preg_match('/^(Ph|from|·|,)$/u', $p));
            $line = implode(' · ', $parts);
            $line = preg_replace(['/\(\s*\)/u', '/\s+,/u', '/,\s*(?=·|$|–|-)/u', '/\s{2,}/u', '/\s+–\s*$/u', '/:\s*$/u'], ['', ',', ' ', ' ', '', ''], $line) ?? $line;
            $line = trim($line, ' ,');
            if (preg_match('/^\*[^*]+:\*$/u', $line) || preg_match('/\(verified:\s*\)$/u', $line)) {
                $line = preg_replace('/\s*\(verified:\s*\)$/u', '', $line) ?? $line; // "*Label:*" with no value: drop the line
                if (preg_match('/^\*[^*]+:\*$/u', $line)) {
                    continue;
                }
            }
            $lines[] = $line;
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '');
    }

    /**
     * Raise an alert.
     *
     * @param  array<string, mixed>  $vars  template variables
     * @param  list<array{0: string, 1: mixed, 2?: string}>  $fields  email detail table: label, value, optional link
     * @param  array{urgent?: bool, tag?: string}  $opt
     * @return list<string> channels used
     */
    public static function fire(string $event, array $vars = [], array $fields = [], ?string $url = null, array $opt = []): array
    {
        try {
            return self::dispatch($event, $vars, $fields, $url, $opt);
        } catch (Throwable $e) {
            report($e); // an alert must never break the action that raised it

            return [];
        }
    }

    /** @return list<string> */
    private static function dispatch(string $event, array $vars, array $fields, ?string $url, array $opt): array
    {
        $def = AlertEvents::get($event);
        if (! self::enabled()) {
            return [];
        }
        $link = $url ? self::absolute($url) : null;
        $vars = ['link' => $link, ...$vars];
        $on = self::matrix()[$event];
        // System alerts: the master admin's own switches (Settings → Notifications → Admin system alerts) win.
        if (in_array($event, AlertDispatcher::SYSTEM_EVENTS, true) && ($master = User::where('email', PlatformWhatsApp::MASTER_EMAIL)->first())) {
            $on['email'] = $on['email'] && $master->wantsNotification('admin_system', 'email');
            $on['whatsapp'] = $on['whatsapp'] && $master->wantsNotification('admin_system', 'whatsapp');
            $on['inapp'] = $on['inapp'] && $master->wantsNotification('admin_system', 'inapp');
        }
        if (($def['whatsapp_note'] ?? null) === 'urgent only' && empty($opt['urgent'])) {
            $on['whatsapp'] = false;
        }
        $tpl = self::templates($event);
        $subject = Str::limit(self::render($tpl['subject'], $vars), 250, '…');
        $critical = AlertEvents::critical($event);
        $uid = (string) Str::uuid(); // ties the channels of one alert together (the WhatsApp → e-mail fallback skips who already got the e-mail)
        $used = [];

        if ($on['email']) {
            $intro = self::render($tpl['email'], $vars);
            foreach (self::recipients('email', $def['group']) as $r) {
                $d = AdminAlertDelivery::create(['event' => $event, 'channel' => 'email', 'recipient' => $r->address, 'status' => 'queued', 'subject' => $subject,
                    'body' => self::plainText($intro, $fields, $link), 'critical' => $critical,
                    'payload' => ['uid' => $uid, 'intro' => $intro, 'fields' => self::cleanFields($fields), 'link' => $link]]);
                DeliverAdminAlert::dispatch($d->id)->afterCommit();
                $used['email'] = true;
            }
        }

        // No sender chosen at all = WhatsApp alerts are simply off (a chosen sender that is down falls back to e-mail).
        if ($on['whatsapp'] && PlatformWhatsApp::configured()) {
            $text = self::whatsappText(self::render($tpl['whatsapp'], $vars), ! empty($def['full_details']));
            $hold = $critical ? null : self::quietUntil();
            foreach (self::recipients('whatsapp', $def['group']) as $r) {
                AdminAlertDelivery::create(['event' => $event, 'channel' => 'whatsapp', 'recipient' => $r->address, 'status' => 'queued', 'subject' => $subject,
                    'body' => $text, 'critical' => $critical, 'send_after' => $hold, 'payload' => ['uid' => $uid, 'group' => $def['group'], 'link' => $link]]);
                $used['whatsapp'] = true;
            }
            if (isset($used['whatsapp']) && ! $hold) {
                ProcessAdminAlertWhatsApp::dispatchSoon();
            }
        }

        if ($on['inapp'] || $on['push']) {
            $admins = User::where('is_super_admin', true)->whereNull('suspended_at')->get();
            $body = Str::limit(self::render($tpl['inapp'], $vars), 300, '…');
            if ($on['inapp'] && $admins->isNotEmpty()) {
                Notification::send($admins, new AdminAlertNotification($event, $subject, $body, $url));
                AdminAlertDelivery::create(['event' => $event, 'channel' => 'inapp', 'recipient' => $admins->count().' super admin(s)', 'status' => 'sent', 'subject' => $subject, 'body' => $body, 'sent_at' => now(), 'critical' => $critical]);
                $used['inapp'] = true;
            }
            if ($on['push'] && $admins->isNotEmpty()) {
                $d = AdminAlertDelivery::create(['event' => $event, 'channel' => 'push', 'recipient' => $admins->count().' super admin(s)', 'status' => 'queued', 'subject' => $subject, 'body' => $body, 'critical' => $critical,
                    'payload' => ['user_ids' => $admins->pluck('id')->all(), 'url' => $url ?? '/admin', 'tag' => $opt['tag'] ?? $event.'-'.substr(md5($subject), 0, 8)]]);
                DeliverAdminAlert::dispatch($d->id)->afterCommit();
                $used['push'] = true;
            }
        }

        self::$fired[] = ['event' => $event, 'channels' => array_keys($used)];

        return array_keys($used);
    }

    /** @return Collection<int, AdminAlertRecipient> */
    public static function recipients(string $channel, ?string $group = null)
    {
        return AdminAlertRecipient::where('channel', $channel)->where('enabled', true)->orderBy('id')->get()
            ->filter(fn (AdminAlertRecipient $r) => $group === null || $r->wants($group))->values();
    }

    /**
     * WhatsApp alerts mask other people's e-mail addresses in code, whatever the template says, except the
     * "full details" events (sign-ups, leads, partner applications, payments, trials ended), which the owner asked to
     * carry the e-mail too; they only ever go to the team's own alert numbers.
     */
    public static function whatsappText(string $text, bool $full = false): string
    {
        return Str::limit($full ? $text : (preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email hidden]', $text) ?? $text), $full ? 1500 : 1000, '…');
    }

    /**
     * When quiet hours are on and it is inside the window (IST by default), the time they end; else null.
     */
    public static function quietUntil(?CarbonInterface $now = null): ?CarbonInterface
    {
        if (! Settings::get('admin_alerts.quiet_enabled')) {
            return null;
        }
        $tz = Time::ADMIN_TZ;
        $now = ($now ?? now())->copy()->setTimezone($tz);
        [$sh, $sm] = array_map('intval', explode(':', (string) Settings::get('admin_alerts.quiet_start') ?: '23:00') + [1 => 0]);
        [$eh, $em] = array_map('intval', explode(':', (string) Settings::get('admin_alerts.quiet_end') ?: '07:00') + [1 => 0]);
        $start = $now->copy()->setTime($sh, $sm);
        $end = $now->copy()->setTime($eh, $em);
        if ($start->equalTo($end)) {
            return null;
        }
        if ($start->lt($end)) {                // e.g. 13:00–15:00
            return $now->gte($start) && $now->lt($end) ? $end->utc() : null;
        }
        if ($now->gte($start)) {               // 23:00–07:00, after 23:00
            return $end->addDay()->utc();
        }

        return $now->lt($end) ? $end->utc() : null; // before 07:00
    }

    public static function sender(): ?WaNumber
    {
        return PlatformWhatsApp::main(); // the chosen Platform WhatsApp number (sending uses PlatformWhatsApp::active())
    }

    /** E-mail "From" choices: what the configured SMTP account may send as (the account itself and the system address). @return list<string> */
    public static function fromChoices(): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($a) => mb_strtolower(trim((string) $a)), [
            Settings::get('mail.from_address'), Settings::get('mail.username'), config('mail.from.address'),
        ]), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
    }

    /** @return array{address: string, name: string, reply_to: ?string} */
    public static function from(): array
    {
        $choices = self::fromChoices();
        $chosen = mb_strtolower(trim((string) Settings::get('admin_alerts.mail_from_address')));

        return [
            'address' => in_array($chosen, $choices, true) ? $chosen : (string) ($choices[0] ?? config('mail.from.address')),
            'name' => trim((string) Settings::get('admin_alerts.mail_from_name')) ?: 'MsgCRM Alerts',
            'reply_to' => filter_var(Settings::get('admin_alerts.mail_reply_to'), FILTER_VALIDATE_EMAIL) ?: null,
        ];
    }

    public static function absolute(string $url): string
    {
        if (preg_match('#^https?://#', $url)) {
            return $url;
        }
        $host = config('msgsaas.platform_host') ?: parse_url((string) config('app.url'), PHP_URL_HOST);

        return 'https://'.$host.'/'.ltrim($url, '/');
    }

    /** @param list<array{0: string, 1: mixed, 2?: string}> $fields @return list<array{0: string, 1: string, 2?: string}> */
    private static function cleanFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = is_array($f[1] ?? null) ? implode(', ', array_filter($f[1])) : trim((string) ($f[1] ?? ''));
            if ($v !== '') {
                $out[] = isset($f[2]) && $f[2] ? [(string) $f[0], Str::limit($v, 2000), (string) $f[2]] : [(string) $f[0], Str::limit($v, 2000)];
            }
        }

        return $out;
    }

    private static function plainText(string $intro, array $fields, ?string $link): string
    {
        $rows = array_map(fn ($f) => "{$f[0]}: {$f[1]}", self::cleanFields($fields));

        return trim(implode("\n", array_filter([$intro, $rows ? "\n".implode("\n", $rows) : null, $link ? "\nOpen in admin: {$link}" : null])));
    }

    /** @return array<string, mixed> */
    private static function json(string $key): array
    {
        $v = Settings::get($key);
        $d = is_array($v) ? $v : json_decode((string) $v, true);

        return is_array($d) ? $d : [];
    }

    /** "+91 98765 43210" from digits, for messages. */
    public static function prettyPhone(?string $digits): string
    {
        $d = preg_replace('/\D/', '', (string) $digits) ?? '';
        if ($d === '') {
            return '';
        }

        return str_starts_with($d, '91') && strlen($d) === 12 ? '+91 '.substr($d, 2, 5).' '.substr($d, 7) : '+'.$d;
    }
}
