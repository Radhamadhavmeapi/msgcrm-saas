<?php

namespace App\Support\Marketing;

use App\Jobs\SendMetaEvent;
use App\Models\MarketingLead;
use App\Models\MetaCapiEvent;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Meta Conversions API (server side). Events: Lead (every valid submission), QualifiedLead (custom),
 * CompleteRegistration (the lead signed up) and Purchase (first payment, INR). Personal data is
 * SHA-256 hashed as Meta requires; the event_id from the site lets Meta de-duplicate against the
 * browser pixel. The access token lives encrypted in settings and is never stored or logged here.
 */
class MetaCapi
{
    public static function configured(): bool
    {
        return (bool) Settings::get('marketing.capi_enabled') && Settings::get('marketing.pixel_id') && Settings::get('marketing.capi_token');
    }

    /**
     * Record the event and queue it (or mark it "skipped" while CAPI is off). The same
     * event name + id is never sent twice.
     *
     * @param  array<string, mixed>  $customData
     */
    public static function queue(MarketingLead $lead, string $name, string $eventId, array $customData = [], ?string $sourceUrl = null, ?CarbonInterface $time = null): ?MetaCapiEvent
    {
        if (MetaCapiEvent::where(['event_name' => $name, 'event_id' => $eventId])->exists()) {
            return null;
        }
        $on = self::configured();
        $test = trim((string) Settings::get('marketing.capi_test_code'));
        $event = MetaCapiEvent::create([
            'marketing_lead_id' => $lead->id,
            'event_name' => $name,
            'event_id' => $eventId,
            'status' => $on ? 'pending' : 'skipped',
            'error' => $on ? null : 'Conversions API is off or not set up.',
            'test_event_code' => $test !== '' ? $test : null,
            'payload' => self::payload($lead, $name, $eventId, $customData, $sourceUrl, $time),
        ]);
        if ($on) {
            SendMetaEvent::dispatch($event->id)->afterCommit();
        }

        return $event;
    }

    /** @param array<string, mixed> $customData @return array<string, mixed> one entry of the "data" array */
    public static function payload(MarketingLead $lead, string $name, string $eventId, array $customData = [], ?string $sourceUrl = null, ?CarbonInterface $time = null): array
    {
        return array_filter([
            'event_name' => $name,
            'event_time' => ($time ?? $lead->created_at ?? now())->getTimestamp(),
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => $sourceUrl ?? $lead->page_url,
            'user_data' => self::userData($lead),
            'custom_data' => $customData ?: null,
        ], fn ($v) => $v !== null);
    }

    /** @return array<string, mixed> */
    public static function userData(MarketingLead $lead): array
    {
        $first = trim((string) strtok(trim((string) $lead->name), ' '));
        $fbc = $lead->fbc ?: ($lead->fbclid ? 'fb.1.'.(($lead->created_at ?? now())->getTimestamp() * 1000).'.'.$lead->fbclid : null);

        return array_filter([
            'em' => [self::hash($lead->email)],
            'ph' => [self::hash(preg_replace('/\D/', '', (string) $lead->phone))],
            'fn' => $first !== '' ? [self::hash($first)] : null,
            'ct' => $lead->city ? [self::hash(preg_replace('/[^a-z]/', '', mb_strtolower($lead->city)))] : null,
            'country' => str_starts_with((string) $lead->phone, '91') ? [self::hash('in')] : null,
            'external_id' => [self::hash('lead-'.$lead->id)],
            'client_ip_address' => $lead->ip,
            'client_user_agent' => $lead->user_agent,
            'fbc' => $fbc,
            'fbp' => $lead->fbp,
        ], fn ($v) => $v !== null && $v !== '' && $v !== [null]);
    }

    public static function hash(?string $value): ?string
    {
        $v = mb_strtolower(trim((string) $value));

        return $v === '' ? null : hash('sha256', $v);
    }

    /**
     * Send one queued event. Returns true when done (sent, or failed for good); false = retry later.
     */
    public static function send(MetaCapiEvent $event): bool
    {
        if (! self::configured()) {
            $event->update(['status' => 'skipped', 'error' => 'Conversions API is off or not set up.']);

            return true;
        }
        $token = (string) Settings::get('marketing.capi_token');
        $url = sprintf('https://graph.facebook.com/%s/%s/events', rawurlencode((string) (Settings::get('marketing.capi_version') ?: 'v26.0')), rawurlencode((string) Settings::get('marketing.pixel_id')));
        $body = array_filter(['data' => [$event->payload], 'test_event_code' => $event->test_event_code]);
        $event->increment('attempts');

        try {
            // Token in the POST body, never in the URL (URLs end up in logs and exception messages).
            $r = Http::asJson()->acceptJson()->timeout(15)->post($url, [...$body, 'access_token' => $token]);
        } catch (Throwable $e) {
            $event->update(['status' => 'pending', 'error' => self::clean($e->getMessage(), $token)]);

            return false;
        }
        if ($r->successful()) {
            $event->update(['status' => 'sent', 'http_status' => $r->status(), 'events_received' => $r->json('events_received'), 'fbtrace_id' => $r->json('fbtrace_id'), 'error' => null, 'sent_at' => now()]);

            return true;
        }
        $error = self::clean((string) ($r->json('error.error_user_msg') ?: $r->json('error.message') ?: 'HTTP '.$r->status()), $token);
        $retry = $r->status() >= 500 || $r->status() === 429;
        $event->update(['status' => $retry ? 'pending' : 'failed', 'http_status' => $r->status(), 'fbtrace_id' => $r->json('error.fbtrace_id'), 'error' => $error]);

        return ! $retry;
    }

    private static function clean(string $message, string $token): string
    {
        return mb_substr(str_replace($token, '[token]', $message), 0, 500);
    }
}
