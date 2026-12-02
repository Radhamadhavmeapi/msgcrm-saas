<?php

namespace App\Support\Push;

use App\Models\PushSubscription;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Sends Web Push notifications with the platform VAPID keys; drops subscriptions the browser revoked. */
class WebPushSender
{
    public static function configured(): bool
    {
        return filled(Settings::get('push.vapid_public')) && filled(Settings::get('push.vapid_private'));
    }

    /**
     * @param  Collection<int, PushSubscription>  $subs
     * @param  array<string, mixed>  $payload  {title, body, url, tag, unread?}
     * @return int delivered count
     */
    public function send(Collection $subs, array $payload): int
    {
        if ($subs->isEmpty() || ! self::configured()) {
            return 0;
        }

        $push = $this->client();
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($subs as $s) {
            $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'publicKey' => $s->public_key, 'authToken' => $s->auth_token, 'contentEncoding' => 'aes128gcm']), $body, ['TTL' => 3600, 'urgency' => 'high', 'topic' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($payload['tag'] ?? 'chat')), 0, 32)]);
        }

        $ok = 0;
        $byEndpoint = $subs->keyBy('endpoint');
        try {
            foreach ($push->flush() as $report) {
                $sub = $byEndpoint[$report->getEndpoint()] ?? null;
                if ($report->isSuccess()) {
                    $ok++;
                    $sub?->forceFill(['last_used_at' => now()])->saveQuietly();
                } elseif ($report->isSubscriptionExpired()) {
                    $sub?->delete(); // 404 / 410: the browser unsubscribed
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $ok;
    }

    public function client(): WebPush
    {
        return new WebPush(['VAPID' => [
            'subject' => Settings::get('push.subject') ?: 'mailto:no-reply@msgcrm.in',
            'publicKey' => Settings::get('push.vapid_public'),
            'privateKey' => Settings::get('push.vapid_private'),
        ]], ['TTL' => 3600], new \GuzzleHttp\Client(['timeout' => 10, 'connect_timeout' => 5]));
        // web-push v11: the 3rd argument is a PSR-18 client (it used to be the timeout in seconds).
    }
}
