<?php

namespace App\Jobs;

use App\Support\Flows\SafeHttp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Webhook-out node: POST the session data to the customer's URL (public hosts only). */
class SendFlowWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $url, public array $data) {}

    public function handle(): void
    {
        SafeHttp::request('POST', $this->url, ['Content-Type' => 'application/json'], json_encode($this->data));
    }
}
