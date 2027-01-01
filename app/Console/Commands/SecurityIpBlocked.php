<?php

namespace App\Console\Commands;

use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Security\GeoIp;
use App\Support\Time;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Called by fail2ban's "msgcrm-alert" action when the msgcrm-auth-abuse jail bans an IP:
 * one "Security: IP blocked" alert per IP a day, at most 10 an hour.
 */
class SecurityIpBlocked extends Command
{
    protected $signature = 'security:ip-blocked {ip} {rule=firewall} {--bantime=86400 : seconds}';

    protected $description = 'Send the "IP blocked" security alert (used by fail2ban)';

    public function handle(): int
    {
        $ip = (string) $this->argument('ip');
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            $this->error('Not an IP address.');

            return self::INVALID;
        }
        $hour = 'security-ip-blocked-hour:'.now()->format('YmdH');
        Cache::add($hour, 0, 3600);
        if (! Cache::add('security-ip-blocked:'.$ip, 1, 86400) || Cache::increment($hour) > 10) {
            $this->line('Alert skipped (already sent for this IP today, or 10 this hour).');

            return self::SUCCESS;
        }
        $rule = mb_substr(preg_replace('/[^\w.-]/', '', (string) $this->argument('rule')) ?: 'firewall', 0, 40);
        $until = Time::admin(now()->addSeconds(max(60, (int) $this->option('bantime'))), true);
        $country = GeoIp::country($ip) ?? '—';
        $used = AdminAlerts::fire('security_ip_blocked', ['ip' => $ip, 'country' => $country, 'rule' => $rule, 'until' => $until],
            [['IP', $ip], ['Country', $country], ['Rule', $rule], ['Blocked until', $until]], null, ['tag' => 'security-ip-'.$ip]);
        $this->line('Alert sent: '.(implode(', ', $used) ?: 'no channel on'));

        return self::SUCCESS;
    }
}
