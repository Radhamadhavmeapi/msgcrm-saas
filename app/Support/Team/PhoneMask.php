<?php

namespace App\Support\Team;

use App\Models\WaNumber;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "+91 98XXX XX215" for agents when the workspace hides customer numbers. Keeps the country code, the
 * first two and the last three digits. Responses are masked by key (phone, remote_phone, ...), see MaskPhones.
 */
class PhoneMask
{
    /** JSON keys whose values are customer phone numbers. */
    public const KEYS = ['phone', 'remote_phone', 'contact_phone', 'from_phone', 'to_phone', 'customer_phone', 'phones', 'wa_id', 'jid', 'phone_pretty', 'by_phone', 'whatsapp', 'mobile'];

    public static function mask(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value);
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return $value;
        }
        $cc = '';
        $national = $digits;
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            [$cc, $national] = ['91', substr($digits, 2)];
        } elseif (strlen($digits) > 10) {
            $cc = substr($digits, 0, strlen($digits) - 10);
            $national = substr($digits, -10);
        }
        $n = strlen($national);
        $masked = substr($national, 0, 2).str_repeat('X', max(0, $n - 5)).substr($national, -3);
        $pretty = trim(chunk_split($masked, 5, ' '));

        return ($cc !== '' ? '+'.$cc.' ' : '').$pretty;
    }

    /**
     * Mask phone values in a decoded JSON payload. Numbers of the workspace's own WhatsApp lines stay visible.
     *
     * @param  array<string, true>  $own  digits of the workspace's own numbers
     */
    public static function walk(mixed $data, array $own, bool $phoneKey = false): mixed
    {
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                $data[$k] = self::walk($v, $own, $phoneKey || (is_string($k) && in_array(strtolower($k), self::KEYS, true)));
            }

            return $data;
        }
        if ($phoneKey && (is_string($data) || is_int($data))) {
            $s = (string) $data;
            $digits = preg_replace('/@.*$/', '', preg_replace('/[^\d@]/', '', $s));
            if (isset($own[$digits])) {
                return $data;
            }

            return preg_match('/^[\s+()\-\d@.a-z]{8,40}$/i', $s) && preg_match('/\d{8,}/', preg_replace('/\D/', '', $s)) ? self::mask($s) : $data;
        }

        return $data;
    }

    /** Mask an Inertia page (JSON or the first HTML load) or a JSON response in place. */
    public static function response(Response $response, int $workspaceId): Response
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return $response;
        }
        $type = (string) $response->headers->get('Content-Type');
        $body = $response->getContent();
        if (! is_string($body) || $body === '') {
            return $response;
        }
        $own = self::ownNumbers($workspaceId);
        if (str_contains($type, 'json')) {
            $data = json_decode($body, true);
            if (is_array($data)) {
                $response->setContent(json_encode(self::walk($data, $own), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        } elseif (str_contains($type, 'html') && str_contains($body, 'data-page=')) {
            $body = preg_replace_callback('#(<script data-page="[^"]*" type="application/json">)(.*?)(</script>)#s', function ($m) use ($own) {
                $data = json_decode($m[2], true);

                return is_array($data) ? $m[1].json_encode(self::walk($data, $own), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).$m[3] : $m[0];
            }, $body, 1);
            $original = $response instanceof \Illuminate\Http\Response ? $response->original : null;
            $response->setContent($body);
            if ($original !== null) {
                $response->original = $original; // keep the view (tests read the page from it); the sent body is masked
            }
        }

        return $response;
    }

    /** @return array<string, true> */
    public static function ownNumbers(int $workspaceId): array
    {
        return WaNumber::withoutGlobalScopes()->withTrashed()->where('workspace_id', $workspaceId)->whereNotNull('phone')->pluck('phone')
            ->mapWithKeys(fn ($p) => [preg_replace('/\D+/', '', (string) $p) => true])->all();
    }
}
