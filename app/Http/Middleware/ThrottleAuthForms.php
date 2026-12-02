<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's register / forgot-password / reset-password routes have no limiter of their own.
 * Throttle their POSTs per IP with the "auth-forms" limiter.
 */
class ThrottleAuthForms
{
    private const PATHS = ['register', 'forgot-password', 'reset-password', 'user/confirm-password'];

    public function __construct(private ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('post') && in_array($request->path(), self::PATHS, true)) {
            return $this->throttle->handle($request, $next, 'auth-forms');
        }

        return $next($request);
    }
}
