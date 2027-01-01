<?php

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Security\SecurityStats;
use App\Support\Team\MemberAccess;
use App\Support\Team\PhoneMask;
use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * API authentication: "Authorization: Bearer msk_..." (or X-Api-Key). Sets the key's workspace,
 * enforces the plan's API feature and monthly call allowance, and the key's per-minute limit.
 * Every call made with a known key is recorded in the key's request log (last 100).
 * The in-app API Playground runs requests internally as a key (request attribute
 * "playground_key", set server-side only): same limits, scopes and logging, no plaintext needed.
 */
class AuthenticateApiKey
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public static function error(string $code, string $message, int $status, array $headers = []): Response
    {
        if ($status === 401 || $status === 403) {
            SecurityStats::hit('api_refused');
        }

        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $playground = $request->attributes->get('playground_key');

        if ($playground instanceof ApiKey) {
            $key = $playground->revoked_at ? null : $playground;
            if (! $key) {
                return self::error('unauthenticated', 'Invalid or revoked API key.', 401);
            }
        } else {
            // Failed authentications are limited per IP (30 a minute) so key guessing and floods
            // of bad requests stop before they cost a database lookup each.
            $ipKey = 'api-auth-fail:'.$request->ip();
            if (RateLimiter::tooManyAttempts($ipKey, 30)) {
                return self::error('too_many_requests', 'Too many failed authentication attempts. Try again in a minute.', 429, ['Retry-After' => (string) RateLimiter::availableIn($ipKey)]);
            }

            $raw = (string) ($request->bearerToken() ?? $request->header('X-Api-Key'));

            if (! preg_match('/^msk_([a-z0-9]{8})_[A-Za-z0-9]{40}$/', $raw, $m)) {
                RateLimiter::hit($ipKey, 60);

                return self::error('unauthenticated', 'Missing or malformed API key.', 401);
            }

            $key = ApiKey::withoutGlobalScopes()->where('prefix', $m[1])->whereNull('revoked_at')->first();

            if (! $key || ! hash_equals($key->key_hash, hash('sha256', $raw))) {
                RateLimiter::hit($ipKey, 60);

                return self::error('unauthenticated', 'Invalid or revoked API key.', 401);
            }
        }

        $start = hrtime(true);
        $response = $this->authorised($request, $next, $key);
        $error = $response->getStatusCode() >= 400 ? (json_decode((string) $response->getContent(), true)['error']['code'] ?? null) : null;
        rescue(fn () => ApiRequestLog::record($key, $request->method(), '/'.ltrim(Str::after($request->path(), 'api/v1'), '/'), $response->getStatusCode(),
            (int) ((hrtime(true) - $start) / 1e6), is_string($error) ? $error : null, $request->ip(), $playground ? 'playground' : 'api'), report: false);

        return $response;
    }

    private function authorised(Request $request, Closure $next, ApiKey $key): Response
    {
        $ws = Workspace::find($key->workspace_id);

        if (! $ws || $ws->isSuspended()) {
            return self::error('workspace_suspended', 'This workspace is suspended.', 403);
        }
        // The owner (or the key's creator) is suspended, or the owner has not verified their email / passed the human check.
        $creator = $key->created_by ? User::find($key->created_by) : null;
        if ($ws->ownerUntrusted() || $creator?->isSuspended()) {
            return self::error('account_not_verified', 'This account is not allowed to use the API until the owner verifies their email and finishes the security check.', 403);
        }
        // Read-only (unpaid partner charge): reading still works, changes and sends are refused.
        if ($ws->isReadOnly() && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return self::error('workspace_read_only', 'This account is read-only for now. Nothing was changed. Please contact your provider.', 423);
        }

        if (! $ws->hasFeature('api')) {
            return self::error('plan_feature_missing', 'Your plan does not include API access.', 403);
        }

        $monthKey = 'api-calls:'.$ws->id.':'.now()->format('Ym');
        $limit = $ws->limit('max_api_calls_month');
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

        // A key made by a member who is now an agent / viewer answers with that member's numbers and masking.
        $access = app(MemberAccess::class);
        $creator = $key->created_by ? User::find($key->created_by) : null;
        $creator ? $access->set($ws, $creator) : $access->reset();

        $response = $next($request);
        if ($access->masks()) {
            PhoneMask::response($response, $ws->id);
        }
        $response->headers->set('X-RateLimit-Limit', (string) $key->rate_limit);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, RateLimiter::remaining($rl, $key->rate_limit)));

        return $response;
    }
}
