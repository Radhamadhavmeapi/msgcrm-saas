<?php

namespace App\Http\Middleware;

use App\Support\Panels\Panels;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Records the panel a signed-in user is working in (one small write, only when it changes). */
class RememberPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user && $request->isMethod('GET') && $response->getStatusCode() === 200 && ! $request->session()->has(\App\Support\Audit::IMPERSONATOR_SESSION_KEY)) {
            $panel = Panels::ofRequest($request);
            if ($panel && $user->last_panel !== $panel) {
                $user->forceFill(['last_panel' => $panel])->saveQuietly();
            }
        }

        return $response;
    }
}
