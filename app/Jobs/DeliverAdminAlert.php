<?php

namespace App\Jobs;

use App\Mail\AdminAlertMail;
use App\Models\AdminAlertDelivery;
use App\Models\PushSubscription;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Push\WebPushSender;
use App\Support\Settings\RuntimeConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Sends one queued admin alert by e-mail or browser push and records the result in the delivery log. */
class DeliverAdminAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(WebPushSender $push): void
    {
        $d = AdminAlertDelivery::find($this->deliveryId);
        if (! $d || $d->status !== 'queued') {
            return;
        }
        try {
            if ($d->channel === 'email') {
                rescue(fn () => RuntimeConfig::applyMail(), null, false);
                $from = AdminAlerts::from();
                Mail::to($d->recipient)->send(new AdminAlertMail((string) $d->subject, (string) ($d->payload['intro'] ?? $d->body), (array) ($d->payload['fields'] ?? []), $d->payload['link'] ?? null, $from));
            } elseif ($d->channel === 'push') {
                $subs = PushSubscription::whereIn('user_id', (array) ($d->payload['user_ids'] ?? []))->get();
                $push->send($subs, ['title' => (string) $d->subject, 'body' => Str::limit((string) $d->body, 180), 'url' => $d->payload['url'] ?? '/admin', 'tag' => $d->payload['tag'] ?? 'admin-alert']);
            }
            $d->forceFill(['status' => 'sent', 'sent_at' => now(), 'attempts' => $d->attempts + 1, 'error' => null])->save();
        } catch (Throwable $e) {
            $d->forceFill(['status' => 'failed', 'attempts' => $d->attempts + 1, 'error' => Str::limit($e->getMessage(), 500)])->save();
            report($e);
        }
    }
}
