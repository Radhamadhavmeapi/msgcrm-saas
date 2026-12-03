<?php

namespace App\Support\Webhooks;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Str;
use Throwable;

/**
 * Outgoing webhooks. Each delivery is POSTed as JSON with
 * X-Webhook-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<body>")>. White-label: no product
 * name in headers. Endpoints created before 2026-12-13 also get the same value as X-MsgCRM-Signature
 * (webhook_endpoints.legacy_signature_header) so receivers written for the old name keep working.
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

    public const SIGNATURE_HEADER = 'X-Webhook-Signature';

    public const LEGACY_SIGNATURE_HEADER = 'X-MsgCRM-Signature';

    /** @return array<string, string> */
    public static function headers(string $secret, string $body, ?int $ts = null, bool $legacy = false): array
    {
        $ts ??= time();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, $secret);

        return [
            self::SIGNATURE_HEADER => $sig,
            ...($legacy ? [self::LEGACY_SIGNATURE_HEADER => $sig] : []),
            'Content-Type' => 'application/json',
            'User-Agent' => 'Webhooks/1.0',
        ];
    }
}
