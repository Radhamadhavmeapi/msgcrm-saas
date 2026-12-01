import { createHmac, timingSafeEqual } from 'node:crypto';

/**
 * Request signing shared with Laravel (App\Support\Engine\Signature):
 *   signature = hex(HMAC-SHA256(secret, "{timestamp}.{METHOD}.{path}.{body}"))
 * Headers: X-Engine-Timestamp (unix seconds), X-Engine-Signature. Requests older or newer
 * than 60 s are rejected.
 */
export const MAX_SKEW_SECONDS = 60;

export function sign(secret: string, timestamp: number, method: string, path: string, body: string): string {
    return createHmac('sha256', secret).update(`${timestamp}.${method.toUpperCase()}.${path}.${body}`).digest('hex');
}

export function signedHeaders(secret: string, method: string, path: string, body: string, now = Math.floor(Date.now() / 1000)): Record<string, string> {
    return {
        'X-Engine-Timestamp': String(now),
        'X-Engine-Signature': sign(secret, now, method, path, body),
    };
}

export function verify(
    secret: string,
    headers: { timestamp?: string; signature?: string },
    method: string,
    path: string,
    body: string,
    now = Math.floor(Date.now() / 1000),
): boolean {
    const ts = Number(headers.timestamp);

    if (!headers.signature || !Number.isInteger(ts) || Math.abs(now - ts) > MAX_SKEW_SECONDS) {
        return false;
    }

    const expected = Buffer.from(sign(secret, ts, method, path, body), 'hex');
    const given = Buffer.from(headers.signature, 'hex');

    return given.length === expected.length && timingSafeEqual(given, expected);
}
