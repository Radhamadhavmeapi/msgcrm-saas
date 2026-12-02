<?php

namespace App\Support\Flows;

use Closure;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Outbound HTTP to addresses customers choose (flow HTTP node, webhooks, webhook tester, knowledge
 * URLs, API media_url, stage automations): public http(s) hosts only, no redirects, small and fast.
 *
 * SSRF defence: the host is resolved once (A and AAAA), every address must be public (no private,
 * reserved, loopback, link-local, CGNAT or IPv6 local ranges), and the connection is then pinned to
 * that vetted address (CURLOPT_RESOLVE) so a DNS answer that changes between the check and the
 * request (rebinding) cannot reach this server or its network.
 */
class SafeHttp
{
    /** Test hook: fn (string $host): list<string> */
    private static ?Closure $resolver = null;

    public static function fakeResolver(?Closure $fn): void
    {
        self::$resolver = $fn;
    }

    public static function allowed(string $url): bool
    {
        return self::vet($url) !== null;
    }

    /**
     * Guzzle options that pin the request to the vetted address and forbid redirects.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the URL is not a public http(s) address
     */
    public static function pin(string $url): array
    {
        $v = self::vet($url) ?? throw new RuntimeException('Only public http(s) addresses can be called.');
        $ip = str_contains($v['ip'], ':') ? '['.$v['ip'].']' : $v['ip'];

        return [
            'allow_redirects' => false,
            'curl' => [
                CURLOPT_RESOLVE => ["{$v['host']}:{$v['port']}:{$ip}"],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ],
        ];
    }

    /** @return array{host: string, port: int, ip: string}|null */
    public static function vet(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::publicIp($ip)) {
                return null;
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    public static function publicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $v4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $blocked = $v4
            ? ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '0.0.0.0/8', '169.254.0.0/16', '127.0.0.0/8']
            : ['::ffff:0:0/96', '64:ff9b::/96', 'fc00::/7', 'fe80::/10', '::/128', '::1/128', '2001:db8::/32', '2002::/16'];

        return ! IpUtils::checkIp($ip, $blocked);
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }
        $ips = [];
        foreach ((@dns_get_record($host, DNS_A | DNS_AAAA) ?: []) as $r) {
            if (isset($r['ip'])) {
                $ips[] = $r['ip'];
            } elseif (isset($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        if ($ips === []) {
            $ips = gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($ips));
    }

    /**
     * GET with the address pinned; the body is read only up to $maxBytes (a larger response is
     * refused without being buffered whole).
     *
     * @return array{status: int, type: string, body: string}
     */
    public static function fetch(string $url, int $maxBytes, int $timeout = 15, string $userAgent = 'MsgCRM/1.0'): array
    {
        $res = Http::timeout($timeout)->withOptions([...self::pin($url), 'stream' => true])->withUserAgent($userAgent)->get($url);
        if ((int) $res->header('Content-Length') > $maxBytes) {
            throw new RuntimeException('too_large');
        }
        $stream = $res->toPsrResponse()->getBody();
        $body = '';
        while (! $stream->eof()) {
            $body .= $stream->read(65536);
            if (strlen($body) > $maxBytes) {
                $stream->close();
                throw new RuntimeException('too_large');
            }
        }

        return ['status' => $res->status(), 'type' => strtolower(explode(';', (string) $res->header('Content-Type'))[0]), 'body' => $body];
    }

    /** @return array{ok: bool, json: mixed} */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $method = in_array(strtoupper($method), ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) ? strtoupper($method) : 'GET';

        try {
            $req = Http::timeout(8)->withOptions(self::pin($url))->withHeaders(array_slice($headers, 0, 20))->withUserAgent('MsgCRM-Flows/1.0');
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
