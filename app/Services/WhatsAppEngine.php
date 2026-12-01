<?php

namespace App\Services;

use App\Models\WaNumber;
use App\Support\Engine\Signature;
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
        return $this->call('POST', '/numbers', ['number_id' => $number->id, 'method' => $method, 'phone' => $phone, ...self::options()]);
    }

    public function reconnect(WaNumber $number): array
    {
        return $this->call('POST', "/numbers/{$number->id}/reconnect", self::options());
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

        return $this->call('POST', "/numbers/{$number->id}/messages", ['to' => $to, 'text' => $text])['wa_message_id'] ?? null;
    }

    /**
     * Send any content built by OutboundPayload (text, media, location, contact, poll).
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(WaNumber $number, string $to, array $payload): ?string
    {
        $this->guardBilling($number);

        return $this->call('POST', "/numbers/{$number->id}/messages", ['to' => $to, ...$payload])['wa_message_id'] ?? null;
    }

    /** Plan expired and grace period over: sending is paused, everything else keeps working. */
    private function guardBilling(WaNumber $number): void
    {
        if ($number->workspace?->sendingPaused()) {
            throw new EngineException('Sending is paused because the plan expired. Renew to continue.', 402);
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
    public function sendToGroup(WaNumber $number, string $jid, array $payload): ?string
    {
        return $this->call('POST', "/numbers/{$number->id}/groups/{$jid}/messages", $payload)['wa_message_id'] ?? null;
    }

    /** @return array{name: ?string, about: ?string} */
    public function profile(WaNumber $number): array
    {
        return $this->call('GET', "/numbers/{$number->id}/profile");
    }

    /** @param array<string, mixed> $changes name, about, photo{url,mime} */
    public function updateProfile(WaNumber $number, array $changes): void
    {
        $this->call('POST', "/numbers/{$number->id}/profile", $changes);
    }

    /** @param array<string, mixed> $payload @param list<string> $recipients */
    public function postStatus(WaNumber $number, array $payload, array $recipients, string $background): ?string
    {
        return $this->call('POST', "/numbers/{$number->id}/status-post", [...$payload, 'recipients' => array_values($recipients), 'background' => $background])['wa_message_id'] ?? null;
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

    public function health(): array
    {
        return $this->call('GET', '/health');
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $payload = null): array
    {
        $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::withHeaders(Signature::headers($this->secret, $method, $path, $body))
                ->acceptJson()
                ->timeout(20)
                ->withBody($body, 'application/json')
                ->send($method, rtrim($this->url, '/').$path);
        } catch (ConnectionException $e) {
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
