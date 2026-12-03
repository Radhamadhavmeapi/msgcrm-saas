<?php

namespace App\Support\Marketing;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Spam checks for the public lead form: disposable e-mail domains and Cloudflare Turnstile. */
class SpamChecks
{
    public const TURNSTILE_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Built-in list + Admin → Settings → Marketing leads extras; "a.b.mailinator.com" matches "mailinator.com". */
    public static function disposable(string $email): bool
    {
        $domain = mb_strtolower(trim((string) substr(strrchr($email, '@') ?: '', 1)));
        if ($domain === '') {
            return false;
        }
        $list = self::disposableDomains();
        $parts = explode('.', $domain);
        for ($i = 0; $i < count($parts) - 1; $i++) {
            if (isset($list[implode('.', array_slice($parts, $i))])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, true> */
    public static function disposableDomains(): array
    {
        static $builtIn = null;
        $builtIn ??= self::lines((string) @file_get_contents(resource_path('data/disposable-email-domains.txt')));

        return array_fill_keys([...$builtIn, ...self::lines((string) Settings::get('marketing.disposable_domains'))], true);
    }

    /**
     * Cloudflare Turnstile. "skipped" when no secret is set (dev), "failed" for a bad or missing token,
     * "error" when Cloudflare can't be reached (the lead is still accepted and flagged).
     *
     * @param  list<string>  $hosts  hostnames the widget may run on
     */
    public static function turnstile(?string $token, ?string $ip, array $hosts = []): string
    {
        $secret = (string) Settings::get('marketing.turnstile_secret');
        if ($secret === '') {
            return 'skipped';
        }
        if (! $token) {
            return 'failed';
        }
        try {
            $r = Http::asForm()->timeout(6)->post(self::TURNSTILE_URL, array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => $ip]));
        } catch (Throwable) {
            return 'error';
        }
        if (! $r->successful()) {
            return 'error';
        }
        if (! $r->json('success')) {
            return 'failed';
        }
        $host = mb_strtolower((string) $r->json('hostname'));

        return $hosts === [] || $host === '' || in_array($host, $hosts, true) ? 'passed' : 'failed';
    }

    /** @return list<string> */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map(fn ($l) => mb_strtolower(trim($l)), preg_split('/[\r\n,]+/', $text) ?: []), fn ($l) => $l !== '' && ! str_starts_with($l, '#')));
    }
}
