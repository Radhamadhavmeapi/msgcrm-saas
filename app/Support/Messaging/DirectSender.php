<?php

namespace App\Support\Messaging;

use App\Models\Contact;
use App\Models\Message;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Numbers\NumberSafety;
use App\Support\Usage;

/** One immediate message with every safety check (opt-out, connection, caps, plan limit). */
class DirectSender
{
    public function __construct(private readonly WhatsAppEngine $engine) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws SendRefused
     */
    public function send(WaNumber $number, string $phone, array $payload, string $source): Message
    {
        $contact = Contact::where('phone', $phone)->first();

        if (NumberSafety::blocksOptOut($number, $phone)) {
            throw new SendRefused('contact_opted_out', 'This contact opted out of messages (do-not-message list).');
        }
        if ($number->status !== 'connected') {
            throw new SendRefused('number_not_connected', 'The number is not connected.');
        }

        if ($number->sendingPaused()) {
            throw new SendRefused('number_paused', 'Sending is paused on this number.');
        }

        $out = fn ($since) => Message::where('wa_number_id', $number->id)->where('direction', 'out')->where('created_at', '>=', $since)->count();
        if (($number->hourly_cap && $out(now()->subHour()) >= $number->hourly_cap) || ($number->daily_cap && $out(now()->startOfDay()) >= $number->daily_cap)) {
            throw new SendRefused('number_cap_reached', 'This number reached its hourly or daily cap.');
        }

        $ws = $number->workspace;
        if ($ws->sendingPaused()) {
            throw match ($ws->sendingBlock()) {
                'admin' => new SendRefused('sending_suspended', 'Sending is suspended for this workspace by the platform. Contact support.'),
                'unverified' => new SendRefused('account_not_verified', $ws->sendingBlockMessage()),
                default => new SendRefused('plan_expired', 'The plan expired, so sending is paused. Renew to continue.'),
            };
        }
        if ($ws->throttled()) {
            throw new SendRefused('throttled', 'Sending is temporarily limited for this workspace. Try again later.');
        }
        $limit = $ws->planLimits()['max_messages_month'] ?? null;
        if ($limit !== null && Usage::for($ws)['messages'] >= $limit) {
            throw new SendRefused('monthly_message_limit', 'The monthly message limit of the plan is reached.');
        }

        try {
            $waId = $this->engine->send($number, $phone, $payload);
        } catch (EngineException $e) {
            throw new SendRefused(match ($e->getCode()) {
                409 => 'number_not_connected', 451 => 'contact_opted_out', default => 'whatsapp_rejected'
            }, $e->getMessage());
        }

        $m = Message::create([
            'wa_number_id' => $number->id, 'contact_id' => $contact?->id, 'direction' => 'out', 'type' => $payload['type'],
            'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096), 'media_id' => OutboundPayload::mediaId($payload), 'wa_message_id' => $waId, 'remote_phone' => $phone,
            'status' => 'sent', 'source' => $source, 'sent_at' => now(),
        ]);
        Inbox::outgoing($m);

        return $m;
    }
}
