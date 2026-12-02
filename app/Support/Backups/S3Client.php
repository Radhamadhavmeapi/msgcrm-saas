<?php

namespace App\Support\Backups;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Minimal S3-compatible client (AWS Signature V4): PUT from a file (streamed), GET to a file,
 * DELETE, LIST (v2). Works with Cloudflare R2, Backblaze B2 (S3 API) and AWS S3.
 * Payloads are sent as UNSIGNED-PAYLOAD over HTTPS so large files are never read into memory.
 */
class S3Client
{
    private Client $http;

    public function __construct(
        private readonly string $endpoint,   // https://<account>.r2.cloudflarestorage.com, https://s3.<region>.backblazeb2.com, https://s3.<region>.amazonaws.com
        private readonly string $region,     // "auto" for R2
        private readonly string $bucket,
        private readonly string $key,
        private readonly string $secret,
        ?Client $http = null,
    ) {
        // https only; plain http is accepted for a local test server (127.0.0.1) and nothing else.
        if (! preg_match('#^https://[a-z0-9.-]+(:\d+)?/?$#i', $endpoint) && ! preg_match('#^http://127\.0\.0\.1(:\d+)?/?$#', $endpoint)) {
            throw new RuntimeException('The endpoint must be an https:// URL with no path.');
        }
        $this->http = $http ?? new Client(['timeout' => 900, 'connect_timeout' => 15, 'http_errors' => false]);
    }

    /** AWS hosts use virtual-hosted URLs (bucket.s3...); R2 and B2 accept path-style. */
    private function url(string $objectKey = '', array $query = []): array
    {
        $scheme = (string) parse_url($this->endpoint, PHP_URL_SCHEME);
        $host = (string) parse_url($this->endpoint, PHP_URL_HOST);
        $port = parse_url($this->endpoint, PHP_URL_PORT);
        $virtual = str_ends_with($host, '.amazonaws.com');
        $path = '/'.($virtual ? '' : rawurlencode($this->bucket).'/').implode('/', array_map('rawurlencode', explode('/', ltrim($objectKey, '/'))));
        if ($objectKey === '') {
            $path = $virtual ? '/' : '/'.rawurlencode($this->bucket).'/';
        }
        $host = $virtual ? "{$this->bucket}.{$host}" : $host;
        ksort($query);
        $qs = implode('&', array_map(fn ($k, $v) => rawurlencode((string) $k).'='.rawurlencode((string) $v), array_keys($query), $query));

        return [$scheme.'://'.$host.($port ? ":{$port}" : '').$path.($qs !== '' ? "?{$qs}" : ''), $host.($port ? ":{$port}" : ''), $path, $qs];
    }

    /**
     * AWS Signature V4 headers. $payloadHash is UNSIGNED-PAYLOAD for our requests (HTTPS), or a
     * SHA-256 hex; $now is for tests (fixed time).
     *
     * @return array<string, string>
     */
    public function sign(string $method, string $host, string $path, string $qs, array $headers = [], string $payloadHash = 'UNSIGNED-PAYLOAD', ?string $now = null): array
    {
        $now ??= gmdate('Ymd\THis\Z');
        $date = substr($now, 0, 8);
        $headers = array_change_key_case([...$headers, 'host' => $host, 'x-amz-date' => $now, 'x-amz-content-sha256' => $payloadHash]);
        ksort($headers);
        $canonHeaders = implode('', array_map(fn ($k, $v) => $k.':'.trim((string) $v)."\n", array_keys($headers), $headers));
        $signed = implode(';', array_keys($headers));
        $canonical = implode("\n", [$method, $path, $qs, $canonHeaders, $signed, $payloadHash]);
        $scope = "{$date}/{$this->region}/s3/aws4_request";
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $now, $scope, hash('sha256', $canonical)]);
        $k = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $this->region, hash_hmac('sha256', $date, 'AWS4'.$this->secret, true), true), true), true);
        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->key}/{$scope}, SignedHeaders={$signed}, Signature=".hash_hmac('sha256', $toSign, $k);
        unset($headers['host']);

        return $headers;
    }

    private function send(string $method, string $objectKey, array $query = [], array $headers = [], mixed $body = null, ?string $sink = null): ResponseInterface
    {
        [$url, $host, $path, $qs] = $this->url($objectKey, $query);
        $opts = ['headers' => $this->sign($method, $host, $path, $qs, $headers)];
        if ($body !== null) {
            $opts['body'] = $body;
        }
        if ($sink !== null) {
            $opts['sink'] = $sink;
        }

        return $this->http->request($method, $url, $opts);
    }

    private static function check(ResponseInterface $r, string $what): void
    {
        if ($r->getStatusCode() >= 300) {
            $msg = preg_match('#<Code>([^<]+)</Code>#', (string) $r->getBody(), $m) ? $m[1] : 'HTTP '.$r->getStatusCode();
            throw new RuntimeException("{$what} failed: {$msg}");
        }
    }

    public function putFile(string $objectKey, string $file): void
    {
        $fh = fopen($file, 'rb') ?: throw new RuntimeException("Cannot read {$file}");
        try {
            $r = $this->send('PUT', $objectKey, [], ['content-length' => (string) filesize($file), 'content-type' => 'application/octet-stream'], Utils::streamFor($fh));
        } finally {
            if (is_resource($fh)) {
                fclose($fh);
            }
        }
        self::check($r, "Upload of {$objectKey}");
    }

    public function putString(string $objectKey, string $data): void
    {
        self::check($this->send('PUT', $objectKey, [], ['content-length' => (string) strlen($data), 'content-type' => 'application/octet-stream'], $data), "Upload of {$objectKey}");
    }

    public function getToFile(string $objectKey, string $file): void
    {
        $r = $this->send('GET', $objectKey, [], [], null, $file);
        if ($r->getStatusCode() >= 300) {
            @unlink($file);
        }
        self::check($r, "Download of {$objectKey}");
    }

    public function getString(string $objectKey): string
    {
        $r = $this->send('GET', $objectKey);
        self::check($r, "Download of {$objectKey}");

        return (string) $r->getBody();
    }

    public function delete(string $objectKey): void
    {
        $r = $this->send('DELETE', $objectKey);
        if ($r->getStatusCode() !== 404) {
            self::check($r, "Delete of {$objectKey}");
        }
    }

    /**
     * All objects under a prefix.
     *
     * @return list<array{key: string, size: int}>
     */
    public function list(string $prefix): array
    {
        $out = [];
        $token = null;
        do {
            $q = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => '1000'] + ($token ? ['continuation-token' => $token] : []);
            $r = $this->send('GET', '', $q);
            self::check($r, 'Listing');
            $xml = simplexml_load_string((string) $r->getBody(), options: LIBXML_NONET);
            if ($xml === false) {
                throw new RuntimeException('Listing failed: invalid response');
            }
            foreach ($xml->Contents as $c) {
                $out[] = ['key' => (string) $c->Key, 'size' => (int) $c->Size];
            }
            $token = ((string) $xml->IsTruncated) === 'true' ? (string) $xml->NextContinuationToken : null;
        } while ($token);

        return $out;
    }
}
