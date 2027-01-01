<?php

namespace App\Support\Security;

/**
 * What root's exporter (/usr/local/sbin/msgcrm-security-export, every minute) can see and the app cannot: fail2ban's
 * bans, the permanent nginx blocklist and how often blocklisted IPs hit nginx. Missing or unreadable = empty.
 */
class SecurityExport
{
    /** @return array{generated_at: int|null, bans: list<array{ip: string, jail: string, banned_at: int, expires_at: int|null}>, blocklist: list<string>, nginx_blocked: array<string, int>} */
    public static function read(): array
    {
        $path = (string) config('msgsaas.security_export');
        $raw = is_readable($path) ? @file_get_contents($path) : false;
        $j = $raw ? json_decode($raw, true) : null;
        $j = is_array($j) ? $j : [];

        return [
            'generated_at' => isset($j['generated_at']) ? (int) $j['generated_at'] : null,
            'bans' => array_values(array_filter((array) ($j['bans'] ?? []), fn ($b) => is_array($b) && filter_var($b['ip'] ?? null, FILTER_VALIDATE_IP))),
            'blocklist' => array_values(array_filter((array) ($j['blocklist'] ?? []), fn ($ip) => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP))),
            'nginx_blocked' => array_map('intval', array_filter((array) ($j['nginx_blocked'] ?? []), 'is_numeric')),
        ];
    }
}
