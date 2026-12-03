<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only workspaces (a partner's wholesale charge is unpaid 7 days after it fell due): every page can be
 * viewed, nothing can be changed or sent. Your own login (profile, password, 2FA, language, logout) still
 * works, and partner / admin panels are not workspace pages. Nothing is ever deleted; payment restores it.
 */
class WorkspaceReadOnly
{
    private const ALLOWED = ['logout', 'locale', 'settings/profile', 'settings/password', 'settings/security*', 'user/*', 'two-factor*', 'onboarding',
        'push/*', 'settings/notifications', 'settings/chat-alerts', 'notifications*', 'reseller*', 'admin*', 'broadcasting/*', 'workspaces/switch*', 'workspaces/*/switch'];

    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ws = $this->current->get();
        if (! $ws || ! $ws->isReadOnly() || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) || $request->is(...self::ALLOWED)) {
            return $next($request);
        }
        $message = __('This account is read-only for now, so nothing was changed. Your data is safe. Please contact your provider to restore it.');
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => 'read_only'], 423);
        }
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back(303);
    }
}
