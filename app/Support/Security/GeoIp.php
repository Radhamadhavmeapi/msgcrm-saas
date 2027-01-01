<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;

/**
 * Country and network (ASN) of an IP from offline databases on this server: DB-IP "IP to Country Lite" and "IP to ASN
 * Lite" (CC BY 4.0, https://db-ip.com), refreshed monthly by `security:geo-update`. IPs are never sent anywhere.
 */
class GeoIp
{
    public const URL = 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz';

    public const ASN_URL = 'https://download.db-ip.com/free/dbip-asn-lite-%s.mmdb.gz';

    /** @var array<string, Reader> */
    private static array $readers = [];

    /** @var array<string, string> */
    private static array $opened = [];

    /** @var array<string, string>|null tests: IP → country instead of the database */
    private static ?array $fake = null;

    /** @param  array<string, string>|null  $map */
    public static function fake(?array $map): void
    {
        self::$fake = $map;
    }

    public static function path(string $kind = 'country'): string
    {
        return storage_path("app/geo/dbip-{$kind}-lite.mmdb");
    }

    /** "AS7922 Comcast Cable Communications, LLC", or null. */
    public static function network(?string $ip): ?string
    {
        if (self::$fake !== null) {
            return $ip ? (self::$fake['net:'.$ip] ?? null) : null;
        }
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        try {
            $row = self::reader('asn')?->get($ip);
            $num = $row['autonomous_system_number'] ?? null;

            return $num ? trim('AS'.$num.' '.mb_substr((string) ($row['autonomous_system_organization'] ?? ''), 0, 60)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** ISO 3166 country code ("IN"), or null (private IP, no database, unknown). */
    public static function country(?string $ip): ?string
    {
        if (self::$fake !== null) {
            return $ip ? (self::$fake[$ip] ?? null) : null;
        }
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        try {
            $r = self::reader('country');
            $code = $r?->get($ip)['country']['iso_code'] ?? null;

            return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Downloads this month's databases (or last month's, early in the month) and swaps them in. @return string the files used */
    public static function update(): string
    {
        return self::download('country', self::URL, fn ($r) => ($r->get('8.8.8.8')['country']['iso_code'] ?? null) !== null)
            .', '.self::download('asn', self::ASN_URL, fn ($r) => ($r->get('8.8.8.8')['autonomous_system_number'] ?? null) !== null);
    }

    private static function download(string $kind, string $pattern, callable $answers): string
    {
        $path = self::path($kind);
        $tmp = $path.'.download';
        @mkdir(dirname($path), 0775, true);
        foreach ([now()->format('Y-m'), now()->subMonthNoOverflow()->format('Y-m')] as $month) {
            $url = sprintf($pattern, $month);
            $r = Http::timeout(120)->withOptions(['sink' => $tmp.'.gz'])->get($url);
            if (! $r->successful()) {
                continue;
            }
            $gz = gzopen($tmp.'.gz', 'rb');
            $out = fopen($tmp, 'wb');
            while (! gzeof($gz)) {
                fwrite($out, (string) gzread($gz, 1 << 20));
            }
            gzclose($gz);
            fclose($out);
            @unlink($tmp.'.gz');
            $check = new Reader($tmp); // throws when the file is not a valid database
            $ok = $answers($check);
            $check->close();
            if (! $ok) {
                throw new RuntimeException("The downloaded {$kind} database does not answer lookups.");
            }
            rename($tmp, $path);
            unset(self::$readers[$kind], self::$opened[$kind]);

            return basename($url);
        }
        @unlink($tmp.'.gz');
        throw new RuntimeException("No {$kind} database could be downloaded from db-ip.com.");
    }

    private static function reader(string $kind): ?Reader
    {
        $path = self::path($kind);
        $stamp = is_file($path) ? $path.'@'.filemtime($path) : null;
        if ($stamp === null) {
            return null;
        }
        if ((self::$opened[$kind] ?? null) !== $stamp) {
            self::$readers[$kind] = new Reader($path);
            self::$opened[$kind] = $stamp;
        }

        return self::$readers[$kind];
    }
}
