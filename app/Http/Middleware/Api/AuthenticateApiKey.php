<?php

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * API authentication: "Authorization: Bearer msk_..." (or X-Api-Key). Sets the key's workspace,
 * enforces the plan's API feature and monthly call allowance, and the key's per-minute limit.
 */
class AuthenticateApiKey
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public static function error(string $code, string $message, int $status, array $headers = []): Response
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $raw = (string) ($request->bearerToken() ?? $request->header('X-Api-Key'));

        if (! preg_match('/^msk_([a-z0-9]{8})_[A-Za-z0-9]{40}$/', $raw, $m)) {
            return self::error('unauthenticated', 'Missing or malformed API key.', 401);
        }

        $key = ApiKey::withoutGlobalScopes()->where('prefix', $m[1])->whereNull('revoked_at')->first();

        if (! $key || ! hash_equals($key->key_hash, hash('sha256', $raw))) {
            return self::error('unauthenticated', 'Invalid or revoked API key.', 401);
        }

        $ws = Workspace::find($key->workspace_id);

        if (! $ws || $ws->isSuspended()) {
            return self::error('workspace_suspended', 'This workspace is suspended.', 403);
        }

        if ($ws->plan && ! $ws->plan->hasFeature('api')) {
            return self::error('plan_feature_missing', 'Your plan does not include API access.', 403);
        }

        $monthKey = 'api-calls:'.$ws->id.':'.now()->format('Ym');
        $limit = $ws->plan?->max_api_calls_month;
        $used = (int) Cache::get($monthKey, 0);
        if ($limit !== null && $used >= $limit) {
            return self::error('monthly_limit_reached', 'Monthly API call allowance used up.', 429);
        }

        $rl = 'api-key:'.$key->id;
        if (RateLimiter::tooManyAttempts($rl, max(1, $key->rate_limit))) {
            $retry = RateLimiter::availableIn($rl);

            return self::error('rate_limited', "Too many requests. Retry in {$retry} seconds.", 429, ['Retry-After' => $retry]);
        }
        RateLimiter::hit($rl, 60);
        Cache::put($monthKey, $used + 1, now()->endOfMonth()->addDay());

        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        }

        $this->current->set($ws);
        $request->attributes->set('api_key', $key);

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $key->rate_limit);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, RateLimiter::remaining($rl, $key->rate_limit)));

        return $response;
    }
}
