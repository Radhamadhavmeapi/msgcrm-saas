<?php

namespace App\Http\Middleware;

use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel hardening from Admin -> Settings -> Security: optional IP allowlist (IPs / CIDRs)
 * and "force 2FA for admins".
 */
class AdminSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $allow = self::allowlist();

        if ($allow !== [] && ! IpUtils::checkIp((string) $request->ip(), $allow)) {
            abort(403, __('Admin access is not allowed from this IP address.'));
        }

        if (Settings::get('security.force_admin_2fa') && $request->user()?->two_factor_confirmed_at === null) {
            return redirect('/settings/security')->with('status', 'two-factor-required');
        }

        return $next($request);
    }

    /**
     * @return list<string>
     */
    public static function allowlist(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) Settings::get('security.admin_ip_allowlist')) ?: [])));
    }
}
