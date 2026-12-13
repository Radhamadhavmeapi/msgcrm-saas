<?php

namespace App\Services;

use App\Models\Reseller;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Engine\Signature;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\Interactive;
use App\Support\Numbers\NumberSafety;
use App\Support\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client for the private engine API (engine/src/http.ts), HMAC-signed.
 */
class WhatsAppEngine
{
    public function __construct(
        private readonly string $url,
        private readonly string $secret,
    ) {}

    public function connect(WaNumber $number, string $method, ?string $phone = null): array
    {
        return $this->call('POST', '/numbers', ['number_id' => $number->id, 'method' => $method, 'phone' => $phone, ...self::options(), ...self::deviceName($number)]);
    }

    public function reconnect(WaNumber $number): array
    {
        return $this->call('POST', "/numbers/{$number->id}/reconnect", self::options());
    }

    /**
     * Name shown under "Linked devices" on the phone: the partner's brand for white-label customers;
     * direct customers keep the engine default ("Chrome (Mac OS)").
     *
     * @return array{browser_name?: string}
     */
    public static function deviceName(WaNumber $number): array
    {
        $ws = Workspace::withoutGlobalScopes()->find($number->workspace_id);
        $r = $ws?->reseller_id ? Reseller::with('branding', 'partnerPlan')->find($ws->reseller_id) : null;
        $name = $r && $r->isWhiteLabel() ? trim((string) ($r->branding?->app_name ?: $r->name)) : '';
        $name = mb_substr((string) preg_replace('/[^\pL\pN .&\'-]/u', '', $name), 0, 40);

        return $name !== '' ? ['browser_name' => $name] : [];
    }

    /**
     * Per-connection limits from Admin -> Settings -> WhatsApp (QR codes refresh every ~20 s).
     *
     * @return array{qr_max_refreshes: int, max_attempts: int}
     */
    public static function options(): array
    {
        return [
            'qr_max_refreshes' => max(1, (int) ceil(((int) Settings::get('whatsapp.qr_expiry_seconds')) / 20)),
            'max_attempts' => max(1, (int) Settings::get('whatsapp.reconnect_attempts')),
        ];
    }

    /** Admin force-disconnect: socket closed, session kept (not a logout). */
    public function disconnect(WaNumber $number): array
    {
        return $this->call('POST', "/numbers/{$number->id}/disconnect");
    }

    public function logout(WaNumber $number): array
    {
        return $this->call('POST', "/numbers/{$number->id}/logout");
    }

    public function status(WaNumber $number): array
    {
        return $this->call('GET', "/numbers/{$number->id}/status");
    }

    public function sendText(WaNumber $number, string $to, string $text): ?string
    {
        $this->guardBilling($number);
        $this->guardPaused($number);
        $this->guardOptOut($number, $to, ['type' => 'text']);

        return $this->call('POST', "/numbers/{$number->id}/messages", ['to' => $to, 'text' => $text])['wa_message_id'] ?? null;
    }

    /**
     * Send any content built by OutboundPayload (text, media, location, contact, poll).
     * $typing (automatic replies only, see Typing): the engine shows "typing…" for that long first.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{ms: int, state: string}|null  $typing
     */
    public function send(WaNumber $number, string $to, array $payload, bool $human = false, ?array $typing = null): ?string
    {
        $this->guardBilling($number);
        if (! $human) {
            $this->guardPaused($number);
        }
        $this->guardOptOut($number, $to, $payload);

        // Buttons / list / CTA with an attachment: the attachment first. If it fails, nothing is sent (never the menu alone).
        if (($payload['type'] ?? null) === 'interactive' && ! empty($payload['attachment'])) {
            $this->send($number, $to, $payload['attachment'], $human);
            unset($payload['attachment']);
        }

        $body = ['to' => $to, ...$payload, ...($typing ? ['typing' => $typing] : [])];
        if (in_array($payload['type'] ?? null, self::MEDIA_TYPES, true)) {
            return $this->mediaCall("/numbers/{$number->id}/messages", $body);
        }
        if (($payload['type'] ?? null) !== 'interactive') {
            return $this->call('POST', "/numbers/{$number->id}/messages", $body)['wa_message_id'] ?? null;
        }

        // Buttons / list / CTA: native or the numbered text menu, by the workspace setting (Interactive).
        $mode = Interactive::modeFor($number);
        try {
            $res = $this->call('POST', "/numbers/{$number->id}/messages", [...$body, 'interactive_mode' => $mode]);
        } catch (EngineException $e) {
            if ($e->getMessage() === 'interactive_failed') {
                Interactive::record($number, $payload, $mode, 'failed', error: $e->getMessage());
            }
            throw $e;
        }
        $waId = $res['wa_message_id'] ?? null;
        Interactive::record($number, $payload, $mode, in_array($res['delivery'] ?? null, ['native', 'fallback', 'text'], true) ? $res['delivery'] : 'fallback', $waId);

        return $waId;
    }

    /** Payload types that carry a file. */
    public const MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    /** Engine answers that are about the number / plan, not the file (campaigns hand these back or skip). */
    private const NOT_ATTACHMENT = [402, 409, 423, 429, 451, 503];

    /**
     * A file message: the engine downloads it and uploads it to WhatsApp, which takes longer than text (45 s, under the 55 s campaign job limit).
     * Any failure about the file comes back as AttachmentError: the caller marks the message failed with that reason,
     * nothing is ever sent as text instead.
     *
     * @param  array<string, mixed>  $body
     */
    private function mediaCall(string $path, array $body): ?string
    {
        try {
            return $this->call('POST', $path, $body, 45, timeoutFails: true)['wa_message_id'] ?? null;
        } catch (EngineException $e) {
            if (in_array($e->getCode(), self::NOT_ATTACHMENT, true)) {
                throw $e; // number not connected / engine restarting / opted out / plan: not about the file
            }
            throw new EngineException(AttachmentError::fromEngine($e->getMessage())->getMessage(), 422, $e);
        }
    }

    /**
     * The workspace paused sending on this number. Code 409 = "number unavailable", so campaigns
     * hand the message to another number instead of failing it. Replies typed by a person in Live
     * Chat pass ($human), everything automated stops.
     */
    private function guardPaused(WaNumber $number): void
    {
        if ($number->sending_paused_at !== null) {
            throw new EngineException('number_paused', 409);
        }
    }

    /** The workspace's do-not-message list, for every send (campaigns, automations, flows, Live Chat, API, platform). */
    private function guardOptOut(WaNumber $number, string $to, array $payload): void
    {
        if (($payload['type'] ?? null) !== 'reaction' && NumberSafety::blocksOptOut($number, $to)) {
            throw new EngineException(__('This contact opted out (STOP). You can reply only after they message you again.'), 451);
        }
    }

    /** Plan expired and grace period over: sending is paused, everything else keeps working. */
    private function guardBilling(WaNumber $number): void
    {
        $ws = $number->workspace;
        if ($ws?->sendingPaused()) {
            throw $ws->sendingBlock() === 'admin'
                ? new EngineException('Sending is suspended for this workspace by the platform. Contact support.', 423)
                : new EngineException('Sending is paused because the plan expired. Renew to continue.', 402);
        }
        if ($ws?->throttled()) {
            throw new EngineException('Sending is temporarily limited for this workspace. Try again later.', 429);
        }
    }

    /**
     * @param  list<string>  $phones  E.164 digits, max 50
     * @return array<string, bool>
     */
    public function checkNumbers(int $numberId, array $phones): array
    {
        return array_map('boolval', $this->call('POST', "/numbers/{$numberId}/check", ['phones' => array_values($phones)])['results'] ?? []);
    }

    /** @param list<string> $waMessageIds */
    public function markRead(WaNumber $number, string $from, array $waMessageIds): void
    {
        $this->call('POST', "/numbers/{$number->id}/read", ['to' => $from, 'ids' => array_values($waMessageIds)]);
    }

    /** $state: composing, recording, paused, or subscribe (get the contact's online / typing updates). */
    public function presence(WaNumber $number, string $to, string $state = 'composing'): void
    {
        $this->call('POST', "/numbers/{$number->id}/presence", ['to' => $to, 'state' => $state]);
    }

    public function rejectCall(WaNumber $number, string $callId, string $fromJid): void
    {
        $this->call('POST', "/numbers/{$number->id}/reject-call", ['call_id' => $callId, 'from_jid' => $fromJid]);
    }

    /** @return list<array<string, mixed>> */
    public function groups(WaNumber $number): array
    {
        return $this->call('GET', "/numbers/{$number->id}/groups")['groups'] ?? [];
    }

    /** @return array<string, mixed> */
    public function group(WaNumber $number, string $jid): array
    {
        return $this->call('GET', "/numbers/{$number->id}/groups/{$jid}");
    }

    /** @param list<string> $phones */
    public function createGroup(WaNumber $number, string $subject, array $phones): array
    {
        return $this->call('POST', "/numbers/{$number->id}/groups", ['subject' => $subject, 'participants' => array_values($phones)]);
    }

    /** @param array<string, mixed> $changes subject, description, photo{url,mime} */
    public function updateGroup(WaNumber $number, string $jid, array $changes): void
    {
        $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/update", $changes);
    }

    /** @param list<string> $phones @return list<array{phone: string, status: string}> */
    public function addToGroup(WaNumber $number, string $jid, array $phones): array
    {
        return $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/participants", ['phones' => array_values($phones)])['results'] ?? [];
    }

    public function groupInvite(WaNumber $number, string $jid, bool $reset = false): ?string
    {
        return $reset
            ? ($this->call('POST', "/numbers/{$number->id}/groups/{$jid}/invite-reset")['code'] ?? null)
            : ($this->call('GET', "/numbers/{$number->id}/groups/{$jid}/invite")['code'] ?? null);
    }

    /** @param array<string, mixed> $payload */
    /** @param list<string> $mentions member JIDs mentioned as "@<number>" in the text */
    public function sendToGroup(WaNumber $number, string $jid, array $payload, array $mentions = []): ?string
    {
        $this->guardPaused($number);

        $body = $mentions ? [...$payload, 'mentions' => array_values($mentions)] : $payload;
        if (in_array($payload['type'] ?? null, self::MEDIA_TYPES, true)) {
            return $this->mediaCall("/numbers/{$number->id}/groups/{$jid}/messages", $body);
        }

        return $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/messages", $body)['wa_message_id'] ?? null;
    }

    /**
     * add | remove | promote | demote. Members known only by their LID can be given as JIDs.
     *
     * @param  list<string>  $phones
     * @param  list<string>  $jids
     * @return list<array{phone: ?string, status: string}>
     */
    public function groupParticipants(WaNumber $number, string $jid, string $action, array $phones = [], array $jids = []): array
    {
        return $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/participants", ['action' => $action, 'phones' => array_values($phones), 'jids' => array_values($jids)])['results'] ?? [];
    }

    /** @param array{announce?: bool, locked?: bool} $settings */
    public function groupSettings(WaNumber $number, string $jid, array $settings): void
    {
        $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/settings", $settings);
    }

    /** Delete a member's message for everyone (our number must be admin). */
    public function deleteGroupMessage(WaNumber $number, string $jid, string $messageId, string $participantJid): void
    {
        $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/delete", ['id' => $messageId, 'participant_jid' => $participantJid]);
    }

    /** @return array<string, mixed> channel summary {id, name, description, invite, subscribers, role, verified} */
    public function createChannel(WaNumber $number, string $name, ?string $description): array
    {
        return $this->call('POST', "/numbers/{$number->id}/channels", ['name' => $name, 'description' => $description]);
    }

    /** @return array<string, mixed> */
    public function lookupChannel(WaNumber $number, string $invite): array
    {
        return $this->call('POST', "/numbers/{$number->id}/channels/lookup", ['invite' => $invite]);
    }

    /** @return array<string, mixed> */
    public function channel(WaNumber $number, string $jid): array
    {
        return $this->call('GET', "/numbers/{$number->id}/channels/{$jid}");
    }

    /** @param array<string, mixed> $changes name, description, photo{url,mime} */
    public function updateChannel(WaNumber $number, string $jid, array $changes): void
    {
        $this->call('POST', "/numbers/{$number->id}/channels/{$jid}/update", $changes);
    }

    /** @param array<string, mixed> $payload text | image | video */
    public function sendToChannel(WaNumber $number, string $jid, array $payload): ?string
    {
        $this->guardPaused($number);

        return $this->call('POST', "/numbers/{$number->id}/channels/{$jid}/messages", $payload)['wa_message_id'] ?? null;
    }

    /** Reactions + views of the latest posts. @return list<array{server_id: string, reactions: list<array{code: string, count: int}>, views: ?int}> */
    public function channelReactions(WaNumber $number, string $jid): array
    {
        return $this->call('GET', "/numbers/{$number->id}/channels/{$jid}/reactions")['posts'] ?? [];
    }

    /** Which groups' messages the engine forwards (moderation / keyword replies). @param list<string> $jids */
    public function watchGroups(WaNumber $number, array $jids): int
    {
        return (int) ($this->call('PUT', "/numbers/{$number->id}/groups/watch", ['jids' => array_values($jids)])['watching'] ?? 0);
    }

    /** @return array{name: ?string, about: ?string} */
    public function profile(WaNumber $number): array
    {
        return $this->call('GET', "/numbers/{$number->id}/profile");
    }

    /**
     * A contact's public WhatsApp identity as our number sees it (null where privacy hides it).
     *
     * @return array{photo_url: ?string, is_business: ?bool, business: ?array<string, ?string>, about: ?string}
     */
    public function contactInfo(WaNumber $number, string $phone, bool $profile = false): array
    {
        return $this->call('POST', "/numbers/{$number->id}/contact-info", ['phone' => $phone, 'photo' => true, 'business' => $profile, 'about' => $profile], 30);
    }

    /** @param array<string, mixed> $changes name, about, photo{url,mime} */
    public function updateProfile(WaNumber $number, array $changes): void
    {
        $this->call('POST', "/numbers/{$number->id}/profile", $changes);
    }

    /** @param array<string, mixed> $payload @param list<string> $recipients */
    public function postStatus(WaNumber $number, array $payload, array $recipients, string $background): ?string
    {
        $this->guardPaused($number);

        $body = [...$payload, 'recipients' => array_values($recipients), 'background' => $background];
        if (in_array($payload['type'] ?? null, self::MEDIA_TYPES, true)) {
            return $this->mediaCall("/numbers/{$number->id}/status-post", $body);
        }

        return $this->call('POST', "/numbers/{$number->id}/status-post", $body)['wa_message_id'] ?? null;
    }

    /** @return list<string> */
    public function blocklist(WaNumber $number): array
    {
        return $this->call('GET', "/numbers/{$number->id}/blocklist")['phones'] ?? [];
    }

    public function block(WaNumber $number, string $phone, bool $block = true): void
    {
        $this->call('POST', "/numbers/{$number->id}/block", ['phone' => $phone, 'action' => $block ? 'block' : 'unblock']);
    }

    /**
     * Make a WhatsApp sticker (512×512 WebP, pack metadata) from a picture at a signed media URL.
     *
     * @return array{data: string, animated: bool, note: ?string, size: int}
     */
    public function makeSticker(string $url, string $pack, string $publisher): array
    {
        return $this->call('POST', '/stickers/convert', ['url' => $url, 'pack' => $pack, 'publisher' => $publisher], 60);
    }

    public function health(): array
    {
        return $this->call('GET', '/health');
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $payload = null, int $timeout = 20, bool $timeoutFails = false): array
    {
        $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::withHeaders(Signature::headers($this->secret, $method, $path, $body))
                ->acceptJson()
                ->timeout($timeout)
                ->withBody($body, 'application/json')
                ->send($method, rtrim($this->url, '/').$path);
        } catch (ConnectionException $e) {
            // $timeoutFails: a request that may already have reached WhatsApp is not handed back for a retry (no duplicate).
            if ($timeoutFails && str_contains($e->getMessage(), 'timed out')) {
                throw new EngineException('engine_timeout', 504, $e);
            }
            throw new EngineException('engine_unreachable', 503, $e);
        }

        return $this->decode($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        if ($response->failed()) {
            throw new EngineException((string) ($response->json('error') ?? 'engine_error'), $response->status());
        }

        return $response->json() ?? [];
    }
}
