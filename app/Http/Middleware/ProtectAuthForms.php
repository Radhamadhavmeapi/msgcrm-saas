<?php

namespace App\Http\Middleware;

use App\Support\Security\AuthShield;
use App\Support\Security\SecurityStats;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login / register / forgot-password posts: Turnstile check (all our hosts), the daily sign-up limit per IP and the reset-link limits. A reset request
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
        match ($request->path()) {
            'register' => SecurityStats::hit('signup_attempt'),
            'forgot-password' => SecurityStats::hit('reset_request'),
            default => null,
        };
        AuthShield::verifyChallenge($request);

        if ($request->path() === 'register' && ! AuthShield::signupAllowed($request)) {
            throw ValidationException::withMessages(['email' => __('Too many accounts were created from this network today. Please try again tomorrow or contact support.')]);
        }

        if ($request->path() === 'forgot-password' && ! AuthShield::resetAllowed($request)) {
            return app(SuccessfulPasswordResetLinkRequestResponse::class, ['status' => Password::RESET_LINK_SENT])->toResponse($request);
        }

        return $next($request);
    }
}
