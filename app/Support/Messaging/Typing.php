<?php

namespace App\Support\Messaging;

use App\Models\Workspace;
use App\Support\Crm\CrmSettings;

/**
 * "typing…" before automatic replies (bots, flows, keywords, AI, welcome/away), so they read like a person:
 * about 40 ms per character, 0.8–3.5 s, ±20 % jitter. Voice notes show "recording audio…". Campaigns never type.
 * Settings → WhatsApp (per workspace): whatsapp.typing_auto, whatsapp.typing_agents, whatsapp.read_receipts.
 */
class Typing
{
    public const MS_PER_CHAR = 40;

    public const MIN_MS = 800;

    public const MAX_MS = 3500;

    /** Agent typing: at most one "typing…" update per chat every 4 s; "paused" after 6 s idle (browser). */
    public const AGENT_THROTTLE_SECONDS = 4;

    /** @param  array<string, mixed>  $payload  engine payload (OutboundPayload) */
    public static function ms(array $payload, ?float $jitter = null): int
    {
        $chars = mb_strlen(self::text($payload));
        $base = min(self::MAX_MS, max(self::MIN_MS, $chars * self::MS_PER_CHAR));
        $jitter ??= mt_rand(-200, 200) / 1000; // ±20 %

        return (int) min(self::MAX_MS, max(self::MIN_MS, round($base * (1 + max(-0.2, min(0.2, $jitter))))));
    }

    /** @param  array<string, mixed>  $payload */
    public static function state(array $payload): string
    {
        return ($payload['type'] ?? '') === 'audio' ? 'recording' : 'composing';
    }

    /** @return array{ms: int, state: string} */
    public static function for(array $payload, ?float $jitter = null): array
    {
        return ['ms' => self::ms($payload, $jitter), 'state' => self::state($payload)];
    }

    public static function enabled(Workspace $ws, string $what): bool
    {
        return (bool) CrmSettings::get($ws, 'whatsapp.'.$what);
    }

    /** @param  array<string, mixed>  $payload */
    private static function text(array $payload): string
    {
        return (string) match ($payload['type'] ?? 'text') {
            'text' => $payload['text'] ?? '',
            'interactive' => $payload['interactive']['body'] ?? $payload['fallback'] ?? '',
            'poll' => $payload['poll']['name'] ?? '',
            default => $payload['caption'] ?? '',
        };
    }
}
