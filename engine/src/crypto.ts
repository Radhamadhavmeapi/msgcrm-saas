import { createCipheriv, createDecipheriv, randomBytes } from 'node:crypto';

/**
 * AES-256-GCM for auth state at rest. Format: "v1:" + base64(iv | tag | ciphertext).
 * The AAD binds a blob to its slot (session/type/id), so rows cannot be swapped between sessions.
 */
export class Cipher {
    constructor(private readonly key: Buffer) {
        if (key.length !== 32) {
            throw new Error('Cipher key must be 32 bytes');
        }
    }

    encrypt(plain: string, aad: string): string {
        const iv = randomBytes(12);
        const c = createCipheriv('aes-256-gcm', this.key, iv);
        c.setAAD(Buffer.from(aad));
        const body = Buffer.concat([c.update(plain, 'utf8'), c.final()]);

        return 'v1:' + Buffer.concat([iv, c.getAuthTag(), body]).toString('base64');
    }

    decrypt(blob: string, aad: string): string {
        if (!blob.startsWith('v1:')) {
            throw new Error('Unknown ciphertext format');
        }

        const raw = Buffer.from(blob.slice(3), 'base64');
        const d = createDecipheriv('aes-256-gcm', this.key, raw.subarray(0, 12));
        d.setAAD(Buffer.from(aad));
        d.setAuthTag(raw.subarray(12, 28));

        return Buffer.concat([d.update(raw.subarray(28)), d.final()]).toString('utf8');
    }
}
