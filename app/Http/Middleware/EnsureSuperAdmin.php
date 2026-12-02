<?php

namespace App\Http\Middleware;

use App\Support\Permissions\AdminPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel access: super admins, and sub-admins for the modules their admin role grants
 * (GET needs "module.view", anything else "module.manage"; some routes are super admin only).
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->isPlatformAdmin(), 403);

        if (! $user->is_super_admin) {
            [$module, $ability] = AdminPermissions::forRoute($request->route()?->getName(), $request->method()) ?? [null, 'manage'];
            abort_unless($module && AdminPermissions::can($user, $module, $ability), 403);
        }

        return $next($request);
    }
}
