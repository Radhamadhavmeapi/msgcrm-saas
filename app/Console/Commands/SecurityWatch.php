<?php

namespace App\Console\Commands;

use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Security\GeoIp;
use App\Support\Security\SecurityExport;
use App\Support\Security\SecurityStats;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every minute: takes in root's export (nginx blocklist hits, fail2ban bans), then the pattern alert. Over 50 blocked
 * attempts in 10 minutes opens an incident with ONE "Attack in progress" alert, at most one update every 6 hours while
 * it continues, and one "attack stopped" after 2 quiet hours (no 10-minute window over the threshold).
 */
class SecurityWatch extends Command
{
    protected $signature = 'security:watch';

    protected $description = 'Ingest firewall/nginx security data and raise the attack-in-progress pattern alerts';

    public const UPDATE_EVERY_HOURS = 6;

    public const QUIET_HOURS = 2;

    public function handle(): int
    {
        $this->ingest();
        $this->detect();

        return self::SUCCESS;
    }

    private function ingest(): void
    {
        $data = SecurityExport::read();
        $since = now()->subHours(3)->startOfMinute(); // older minutes are final
        foreach ($data['nginx_blocked'] as $minute => $n) {
            $m = Carbon::parse($minute, 'UTC');
            if ($m->gte($since)) {
                SecurityStats::set('nginx_blocked', $m, $n);
            }
        }
        $perMinute = [];
        foreach ($data['bans'] as $b) {
            $m = Carbon::createFromTimestampUTC((int) $b['banned_at'])->startOfMinute();
            if ($m->gte($since)) {
                $perMinute[$m->format('Y-m-d H:i')] = ($perMinute[$m->format('Y-m-d H:i')] ?? 0) + 1;
            }
        }
        foreach ($perMinute as $m => $n) {
            SecurityStats::set('ip_banned', Carbon::parse($m, 'UTC'), $n);
        }
    }

    private function detect(): void
    {
        $threshold = max(1, (int) (Settings::get('security.attack_threshold') ?: 50));
        $n = SecurityStats::blockedSince(now()->subMinutes(10));
        $inc = DB::table('security_incidents')->whereNull('ended_at')->latest('id')->first();

        if ($n > $threshold) {
            if (! $inc) {
                DB::table('security_incidents')->insert(['started_at' => now(), 'last_hot_at' => now(), 'last_update_at' => now(), 'peak_10m' => $n, 'created_at' => now(), 'updated_at' => now()]);
                AdminAlerts::fire('security_attack_started', ['count' => number_format($n), 'kinds' => $this->kinds(), 'countries' => $this->countries(),
                    'status' => __('Everything was blocked; no action is needed unless a separate security notice arrives.')],
                    [[__('Blocked (10 min)'), number_format($n)], [__('What'), $this->kinds()], [__('Top countries'), $this->countries()]], '/admin/security', ['urgent' => true, 'tag' => 'security-attack']);
                $this->line("Attack started ({$n} blocked in 10 min).");

                return;
            }
            $up = ['last_hot_at' => now(), 'peak_10m' => max((int) $inc->peak_10m, $n), 'updated_at' => now()];
            if (Carbon::parse($inc->last_update_at)->lte(now()->subHours(self::UPDATE_EVERY_HOURS))) {
                $up += ['last_update_at' => now(), 'updates' => $inc->updates + 1];
                AdminAlerts::fire('security_attack_update', ['since' => Time::admin(Carbon::parse($inc->started_at)), 'total' => number_format(SecurityStats::blockedSince(Carbon::parse($inc->started_at))),
                    'count' => number_format($n), 'kinds' => $this->kinds()], [], '/admin/security', ['tag' => 'security-attack']);
            }
            DB::table('security_incidents')->where('id', $inc->id)->update($up);

            return;
        }

        if ($inc && Carbon::parse($inc->last_hot_at)->lte(now()->subHours(self::QUIET_HOURS))) {
            DB::table('security_incidents')->where('id', $inc->id)->update(['ended_at' => now(), 'updated_at' => now()]);
            AdminAlerts::fire('security_attack_stopped', ['since' => Time::admin(Carbon::parse($inc->started_at)), 'until' => Time::admin(Carbon::parse($inc->last_hot_at)),
                'total' => number_format(SecurityStats::blockedSince(Carbon::parse($inc->started_at))), 'peak' => number_format((int) $inc->peak_10m)], [], '/admin/security', ['tag' => 'security-attack']);
            $this->line('Attack stopped.');
        }
    }

    /** "failed sign-ins 120, Turnstile failures 40" for the last 10 minutes. */
    private function kinds(): string
    {
        $t = array_filter(array_intersect_key(SecurityStats::totals(now()->subMinutes(10)), array_flip(SecurityStats::BLOCKED)));
        arsort($t);

        return collect($t)->map(fn ($n, $m) => mb_strtolower(__(SecurityStats::METRICS[$m])).' '.$n)->implode(', ') ?: '—';
    }

    /** Top countries of the IPs banned in the last 24 hours. */
    private function countries(): string
    {
        $c = collect(SecurityExport::read()['bans'])->filter(fn ($b) => (int) $b['banned_at'] >= now()->subDay()->timestamp)
            ->countBy(fn ($b) => GeoIp::country($b['ip']) ?? '??')->sortDesc()->take(3);

        return $c->map(fn ($n, $cc) => "{$cc} {$n}")->implode(', ') ?: '—';
    }
}
