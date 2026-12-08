<?php

namespace App\Support\Inbox;

use App\Events\InboxUpdated;
use App\Jobs\SendCsatThanks;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Crm\Assignment;
use App\Support\Crm\CrmSettings;
use App\Support\Followups\Followups;
use App\Support\Messaging\OutboundPayload;
use App\Support\Safety\Safety;
use App\Support\Team\LiveChannels;
use App\Support\Team\PhoneMask;
use App\Support\Team\Routing;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use Throwable;

/** Keeps conversations in step with messages and pushes live updates to the inbox. */
class Inbox
{
    public static function preview(Message $m): string
    {
        $icon = ['image' => '📷 ', 'video' => '🎥 ', 'audio' => '🎤 ', 'ptt' => '🎤 ', 'document' => '📄 ', 'sticker' => '🏷️ ', 'location' => '📍 ', 'poll' => '📊 ', 'contact' => '👤 ',
            'interactive' => '🔘 ', 'buttons' => '🔘 ', 'template' => '🔘 ', 'list' => '📋 ', 'listResponse' => '✅ ', 'buttonsResponse' => '✅ ', 'templateButtonReply' => '✅ ', 'interactiveResponse' => '✅ '][$m->type] ?? '';
        $text = trim((string) $m->body);

        return mb_substr($icon.($text !== '' ? $text : $m->label()), 0, 200);
    }

    /**
     * Incoming message: open (or reopen) the thread and count it as unread. A new open period starts
     * the SLA clocks; pending/snoozed/resolved chats reopen. A 1-5 reply to a CSAT question is stored
     * as the rating instead (the chat stays resolved). New chats can be auto-assigned (round robin).
     */
    public static function incoming(WaNumber $number, Message $m, ?Contact $contact, ?string $pushName): Conversation
    {
        $c = Conversation::firstOrNew(['wa_number_id' => $number->id, 'phone' => $m->remote_phone]);

        if ($c->exists && self::csatAnswer($c, $m)) {
            return $c;
        }

        // A new open period (SLA clocks start) for a new or closed chat, and for an outbound-only chat getting its first reply.
        $newPeriod = ! $c->exists || $c->status !== 'open' || ! $c->opened_at;
        $c->fill([
            'contact_id' => $contact?->id ?? $c->contact_id,
            'name' => $pushName ? mb_substr($pushName, 0, 150) : $c->name,
            'status' => 'open',
            'snoozed_until' => null,
            'resolved_at' => null,
            'resolved_by' => null,
            'unread_count' => ($c->unread_count ?? 0) + 1,
            'last_message_at' => $m->created_at,
            'last_message_preview' => self::preview($m),
            'last_direction' => 'in',
            'awaiting_since' => $c->awaiting_since ?? $m->created_at,
        ]);
        if ($newPeriod) {
            $c->forceFill(['opened_at' => $m->created_at ?? now(), 'first_response_at' => null, 'first_response_seconds' => null, 'resolution_seconds' => null, 'csat_requested_at' => null]);
        }
        $c->save();

        if (! $c->assigned_to && ($number->routing_mode ?? 'off') !== 'off') {
            Routing::assign($number, $c); // per-number routing (round robin / least busy / sticky)
        } elseif (! $c->assigned_to && CrmSettings::get($number->workspace, 'round_robin.enabled') && ($agent = Assignment::next($number->workspace))) {
            $c->forceFill(['assigned_to' => $agent->id, 'assigned_at' => now()])->save();
            Assignment::touch($number->workspace, $agent->id);
        }

        Safety::onIncoming($c, $m, $contact); // risky-message banner, suspicious-number flag, known customer

        self::push($c, $m);
        Followups::inbound($number, $m); // a reply to an admin follow-up (no-op on every other number)

        return $c;
    }

    /** A "1".."5" reply within 2 days of the CSAT question is the rating. */
    private static function csatAnswer(Conversation $c, Message $m): bool
    {
        if (! $c->csat_requested_at || $c->csat_score || $c->csat_requested_at->lt(now()->subDays(2)) || ! preg_match('/^\s*([1-5])\s*(?:⭐|\*|stars?)?\s*$/iu', (string) $m->body, $match)) {
            return false;
        }
        $c->forceFill(['csat_score' => (int) $match[1], 'csat_at' => now(), 'last_message_at' => $m->created_at, 'last_message_preview' => self::preview($m), 'last_direction' => 'in'])->save();
        SendCsatThanks::dispatch($c->id);
        self::push($c, $m);

        return true;
    }

    /**
     * Every outgoing message (inbox reply, quick send, follow-up, campaign, API, auto-reply, test, billing notice) lands
     * in the sending number's chat with that phone: the contact is found or created (by number, in the number's
     * workspace), the message is linked to it and the conversation is created when missing. A chat that only has our
     * messages is "open", unassigned and has no SLA clock (opened_at stays empty) until the customer replies.
     * An existing chat keeps its status and assignee. Internal traffic (warm-up, groups, our own numbers) is skipped.
     */
    public static function outgoing(Message $m): ?Conversation
    {
        if (! self::isChatPhone($m->remote_phone) || $m->source === 'warmup') {
            return null;
        }
        $number = WaNumber::withoutGlobalScopes()->find($m->wa_number_id);
        if (! $number || self::isOwnNumber((string) $m->remote_phone)) {
            return null;
        }

        return app(CurrentWorkspace::class)->runAs(Workspace::withoutGlobalScopes()->find($number->workspace_id), function () use ($m, $number) {
            $contact = $m->contact_id ? Contact::find($m->contact_id) : null;
            $contact ??= self::contactForOutgoing($number, (string) $m->remote_phone);
            if ($contact && ! $m->contact_id) {
                $m->forceFill(['contact_id' => $contact->id])->saveQuietly();
            }

            $c = Conversation::firstOrNew(['wa_number_id' => $m->wa_number_id, 'phone' => $m->remote_phone]);
            if (! $c->exists) {
                $c->fill(['contact_id' => $contact?->id, 'name' => $contact?->name ? mb_substr((string) $contact->name, 0, 150) : null, 'status' => 'open', 'unread_count' => 0]);
            } elseif (! $c->contact_id && $contact) {
                $c->contact_id = $contact->id;
            }
            // Only move the chat forward in time (a backfilled older message never rewinds the preview).
            if (! $c->last_message_at || ! $m->created_at || $m->created_at->gte($c->last_message_at)) {
                $c->fill(['last_message_at' => $m->created_at ?? now(), 'last_message_preview' => self::preview($m), 'last_direction' => 'out']);
            }
            $c->save();
            $at = $m->created_at ?? now();
            if ($contact && (! $contact->last_message_at || $contact->last_message_at->lt($at))) {
                $contact->forceFill(['last_message_at' => $at])->saveQuietly();
            }
            self::push($c, $m);

            return $c;
        });
    }

    /**
     * Record a message sent straight through the engine by platform code (billing notices, notifications) so it shows in
     * the sending number's Live Chat like everything else. Admin alerts to the team's own numbers are not recorded.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(WaNumber $number, string $phone, array $payload, ?string $waId, string $source): ?Message
    {
        try {
            $ws = Workspace::withoutGlobalScopes()->find($number->workspace_id);
            $m = app(CurrentWorkspace::class)->runAs($ws, fn () => Message::create([
                'wa_number_id' => $number->id, 'direction' => 'out', 'type' => (string) ($payload['type'] ?? 'text'),
                'body' => mb_substr(OutboundPayload::summary($payload), 0, 4096), 'wa_message_id' => $waId, 'remote_phone' => $phone,
                'status' => 'sent', 'source' => $source, 'sent_at' => now(),
            ]));
            self::outgoing($m);

            return $m;
        } catch (Throwable $e) {
            report($e); // the message itself went out; recording it is best effort

            return null;
        }
    }

    /**
     * Give every earlier outgoing message without a chat (follow-ups, quick sends, API and campaign messages to people
     * who had not written first) its contact and conversation. Idempotent: run it again and nothing changes.
     *
     * @return array{conversations: int, linked: int}
     */
    public static function backfillOutgoing(): array
    {
        $before = Conversation::withoutGlobalScopes()->count();
        $orphans = Message::withoutGlobalScopes()->from('messages as m')->where('m.direction', 'out')->whereNotNull('m.remote_phone')
            ->where(fn ($q) => $q->whereNull('m.source')->orWhere('m.source', '!=', 'warmup'))
            ->where(fn ($q) => $q->whereNull('m.contact_id')->orWhereNotExists(fn ($e) => $e->selectRaw('1')->from('conversations as c')->whereColumn('c.wa_number_id', 'm.wa_number_id')->whereColumn('c.phone', 'm.remote_phone')))
            ->selectRaw('m.wa_number_id, m.remote_phone, max(m.id) as last_id')->groupBy('m.wa_number_id', 'm.remote_phone')->get();
        $linked = 0;
        foreach ($orphans as $o) {
            $last = Message::withoutGlobalScopes()->find($o->last_id);
            $c = $last ? self::outgoing($last) : null;
            if ($c?->contact_id) {
                $linked += Message::withoutGlobalScopes()->where('wa_number_id', $o->wa_number_id)->where('remote_phone', $o->remote_phone)->whereNull('contact_id')->update(['contact_id' => $c->contact_id]);
            }
        }

        return ['conversations' => Conversation::withoutGlobalScopes()->count() - $before, 'linked' => $linked];
    }

    /** A person's WhatsApp number (not a group or channel id). */
    public static function isChatPhone(?string $phone): bool
    {
        return $phone !== null && preg_match('/^\d{6,15}$/', $phone) === 1;
    }

    /** One of the platform's own connected numbers (warm-up and number-to-number tests never become chats). */
    public static function isOwnNumber(string $phone): bool
    {
        return WaNumber::withoutGlobalScopes()->where('phone', $phone)->exists();
    }

    /** The contact for an outgoing message: existing (by number) or created, within the plan's contact limit. */
    private static function contactForOutgoing(WaNumber $number, string $phone): ?Contact
    {
        $contact = Contact::where('phone', $phone)->first();
        if ($contact) {
            return $contact;
        }
        if (Contact::onlyTrashed()->where('phone', $phone)->exists()) {
            return null; // deleted on purpose: the chat still shows, without bringing the contact back
        }
        $limit = $number->workspace->planLimits()['max_contacts'] ?? null;
        if ($limit !== null && Usage::for($number->workspace)['contacts'] >= $limit) {
            return null;
        }

        return Contact::create(['phone' => $phone, 'source' => 'whatsapp']);
    }

    public static function push(Conversation $c, ?Message $m = null): void
    {
        try {
            $c->loadMissing(['contact', 'number', 'assignee', 'labels']);
            $card = $c->toCard();
            $msg = $m ? self::messageCard($m) : null;
            InboxUpdated::dispatch($c->workspace_id, $card, $msg);
            // Agents limited to some numbers / with masked numbers: their own channel, masked payload.
            $limited = LiveChannels::limited($c->workspace_id, (int) $c->wa_number_id);
            if ($limited['channels']) {
                $own = $limited['mask'] ? PhoneMask::ownNumbers($c->workspace_id) : [];
                InboxUpdated::dispatch($c->workspace_id, $limited['mask'] ? PhoneMask::walk($card, $own) : $card, $limited['mask'] && $msg ? PhoneMask::walk($msg, $own) : $msg, $limited['channels']);
            }
        } catch (Throwable) {
            // Live updates are best effort; the inbox also refreshes on focus.
        }
    }

    /** @return array<string, mixed> */
    public static function messageCard(Message $m): array
    {
        $m->loadMissing(['media', 'sender:id,name']);

        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'type' => $m->type,
            'body' => $m->body,
            'label' => $m->body === null || trim((string) $m->body) === '' ? $m->label() : null, // shown when there is no text
            'interactive' => $m->interactive, // buttons / list / CTA / menu reply: drawn like WhatsApp
            'reactions' => $m->reactions ?: null,
            'meta' => $m->meta ?: null, // location / contact card
            'starred' => $m->starred_at !== null,
            'sent_at' => $m->sent_at?->toIso8601String(),
            'delivered_at' => $m->delivered_at?->toIso8601String(),
            'read_at' => $m->read_at?->toIso8601String(),
            'status' => $m->status,
            'source' => $m->source,
            'wa_message_id' => $m->wa_message_id,
            'reply_to' => $m->reply_to_message_id,
            'sender' => $m->sender?->name,
            'media' => $m->media?->toCard(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
