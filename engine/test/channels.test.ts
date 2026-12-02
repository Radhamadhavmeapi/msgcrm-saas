import type { AddressInfo } from 'node:net';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { channelSummary, inviteCode, parseReactions } from '../src/channels.js';
import { signedHeaders } from '../src/hmac.js';
import { createApi } from '../src/http.js';
import { SessionManager } from '../src/manager.js';
import { captureLogger, FakeSocket } from './helpers.js';

const SECRET = 'ch-secret';
let base = '';
let server: ReturnType<typeof createApi>;
const sockets: any[] = [];
const META = { id: '120363111111111111@newsletter', thread_metadata: { name: { text: 'Deals' }, description: { text: 'Daily deals' }, invite: 'AbCdEfGhIj1234', subscribers_count: '1520', verification: 'UNVERIFIED' }, viewer_metadata: { role: 'OWNER', mute: 'OFF' } };

beforeAll(async () => {
    const { log } = captureLogger();
    const manager = new SessionManager(
        async () => {
            const socket = new FakeSocket() as any;
            socket.calls = [];
            socket.newsletterCreate = async (name: string, description?: string) => ({ id: '120363222222222222@newsletter', name, description, invite: 'NewInvite12345', subscribers: 0, mute_state: 'OFF' });
            socket.newsletterMetadata = async (type: string, key: string) => (socket.calls.push(['meta', type, key]), key === 'missing00000' ? null : META);
            socket.newsletterUpdateName = async (jid: string, name: string) => void socket.calls.push(['name', jid, name]);
            socket.newsletterUpdateDescription = async (jid: string, d: string) => void socket.calls.push(['desc', jid, d]);
            socket.newsletterFetchMessages = async () => ({
                tag: 'iq', attrs: {}, content: [{ tag: 'message_updates', attrs: {}, content: [{ tag: 'messages', attrs: {}, content: [
                    { tag: 'message', attrs: { server_id: '101' }, content: [{ tag: 'reactions', attrs: {}, content: [{ tag: 'reaction', attrs: { code: '❤️', count: '12' } }, { tag: 'reaction', attrs: { code: '👍', count: '3' } }] }, { tag: 'views_count', attrs: { count: '400' } }] },
                    { tag: 'message', attrs: { server_id: '102' }, content: [] },
                ] }] }],
            });
            sockets.push(socket);

            return { socket, sessionId: 1, registered: true, archive: async () => undefined };
        },
        () => undefined,
        log,
        { reconnect: { baseMs: 10, maxMs: 100, maxAttempts: 1 }, qrMaxRefreshes: 3, pairingTimeoutMs: 1000 },
    );
    await manager.connect(7, 'qr', null);
    sockets[0].user = { id: '919876543210:3@s.whatsapp.net' };
    sockets[0].emit('connection.update', { connection: 'open' });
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

describe('channels api', () => {
    it('creates a channel and looks one up by invite link', async () => {
        const created = await call('POST', '/numbers/7/channels', { name: 'My shop', description: 'News' });
        expect(created.status).toBe(201);
        expect(created.json).toMatchObject({ id: '120363222222222222@newsletter', name: 'My shop', description: 'News', invite: 'NewInvite12345', role: 'OWNER' });
        expect((await call('POST', '/numbers/7/channels', { name: '' })).status).toBe(422);

        const found = await call('POST', '/numbers/7/channels/lookup', { invite: 'https://whatsapp.com/channel/AbCdEfGhIj1234' });
        expect(found.json).toEqual({ id: '120363111111111111@newsletter', name: 'Deals', description: 'Daily deals', invite: 'AbCdEfGhIj1234', subscribers: 1520, role: 'OWNER', verified: false });
        expect((await call('POST', '/numbers/7/channels/lookup', { invite: 'https://whatsapp.com/channel/missing00000' })).status).toBe(404);
        expect((await call('POST', '/numbers/7/channels/lookup', { invite: 'x' })).status).toBe(422);
    });

    it('reads, updates and posts text; refuses polls; returns reactions', async () => {
        const jid = '120363111111111111@newsletter';
        expect((await call('GET', `/numbers/7/channels/${jid}`)).json.subscribers).toBe(1520);
        await call('POST', `/numbers/7/channels/${jid}/update`, { name: 'Deals 2', description: 'New' });
        expect(sockets[0].calls.slice(-2)).toEqual([['name', jid, 'Deals 2'], ['desc', jid, 'New']]);

        const sent = await call('POST', `/numbers/7/channels/${jid}/messages`, { type: 'text', text: 'Hello followers https://shop.example' });
        expect(sent.status).toBe(202);
        expect(sockets[0].sent.at(-1)).toMatchObject({ jid, text: 'Hello followers https://shop.example' });
        expect((await call('POST', `/numbers/7/channels/${jid}/messages`, { type: 'poll', poll: { name: 'x', values: ['a', 'b'] } })).status).toBe(422);

        const r = await call('GET', `/numbers/7/channels/${jid}/reactions`);
        expect(r.json.posts).toEqual([
            { server_id: '101', reactions: [{ code: '❤️', count: 12 }, { code: '👍', count: 3 }], views: 400 },
            { server_id: '102', reactions: [], views: null },
        ]);
        expect((await call('GET', '/numbers/7/channels/evil@g.us')).status).toBe(404);
    });
});

describe('channel helpers', () => {
    it('parses invite codes and summaries', () => {
        expect(inviteCode('https://whatsapp.com/channel/0029VaAbCdEfGh12/')).toBe('0029VaAbCdEfGh12');
        expect(inviteCode('0029VaAbCdEfGh12')).toBe('0029VaAbCdEfGh12');
        expect(inviteCode('not a link!')).toBeNull();
        expect(channelSummary(null)).toBeNull();
        expect(parseReactions({})).toEqual([]);
    });
});
