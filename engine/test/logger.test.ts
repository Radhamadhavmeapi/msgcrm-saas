import { describe, expect, it } from 'vitest';
import { maskPhone, scrub } from '../src/logger.js';
import { captureLogger } from './helpers.js';

describe('logging', () => {
    it('masks phone numbers, keeping 2 + 4 digits', () => {
        expect(maskPhone('919876544321')).toBe('91XXXXXX4321');
        expect(maskPhone('jid 919876544321@s.whatsapp.net')).toBe('jid 91XXXXXX4321@s.whatsapp.net');
        expect(maskPhone('id 42')).toBe('id 42');
    });

    it('drops message bodies and secrets, masks nested jids', () => {
        const out = scrub({ body: 'hello there', key: { remoteJid: '919876544321@s.whatsapp.net' }, nested: { text: 'x', qr: 'qrdata' } }) as any;
        expect(out.body).toBe('[redacted]');
        expect(out.nested.text).toBe('[redacted]');
        expect(out.nested.qr).toBe('[redacted]');
        expect(out.key.remoteJid).toBe('91XXXXXX4321@s.whatsapp.net');
    });

    it('applies to real log output, including the message string', () => {
        const { log, raw } = captureLogger();
        log.info({ phone: '919876544321', body: 'secret text' }, 'sent to 919876544321');
        const line = raw.join('');
        expect(line).not.toContain('9876544321');
        expect(line).not.toContain('secret text');
        expect(line).toContain('91XXXXXX4321');
    });
});
