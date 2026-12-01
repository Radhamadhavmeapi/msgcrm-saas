import type { AddressInfo } from 'node:net';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { signedHeaders } from '../src/hmac.js';
import { createApi } from '../src/http.js';
import { SessionManager } from '../src/manager.js';
import { captureLogger, FakeSocket } from './helpers.js';

const SECRET = 'grp-secret';
let base = '';
let server: ReturnType<typeof createApi>;
const sockets: FakeSocket[] = [];

beforeAll(async () => {
    const { log } = captureLogger();
    const manager = new SessionManager(
        async () => {
            const socket = new FakeSocket() as any;
            socket.groupFetchAllParticipating = async () => ({
                '120363000000000001@g.us': { id: '120363000000000001@g.us', subject: 'Customers', size: 3, participants: [{ id: '919876543210@s.whatsapp.net', admin: 'superadmin' }, { id: '919111111111@s.whatsapp.net' }] },
                '120363000000000002@g.us': { id: '120363000000000002@g.us', subject: 'Family', participants: [{ id: '919876543210@s.whatsapp.net' }] },
            });
            socket.groupMetadata = async (jid: string) => ({ id: jid, subject: 'Customers', participants: [{ id: '919876543210@s.whatsapp.net', admin: 'superadmin' }, { id: '1234@lid', phoneNumber: '919222222222@s.whatsapp.net' }] });
            socket.groupParticipantsUpdate = async (_j: string, ps: string[]) => ps.map((p) => ({ jid: p, status: '200' }));
            socket.groupInviteCode = async () => 'ABC123';
            sockets.push(socket);

            return { socket, sessionId: 1, registered: true, archive: async () => undefined };
        },
        () => undefined,
        log,
        { reconnect: { baseMs: 10, maxMs: 100, maxAttempts: 1 }, qrMaxRefreshes: 3, pairingTimeoutMs: 1000 },
    );
    await manager.connect(5, 'qr', null);
    sockets[0]!.user = { id: '919876543210:3@s.whatsapp.net' };
    sockets[0]!.emit('connection.update', { connection: 'open' });
    server = createApi(manager, SECRET, log, new Date(), { mediaOrigin: 'https://app.test' });
    await new Promise<void>((r) => server.listen(0, '127.0.0.1', () => r()));
    base = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
});

afterAll(() => server.close());

const call = async (method: string, path: string, body?: unknown) => {
    const raw = body ? JSON.stringify(body) : '';
    const res = await fetch(base + path, { method, body: raw || undefined, headers: { 'Content-Type': 'application/json', ...signedHeaders(SECRET, method, path, raw) } });

    return { status: res.status, json: (await res.json()) as any };
};

describe('groups api', () => {
    it('lists groups with admin flag and reads members (LID members mapped to phones)', async () => {
        const list = await call('GET', '/numbers/5/groups');
        expect(list.json.groups).toEqual([
            expect.objectContaining({ id: '120363000000000001@g.us', subject: 'Customers', is_admin: true, size: 3 }),
            expect.objectContaining({ id: '120363000000000002@g.us', is_admin: false }),
        ]);
        const one = await call('GET', '/numbers/5/groups/120363000000000001@g.us');
        expect(one.json.participants).toEqual([{ phone: '919876543210', admin: 'superadmin' }, { phone: '919222222222', admin: null }]);
    });

    it('adds participants (max 20), invite codes, sends to the group, rejects bad ids', async () => {
        const add = await call('POST', '/numbers/5/groups/120363000000000001@g.us/participants', { phones: ['919333333333', 'junk'] });
        expect(add.json.results).toEqual([{ phone: '919333333333', status: '200' }]);
        expect((await call('GET', '/numbers/5/groups/120363000000000001@g.us/invite')).json.code).toBe('ABC123');
        const sent = await call('POST', '/numbers/5/groups/120363000000000001@g.us/messages', { type: 'text', text: 'Hello group' });
        expect(sent.status).toBe(202);
        expect(sockets[0]!.sent.at(-1)).toMatchObject({ jid: '120363000000000001@g.us', text: 'Hello group' });
        expect((await call('GET', '/numbers/5/groups/evil@s.whatsapp.net')).status).toBe(404);
        expect((await call('GET', '/numbers/9/groups')).status).toBe(409);
    });
});
