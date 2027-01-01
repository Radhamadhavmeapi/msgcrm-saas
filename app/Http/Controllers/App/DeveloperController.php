<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Api\V1\DocsController;
use App\Http\Controllers\Controller;
use App\Jobs\DeliverWebhook;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\WaNumber;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Audit;
use App\Support\Branding\Brand;
use App\Support\Flows\SafeHttp;
use App\Support\Security\SecurityNotices;
use App\Support\Security\TrustGate;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Developer area: API keys, playground, request log, webhooks (+ tester, delivery log), API docs. Needs the developer module permission. */
class DeveloperController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current, string $tab = 'keys'): Response
    {
        abort_unless(in_array($tab, ['keys', 'playground', 'logs', 'webhooks', 'tester', 'docs'], true), 404);
        $ws = $current->get();
        $endpoints = WebhookEndpoint::latest('id')->get();

        return Inertia::render('developer/index', [
            'tab' => $tab,
            'keys' => ApiKey::latest('id')->get(['id', 'name', 'prefix', 'scopes', 'rate_limit', 'last_used_at', 'last_ip', 'revoked_at', 'created_at']),
            'scopes' => ApiKey::SCOPES,
            'endpoints' => $endpoints->map(fn (WebhookEndpoint $e) => $e->only(['id', 'url', 'events', 'is_active', 'failures', 'last_success_at', 'last_failure_at'])),
            'deliveries' => WebhookDelivery::whereIn('webhook_endpoint_id', $endpoints->pluck('id'))->latest('id')->limit(50)->get(['id', 'webhook_endpoint_id', 'event', 'status', 'attempts', 'response_code', 'response_body', 'created_at', 'payload']),
            'events' => WebhookEndpoint::EVENTS,
            'newKey' => session('newKey'),
            'newSecret' => session('newSecret'),
            'apiBase' => Brand::apiBase(),
            'spec' => in_array($tab, ['docs', 'playground'], true) ? DocsController::document() : null,
            'numbers' => $tab === 'playground' ? WaNumber::orderBy('name')->get(['id', 'name', 'phone', 'status']) : [],
            'logs' => $tab === 'logs' ? ApiRequestLog::when($request->integer('key'), fn ($q, $k) => $q->where('api_key_id', $k))->latest('id')->limit(ApiRequestLog::KEEP)
                ->get(['id', 'api_key_id', 'method', 'path', 'status', 'duration_ms', 'error_code', 'ip', 'source', 'created_at']) : [],
            'logKey' => $tab === 'logs' ? ($request->integer('key') ?: null) : null,
            'usage' => ['calls_month' => (int) Cache::get('api-calls:'.$ws->id.':'.now()->format('Ym'), 0), 'limit' => $ws->limit('max_api_calls_month'), 'allowed' => $ws->hasFeature('api')],
        ]);
    }

    public function storeKey(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        if ($gate = TrustGate::check($current->get())) {
            return $gate;
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in(ApiKey::SCOPES)], 'rate_limit' => ['required', 'integer', 'between:1,600']]);

        if (ApiKey::whereNull('revoked_at')->count() >= 20) {
            throw ValidationException::withMessages(['name' => __('At most 20 active keys per workspace.')]);
        }

        [$key, $plain] = ApiKey::issue($data['name'], array_values(array_unique($data['scopes'])), $data['rate_limit'], $request->user()->id);
        Audit::log('api.key_created', $key, ['name' => $key->name, 'scopes' => $key->scopes]);
        // A key on an account younger than 7 days: how the 2027-01-02 probe started. Instant Security alert.
        $owner = $current->get()->owner;
        if ($owner && $owner->created_at?->gt(now()->subDays(7))) {
            $u = $request->user();
            SecurityNotices::raise('security_new_account_key', __('API key created on a new account'), "{$u->email} · {$current->get()->name} · ".implode(', ', $key->scopes), $u, (string) $request->ip(),
                ['name' => $u->name, 'email' => $u->email, 'workspace' => $current->get()->name, 'age' => $owner->created_at->diffForHumans(), 'scopes' => implode(', ', $key->scopes), 'ip' => (string) $request->ip()],
                [[__('User'), $u->name.' · '.$u->email], [__('Workspace'), $current->get()->name], [__('Account age'), $owner->created_at->diffForHumans()], [__('Scopes'), implode(', ', $key->scopes)], [__('IP'), (string) $request->ip()]],
                '/admin/workspaces/'.$current->get()->id);
        }

        return back()->with('newKey', $plain);
    }

    public function revokeKey(CurrentWorkspace $current, int $key): RedirectResponse
    {
        $row = ApiKey::whereNull('revoked_at')->findOrFail($key);
        $row->forceFill(['revoked_at' => now()])->save();
        Audit::log('api.key_revoked', $row, ['name' => $row->name]);

        return back()->with('success', __('Key revoked. Requests using it are refused immediately.'));
    }

    public function storeEndpoint(Request $request, CurrentWorkspace $current, ?int $endpoint = null): RedirectResponse
    {
        $data = $request->validate(['url' => ['required', 'url:https', 'max:500'], 'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(WebhookEndpoint::EVENTS)], 'is_active' => ['boolean']]);

        if (! SafeHttp::allowed($data['url'])) {
            throw ValidationException::withMessages(['url' => __('Use a public https address.')]);
        }

        if ($endpoint) {
            WebhookEndpoint::findOrFail($endpoint)->update($data);

            return back()->with('success', __('Webhook saved.'));
        }

        $secret = 'whsec_'.Str::random(32);
        $e = WebhookEndpoint::create($data + ['secret' => $secret]);
        Audit::log('webhook.created', $e, ['url' => $e->url]);

        return back()->with('newSecret', $secret);
    }

    public function destroyEndpoint(CurrentWorkspace $current, int $endpoint): RedirectResponse
    {
        $e = WebhookEndpoint::findOrFail($endpoint);
        $e->delete();
        Audit::log('webhook.deleted', $e, ['url' => $e->url]);

        return back()->with('success', __('Webhook deleted.'));
    }

    public function ping(CurrentWorkspace $current, int $endpoint): RedirectResponse
    {
        $e = WebhookEndpoint::findOrFail($endpoint);
        $d = WebhookDelivery::create(['webhook_endpoint_id' => $e->id, 'event' => 'ping', 'payload' => ['id' => 'evt_'.Str::lower(Str::ulid()), 'event' => 'ping', 'created_at' => now()->toIso8601String(), 'workspace_id' => $current->id(), 'data' => ['message' => 'Hello from '.app(Brand::class)->appName]], 'status' => 'pending']);
        DeliverWebhook::dispatch($d->id);

        return back()->with('success', __('Test event sent. Check the delivery log.'));
    }

    public function replay(CurrentWorkspace $current, int $delivery): RedirectResponse
    {
        $d = WebhookDelivery::whereIn('webhook_endpoint_id', WebhookEndpoint::pluck('id'))->findOrFail($delivery);
        $d->forceFill(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null])->save();
        DeliverWebhook::dispatch($d->id);

        return back()->with('success', __('Delivery queued again.'));
    }

    /** Re-signs nothing: exposed so the docs page can show how signatures are built. */
    public static function exampleSignature(): string
    {
        return Webhooks::headers('whsec_example', '{"event":"ping"}', 1700000000)[Webhooks::SIGNATURE_HEADER];
    }
}
