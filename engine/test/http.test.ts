import type { AddressInfo } from 'node:net';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { signedHeaders } from '../src/hmac.js';
import { createApi } from '../src/http.js';
import { SessionManager } from '../src/manager.js';
import { captureLogger, FakeSocket } from './helpers.js';

const SECRET = 'api-secret';
let base = '';
let server: ReturnType<typeof createApi>;
const sockets: FakeSocket[] = [];

beforeAll(async () => {
    const { log } = captureLogger();
    const manager = new SessionManager(
        async () => {
            const socket = new FakeSocket();
            sockets.push(socket);

            return { socket, sessionId: 1, registered: false, archive: async () => undefined };
        },
        () => undefined,
        log,
        { reconnect: { baseMs: 10, maxMs: 100, maxAttempts: 1 }, qrMaxRefreshes: 3, pairingTimeoutMs: 1000 },
    );
    server = createApi(manager, SECRET, log);
    await new Promise<void>((r) => server.listen(0, '127.0.0.1', r));
    base = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
});

afterAll(() => server.close());

async function call(method: string, path: string, body?: unknown, secret = SECRET) {
    const raw = body === undefined ? '' : JSON.stringify(body);
    const res = await fetch(base + path, { method, body: raw || undefined, headers: { 'Content-Type': 'application/json', ...signedHeaders(secret, method, path, raw) } });

    return { status: res.status, json: await res.json() };
}

describe('internal API', () => {
    it('health is open and returns counts only', async () => {
        const res = await fetch(`${base}/health`);
        expect(res.status).toBe(200);
        expect(await res.json()).toMatchObject({ ok: true, sessions: expect.any(Number) });
    });

    it('rejects unsigned and wrongly signed requests', async () => {
        expect((await fetch(`${base}/numbers/1/status`)).status).toBe(401);
        expect((await call('GET', '/numbers/1/status', undefined, 'wrong')).status).toBe(401);
    });

    it('creates a QR session and reports status', async () => {
        const created = await call('POST', '/numbers', { number_id: 5, method: 'qr' });
        expect(created.status).toBe(202);
        expect(created.json).toMatchObject({ number_id: 5, status: 'connecting' });
        expect((await call('GET', '/numbers/5/status')).json.status).toBe('connecting');
    });

    it('validates pairing phone and message input', async () => {
        expect((await call('POST', '/numbers', { number_id: 6, method: 'pairing_code' })).status).toBe(422);
        expect((await call('POST', '/numbers', { method: 'qr' })).status).toBe(422);
        expect((await call('POST', '/numbers/5/messages', { to: '12', text: 'hi' })).status).toBe(422);
        expect((await call('POST', '/numbers/999/messages', { to: '919876543210', text: 'hi' })).status).toBe(409);
    });

    it('refuses to send when the number is not connected', async () => {
        expect((await call('POST', '/numbers/5/messages', { to: '919876543210', text: 'hi' })).status).toBe(409);
    });

    it('unknown routes are 404 after auth', async () => {
        expect((await call('GET', '/nope')).status).toBe(404);
    });
});

describe('replay protection', () => {
    it('refuses the same signed POST twice but allows repeated GETs', async () => {
        const path = '/numbers/999/disconnect';
        const headers = { 'Content-Type': 'application/json', ...signedHeaders(SECRET, 'POST', path, '') };
        const first = await fetch(base + path, { method: 'POST', headers });
        const again = await fetch(base + path, { method: 'POST', headers });
        expect(first.status).not.toBe(401);
        expect(again.status).toBe(401);
        expect(await again.json()).toEqual({ error: 'replayed_request' });

        const g = { ...signedHeaders(SECRET, 'GET', '/numbers/999/status', '') };
        expect((await fetch(base + '/numbers/999/status', { headers: g })).status).toBe(200);
        expect((await fetch(base + '/numbers/999/status', { headers: g })).status).toBe(200);
    });
});


describe('contact identity lookups', () => {
    it('needs a connected number', async () => {
        expect((await call('POST', '/numbers/77/contact-info', { phone: '919876543210' })).status).toBe(409);
    });

    it('spaces lookups for one number at least the gap apart, other numbers run freely', async () => {
        const { throttled } = await import('../src/http.js');
        const at: number[] = [];
        const t0 = Date.now();
        await Promise.all([throttled(901, async () => at.push(Date.now() - t0), 80), throttled(901, async () => at.push(Date.now() - t0), 80), throttled(902, async () => at.push(Date.now() - t0), 80)]);
        const [a, c, b] = at;
        expect(c).toBeLessThan(60); // number 902 did not wait
        expect(b - a).toBeGreaterThanOrEqual(75);
        await expect(throttled(903, async () => { throw new Error('x'); }, 10)).rejects.toThrow('x');
        expect(await throttled(903, async () => 'ok', 10)).toBe('ok');
    });
});
