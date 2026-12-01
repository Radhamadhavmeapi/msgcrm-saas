<?php

namespace App\Http\Middleware;

use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Public sign-up can be switched off in Admin -> Settings -> Registration. */
class RegistrationGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->path() === 'register' && ! Settings::get('registration.enabled')) {
            if ($request->isMethod('get')) {
                return redirect()->route('login')->with('status', __('Sign-ups are closed. Ask your administrator for an account.'));
            }

            abort(403, __('Sign-ups are closed.'));
        }

        return $next($request);
    }
}
