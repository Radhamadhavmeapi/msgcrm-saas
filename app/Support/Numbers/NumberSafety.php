<?php

namespace App\Support\Numbers;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Message;
use App\Models\WaNumber;
use App\Services\Campaigns\CampaignLifecycle;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Alerts\Watchdog;
use App\Support\Audit;
use App\Support\Notify;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Support\Carbon;

/**
 * Number Safety Shield: per-number warm-up limits, the admin's pacing floor, auto-pause on bad
 * signals and the green / yellow / red health level. Pausing a number pauses every campaign that
 * uses it: its recipients are never moved to the campaign's other numbers.
 */
class NumberSafety
{
    /** Signals are read over this many recent campaign sends from the number. */
    public const SAMPLE = 50;

    /** Always opt-out words, whatever the admin's list says. */
    public const OPT_OUT_WORDS = ['STOP', 'UNSUBSCRIBE', 'BAND KARO'];

    public const REASONS = ['failed_rate', 'not_on_whatsapp_rate', 'opt_out_rate'];

    public static function cfg(string $key): mixed
    {
        return Settings::get('safety.'.$key);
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

    /** Warm-up: campaign messages this number may send today. */
    public static function dailyLimit(WaNumber $n): int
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
        return Message::withoutGlobalScopes()->where('wa_number_id', $n->id)->where('direction', 'out')->whereNotNull('campaign_id')
            ->where('created_at', '>=', now(self::tz($n))->startOfDay()->utc())->count();
    }

    public static function remainingToday(WaNumber $n): int
    {
        return max(0, self::dailyLimit($n) - self::sentToday($n));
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

    /** Check the number now; pause it (and its campaigns) on a breach. True when it is paused. */
    public static function check(WaNumber $n): bool
    {
        if ($n->safety_paused_at) {
            return true;
        }
        $s = self::signals($n);
        if ($reason = self::breach($s)) {
            self::pause($n, $reason, $s);

            return true;
        }

        return false;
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
        ];
    }
}
