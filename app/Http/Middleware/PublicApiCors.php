<?php

namespace App\Http\Middleware;

use App\Support\Marketing\LeadIntake;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CORS for /api/public/*: only the marketing site's origins (Admin → Settings → Marketing leads,
 * default https://msgcrm.in and https://www.msgcrm.in). Browsers from any other site are refused;
 * requests without an Origin header (server to server) pass, the spam checks still apply.
 */
class PublicApiCors
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = $origin !== null && in_array(rtrim($origin, '/'), LeadIntake::origins(), true);

        if ($request->isMethod('OPTIONS')) {
            return $allowed ? $this->headers(response('', 204), $origin) : response('', 403, ['Vary' => 'Origin']);
        }
        if ($origin !== null && ! $allowed) {
            return response()->json(['ok' => false, 'error' => 'origin_not_allowed', 'message' => 'This form can only be sent from the website.'], 403, ['Vary' => 'Origin']);
        }

        $response = $next($request);

        return $allowed ? $this->headers($response, $origin) : $response;
    }

    private function headers(Response $r, string $origin): Response
    {
        $r->headers->set('Access-Control-Allow-Origin', $origin);
        $r->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $r->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
        $r->headers->set('Access-Control-Max-Age', '86400');
        $r->headers->set('Vary', 'Origin');

        return $r;
    }
}
