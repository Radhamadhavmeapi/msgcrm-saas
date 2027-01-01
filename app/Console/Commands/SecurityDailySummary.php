<?php

namespace App\Console\Commands;

use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Security\SecurityStats;
use App\Support\Time;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** 9:00 AM IST: yesterday's security in a few lines (email + WhatsApp by default), or "All quiet". Also prunes old counters. */
class SecurityDailySummary extends Command
{
    protected $signature = 'security:daily-summary';

    protected $description = "Send yesterday's security summary to the admins";

    public function handle(): int
    {
        $tz = Time::ADMIN_TZ;
        $from = now($tz)->subDay()->startOfDay()->utc();
        $to = $from->copy()->addDay();
        $t = SecurityStats::totals($from, $to);
        $blocked = array_sum(array_intersect_key($t, array_flip(SecurityStats::BLOCKED)));
        $notices = DB::table('security_notices')->whereNull('reviewed_at')->where('created_at', '>=', now()->subDays(7))->orderBy('id')->get(['title', 'detail']);
        $attacks = DB::table('security_incidents')->where('started_at', '<', $to)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->count();

        $lines = [
            __('Blocked attempts: :n', ['n' => number_format($blocked)]).($attacks ? ' · '.trans_choice(':count attack|:count attacks', $attacks, ['count' => $attacks]) : ''),
            __('New bans: :n', ['n' => number_format($t['ip_banned'])]),
            __('Sign-ups: :real real, :blocked blocked', ['real' => $t['signup_ok'], 'blocked' => $t['signup_blocked']]),
            __('Sign-ins: :ok ok, :failed failed', ['ok' => $t['login_ok'], 'failed' => $t['login_failed'] + $t['lockout']]),
        ];
        if ($notices->isEmpty()) {
            $lines[] = __('Nothing needs you.');
            $headline = $attacks ? __('attacks blocked, nothing needs you') : __('All quiet');
        } else {
            $lines[] = __('Needs you:');
            foreach ($notices->take(5) as $n) {
                $lines[] = '• '.$n->title.': '.$n->detail;
            }
            $headline = trans_choice(':count item needs you|:count items need you', $notices->count(), ['count' => $notices->count()]);
        }

        AdminAlerts::fire('security_daily_summary', ['day' => $from->copy()->setTimezone($tz)->format('j M'), 'headline' => $headline, 'summary' => implode("\n", $lines)], [], '/admin/security', ['tag' => 'security-daily']);
        SecurityStats::prune();
        $this->line($headline);

        return self::SUCCESS;
    }
}
