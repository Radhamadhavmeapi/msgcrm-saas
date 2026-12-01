<?php

namespace App\Http\Middleware;

use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform maintenance (Admin -> Settings -> Maintenance). Super admins keep full access and can
 * still sign in; everyone else sees the maintenance page.
 */
class MaintenanceMode
{
    /** Paths that stay open so admins can sign in. */
    private const OPEN = ['login', 'logout', 'two-factor-challenge', 'forgot-password', 'reset-password*', 'locale', 'up', 'internal/*', 'c/*', 'w/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Settings::get('maintenance.enabled') || $request->user()?->is_super_admin || $request->is(...self::OPEN)) {
            return $next($request);
        }

        return Inertia::render('maintenance', [
            'message' => Settings::get('maintenance.message'),
        ])->toResponse($request)->setStatusCode(503);
    }
}
