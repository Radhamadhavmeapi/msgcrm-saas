<?php

namespace App\Http\Middleware;

use App\Support\Engine\Signature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Engine callbacks: valid HMAC, timestamp within 60 s, and each signature accepted once (replay).
 */
class VerifyEngineSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('msgsaas.engine.secret');
        $signature = $request->header('X-Engine-Signature');

        $valid = $secret !== '' && Signature::verify(
            $secret,
            $request->header('X-Engine-Timestamp'),
            $signature,
            $request->method(),
            '/'.ltrim($request->path(), '/'),
            $request->getContent(),
        );

        abort_unless($valid, 401, 'invalid_signature');

        // Replays inside the time window are refused.
        abort_unless(Cache::add('engine-sig:'.$signature, 1, Signature::MAX_SKEW * 2 + 10), 409, 'replayed');

        return $next($request);
    }
}
