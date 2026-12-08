<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\Support\Admin\ClientInfo;
use App\Support\AppVersion;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps user_sessions in step with the real (Redis) sessions: one row per browser, last activity
 * refreshed at most every 5 minutes. A session an admin revoked is signed out on its next request.
 */
class TrackSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $request->hasSession() || $request->session()->has(Audit::IMPERSONATOR_SESSION_KEY)) {
            return $next($request);
        }

        AppVersion::track($request);

        $id = $request->session()->getId();
        if (Cache::has("session-revoked:{$id}")) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Session revoked.'], 401) : redirect()->route('login')->with('status', __('You were signed out of this device.'));
        }

        if (Cache::add("session-seen:{$id}", 1, 300)) {
            UserSession::updateOrCreate(['session_id' => $id], [
                'user_id' => $user->id, 'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'device' => ClientInfo::device($request->userAgent()), 'location' => ClientInfo::location($request), 'last_activity' => now(),
            ]);
        }

        return $next($request);
    }
}
