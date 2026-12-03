<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Flows\SafeHttp;
use App\Support\Webhooks\Webhooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Throwable;

/** One delivery attempt; schedules the next attempt with backoff on failure (5 retries). */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $d = WebhookDelivery::find($this->deliveryId);
        $e = $d ? WebhookEndpoint::withoutGlobalScopes()->find($d->webhook_endpoint_id) : null;

        if (! $d || ! $e || $d->status === 'success') {
            return;
        }

        $body = json_encode($d->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $code = null;
        $resp = null;

        try {
            if (! SafeHttp::allowed($e->url)) {
                throw new \RuntimeException('Endpoint address is not a public http(s) URL.');
            }
            $r = Http::timeout(10)->withOptions(SafeHttp::pin($e->url))->withHeaders(Webhooks::headers($e->secret, $body, legacy: (bool) $e->legacy_signature_header))->withBody($body, 'application/json')->post($e->url);
            $code = $r->status();
            $resp = mb_substr($r->body(), 0, 500);
            $ok = $r->successful();
        } catch (Throwable $ex) {
            $ok = false;
            $resp = mb_substr($ex->getMessage(), 0, 500);
        }

        $attempts = $d->attempts + 1;

        if ($ok) {
            $d->forceFill(['status' => 'success', 'attempts' => $attempts, 'response_code' => $code, 'response_body' => $resp, 'delivered_at' => now(), 'next_attempt_at' => null])->save();
            $e->forceFill(['failures' => 0, 'last_success_at' => now()])->save();

            return;
        }

        $delay = Webhooks::BACKOFF[$attempts - 1] ?? null;
        $d->forceFill(['status' => $delay ? 'pending' : 'failed', 'attempts' => $attempts, 'response_code' => $code, 'response_body' => $resp, 'next_attempt_at' => $delay ? now()->addSeconds($delay) : null])->save();
        $e->forceFill(['failures' => $e->failures + 1, 'last_failure_at' => now()])->save();

        if ($delay && config('queue.default') !== 'sync') {
            self::dispatch($d->id)->delay(now()->addSeconds($delay));
        }
    }
}
