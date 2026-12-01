<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Account-security actions (password, 2FA, deleting the account) are off-limits while a super
 * admin is impersonating the user.
 */
class EnsureNotImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->session()->has(Audit::IMPERSONATOR_SESSION_KEY), 403, __('Not available while impersonating.'));

        return $next($request);
    }
}
