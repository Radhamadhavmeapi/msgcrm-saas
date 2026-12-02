<?php

namespace App\Support\Branding;

use App\Models\ResellerDomain;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Real certificate check for a reseller domain: TLS handshake on :443 with SNI, full chain and
 * host-name verification. Records the expiry (ssl_valid_until) or the error; never trusts DNS alone.
 */
class SslChecker
{
    /** Test hook: fn (string $domain): array{valid_until: ?Carbon, error: ?string} */
    private static ?Closure $fake = null;

    public static function fake(?Closure $probe): void
    {
        self::$fake = $probe;
    }

    public static function check(ResellerDomain $d): ResellerDomain
    {
        ['valid_until' => $until, 'error' => $error] = self::probe($d->domain);
        $d->forceFill(['ssl_valid_until' => $error ? null : $until, 'ssl_checked_at' => now(), 'ssl_check_error' => $error ? mb_substr($error, 0, 300) : null])->save();

        return $d;
    }

    /** @return array{valid_until: ?Carbon, error: ?string} */
    public static function probe(string $domain): array
    {
        if (self::$fake) {
            return (self::$fake)($domain);
        }

        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $domain,
            'SNI_enabled' => true,
            'allow_self_signed' => false,
        ]]);
        $errno = 0;
        $errstr = '';
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings) {
            $warnings[] = $msg;

            return true;
        });
        try {
            $socket = stream_socket_client("ssl://{$domain}:443", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        } finally {
            restore_error_handler();
        }
        if (! $socket) {
            // PHP reports the reason ("certificate verify failed", "peer name did not match") before the generic failure.
            $why = collect($warnings)->map(fn ($w) => trim(preg_replace('/^stream_socket_client\(\): /', '', $w)))
                ->first(fn ($w) => preg_match('/certificate|peer|verify|handshake|getaddrinfo|refused|timed out/i', $w))
                ?? ($warnings[0] ?? ($errstr ?: 'connection failed'));

            return ['valid_until' => null, 'error' => trim((string) $why)];
        }

        $cert = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);
        $info = $cert ? openssl_x509_parse($cert) : false;
        if (! $info || empty($info['validTo_time_t'])) {
            return ['valid_until' => null, 'error' => 'no certificate presented'];
        }
        $until = Carbon::createFromTimestamp($info['validTo_time_t']);
        if ($until->isPast() || (($info['validFrom_time_t'] ?? 0) > time())) {
            return ['valid_until' => null, 'error' => 'certificate is outside its validity period'];
        }

        return ['valid_until' => $until, 'error' => null];
    }
}
