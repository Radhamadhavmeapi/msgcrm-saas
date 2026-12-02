<?php

namespace App\Support\Crm;

use App\Models\ChatLink;
use App\Models\Contact;
use App\Models\LinkClick;

/**
 * Lead source for contacts created by an incoming WhatsApp message: when the first message is the
 * prefilled text of one of the workspace's click-to-chat links, the contact came through that link
 * (or its QR code / website widget, from the latest click). Other sources are set where contacts are
 * created: form, import, api, campaign (pasted numbers), group, manual.
 */
class LeadSource
{
    public static function attribute(Contact $contact, string $firstMessage): void
    {
        $text = mb_strtolower(trim($firstMessage));
        if ($text === '' || $contact->source !== 'whatsapp') {
            return;
        }
        $link = ChatLink::query()->whereNotNull('message')->get(['id', 'message'])
            ->first(fn (ChatLink $l) => mb_strtolower(trim((string) $l->message)) === $text);
        if (! $link) {
            return;
        }
        $click = LinkClick::where('chat_link_id', $link->id)->where('created_at', '>=', now()->subDays(3))->latest('id')->value('source');
        $contact->forceFill(['source' => in_array($click, ['qr', 'widget'], true) ? $click : 'link'])->saveQuietly();
    }
}
