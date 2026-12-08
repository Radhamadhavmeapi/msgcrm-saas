<?php

namespace App\Support\Numbers;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\Campaigns\CampaignLifecycle;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Alerts\Watchdog;
use App\Support\Audit;
use App\Support\Notify;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Number Safety Shield. The admin sets RECOMMENDED values (warm-up daily limit, gaps, breaks,
 * sending hours, auto-pause); the workspace owner may change them for the workspace and per
 * number (riskier values need an "I understand the risk" tick and are audit-logged). Effective
 * value = number override, else workspace override, else recommended. Pausing a number pauses
 * every campaign that uses it: its recipients are never moved to the campaign's other numbers.
 */
class NumberSafety
{
    /** Signals are read over this many recent campaign sends from the number. */
    public const SAMPLE = 50;

    /** Always opt-out words, whatever the admin's list says. */
    public const OPT_OUT_WORDS = ['STOP', 'UNSUBSCRIBE', 'BAND KARO'];

    public const REASONS = ['failed_rate', 'not_on_whatsapp_rate', 'opt_out_rate'];

    /** What a customer may set (workspace crm_settings.sending_safety, wa_numbers.safety_settings). */
    public const FIELDS = ['daily_limit', 'gap_min', 'gap_max', 'batch_size', 'break_min', 'break_max', 'window_start', 'window_end', 'auto_pause'];

    /** @return array<string, mixed> the workspace's own values (only the ones it set) */
    public static function workspaceOverrides(?Workspace $ws): array
    {
        return array_filter(Arr::only((array) (($ws?->crm_settings ?? [])['sending_safety'] ?? []), self::FIELDS), fn ($v) => $v !== null && $v !== '');
    }

    /** @return array<string, mixed> */
    public static function numberOverrides(WaNumber $n): array
    {
        return array_filter(Arr::only((array) ($n->safety_settings ?? []), self::FIELDS), fn ($v) => $v !== null && $v !== '');
    }

    /**
     * The admin's recommendation; with a number, its warm-up daily limit for today.
     *
     * @return array<string, mixed>
     */
    public static function recommended(?WaNumber $n = null): array
    {
        return [
            'daily_limit' => $n ? self::recommendedLimit($n) : (int) self::cfg('limit_after'),
            'gap_min' => (int) self::cfg('min_gap'), 'gap_max' => (int) self::cfg('max_gap'),
            'batch_size' => (int) self::cfg('batch_size'), 'break_min' => (int) self::cfg('break_min'), 'break_max' => (int) self::cfg('break_max'),
            'window_start' => (string) self::cfg('window_start'), 'window_end' => (string) self::cfg('window_end'),
            'auto_pause' => true,
        ];
    }

    /** @return array<string, mixed> what actually applies to this number */
    public static function effective(WaNumber $n): array
    {
        $ws = $n->relationLoaded('workspace') ? $n->workspace : $n->workspace()->withoutGlobalScopes()->first();
        // No daily limit unless the customer set one: the recommendation is only shown next to it.
        $e = [...self::recommended($n), 'daily_limit' => null, ...self::workspaceOverrides($ws), ...self::numberOverrides($n)];
        foreach (['gap_min', 'gap_max', 'batch_size', 'break_min', 'break_max'] as $k) {
            $e[$k] = (int) $e[$k];
        }
        $e['daily_limit'] = $e['daily_limit'] !== null ? max(1, (int) $e['daily_limit']) : null;
        $e['gap_max'] = max($e['gap_min'], $e['gap_max']);
        $e['break_max'] = max($e['break_min'], $e['break_max']);
        $e['auto_pause'] = (bool) $e['auto_pause'];

        return $e;
    }

    /**
     * Which values are riskier than recommended, and how risky overall.
     *
     * @param  array<string, mixed>  $set  the values the customer wants
     * @param  array<string, mixed>  $rec  recommended()
     * @return array{level: 'ok'|'amber'|'red', fields: list<string>}
     */
    public static function risk(array $set, array $rec): array
    {
        $set = array_filter($set, fn ($v) => $v !== null && $v !== '');
        $f = [];
        $v = fn (string $k) => $set[$k] ?? null;
        if ($v('daily_limit') !== null && (int) $v('daily_limit') > (int) $rec['daily_limit']) {
            $f[] = 'daily_limit';
        }
        if (($v('gap_min') !== null && (int) $v('gap_min') < $rec['gap_min']) || ($v('gap_max') !== null && (int) $v('gap_max') < $rec['gap_max'])) {
            $f[] = 'gap';
        }
        $batch = $v('batch_size');
        if ($batch !== null && $rec['batch_size'] > 0 && ((int) $batch === 0 || (int) $batch > $rec['batch_size'])) {
            $f[] = 'batch_size';
        }
        if (($v('break_min') !== null && (int) $v('break_min') < $rec['break_min']) || ($v('break_max') !== null && (int) $v('break_max') < $rec['break_max'])) {
            $f[] = 'break';
        }
        [$s0, $s1] = [$v('window_start') ?? $rec['window_start'], $v('window_end') ?? $rec['window_end']];
        if ($rec['window_start'] !== $rec['window_end'] && ($s0 === $s1 || $s0 < $rec['window_start'] || $s1 > $rec['window_end'])) {
            $f[] = 'window';
        }
        if (array_key_exists('auto_pause', $set) && ! $set['auto_pause']) {
            $f[] = 'auto_pause';
        }
        $double = $v('daily_limit') !== null && (int) $v('daily_limit') >= 2 * (int) $rec['daily_limit'];

        return ['level' => $f === [] ? 'ok' : (count($f) >= 3 || $double || in_array('auto_pause', $f, true) ? 'red' : 'amber'), 'fields' => $f];
    }

    /** The warm-up step after today: the bigger limit and the date it starts, or null at the top. */
    public static function nextStep(WaNumber $n): ?array
    {
        $day = self::ageDay($n);
        $next = match (true) {
            $day <= 3 => [4, 'limit_day4_7'],
            $day <= 7 => [8, 'limit_week2'],
            $day <= 14 => [15, 'limit_after'],
            default => null,
        };
        if (! $next) {
            return null;
        }
        $tz = self::tz($n);

        return ['limit' => (int) self::cfg($next[1]), 'date' => now($tz)->startOfDay()->addDays($next[0] - $day)->toDateString()];
    }

    public static function cfg(string $key): mixed
    {
        return Settings::get('safety.'.$key);
    }

    /**
     * The one opt-out check before ANY WhatsApp to a person: true = do not send. The workspace's
     * do-not-message list (contacts.opted_out_at) applies to every number. Exception: replying to
     * the contact's own new message (after the opt-out, within 24 h), unless that message was STOP.
     */
    public static function blocksOptOut(WaNumber $number, string $to): bool
    {
        $phone = preg_replace('/\D/', '', explode('@', $to)[0]) ?? '';
        if ($phone === '' || strlen($phone) > 15) {
            return false; // a group or channel, not a person
        }
        $optedOut = DB::table('contacts')->where('workspace_id', $number->workspace_id)->where('phone', $phone)->whereNotNull('opted_out_at')->max('opted_out_at');
        if (! $optedOut) {
            return false;
        }
        $last = Message::withoutGlobalScopes()->where('direction', 'in')->where('remote_phone', $phone)
            ->whereIn('wa_number_id', WaNumber::withoutGlobalScopes()->where('workspace_id', $number->workspace_id)->select('id'))
            ->latest('id')->first(['body', 'created_at']);

        return ! ($last && $last->created_at->gt(Carbon::parse($optedOut)) && $last->created_at->gt(now()->subDay()) && ! self::isOptOut((string) $last->body));
    }

    /** "Stop", "stop.", " Band  karo!" all count. */
    public static function isOptOut(string $body): bool
    {
        $norm = fn (string $s) => trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', '', mb_strtoupper($s))) ?? '');
        $words = array_merge(self::OPT_OUT_WORDS, (array) Settings::get('whatsapp.opt_out_keywords', []));
        $words = array_filter(array_map(fn ($w) => $norm((string) $w), $words));

        return $body !== '' && in_array($norm($body), $words, true);
    }

    private static function tz(WaNumber $n): string
    {
        return Time::zone($n->workspace()->withoutGlobalScopes()->first());
    }

    /** Day of the number's life: 1 = the day it was first linked (workspace time zone). */
    public static function ageDay(WaNumber $n): int
    {
        $tz = self::tz($n);
        $start = Carbon::parse(($n->first_linked_at ?? now())->copy()->setTimezone($tz)->toDateString(), $tz);

        return (int) $start->diffInDays(Carbon::parse(now($tz)->toDateString(), $tz)) + 1;
    }

    /** Campaign messages this number may send today: the customer's own limit; null = no limit (the default). */
    public static function dailyLimit(WaNumber $n): ?int
    {
        return self::effective($n)['daily_limit'];
    }

    /** The recommended warm-up limit for today (days since the first link). */
    public static function recommendedLimit(WaNumber $n): int
    {
        $day = self::ageDay($n);

        return max(1, (int) self::cfg(match (true) {
            $day <= 3 => 'limit_day1_3',
            $day <= 7 => 'limit_day4_7',
            $day <= 14 => 'limit_week2',
            default => 'limit_after',
        }));
    }

    public static function sentToday(WaNumber $n): int
    {
        return Message::withoutGlobalScopes()->where('wa_number_id', $n->id)->where('direction', 'out')->where(fn ($q) => $q->whereNotNull('campaign_id')->orWhere('source', 'api'))
            ->where('created_at', '>=', now(self::tz($n))->startOfDay()->utc())->count();
    }

    public static function remainingToday(WaNumber $n): int
    {
        $limit = self::dailyLimit($n);

        return $limit === null ? PHP_INT_MAX : max(0, $limit - self::sentToday($n));
    }

    public static function secondsToTomorrow(WaNumber $n): int
    {
        $tz = self::tz($n);

        return (int) now($tz)->diffInSeconds(now($tz)->addDay()->startOfDay()) + 5;
    }

    /**
     * The last 50 campaign sends from this number (since the last "Resume").
     *
     * @return array{sample: int, failed: int, not_on_whatsapp: int, opted_out: int}
     */
    public static function signals(WaNumber $n): array
    {
        $rows = CampaignRecipient::withoutGlobalScopes()->from('campaign_recipients as r')
            ->leftJoin('contacts as c', 'c.id', '=', 'r.contact_id')
            ->where('r.wa_number_id', $n->id)
            ->where(fn ($q) => $q->whereNotNull('r.sent_at')->orWhere('r.status', 'failed')->orWhere('r.error', 'not_on_whatsapp'))
            ->when($n->safety_since, fn ($q) => $q->where('r.updated_at', '>=', $n->safety_since))
            ->orderByDesc('r.updated_at')->orderByDesc('r.id')->limit(self::SAMPLE)
            ->get(['r.status', 'r.error', 'r.sent_at', 'c.opted_out_at', 'c.opt_out_source']);

        $out = ['sample' => $rows->count(), 'failed' => 0, 'not_on_whatsapp' => 0, 'opted_out' => 0];
        foreach ($rows as $r) {
            if ($r->error === 'not_on_whatsapp') {
                $out['not_on_whatsapp']++;
            } elseif ($r->status === 'failed') {
                $out['failed']++;
            }
            if ($r->opted_out_at && $r->sent_at && Carbon::parse($r->opted_out_at)->gte(Carbon::parse($r->sent_at)) && str_starts_with((string) $r->opt_out_source, 'keyword')) {
                $out['opted_out']++;
            }
        }

        return $out;
    }

    /** @return array{failed: float, not_on_whatsapp: float, opted_out: float} percentages */
    public static function rates(array $s): array
    {
        $pct = fn (int $x) => $s['sample'] > 0 ? round(100 * $x / $s['sample'], 1) : 0.0;

        return ['failed' => $pct($s['failed']), 'not_on_whatsapp' => $pct($s['not_on_whatsapp']), 'opted_out' => $pct($s['opted_out'])];
    }

    /** Which limit the number broke, or null. Needs a minimum number of sends first. */
    public static function breach(array $s): ?string
    {
        if ($s['sample'] < (int) self::cfg('min_sample')) {
            return null;
        }
        $r = self::rates($s);

        return match (true) {
            $r['failed'] > (int) self::cfg('fail_pct') => 'failed_rate',
            $r['not_on_whatsapp'] > (int) self::cfg('not_on_wa_pct') => 'not_on_whatsapp_rate',
            $r['opted_out'] > (int) self::cfg('opt_out_pct') => 'opt_out_rate',
            default => null,
        };
    }

    /**
     * Check the number now; pause it (and its campaigns) on a breach. True when it is paused.
     * With auto-pause switched off by the owner, a breach only alerts the customer (once a day).
     */
    public static function check(WaNumber $n): bool
    {
        if ($n->safety_paused_at) {
            return true;
        }
        $s = self::signals($n);
        if ($reason = self::breach($s)) {
            if (! self::effective($n)['auto_pause']) {
                self::warnOnly($n, $reason);

                return false;
            }
            self::pause($n, $reason, $s);

            return true;
        }

        return false;
    }

    /** Auto-pause is off: tell the customer, keep sending. */
    public static function warnOnly(WaNumber $n, string $reason): void
    {
        $ws = $n->workspace()->withoutGlobalScopes()->first();
        if (! $ws || ! Cache::add("safety-warned:{$n->id}:{$reason}", 1, now()->addDay())) {
            return;
        }
        Audit::log('number.safety_warned', $n, ['reason' => $reason, 'auto_pause' => false], actor: null, workspaceId: $n->workspace_id);
        Notify::managers($ws, 'campaign_paused', fn () => [
            __('Safety warning on :number', ['number' => $n->name ?: $n->phone]),
            self::reasonText($reason).' '.__('Auto-pause is off for this number, so sending continues. Pausing now lowers the chance of a ban.'),
        ], '/numbers/'.$n->id);
    }

    public static function reasonText(?string $reason): string
    {
        return match ($reason) {
            'failed_rate' => __('Too many messages failed (over :pct% of the last 50).', ['pct' => self::cfg('fail_pct')]),
            'not_on_whatsapp_rate' => __('Too many recipients are not on WhatsApp (over :pct% of the last 50).', ['pct' => self::cfg('not_on_wa_pct')]),
            'opt_out_rate' => __('Too many people replied STOP (over :pct% of the last 50).', ['pct' => self::cfg('opt_out_pct')]),
            'number_disconnected' => __('A number in this campaign disconnected.'),
            default => __('Paused for safety.'),
        };
    }

    /** Pause the number for campaigns, pause every campaign using it, tell the customer and the admin (once). */
    public static function pause(WaNumber $n, string $reason, array $signals = []): void
    {
        $won = WaNumber::withoutGlobalScopes()->whereKey($n->id)->whereNull('safety_paused_at')
            ->update(['safety_paused_at' => now(), 'safety_reason' => $reason]);
        if (! $won) {
            return;
        }
        $n->forceFill(['safety_paused_at' => now(), 'safety_reason' => $reason]);
        $ws = $n->workspace()->withoutGlobalScopes()->first();
        $names = self::pauseCampaigns($n, 'number_safety');
        $rates = $signals ? self::rates($signals) : null;
        Audit::log('number.safety_paused', $n, ['reason' => $reason, 'rates' => $rates, 'campaigns' => $names], actor: null, workspaceId: $n->workspace_id);

        if ($ws) {
            Notify::managers($ws, 'campaign_paused', fn () => [
                __('Sending paused on :number', ['number' => $n->name ?: $n->phone]),
                self::reasonText($reason).' '.__('Campaigns using this number are paused. Check your list and message, then press Resume.'),
            ], '/numbers/'.$n->id);
        }
        AdminAlerts::fire('number_safety_pause', [
            'number' => Watchdog::numberLabel($n), 'workspace' => $ws?->name ?? '#'.$n->workspace_id, 'reason' => self::reasonText($reason),
            'campaigns' => $names ? implode(', ', $names) : '—', 'at' => Time::admin(now()),
        ], [
            ['Number', Watchdog::numberLabel($n)], ['Workspace', $ws?->name], ['Reason', self::reasonText($reason)],
            ['Last 50 sends', $rates ? "failed {$rates['failed']}%, not on WhatsApp {$rates['not_on_whatsapp']}%, STOP {$rates['opted_out']}%" : null],
            ['Campaigns paused', $names ? implode(', ', $names) : '—'],
        ], '/admin/workspaces/'.$n->workspace_id, ['tag' => 'number-safety-'.$n->id]);
    }

    /** @return list<string> names of the campaigns paused */
    public static function pauseCampaigns(WaNumber $n, string $reason): array
    {
        $names = [];
        Campaign::withoutGlobalScopes()->where('workspace_id', $n->workspace_id)->whereIn('status', ['running', 'scheduled'])->get()
            ->filter(fn (Campaign $c) => in_array($n->id, array_map('intval', $c->number_ids ?? []), true))
            ->each(function (Campaign $c) use ($reason, &$names) {
                app(CampaignLifecycle::class)->pause($c, $reason);
                $names[] = $c->name;
            });

        return $names;
    }

    /** "Resume": count signals again from now. */
    public static function resume(WaNumber $n): void
    {
        $n->forceFill(['safety_paused_at' => null, 'safety_reason' => null, 'safety_since' => now()])->save();
    }

    /**
     * Green / yellow / red, with why, plus today's warm-up numbers.
     *
     * @return array<string, mixed>
     */
    public static function health(WaNumber $n, ?int $score = null): array
    {
        $s = self::signals($n);
        $rates = self::rates($s);
        $enough = $s['sample'] >= (int) self::cfg('min_sample');
        $limits = ['failed' => (int) self::cfg('fail_pct'), 'not_on_whatsapp' => (int) self::cfg('not_on_wa_pct'), 'opted_out' => (int) self::cfg('opt_out_pct')];
        $near = $enough && collect($rates)->contains(fn ($v, $k) => $v >= $limits[$k] / 2);
        $down = in_array($n->status, ['disconnected', 'logged_out'], true);

        [$level, $why] = match (true) {
            $n->safety_paused_at !== null => ['red', self::reasonText($n->safety_reason)],
            $down => ['red', __('Disconnected.')],
            self::breach($s) !== null => ['red', self::reasonText(self::breach($s))],
            $near => ['yellow', __('Failures, unknown numbers or STOP replies are rising.')],
            $n->status !== 'connected' => ['yellow', __('Not connected.')],
            $score !== null && $score < 70 => ['yellow', __('Recent disconnects or failed messages.')],
            default => ['green', __('Healthy.')],
        };

        return [
            'level' => $level, 'why' => $why, 'paused' => $n->safety_paused_at !== null, 'reason' => $n->safety_reason,
            'paused_at' => $n->safety_paused_at?->toIso8601String(), 'rates' => $rates, 'sample' => $s['sample'],
            'day' => self::ageDay($n), 'daily_limit' => self::dailyLimit($n), 'sent_today' => self::sentToday($n),
            'recommended_today' => self::recommendedLimit($n), 'next_step' => self::nextStep($n),
            'own_limit' => isset(self::numberOverrides($n)['daily_limit']) || isset(self::workspaceOverrides($n->workspace()->withoutGlobalScopes()->first())['daily_limit']),
            'auto_pause' => self::effective($n)['auto_pause'],
        ];
    }
}
