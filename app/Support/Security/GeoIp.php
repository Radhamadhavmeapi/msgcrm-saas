<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;

/**
 * Country of an IP from an offline database on this server: DB-IP "IP to Country Lite" (CC BY 4.0, https://db-ip.com),
 * refreshed monthly by `security:geo-update`. IPs are never sent anywhere.
 */
class GeoIp
{
    public const URL = 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz';

    private static ?Reader $reader = null;

    private static ?string $opened = null;

    /** @var array<string, string>|null tests: IP → country instead of the database */
    private static ?array $fake = null;

    /** @param  array<string, string>|null  $map */
    public static function fake(?array $map): void
    {
        self::$fake = $map;
    }

    public static function path(): string
    {
        return storage_path('app/geo/dbip-country-lite.mmdb');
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
            $r = self::reader();
            $code = $r?->get($ip)['country']['iso_code'] ?? null;

            return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Downloads this month's database (or last month's, early in the month) and swaps it in. @return string the file used */
    public static function update(): string
    {
        $tmp = self::path().'.download';
        @mkdir(dirname(self::path()), 0775, true);
        foreach ([now()->format('Y-m'), now()->subMonthNoOverflow()->format('Y-m')] as $month) {
            $url = sprintf(self::URL, $month);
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
            $ok = ($check->get('8.8.8.8')['country']['iso_code'] ?? null) !== null;
            $check->close();
            if (! $ok) {
                throw new RuntimeException('The downloaded country database does not answer lookups.');
            }
            rename($tmp, self::path());
            self::$reader = null;

            return basename($url);
        }
        @unlink($tmp.'.gz');
        throw new RuntimeException('No country database could be downloaded from db-ip.com.');
    }

    private static function reader(): ?Reader
    {
        $path = self::path();
        $stamp = is_file($path) ? $path.'@'.filemtime($path) : null;
        if ($stamp === null) {
            return null;
        }
        if (self::$opened !== $stamp) {
            self::$reader = new Reader($path);
            self::$opened = $stamp;
        }

        return self::$reader;
    }
}
