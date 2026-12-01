<?php

namespace App\Support\Webhooks;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Str;
use Throwable;

/**
 * Outgoing webhooks. Each delivery is POSTed as JSON with
 * X-MsgCRM-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<body>")>.
 */
class Webhooks
{
    /** Retry schedule after a failure (seconds). */
    public const BACKOFF = [60, 300, 1800, 7200, 43200];

    public static function dispatch(int $workspaceId, string $event, array $data): void
    {
        try {
            $endpoints = WebhookEndpoint::withoutGlobalScopes()->where('workspace_id', $workspaceId)->where('is_active', true)->get()
                ->filter(fn (WebhookEndpoint $e) => in_array($event, $e->events ?? [], true));

            foreach ($endpoints as $e) {
                $d = WebhookDelivery::create([
                    'webhook_endpoint_id' => $e->id,
                    'event' => $event,
                    'payload' => ['id' => 'evt_'.Str::lower(Str::ulid()), 'event' => $event, 'created_at' => now()->toIso8601String(), 'workspace_id' => $workspaceId, 'data' => $data],
                    'status' => 'pending',
                ]);
                DeliverWebhook::dispatch($d->id)->afterCommit();
            }
        } catch (Throwable $e) {
            report($e); // webhooks never break the main flow
        }
    }

    /** @return array<string, string> */
    public static function headers(string $secret, string $body, ?int $ts = null): array
    {
        $ts ??= time();

        return ['X-MsgCRM-Signature' => 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, $secret), 'Content-Type' => 'application/json', 'User-Agent' => 'MsgCRM-Webhooks/1.0'];
    }
}
