import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { EngineEvent } from '../src/callbacks.js';
import { SessionManager } from '../src/manager.js';
import type { SocketFactory } from '../src/session.js';
import { captureLogger, FakeSocket, tick } from './helpers.js';

/** A fake socket with Baileys' raw ws frames and a ping (query) that can be made to fail. */
class HealthSocket extends FakeSocket {
    frames = { listeners: [] as ((f: any) => void)[] };
    ws = { on: (_e: string, l: (f: any) => void) => void this.frames.listeners.push(l) };
    pingFails = false;
    pings = 0;
    async query() {
        this.pings++;
        if (this.pingFails) {
            throw new Error('timed out');
        }

        return {};
    }
    frame(tag: string, attrs: Record<string, string> = {}) {
        this.frames.listeners.forEach((l) => l({ tag, attrs }));
    }
}

function setup() {
    const sockets: HealthSocket[] = [];
    const repaired: string[] = [];
    const archived: string[] = [];
    const device = { linked: true as boolean | null };
    const events: { id: number; event: EngineEvent; data: any }[] = [];
    const factory: SocketFactory = async () => {
        const socket = new HealthSocket();
        sockets.push(socket);

        return { socket, sessionId: 1, registered: true, archive: async (r) => void archived.push(r), repair: async (jid) => void repaired.push(jid), linked: async () => device.linked };
    };
    const { log } = captureLogger();
    const manager = new SessionManager(factory, (id, event, data) => events.push({ id, event, data }), log, {
        reconnect: { baseMs: 1000, maxMs: 60000, maxAttempts: 3 },
        qrMaxRefreshes: 2,
        pairingTimeoutMs: 120000,
        random: () => 0.5,
    });

    return { manager, sockets, events, repaired, archived, device };
}

async function open(s: HealthSocket) {
    s.user = { id: '919152346237:3@s.whatsapp.net' };
    s.emit('connection.update', { connection: 'open' });
    await tick();
    await tick();
}

describe('Socket health (real "connected")', () => {
    beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] }));
    afterEach(() => vi.useRealTimers());

    it('silent socket whose ping fails is soft-reconnected (same login, shown as reconnecting); a live one is left alone', async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(3, 'qr', null);
        await open(sockets[0]!);
        expect(session.status).toBe('connected');
        expect(sockets[0]!.pings).toBe(1); // connected only after a ping answered

        // Frames keep arriving: healthy, nothing happens.
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame('iq');
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(1);

        // Silent for 3+ minutes and the ping fails -> soft reconnect.
        sockets[0]!.pingFails = true;
        await vi.advanceTimersByTimeAsync(240000);

        expect(sockets).toHaveLength(2);
        expect(sockets[0]!.ended).toBe(1);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(events.find((e) => e.event === 'disconnected')).toMatchObject({ data: { will_retry: true, reason: 'stale_socket' } });
        expect(events.find((e) => e.event === 'disconnected')!.data.down_since).toBeTruthy();
        expect(session.status).toBe('connecting');

        await open(sockets[1]!);
        expect(session.status).toBe('connected');
    });

    it('a chat message stuck in Baileys for 3 minutes triggers a soft reconnect; delivered ones and statuses do not', async () => {
        const { manager, sockets, events } = setup();
        await manager.connect(5, 'qr', null);
        await open(sockets[0]!);

        sockets[0]!.frame('message', { from: '919111111111@s.whatsapp.net' });
        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [] });
        sockets[0]!.frame('message', { from: 'status@broadcast' });
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame('iq');
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(1);

        sockets[0]!.frame('message', { from: '919111111111@s.whatsapp.net' });
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame('iq');
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(2);
        expect(events.find((e) => e.event === 'disconnected')).toMatchObject({ data: { reason: 'stalled' } });
    });

    it('a socket that never answers its first ping is not reported connected', async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(7, 'qr', null);
        sockets[0]!.pingFails = true;
        await open(sockets[0]!);

        expect(session.status).toBe('connecting');
        expect(events.some((e) => e.event === 'connected')).toBe(false);
        await vi.advanceTimersByTimeAsync(5000);
        expect(sockets).toHaveLength(2);
    });

    it('repeated decrypt failures from one contact reset only that contact session (no logout)', async () => {
        const { manager, sockets, repaired } = setup();
        await manager.connect(3, 'qr', null);
        await open(sockets[0]!);
        const stub = (jid: string, err: string) => ({ key: { remoteJid: jid, id: 'X', fromMe: false }, messageStubType: 2, messageStubParameters: [err] });

        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [stub('919111111111@s.whatsapp.net', 'Bad MAC')] });
        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [stub('120363000000000000@g.us', 'No session found to decrypt message')] });
        expect(repaired).toEqual([]);
        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [stub('919111111111@s.whatsapp.net', 'Bad MAC')] });
        await tick();

        expect(repaired).toEqual(['919111111111@s.whatsapp.net']);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(sockets).toHaveLength(1);
    });

    it('a linked device WhatsApp dropped (logs in, answers pings, receives nothing) is never shown connected: one soft reconnect, then re-link needed', async () => {
        const { manager, sockets, events, archived, device } = setup();
        const session = await manager.connect(3, 'qr', null);
        device.linked = false;
        await open(sockets[0]!);

        expect(events.some((e) => e.event === 'connected')).toBe(false);
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { will_retry: true, reason: 'not_receiving' } });
        await vi.advanceTimersByTimeAsync(5000);
        expect(sockets).toHaveLength(2);

        await open(sockets[1]!);
        expect(session.status).toBe('logged_out');
        expect(events.at(-1)).toMatchObject({ event: 'logged_out', data: { reason: 'relink_needed' } });
        expect(archived).toEqual(['device_unlinked']);
        expect(sockets[1]!.loggedOut).toBe(0); // never a logout call: the login is just not used any more
        await vi.advanceTimersByTimeAsync(600000);
        expect(sockets).toHaveLength(2);
    });

    it('a number silent for 15 min while another receives is probed: listed + answering = left alone; dropped from the list = not receiving', async () => {
        const { manager, sockets, events, device } = setup();
        await manager.connect(3, 'qr', null);
        await open(sockets[0]!);
        await manager.connect(5, 'qr', null);
        await open(sockets[1]!);
        const minute = async () => {
            sockets[0]!.frame('iq');
            sockets[1]!.frame('iq');
            sockets[1]!.frame('receipt'); // #5 keeps receiving
            await vi.advanceTimersByTimeAsync(60000);
        };

        for (let i = 0; i < 17; i++) await minute();
        expect(events.some((e) => e.event === 'disconnected')).toBe(false); // probed: still listed and answering

        device.linked = false;
        for (let i = 0; i < 17; i++) await minute();
        expect(events.find((e) => e.event === 'disconnected')).toMatchObject({ id: 3, data: { reason: 'not_receiving' } });
        expect(events.some((e) => e.id === 5 && e.event === 'disconnected')).toBe(false);
    });
});
