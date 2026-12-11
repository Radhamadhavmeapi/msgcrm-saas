import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { EngineEvent } from '../src/callbacks.js';
import { SessionManager } from '../src/manager.js';
import { ReconnectGate } from '../src/reconnect-gate.js';
import type { SocketFactory } from '../src/session.js';
import { MariaDbAuthRepository } from '../src/store/mariadb.js';
import { captureLogger, FakeSocket, tick } from './helpers.js';

describe('ReconnectGate (watchdog reconnects: 1 at a time, 30 s apart, 3 per 10 min)', () => {
    it('spaces grants 30 s apart and allows at most 3 per 10 minutes', () => {
        let t = 0;
        const g = new ReconnectGate(undefined, () => t);
        expect(g.tryAcquire()).toBe(true);
        expect(g.tryAcquire()).toBe(false); // same moment: a second number must wait
        expect(g.retryInMs()).toBe(30_000);
        t = 30_000;
        expect(g.tryAcquire()).toBe(true);
        t = 60_000;
        expect(g.tryAcquire()).toBe(true);
        t = 120_000;
        expect(g.tryAcquire()).toBe(false); // 3 used in this 10-min window
        expect(g.retryInMs()).toBe(480_000);
        t = 600_000;
        expect(g.tryAcquire()).toBe(true); // the first grant left the window
    });
});

class HealthSocket extends FakeSocket {
    frames: ((f: any) => void)[] = [];
    ws = { on: (_e: string, l: (f: any) => void) => void this.frames.push(l) };
    pingFails = false;
    async query() {
        if (this.pingFails) throw new Error('timed out');

        return {};
    }
    frame(tag: string) {
        this.frames.forEach((l) => l({ tag, attrs: {} }));
    }
}

function setup(random = () => 0.5, spreadMs?: number) {
    const sockets = new Map<number, HealthSocket[]>();
    const events: { id: number; event: EngineEvent; data: any }[] = [];
    const factory: SocketFactory = async (numberId) => {
        const s = new HealthSocket();
        sockets.set(numberId, [...(sockets.get(numberId) ?? []), s]);

        return { socket: s, sessionId: numberId, registered: true, archive: async () => undefined };
    };
    const { log, raw } = captureLogger();
    const manager = new SessionManager(factory, (id, event, data) => events.push({ id, event, data }), log, {
        reconnect: { baseMs: 1000, maxMs: 60000, maxAttempts: 5, spreadMs },
        qrMaxRefreshes: 2,
        pairingTimeoutMs: 120000,
        random,
    });

    return { manager, sockets, events, raw };
}

const open = async (s: HealthSocket) => {
    s.user = { id: '919152346237:3@s.whatsapp.net' };
    s.emit('connection.update', { connection: 'open' });
    await tick();
    await tick();
};

describe('Engine-wide limits on reconnects', () => {
    beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] }));
    afterEach(() => vi.useRealTimers());

    it('5 stale sockets at once are soft-reconnected one at a time, 30 s apart, max 3 in 10 minutes', async () => {
        const { manager, sockets, events, raw } = setup();
        for (const id of [1, 2, 3, 4, 5]) {
            await manager.connect(id, 'qr', null);
            await open(sockets.get(id)![0]!);
        }
        for (const id of [1, 2, 3, 4, 5]) sockets.get(id)![0]!.pingFails = true;

        await vi.advanceTimersByTimeAsync(240_000); // all stale (no frames for 3+ min)
        const at = () => events.filter((e) => e.event === 'disconnected' && e.data.reason === 'stale_socket').map((e) => e.id);
        expect(at()).toHaveLength(2); // first one at ~210 s, the next 30 s later: never two together
        await vi.advanceTimersByTimeAsync(300_000);
        expect(at()).toHaveLength(3); // 10-min cap
        expect(raw.some((l) => l.includes('soft reconnect postponed'))).toBe(true);
        await vi.advanceTimersByTimeAsync(600_000);
        expect(at()).toHaveLength(5); // the rest after the window: postponed, never dropped
        manager.stopAll();
    });

    it('numbers dropped together by WhatsApp reconnect spread out (jitter + spreadMs), not in the same second', async () => {
        const seq = [0.1, 0.9, 0.3, 0.7, 0.5, 0.2, 0.8, 0.4];
        let i = 0;
        const { manager, sockets, events } = setup(() => seq[i++ % seq.length]!, 15000);
        for (const id of [1, 2, 3, 4]) {
            await manager.connect(id, 'qr', null);
            await open(sockets.get(id)![0]!);
        }
        for (const id of [1, 2, 3, 4]) sockets.get(id)![0]!.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: 500 } } } });
        await tick();
        const delays = events.filter((e) => e.event === 'disconnected').map((e) => e.data.retry_in_ms as number);
        expect(delays).toHaveLength(4);
        expect(Math.max(...delays) - Math.min(...delays)).toBeGreaterThan(5000);
        expect(new Set(delays).size).toBe(4);
        manager.stopAll();
    });
});

describe('Graceful shutdown: session writes finish before exit', () => {
    it('drain waits for running creds / key writes', async () => {
        let finish!: () => void;
        const db = { query: () => new Promise((r) => (finish = () => r([{}]))) };
        const repo = new MariaDbAuthRepository(db as never, null);
        const write = repo.saveCreds(1, 'blob', true);
        expect(repo.pending()).toBe(1);
        expect(await repo.drain(20)).toBe(false); // still writing
        finish();
        await write;
        expect(await repo.drain(20)).toBe(true);
        expect(repo.pending()).toBe(0);
    });
});

describe('<status> stanzas are acked (WhatsApp drops the stream 50 min later otherwise)', () => {
    it('acks each <status> stanza with Baileys sendMessageAck', async () => {
        const { ackStatusStanzas } = await import('../src/status-ack.js');
        const handlers = new Map<string, (n: unknown) => void>();
        const acked: unknown[] = [];
        const socket = { ws: { on: (e: string, fn: (n: unknown) => void) => void handlers.set(e, fn) }, sendMessageAck: async (n: unknown) => void acked.push(n) };
        ackStatusStanzas(socket, captureLogger().log, 1);
        const node = { tag: 'status', attrs: { id: 'X1', from: 's.whatsapp.net', type: 'media' } };
        handlers.get('CB:status')!(node);
        await tick();
        expect(acked).toEqual([node]);
    });
});
