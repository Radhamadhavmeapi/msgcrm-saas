<?php

namespace App\Http\Controllers\Internal;

use App\Events\ChatPresence;
use App\Events\NumberUpdated;
use App\Http\Controllers\Controller;
use App\Jobs\SendChatPush;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Media;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\WaNumberEvent;
use App\Services\Campaigns\CampaignRunner;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Audit;
use App\Support\Automation\Automation;
use App\Support\Crm\LeadScore;
use App\Support\Crm\LeadSource;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupWatch;
use App\Support\Inbox\Inbox;
use App\Support\Numbers\NumberProfile;
use App\Support\Numbers\NumberSafety;
use App\Support\Safety\Safety;
use App\Support\Stickers\Stickers;
use App\Support\Team\LiveChannels;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signed callbacks from the engine (VerifyEngineSignature). Each event is applied inside the
 * number's own workspace, so tenant scoping holds for everything written here.
 */
class EngineEventController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'string', 'in:qr,pairing_code,connected,disconnected,logged_out,message.incoming,message.status,message.media,call.incoming,group.message,group.participants,presence,message.reaction'],
            'number_id' => ['required', 'integer'],
            'data' => ['array'],
        ]);

        // The engine is not a workspace member: find the number across tenants, then act inside its workspace.
        $number = WaNumber::withoutGlobalScopes()->with('workspace')->find($data['number_id']);

        if (! $number || $number->trashed()) {
            return response()->json(['ignored' => true]);
        }

        $payload = $data['data'] ?? [];

        $current->runAs($number->workspace, fn () => match ($data['event']) {
            'qr' => $this->status($number, 'qr', ['qr' => (string) ($payload['qr'] ?? ''), 'expires_in' => (int) ($payload['expires_in'] ?? 20)]),
            'pairing_code' => $this->status($number, 'pairing', ['pairing_code' => (string) ($payload['code'] ?? ''), 'expires_in' => (int) ($payload['expires_in'] ?? 180)]),
            'connected' => $this->connected($number, $payload),
            'disconnected' => $this->disconnected($number, $payload),
            'logged_out' => $this->loggedOut($number, $payload),
            'message.incoming' => $this->incoming($number, $payload),
            'message.status' => $this->messageStatus($number, $payload),
            'message.media' => $this->incomingMedia($number, $payload),
            'call.incoming' => $this->call($number, $payload),
            'group.participants' => GroupEvents::participants($number, $payload),
            'group.message' => GroupEvents::message($number, $payload),
            'presence' => $this->presence($number, $payload),
            'message.reaction' => $this->reaction($number, $payload),
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function status(WaNumber $number, string $status, array $extra = [], array $attributes = []): void
    {
        $number->forceFill(['status' => $status, ...$attributes])->save();

        // Latest QR / pairing code also kept briefly, so a page that subscribes late still gets it.
        if (isset($extra['qr']) || isset($extra['pairing_code'])) {
            $ttl = max(5, (int) ($extra['expires_in'] ?? 20));
            Cache::put(self::linkingKey($number->id), [...$extra, 'expires_at' => now()->addSeconds($ttl)->toIso8601String()], $ttl);
        } elseif (in_array($status, ['connected', 'disconnected', 'logged_out', 'waiting_qr'], true)) {
            Cache::forget(self::linkingKey($number->id));
            Webhooks::dispatch($number->workspace_id, 'number.status', ['number_id' => $number->id, 'phone' => $number->phone, 'status' => $status]);
        }

        broadcast(new NumberUpdated($number, $extra));
    }

    public static function linkingKey(int $numberId): string
    {
        return "wa-linking:{$numberId}";
    }

    private function connected(WaNumber $number, array $p): void
    {
        $phone = isset($p['phone']) ? preg_replace('/\D/', '', (string) $p['phone']) : null;

        $this->status($number, 'connected', [], [
            'phone' => $phone ?: $number->phone,
            'name' => $number->name ?: (isset($p['name']) ? mb_substr((string) $p['name'], 0, 100) : null),
            'connected_at' => now(),
            'last_seen_at' => now(),
            'last_error' => null,
        ]);

        Audit::log('number.connected', $number, ['phone' => $number->phone], actor: null, workspaceId: $number->workspace_id);
        WaNumberEvent::record($number, 'connected');
        if (! $number->first_linked_at) {
            $number->forceFill(['first_linked_at' => now()])->save();
            PlatformEvents::firstNumber($number); // admin alert when it is the workspace's first number ever
        }
        NumberProfile::refreshLater($number);
        // Re-arm group moderation / keyword replies (the engine keeps the watch list in memory).
        $ws = $number->workspace;
        \Illuminate\Support\defer(fn () => app(CurrentWorkspace::class)->runAs($ws, fn () => GroupWatch::push($number->fresh())));

        if (! empty($p['avatar_url'])) {
            $this->storeAvatar($number, (string) $p['avatar_url']);
        }
    }

    /**
     * Keep a local copy of the number's WhatsApp photo (WhatsApp CDN URLs expire). Only https URLs
     * on WhatsApp's own CDN are fetched (no SSRF), images only, max 2 MB.
     */
    private function storeAvatar(WaNumber $number, string $url): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! (str_ends_with($host, '.whatsapp.net') || $host === 'whatsapp.net')) {
            return;
        }

        try {
            $res = Http::timeout(5)->withOptions(['allow_redirects' => false])->get($url);
            $type = (string) $res->header('Content-Type');

            if (! $res->ok() || ! in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) || strlen($res->body()) > 2 * 1024 * 1024) {
                return;
            }

            $path = 'avatars/numbers/'.$number->id.'-'.Str::lower(Str::random(8)).'.'.match ($type) {
                'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg'
            };
            Storage::disk('public')->put($path, $res->body());
            // PHP-FPM runs with UMask 0007, so new folders would be 0750 and nginx could not serve the photo.
            @chmod(Storage::disk('public')->path('avatars'), 0755);
            @chmod(Storage::disk('public')->path('avatars/numbers'), 0755);

            if ($number->avatar_path) {
                Storage::disk('public')->delete($number->avatar_path);
            }

            $number->forceFill(['avatar_path' => $path])->save();
        } catch (Throwable) {
            // A missing photo is not an error.
        }
    }

    private function disconnected(WaNumber $number, array $p): void
    {
        $gaveUp = (bool) ($p['gave_up'] ?? false);
        $reason = mb_substr((string) ($p['reason'] ?? 'unknown'), 0, 100);
        $neverLinked = ! $number->first_linked_at;

        // A number that was never linked has not "disconnected": nobody scanned the QR / pairing code yet.
        if ($neverLinked && $gaveUp && in_array($reason, ['qr_timeout', 'pairing_timeout'], true)) {
            $this->status($number, 'waiting_qr', [], ['last_error' => $reason]);

            return;
        }

        $this->status($number, $gaveUp ? 'disconnected' : 'connecting', [], ['last_error' => $reason]);
        if ($neverLinked) {
            return; // no drop history, audit or "disconnected" e-mails for a number that never worked
        }
        WaNumberEvent::record($number, $gaveUp ? 'disconnected' : 'reconnecting', $reason, self::downSince($number, $p));

        if ($gaveUp && ! in_array($reason, ['qr_timeout', 'pairing_timeout', 'admin_disconnect'], true)) {
            // The owner hears about it once, after 30 minutes still down (numbers:down-alert): short drops stay quiet.
            Audit::log('number.disconnected', $number, ['reason' => $reason], actor: null, workspaceId: $number->workspace_id);
        }
    }

    /**
     * The engine's health watchdog reconnects a socket that went silent or got stuck: it was not really up since
     * `down_since`, so the drop starts there (uptime). Never before the last event, never more than 30 minutes back.
     */
    private static function downSince(WaNumber $number, array $p): ?Carbon
    {
        if (empty($p['down_since'])) {
            return null;
        }
        try {
            $at = Carbon::parse((string) $p['down_since']);
        } catch (Throwable) {
            return null;
        }
        $last = WaNumberEvent::withoutGlobalScopes()->where('wa_number_id', $number->id)->max('created_at');
        $floor = now()->subMinutes(30);
        if ($last && Carbon::parse($last)->gt($floor)) {
            $floor = Carbon::parse($last);
        }

        return $at->lt($floor) ? $floor : ($at->gt(now()) ? now() : $at);
    }

    private function loggedOut(WaNumber $number, array $p): void
    {
        $this->status($number, 'logged_out', [], ['last_error' => mb_substr((string) ($p['reason'] ?? 'logged_out'), 0, 100), 'connected_at' => null]);
        Audit::log('number.logged_out', $number, ['reason' => $p['reason'] ?? null], actor: null, workspaceId: $number->workspace_id);
        WaNumberEvent::record($number, 'logged_out', (string) ($p['reason'] ?? 'logged_out'));
    }

    private function incoming(WaNumber $number, array $p): void
    {
        if (empty($p['wa_message_id'])) {
            return;
        }

        $phone = isset($p['from']) && ! str_contains((string) $p['from'], '@g.us') ? preg_replace('/\D/', '', (string) $p['from']) : null;

        // Messages between the workspace's own numbers (warm-up) are stored but never become
        // contacts, chats or automation triggers.
        $internal = $phone !== null && WaNumber::where('phone', $phone)->exists();
        if ($internal) {
            Message::firstOrCreate(
                ['wa_number_id' => $number->id, 'wa_message_id' => (string) $p['wa_message_id']],
                ['direction' => 'in', 'type' => mb_substr((string) ($p['type'] ?? 'text'), 0, 24), 'body' => isset($p['body']) ? (string) $p['body'] : null, 'remote_phone' => $phone, 'status' => 'received', 'source' => 'warmup'],
            );

            return;
        }
        $body = isset($p['body']) ? trim((string) $p['body']) : '';
        // STOP / UNSUBSCRIBE / "band karo" (and the admin's words): the workspace's do-not-message list.
        $isOptOut = NumberSafety::isOptOut($body);
        $contact = $phone ? $this->contactFor($number, $phone, $p['push_name'] ?? null, $isOptOut) : null;

        if ($contact && $isOptOut && ! $contact->isOptedOut()) {
            $contact->optOut('keyword:'.mb_strtoupper($body));
            Audit::log('contact.opted_out', $contact, ['source' => 'keyword'], actor: null, workspaceId: $number->workspace_id);
        }

        $message = Message::firstOrCreate(
            ['wa_number_id' => $number->id, 'wa_message_id' => (string) $p['wa_message_id']],
            [
                'direction' => 'in',
                'type' => mb_substr((string) ($p['type'] ?? 'text'), 0, 24),
                'body' => isset($p['body']) ? (string) $p['body'] : null,
                'remote_phone' => isset($p['from']) ? preg_replace('/\D/', '', (string) $p['from']) : null,
                'remote_name' => isset($p['push_name']) ? mb_substr((string) $p['push_name'], 0, 100) : null,
                // A menu (list / buttons) or a menu reply: drawn like WhatsApp in Live Chat. A reply quotes our message.
                'interactive' => is_array($p['interactive'] ?? null) && strlen((string) json_encode($p['interactive'])) <= 16000 ? $p['interactive'] : null,
                'meta' => is_array($p['meta'] ?? null) && strlen((string) json_encode($p['meta'])) <= 4000 ? $p['meta'] : null, // location / contact card
                'reply_to_message_id' => ! empty($p['quoted_id']) ? Message::where('wa_number_id', $number->id)->where('wa_message_id', (string) $p['quoted_id'])->value('id') : null,
                'status' => 'received',
                'source' => 'incoming',
                'sent_at' => isset($p['timestamp']) ? Carbon::createFromTimestamp((int) $p['timestamp']) : now(),
            ],
        );

        if ($phone && $message->wasRecentlyCreated) {
            $this->campaignReply($phone);
        }

        if ($contact) {
            $message->contact_id ??= $contact->id;
            $message->save();
            $contact->wasRecentlyCreated && $body !== '' && LeadSource::attribute($contact, $body);
            // The sender's own WhatsApp name (pushName), kept apart from the name saved in the CRM.
            $wa = mb_substr(trim((string) ($p['push_name'] ?? '')), 0, 150);
            if ($wa !== '' && $contact->wa_name !== $wa) {
                Safety::recordChange($contact, 'name', $contact->wa_name, $wa);
                $contact->forceFill(['wa_name' => $wa, 'wa_name_updated_at' => now()]);
            }
            $contact->forceFill(['last_message_at' => now(), 'last_incoming_at' => now(), 'on_whatsapp' => true])->save();
            $message->wasRecentlyCreated && LeadScore::recalc($contact);
        }

        if ($phone && $message->wasRecentlyCreated) {
            Webhooks::dispatch($number->workspace_id, 'message.incoming', ['message_id' => $message->id, 'wa_message_id' => $message->wa_message_id, 'number_id' => $number->id, 'from' => $phone, 'name' => $message->remote_name, 'contact_id' => $contact?->id, 'type' => $message->type, 'text' => $message->body, 'received_at' => $message->created_at?->toIso8601String()]);
            $conversation = Inbox::incoming($number, $message, $contact, $p['push_name'] ?? null);
            SendChatPush::dispatch($conversation->id, 'incoming', Inbox::preview($message));
            // Delivered late (sent while the number was reconnecting or the engine restarted): stored and shown, but keyword
            // replies and bots only answer if it is still fresh, never to a message that is hours old.
            $stale = ! empty($p['offline']) && isset($p['timestamp']) && (int) $p['timestamp'] < now()->subMinutes(15)->getTimestamp();
            if (! $stale) {
                app(Automation::class)->onIncoming($number, $message, $contact);
            }
        }

        $number->forceFill(['last_seen_at' => now()])->save();
    }

    /** Find or create the contact for an incoming message (plan contact limit applies, except to opt-outs). */
    private function contactFor(WaNumber $number, string $phone, ?string $pushName, bool $optOut): ?Contact
    {
        $contact = Contact::withTrashed()->where('phone', $phone)->first();

        if ($contact) {
            if ($contact->trashed()) {
                return $optOut ? tap($contact)->restore() : null;
            }

            return $contact;
        }

        $limit = $number->workspace->planLimits()['max_contacts'] ?? null;

        if (! $optOut && $limit !== null && Usage::for($number->workspace)['contacts'] >= $limit) {
            return null;
        }

        return Contact::create(['phone' => $phone, 'name' => $pushName ? mb_substr((string) $pushName, 0, 150) : null, 'name_from_wa' => (bool) $pushName, 'source' => 'whatsapp']);
    }

    private function messageStatus(WaNumber $number, array $p): void
    {
        $status = (string) ($p['status'] ?? '');
        $message = Message::where('wa_number_id', $number->id)->where('wa_message_id', (string) ($p['wa_message_id'] ?? ''))->first();

        if (! $message || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        // Statuses only move forward (read never goes back to delivered).
        $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

        if (($rank[$status] ?? 0) <= ($rank[$message->status] ?? 0) && $status !== 'failed') {
            return;
        }

        $wasDelivered = $message->delivered_at !== null;
        $wasRead = $message->read_at !== null;
        $message->forceFill([
            'status' => $status,
            'delivered_at' => in_array($status, ['delivered', 'read'], true) ? ($message->delivered_at ?? now()) : $message->delivered_at,
            'read_at' => $status === 'read' ? now() : $message->read_at,
        ])->save();

        if ($c = Conversation::where('wa_number_id', $number->id)->where('phone', $message->remote_phone)->first()) {
            Inbox::push($c, $message);
        }

        Webhooks::dispatch($number->workspace_id, 'message.status', ['message_id' => $message->id, 'wa_message_id' => $message->wa_message_id, 'number_id' => $number->id, 'to' => $message->remote_phone, 'status' => $status, 'campaign_id' => $message->campaign_id]);

        if ($message->campaign_id) {
            $this->campaignReceipt($message, $status, ! $wasDelivered && $message->delivered_at !== null, ! $wasRead && $message->read_at !== null);
        }
    }

    /** Received media (photo, voice note, document...) forwarded by the engine after the message. */
    private function incomingMedia(WaNumber $number, array $p): void
    {
        $message = Message::where('wa_number_id', $number->id)->where('wa_message_id', (string) ($p['wa_message_id'] ?? ''))->first();
        $data = base64_decode((string) ($p['data'] ?? ''), true);

        if (! $message || $message->media_id || $data === false || $data === '' || strlen($data) > 16 * 1024 * 1024) {
            return;
        }

        $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string) ($p['mime'] ?? '')) ? strtolower(explode(';', (string) $p['mime'])[0]) : 'application/octet-stream';
        $kind = match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'application/pdf' => 'pdf'][$mime] ?? 'bin';
        $base = 'media/'.$number->workspace_id.'/inbox/'.Str::uuid();
        Storage::disk('local')->put($base.'.'.$ext, $data);

        $thumb = null;
        $w = $h = null;
        if ($kind === 'image' && ($img = @imagecreatefromstring($data))) {
            [$w, $h] = [imagesx($img), imagesy($img)];
            $scale = min(1, 480 / max($w, $h, 1));
            ob_start();
            imagejpeg(imagescale($img, max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale))), null, 78);
            Storage::disk('local')->put($thumb = $base.'-thumb.jpg', (string) ob_get_clean());
        }

        $media = Media::create([
            'disk' => 'local', 'path' => $base.'.'.$ext, 'thumb_path' => $thumb, 'mime' => $mime, 'kind' => $kind, 'size' => strlen($data), 'width' => $w, 'height' => $h,
            'original_name' => mb_substr(preg_replace('/[^\pL\pN.\- _()]/u', '_', (string) ($p['file_name'] ?? '')) ?: 'whatsapp-'.$kind.'.'.$ext, 0, 191),
        ]);
        $message->forceFill(['media_id' => $media->id])->save();
        if ($message->type === 'sticker') {
            Stickers::remember($media); // the workspace sticker library (same file = same sticker)
        }

        if ($c = Conversation::where('wa_number_id', $number->id)->where('phone', $message->remote_phone)->first()) {
            Inbox::push($c, $message);
        }
    }

    /** The customer reacted to a message (empty emoji = removed): shown on that message in Live Chat. */
    private function reaction(WaNumber $number, array $p): void
    {
        $m = Message::where('wa_number_id', $number->id)->where('wa_message_id', (string) ($p['wa_message_id'] ?? ''))->first();
        $phone = preg_replace('/\D/', '', (string) ($p['from'] ?? ''));
        if (! $m || $phone === '' || $m->remote_phone !== $phone) {
            return;
        }
        $emoji = mb_substr((string) ($p['emoji'] ?? ''), 0, 16);
        $reactions = array_filter([...($m->reactions ?? []), 'them' => $emoji !== '' ? $emoji : null]);
        $m->forceFill(['reactions' => $reactions ?: null])->save();
        if ($c = Conversation::where('wa_number_id', $number->id)->where('phone', $phone)->first()) {
            Inbox::push($c, $m);
        }
    }

    /** The contact is typing / online / last seen: shown live in the open chat's header (kept 10 min, never stored). */
    private function presence(WaNumber $number, array $p): void
    {
        $phone = preg_replace('/\D/', '', (string) ($p['from'] ?? ''));
        $state = (string) ($p['state'] ?? '');
        if ($phone === '' || ! in_array($state, ['available', 'unavailable', 'composing', 'recording', 'paused'], true)) {
            return;
        }
        $c = Conversation::where('wa_number_id', $number->id)->where('phone', $phone)->first(['id', 'workspace_id']);
        if (! $c) {
            return;
        }
        $seen = isset($p['last_seen']) && is_numeric($p['last_seen']) ? Carbon::createFromTimestamp((int) $p['last_seen'])->toIso8601String() : null;
        $presence = ['state' => $state, 'last_seen' => $seen ?? (Cache::get('presence:'.$c->id)['last_seen'] ?? null), 'at' => now()->toIso8601String()];
        Cache::put('presence:'.$c->id, $presence, 600);
        try {
            ChatPresence::dispatch($c->workspace_id, $c->id, $presence);
            $limited = LiveChannels::limited($c->workspace_id, $number->id);
            $limited['channels'] && ChatPresence::dispatch($c->workspace_id, $c->id, $presence, $limited['channels']);
        } catch (Throwable) {
        }
    }

    /** Incoming WhatsApp call: missed-call automation decides whether to reject and reply. */
    private function call(WaNumber $number, array $p): void
    {
        if (! empty($p['from']) && ! empty($p['call_id'])) {
            app(Automation::class)->onCall($number, preg_replace('/\D/', '', (string) $p['from']), (string) $p['call_id'], (string) ($p['from_jid'] ?? ''));
        }
    }

    /**
     * Roll a message status up to its campaign recipient (status, number, sent/delivered/read times)
     * and recount the campaign from those rows.
     */
    private function campaignReceipt(Message $message, string $status, bool $newlyDelivered, bool $newlyRead): void
    {
        $r = CampaignRecipient::where('message_id', $message->id)->first()
            ?? CampaignRecipient::where('campaign_id', $message->campaign_id)->where('phone', $message->remote_phone)->whereNull('message_id')->first();

        if (! $r) {
            return;
        }

        $rank = ['pending' => 0, 'sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
        $next = $r->status;
        if ($status === 'failed' && in_array($r->status, ['pending', 'sending', 'sent'], true)) {
            $next = 'failed';
        } elseif (isset($rank[$r->status], $rank[$status]) && $rank[$status] > $rank[$r->status]) {
            $next = $status; // waiting (drip), replied, skipped stay as they are
        }

        $r->forceFill([
            'message_id' => $r->message_id ?? $message->id,
            'wa_number_id' => $r->wa_number_id ?? $message->wa_number_id,
            'sent_at' => $r->sent_at ?? $message->sent_at ?? $message->created_at,
            'delivered_at' => $r->delivered_at ?? $message->delivered_at,
            'read_at' => $r->read_at ?? $message->read_at,
            'status' => $next,
            'error' => $next === 'failed' ? 'delivery_failed' : $r->error,
        ])->save();

        if ($c = Campaign::find($message->campaign_id)) {
            app(CampaignRunner::class)->broadcast($c->recount(), force: $newlyDelivered || $newlyRead || $next === 'failed');
        }
    }

    /** A reply marks the most recent campaign message to this phone (last 7 days) as replied; drips stop. */
    private function campaignReply(string $phone): void
    {
        $r = CampaignRecipient::where('phone', $phone)->whereNull('replied_at')->whereNotNull('sent_at')
            ->where('sent_at', '>=', now()->subDays(7))->latest('sent_at')->first();

        if (! $r) {
            return;
        }

        $campaign = Campaign::find($r->campaign_id);
        $stop = $r->status === 'waiting' && $campaign && $campaign->setting('stop_on_reply');
        $r->forceFill(['replied_at' => now(), 'status' => $stop || $r->status !== 'waiting' ? 'replied' : 'waiting'])->save();

        if ($campaign) {
            $dropped = $stop ? max(0, 1 + $campaign->steps()->count() - $r->step) : 0;
            $dropped && Campaign::whereKey($campaign->id)->update(['total' => DB::raw('total - '.$dropped)]);
            app(CampaignRunner::class)->broadcast($campaign->refresh()->recount(), force: true);
        }
    }
}
