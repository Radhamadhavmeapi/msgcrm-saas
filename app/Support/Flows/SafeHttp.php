<?php

namespace App\Support\Flows;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Outbound HTTP for flows: public http(s) hosts only (no private/reserved IPs), no redirects, small and fast. */
class SafeHttp
{
    public static function allowed(string $url): bool
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';

        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || $host === '' || isset($parts['user'])) {
            return false;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{ok: bool, json: mixed} */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $method = in_array(strtoupper($method), ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) ? strtoupper($method) : 'GET';

        if (! self::allowed($url)) {
            return ['ok' => false, 'json' => null];
        }

        try {
            $req = Http::timeout(8)->withOptions(['allow_redirects' => false])->withHeaders(array_slice($headers, 0, 20))->withUserAgent('MsgCRM-Flows/1.0');
            $res = $body !== null && $method !== 'GET' ? $req->withBody($body, 'application/json')->send($method, $url) : $req->send($method, $url);

            if (strlen($res->body()) > 256 * 1024) {
                return ['ok' => false, 'json' => null];
            }

            return ['ok' => $res->successful(), 'json' => $res->json()];
        } catch (Throwable) {
            return ['ok' => false, 'json' => null];
        }
    }
}
