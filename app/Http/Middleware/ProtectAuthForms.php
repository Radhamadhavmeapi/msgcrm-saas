<?php

namespace App\Http\Middleware;

use App\Support\Security\AuthShield;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login / register / forgot-password posts: Turnstile check (platform host), and the reset-link limits. A reset request
 * over a limit gets the same answer as a sent link (see App\Support\Security\AuthShield).
 */
class ProtectAuthForms
{
    private const CHALLENGED = ['login', 'register', 'forgot-password'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('post') || ! in_array($request->path(), self::CHALLENGED, true)) {
            return $next($request);
        }
        AuthShield::verifyChallenge($request);

        if ($request->path() === 'forgot-password' && ! AuthShield::resetAllowed($request)) {
            return app(SuccessfulPasswordResetLinkRequestResponse::class, ['status' => Password::RESET_LINK_SENT])->toResponse($request);
        }

        return $next($request);
    }
}
