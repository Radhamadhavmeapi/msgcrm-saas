<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\WebhookEndpoint;
use App\Support\Audit;
use App\Support\Branding\Brand;
use App\Support\Flows\SafeHttp;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Webhooks\Webhooks;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Developer tools: the API Playground (runs a real API request as one of the workspace's keys,
 * without its plaintext) and the webhook tester (sends a signed sample event and shows the reply).
 */
class DeveloperToolsController extends Controller
{
    public const METHODS = ['GET', 'POST', 'PATCH', 'DELETE'];

    public function playground(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'key_id' => ['required', 'integer'],
            'method' => ['required', Rule::in(self::METHODS)],
            'path' => ['required', 'string', 'max:255', 'regex:#^/[A-Za-z0-9/_\-]*$#'],
            'query' => ['nullable', 'array'],
            'body' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ]);
        $key = ApiKey::whereNull('revoked_at')->findOrFail($data['key_id']); // workspace-scoped

        $body = $data['method'] === 'GET' || $data['method'] === 'DELETE' ? null : json_encode((object) ($data['body'] ?? []));
        $uri = '/api/v1'.$data['path'].(! empty($data['query']) ? '?'.http_build_query($data['query']) : '');
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $request->ip(), 'HTTP_HOST' => $request->getHost()];
        if (! empty($data['idempotency_key'])) {
            $server['HTTP_IDEMPOTENCY_KEY'] = $data['idempotency_key'];
        }
        $sub = Request::create($uri, $data['method'], [], [], [], $server, $body);
        $sub->attributes->set('playground_key', $key);

        $original = app('request');
        $workspace = $current->get();
        $start = hrtime(true);
        try {
            $response = app(Kernel::class)->handle($sub);
        } finally {
            // Put the outer request (session, auth, workspace) back.
            app()->instance('request', $original);
            Facade::clearResolvedInstance('request');
            $current->set($workspace);
        }
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $content = (string) $response->getContent();

        return response()->json([
            'status' => $response->getStatusCode(),
            'duration_ms' => $ms,
            'headers' => collect(['content-type', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'retry-after', 'idempotent-replayed'])
                ->mapWithKeys(fn ($h) => [$h => $response->headers->get($h)])->filter()->all(),
            'body' => json_decode($content, true) ?? Str::limit($content, 4000),
        ]);
    }

    public function testWebhook(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'endpoint_id' => ['nullable', 'integer'],
            'url' => ['required_without:endpoint_id', 'nullable', 'url', 'max:500'],
            'event' => ['required', Rule::in(['ping', ...WebhookEndpoint::EVENTS])],
        ]);
        $endpoint = ! empty($data['endpoint_id']) ? WebhookEndpoint::findOrFail($data['endpoint_id']) : null;
        $url = $endpoint?->url ?? $data['url'];
        // Ad-hoc URLs are signed with a one-off secret shown in the result.
        $secret = $endpoint?->secret ?? 'whsec_test_'.Str::random(24);

        if (! SafeHttp::allowed($url)) {
            return response()->json(['error' => __('Only public http(s) addresses can be called (no private or local networks).')], 422);
        }

        $payload = ['id' => 'evt_test_'.Str::lower(Str::ulid()), 'event' => $data['event'], 'created_at' => now()->toIso8601String(), 'workspace_id' => $current->id(), 'test' => true, 'data' => self::sample($data['event'])];
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = Webhooks::headers($secret, $body);
        $start = hrtime(true);
        try {
            $res = Http::timeout(10)->withOptions(SafeHttp::pin($url))->withHeaders($headers)->withBody($body, 'application/json')->post($url);
            $result = ['status' => $res->status(), 'response_headers' => collect($res->headers())->map(fn ($v) => implode(', ', $v))->only(['Content-Type', 'Server', 'content-type', 'server'])->all(), 'response_body' => Str::limit($res->body(), 4000)];
        } catch (Throwable $e) {
            $result = ['status' => 0, 'error' => Str::limit($e->getMessage(), 300)];
        }
        Audit::log('webhook.tested', $endpoint, ['url' => $url, 'event' => $data['event'], 'status' => $result['status']]);

        return response()->json([...$result, 'duration_ms' => (int) ((hrtime(true) - $start) / 1e6), 'url' => $url, 'request_headers' => $headers, 'payload' => $payload, 'secret' => $endpoint ? null : $secret]);
    }

    /** Realistic sample data for each webhook event (clearly marked "test": true at the top level). */
    public static function sample(string $event): array
    {
        return match ($event) {
            'message.incoming' => ['message_id' => 1001, 'wa_message_id' => '3EB0TEST', 'number_id' => 1, 'from' => '919876543210', 'name' => 'Asha Rao', 'type' => 'text', 'body' => 'Hi, is the Diwali hamper still available?', 'contact_id' => 42],
            'message.status' => ['message_id' => 1000, 'wa_message_id' => '3EB0TEST', 'number_id' => 1, 'to' => '919876543210', 'status' => 'read', 'campaign_id' => null],
            'number.status' => ['number_id' => 1, 'phone' => '919812345678', 'status' => 'connected'],
            'contact.created' => ['contact' => ['id' => 42, 'phone' => '919876543210', 'name' => 'Asha Rao', 'email' => null, 'tags' => ['website']]],
            'campaign.completed' => ['id' => 7, 'name' => 'Diwali hampers', 'status' => 'completed', 'total' => 120, 'sent' => 118, 'delivered' => 115, 'read' => 90, 'replied' => 14, 'failed' => 2, 'skipped' => 0],
            'flow.completed', 'flow.handoff' => ['flow_id' => 3, 'flow' => 'Lead capture', 'contact_id' => 42, 'phone' => '919876543210', 'data' => ['name' => 'Asha', 'city' => 'Mumbai']],
            'form.submitted' => ['form_id' => 2, 'form' => 'Website enquiry', 'contact_id' => 42, 'fields' => ['name' => 'Asha Rao', 'phone' => '919876543210', 'message' => 'Call me back']],
            default => ['message' => 'Hello from '.app(Brand::class)->appName],
        };
    }
}
