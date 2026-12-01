<?php

namespace App\Support\Engine;

/**
 * HMAC signing shared with the engine (engine/src/hmac.ts):
 *   signature = hex(HMAC-SHA256(secret, "{timestamp}.{METHOD}.{path}.{body}"))
 * Headers X-Engine-Timestamp / X-Engine-Signature; requests outside +-60 s are rejected.
 */
class Signature
{
    public const MAX_SKEW = 60;

    public static function sign(string $secret, int $timestamp, string $method, string $path, string $body): string
    {
        return hash_hmac('sha256', "{$timestamp}.".strtoupper($method).".{$path}.{$body}", $secret);
    }

    /**
     * @return array<string, string>
     */
    public static function headers(string $secret, string $method, string $path, string $body, ?int $now = null): array
    {
        $now ??= time();

        return [
            'X-Engine-Timestamp' => (string) $now,
            'X-Engine-Signature' => self::sign($secret, $now, $method, $path, $body),
        ];
    }

    public static function verify(string $secret, ?string $timestamp, ?string $signature, string $method, string $path, string $body, ?int $now = null): bool
    {
        $now ??= time();

        if (! $signature || ! ctype_digit((string) $timestamp) || abs($now - (int) $timestamp) > self::MAX_SKEW) {
            return false;
        }

        return hash_equals(self::sign($secret, (int) $timestamp, $method, $path, $body), $signature);
    }
}
