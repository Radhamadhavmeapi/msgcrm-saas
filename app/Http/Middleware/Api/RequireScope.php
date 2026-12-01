<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        if (! $request->attributes->get('api_key')?->can($scope)) {
            return AuthenticateApiKey::error('insufficient_scope', "This key lacks the \"{$scope}\" scope.", 403);
        }

        return $next($request);
    }
}
