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
const events: { event: string; data: any }[] = [];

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
        (_id: number, event: string, data: any) => void events.push({ event, data }),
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
        expect(one.json.participants).toEqual([
            { phone: '919876543210', jid: '919876543210@s.whatsapp.net', admin: 'superadmin' },
            { phone: '919222222222', jid: '1234@lid', admin: null },
        ]);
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

describe('group admin, moderation and events', () => {
    it('promotes, demotes and removes members, changes settings, deletes a message, sends mentions', async () => {
        const sock = sockets[0] as any;
        const calls: unknown[] = [];
        sock.groupParticipantsUpdate = async (_j: string, ps: string[], action: string) => (calls.push([action, ps]), ps.map((p) => ({ jid: p, status: '200' })));
        sock.groupSettingUpdate = async (_j: string, setting: string) => void calls.push(['setting', setting]);
        const g = '/numbers/5/groups/120363000000000001@g.us';

        await call('POST', `${g}/participants`, { phones: ['919333333333'], action: 'promote' });
        await call('POST', `${g}/participants`, { jids: ['1234@lid', 'evil@x'], action: 'remove' });
        await call('POST', `${g}/participants`, { phones: ['919333333333'], action: 'bogus' }); // falls back to add
        await call('POST', `${g}/settings`, { announce: true, locked: false });
        expect(calls).toEqual([
            ['promote', ['919333333333@s.whatsapp.net']],
            ['remove', ['1234@lid']],
            ['add', ['919333333333@s.whatsapp.net']],
            ['setting', 'announcement'],
            ['setting', 'unlocked'],
        ]);

        expect((await call('POST', `${g}/delete`, { id: 'MSG1', participant_jid: '1234@lid' })).status).toBe(200);
        expect(sock.sent.at(-1)).toMatchObject({ jid: '120363000000000001@g.us', content: { delete: { remoteJid: '120363000000000001@g.us', fromMe: false, id: 'MSG1', participant: '1234@lid' } } });
        expect((await call('POST', `${g}/delete`, { id: 'MSG1' })).status).toBe(422);

        await call('POST', `${g}/messages`, { type: 'text', text: 'Welcome @919333333333!', mentions: ['919333333333@s.whatsapp.net', 'nope'] });
        expect(sock.sent.at(-1)).toMatchObject({ text: 'Welcome @919333333333!', content: { mentions: ['919333333333@s.whatsapp.net'] } });
    });

    it('forwards messages of watched groups only, and every participant change', async () => {
        const sock = sockets[0] as any;
        events.length = 0;
        const groupMsg = (jid: string) => ({ type: 'notify', messages: [{ key: { remoteJid: jid, id: 'G1', participant: '1234@lid', participantAlt: '919222222222@s.whatsapp.net' }, pushName: 'Ravi', message: { conversation: 'buy now https://spam.example' } }] });

        sock.emit('messages.upsert', groupMsg('120363000000000001@g.us'));
        expect(events.filter((e) => e.event === 'group.message')).toHaveLength(0); // not watched yet

        expect((await call('PUT', '/numbers/5/groups/watch', { jids: ['120363000000000001@g.us', 'bad'] })).json.watching).toBe(1);
        sock.emit('messages.upsert', groupMsg('120363000000000001@g.us'));
        sock.emit('messages.upsert', groupMsg('120363000000000002@g.us'));
        const fwd = events.filter((e) => e.event === 'group.message');
        expect(fwd).toHaveLength(1);
        expect(fwd[0]!.data).toMatchObject({ group_jid: '120363000000000001@g.us', wa_message_id: 'G1', from: '919222222222', participant_jid: '1234@lid', body: 'buy now https://spam.example' });
        expect(events.some((e) => e.event === 'message.incoming')).toBe(false); // never reaches the inbox

        sock.emit('group-participants.update', { id: '120363000000000002@g.us', action: 'add', author: '919876543210@s.whatsapp.net', participants: ['919555555555@s.whatsapp.net', { id: '777@lid', phoneNumber: '919666666666@s.whatsapp.net' }] });
        sock.emit('group-participants.update', { id: '120363000000000002@g.us', action: 'whatever', participants: [] });
        const joins = events.filter((e) => e.event === 'group.participants');
        expect(joins).toHaveLength(1);
        expect(joins[0]!.data).toMatchObject({ group_jid: '120363000000000002@g.us', action: 'add', by: '919876543210', includes_me: false, members: [{ phone: '919555555555', jid: '919555555555@s.whatsapp.net' }, { phone: '919666666666', jid: '777@lid' }] });
    });
});

describe('profile, status and block list', () => {
    it('updates the profile, posts a status to listed contacts, manages the block list', async () => {
        const sock = sockets[0] as any;
        const calls: unknown[] = [];
        sock.updateProfileName = async (n: string) => void calls.push(['name', n]);
        sock.updateProfileStatus = async (a: string) => void calls.push(['about', a]);
        sock.fetchBlocklist = async () => ['919444444444@s.whatsapp.net'];
        sock.updateBlockStatus = async (j: string, a: string) => void calls.push([a, j]);

        expect((await call('POST', '/numbers/5/profile', { name: 'Patel Sweets', about: 'Open 9-9' })).status).toBe(200);
        expect(calls).toEqual([['name', 'Patel Sweets'], ['about', 'Open 9-9']]);

        const st = await call('POST', '/numbers/5/status-post', { type: 'text', text: 'Diwali sale!', recipients: ['919111111111', 'bad'], background: '#ff0000' });
        expect(st.status).toBe(202);
        expect(sockets[0]!.sent.at(-1)).toMatchObject({ jid: 'status@broadcast', text: 'Diwali sale!' });

        expect((await call('GET', '/numbers/5/blocklist')).json.phones).toEqual(['919444444444']);
        await call('POST', '/numbers/5/block', { phone: '+91 95555 55555', action: 'block' });
        expect(calls.at(-1)).toEqual(['block', '919555555555@s.whatsapp.net']);
        expect((await call('POST', '/numbers/5/status-post', { type: 'text', text: 'x', recipients: [] })).status).toBe(422);
    });
});
