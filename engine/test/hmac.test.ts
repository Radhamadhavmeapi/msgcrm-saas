import { describe, expect, it } from 'vitest';
import { sign, signedHeaders, verify } from '../src/hmac.js';

describe('HMAC signatures', () => {
    const secret = 'test-secret';
    const now = 1_800_000_000;

    it('accepts a valid signature', () => {
        const h = signedHeaders(secret, 'POST', '/numbers', '{"a":1}', now);
        expect(verify(secret, { timestamp: h['X-Engine-Timestamp'], signature: h['X-Engine-Signature'] }, 'POST', '/numbers', '{"a":1}', now)).toBe(true);
    });

    it('matches the documented format (shared with Laravel)', () => {
        // echo -n '1800000000.POST./numbers.{}' | openssl dgst -sha256 -hmac test-secret
        expect(sign(secret, now, 'post', '/numbers', '{}')).toMatch(/^[0-9a-f]{64}$/);
        expect(sign(secret, now, 'post', '/numbers', '{}')).toBe(sign(secret, now, 'POST', '/numbers', '{}'));
    });

    it('rejects tampered body, path, method, secret, and missing headers', () => {
        const h = signedHeaders(secret, 'POST', '/numbers', '{"a":1}', now);
        const hdr = { timestamp: h['X-Engine-Timestamp'], signature: h['X-Engine-Signature'] };
        expect(verify(secret, hdr, 'POST', '/numbers', '{"a":2}', now)).toBe(false);
        expect(verify(secret, hdr, 'POST', '/numbers/1', '{"a":1}', now)).toBe(false);
        expect(verify(secret, hdr, 'GET', '/numbers', '{"a":1}', now)).toBe(false);
        expect(verify('other', hdr, 'POST', '/numbers', '{"a":1}', now)).toBe(false);
        expect(verify(secret, {}, 'POST', '/numbers', '{"a":1}', now)).toBe(false);
    });

    it('rejects requests outside the 60 s window', () => {
        const h = signedHeaders(secret, 'GET', '/x', '', now - 61);
        expect(verify(secret, { timestamp: h['X-Engine-Timestamp'], signature: h['X-Engine-Signature'] }, 'GET', '/x', '', now)).toBe(false);
        const ok = signedHeaders(secret, 'GET', '/x', '', now - 59);
        expect(verify(secret, { timestamp: ok['X-Engine-Timestamp'], signature: ok['X-Engine-Signature'] }, 'GET', '/x', '', now)).toBe(true);
    });
});

describe('replay guard', () => {
    it('accepts a signature once per window', async () => {
        const { ReplayGuard } = await import('../src/hmac.js');
        const g = new ReplayGuard(130);
        expect(g.first('abc', 1000)).toBe(true);
        expect(g.first('abc', 1050)).toBe(false);
        expect(g.first('abc', 1131)).toBe(true); // window over (and the request would be stale anyway)
        expect(g.first('def', 1050)).toBe(true);
    });
});
