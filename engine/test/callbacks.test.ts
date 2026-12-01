import { describe, expect, it } from 'vitest';
import { CallbackClient } from '../src/callbacks.js';
import { verify } from '../src/hmac.js';
import { captureLogger } from './helpers.js';

describe('CallbackClient', () => {
    it('signs callbacks, keeps order per number and retries failures', async () => {
        const calls: { body: string; headers: Record<string, string> }[] = [];
        let fail = 1;
        const { log } = captureLogger();
        const client = new CallbackClient(
            'https://login.example/internal/engine/events',
            'cb-secret',
            log,
            async (_url, init) => {
                calls.push({ body: init.body, headers: init.headers });

                return fail-- > 0 ? { ok: false, status: 503 } : { ok: true, status: 200 };
            },
            1,
        );

        client.notify(3, 'qr', { qr: 'A' });
        client.notify(3, 'connected', { phone: '1' });
        await client.flush();

        const events = calls.map((c) => JSON.parse(c.body).event);
        expect(events).toEqual(['qr', 'qr', 'connected']);

        for (const c of calls) {
            expect(verify('cb-secret', { timestamp: c.headers['X-Engine-Timestamp'], signature: c.headers['X-Engine-Signature'] }, 'POST', '/internal/engine/events', c.body)).toBe(true);
        }
    });

    it('does not retry a 4xx rejection', async () => {
        let n = 0;
        const { log } = captureLogger();
        const client = new CallbackClient('https://x/internal/engine/events', 's', log, async () => (n++, { ok: false, status: 401 }), 1);
        client.notify(1, 'qr', {});
        await client.flush();
        expect(n).toBe(1);
    });
});
