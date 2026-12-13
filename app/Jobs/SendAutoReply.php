<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\Typing;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One automated reply (welcome, away, keyword, missed call, bot). Re-checks opt-out, connection and
 * the number's hourly/daily caps right before sending.
 */
class SendAutoReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{ms: int, state: string}|null  $typing  set by the caller to keep a burst in order; else computed here
     */
    public function __construct(public int $workspaceId, public int $numberId, public string $phone, public array $payload, public string $source = 'automation', public ?array $typing = null) {}

    public function handle(CurrentWorkspace $current, WhatsAppEngine $engine): void
    {
        $ws = Workspace::findOrFail($this->workspaceId);
        $current->runAs($ws, function () use ($engine, $ws) {
            $number = WaNumber::find($this->numberId);
            $contact = Contact::where('phone', $this->phone)->first();

            // Opted-out contacts: the engine's central check allows a reply to their own new message (not to STOP).
            if (! $number || $number->status !== 'connected') {
                return;
            }

            $out = fn ($since) => Message::where('wa_number_id', $number->id)->where('direction', 'out')->where('created_at', '>=', $since)->count();
            if (($number->hourly_cap && $out(now()->subHour()) >= $number->hourly_cap) || ($number->daily_cap && $out(now()->startOfDay()) >= $number->daily_cap)) {
                return;
            }

            try {
                // "typing…" first, like a person (Settings → WhatsApp → Show typing before automatic replies).
                $typing = Typing::enabled($ws, 'typing_auto') ? ($this->typing ?? Typing::for($this->payload)) : null;
                $waId = $engine->send($number, $this->phone, $this->payload, typing: $typing);
            } catch (EngineException $e) {
                if (AttachmentError::is($e->getMessage())) {
                    // Shown in Live Chat as a failed message with the reason; nothing was sent (never the text alone).
                    Inbox::outgoing(Message::create(['wa_number_id' => $number->id, 'contact_id' => $contact?->id, 'direction' => 'out', 'type' => $this->payload['type'],
                        'body' => mb_substr(OutboundPayload::summary($this->payload), 0, 4096), 'media_id' => OutboundPayload::mediaId($this->payload), 'remote_phone' => $this->phone,
                        'status' => 'failed', 'source' => $this->source, 'meta' => ['error' => $e->getMessage()]]));

                    return;
                }
                if ($e->getCode() >= 500) {
                    throw $e; // retry once
                }

                return;
            }

            $message = Message::create([
                'wa_number_id' => $number->id,
                'contact_id' => $contact?->id,
                'direction' => 'out',
                'type' => $this->payload['type'],
                'body' => mb_substr(OutboundPayload::summary($this->payload), 0, 4096),
                'media_id' => OutboundPayload::mediaId($this->payload),
                'wa_message_id' => $waId,
                'remote_phone' => $this->phone,
                'status' => 'sent',
                'source' => $this->source,
                'sent_at' => now(),
            ]);
            Inbox::outgoing($message);
        });
    }
}
