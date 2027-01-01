<?php

namespace App\Support\Security;

use App\Models\User;
use App\Support\AdminAlerts\AdminAlerts;
use Illuminate\Support\Facades\DB;

/**
 * Things that need the admin, each raised as an instant Security alert and kept (security_notices) until reviewed on
 * Admin → System → Security. An unreviewed notice from the last 7 days makes the status "Needs attention".
 */
class SecurityNotices
{
    /** @param  array<string, string>  $vars  @param  list<array{0: string, 1: mixed}>  $fields */
    public static function raise(string $event, string $title, string $detail, ?User $user, ?string $ip, array $vars, array $fields = [], ?string $url = null): void
    {
        rescue(function () use ($event, $title, $detail, $user, $ip, $vars, $fields, $url) {
            DB::table('security_notices')->insert([
                'kind' => $event, 'user_id' => $user?->id, 'title' => mb_substr($title, 0, 191), 'detail' => $detail,
                'ip' => $ip, 'country' => GeoIp::country($ip), 'created_at' => now(), 'updated_at' => now(),
            ]);
            AdminAlerts::fire($event, $vars, $fields, $url ?? '/admin/security', ['urgent' => true, 'tag' => $event.'-'.($user?->id ?? $ip)]);
        }, report: true);
    }

    public static function open(): int
    {
        return DB::table('security_notices')->whereNull('reviewed_at')->where('created_at', '>=', now()->subDays(7))->count();
    }
}
