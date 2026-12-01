import { randomBytes } from 'node:crypto';
import { describe, expect, it } from 'vitest';
import { Cipher } from '../src/crypto.js';

describe('Cipher', () => {
    const c = new Cipher(randomBytes(32));

    it('round-trips and never stores plaintext', () => {
        const blob = c.encrypt('{"secret":"value"}', '1:creds:creds');
        expect(blob.startsWith('v1:')).toBe(true);
        expect(blob).not.toContain('secret');
        expect(c.decrypt(blob, '1:creds:creds')).toBe('{"secret":"value"}');
    });

    it('rejects tampering and blobs moved to another slot', () => {
        const blob = c.encrypt('data', '1:pre-key:5');
        const raw = Buffer.from(blob.slice(3), 'base64');
        raw[raw.length - 1] ^= 1;
        expect(() => c.decrypt('v1:' + raw.toString('base64'), '1:pre-key:5')).toThrow();
        expect(() => c.decrypt(blob, '2:pre-key:5')).toThrow();
    });

    it('rejects a wrong key and short keys', () => {
        const blob = c.encrypt('data', 'x');
        expect(() => new Cipher(randomBytes(32)).decrypt(blob, 'x')).toThrow();
        expect(() => new Cipher(randomBytes(16))).toThrow();
    });
});
