<?php

namespace App\Support\Inbox;

use App\Events\InboxUpdated;
use App\Jobs\SendCsatThanks;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WaNumber;
use App\Support\Crm\Assignment;
use App\Support\Crm\CrmSettings;
use App\Support\Followups\Followups;
use Throwable;

/** Keeps conversations in step with messages and pushes live updates to the inbox. */
class Inbox
{
    public static function preview(Message $m): string
    {
        $icon = ['image' => '📷 ', 'video' => '🎥 ', 'audio' => '🎤 ', 'ptt' => '🎤 ', 'document' => '📄 ', 'sticker' => '🏷️ ', 'location' => '📍 ', 'poll' => '📊 ', 'contact' => '👤 ', 'interactive' => '🔘 '][$m->type] ?? '';
        $text = trim((string) $m->body);

        return mb_substr($icon.($text !== '' ? $text : ($icon ? ucfirst($m->type) : '')), 0, 200);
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

        $newPeriod = ! $c->exists || $c->status !== 'open';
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

        if (! $c->assigned_to && CrmSettings::get($number->workspace, 'round_robin.enabled') && ($agent = Assignment::next($number->workspace))) {
            $c->forceFill(['assigned_to' => $agent->id, 'assigned_at' => now()])->save();
            Assignment::touch($number->workspace, $agent->id);
        }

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

    /** Outgoing message (inbox reply, quick send, campaign): update the thread if one exists. */
    public static function outgoing(Message $m, bool $create = false): ?Conversation
    {
        $c = Conversation::where('wa_number_id', $m->wa_number_id)->where('phone', $m->remote_phone)->first();

        if (! $c && ! $create) {
            return null;
        }

        $c ??= new Conversation(['wa_number_id' => $m->wa_number_id, 'phone' => $m->remote_phone, 'contact_id' => $m->contact_id, 'status' => 'open']);
        $c->fill(['last_message_at' => $m->created_at, 'last_message_preview' => self::preview($m), 'last_direction' => 'out'])->save();
        self::push($c, $m);

        return $c;
    }

    public static function push(Conversation $c, ?Message $m = null): void
    {
        try {
            $c->loadMissing(['contact', 'number', 'assignee', 'labels']);
            InboxUpdated::dispatch($c->workspace_id, $c->toCard(), $m ? self::messageCard($m) : null);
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
