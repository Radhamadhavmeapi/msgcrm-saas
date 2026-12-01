<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Idempotency-Key" header on POST: the first response is stored for 24 h and replayed for the same
 * key; reusing a key with a different body returns 409.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $idem = (string) $request->header('Idempotency-Key');
        $key = $request->attributes->get('api_key');

        if (! $request->isMethod('POST') || $idem === '' || ! $key) {
            return $next($request);
        }
        if (strlen($idem) > 100) {
            return AuthenticateApiKey::error('invalid_idempotency_key', 'Idempotency-Key must be at most 100 characters.', 422);
        }

        $hash = hash('sha256', $request->method().$request->path().$request->getContent());
        $lock = Cache::lock('idem:'.$key->id.':'.$idem, 30);

        if (! $lock->get()) {
            return AuthenticateApiKey::error('idempotency_in_progress', 'A request with this Idempotency-Key is still running.', 409);
        }

        try {
            $prior = DB::table('api_idempotency')->where('api_key_id', $key->id)->where('idem_key', $idem)->where('created_at', '>=', now()->subDay())->first();

            if ($prior) {
                return $prior->request_hash === $hash
                    ? response($prior->response, $prior->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true'])
                    : AuthenticateApiKey::error('idempotency_key_reused', 'This Idempotency-Key was used with a different request.', 409);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                DB::table('api_idempotency')->where('api_key_id', $key->id)->where('idem_key', $idem)->delete();
                DB::table('api_idempotency')->insert(['api_key_id' => $key->id, 'idem_key' => $idem, 'request_hash' => $hash, 'status' => $response->getStatusCode(), 'response' => (string) $response->getContent(), 'created_at' => now()]);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
