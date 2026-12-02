import { EventEmitter } from 'node:events';
import { randomBytes } from 'node:crypto';
import type { Logger } from 'pino';
import type { SocketFactory, SocketLike } from './session.js';

/**
 * Dry-run mode (ENGINE_DRY_RUN=1, development only): every number gets a simulated socket that
 * "connects" at once and "sends" with realistic latency, then reports delivered/read receipts.
 * Nothing is sent to WhatsApp: Baileys is never loaded for these sockets and no network call is
 * made. Used for load tests of the whole pipeline (Laravel campaign runner -> engine -> callbacks).
 */
export type DryRunOptions = {
    latencyMs: [number, number];
    failRate: number;
    deliverMs: [number, number];
    readRate: number;
    readMs: [number, number];
};

export function dryRunOptionsFromEnv(env: NodeJS.ProcessEnv = process.env): DryRunOptions {
    const pair = (v: string | undefined, d: [number, number]): [number, number] => {
        const m = (v ?? '').match(/^(\d+)-(\d+)$/);
        return m ? [Number(m[1]), Number(m[2])] : d;
    };

    return {
        latencyMs: pair(env.ENGINE_DRY_RUN_LATENCY_MS, [40, 250]),
        failRate: Math.min(1, Math.max(0, Number(env.ENGINE_DRY_RUN_FAIL_RATE ?? 0.01))),
        deliverMs: pair(env.ENGINE_DRY_RUN_DELIVER_MS, [500, 3000]),
        readRate: Math.min(1, Math.max(0, Number(env.ENGINE_DRY_RUN_READ_RATE ?? 0.6))),
        readMs: pair(env.ENGINE_DRY_RUN_READ_MS, [3000, 15000]),
    };
}

/** Refuse dry-run unless the database is clearly a development/test one. */
export function assertDryRunAllowed(database: string): void {
    if (!/(^|_)(dev|test|testing|load)(_|$)/i.test(database)) {
        throw new Error(`ENGINE_DRY_RUN refused: database "${database}" does not look like a dev/test database`);
    }
}

const between = ([a, b]: [number, number], rnd: () => number) => a + Math.floor(rnd() * (Math.max(a, b) - a + 1));

export class DryRunSocket implements SocketLike {
    private emitter = new EventEmitter();
    private timers = new Set<NodeJS.Timeout>();
    ev = { on: (e: string, l: (a: any) => void) => void this.emitter.on(e, l) };
    user: SocketLike['user'];
    closed = false;
    sent = 0;

    constructor(
        numberId: number,
        private readonly opts: DryRunOptions,
        private readonly rnd: () => number = Math.random,
    ) {
        // Fake but stable phone per number: 9199900 + 5-digit id (never a real subscriber range we message).
        this.user = { id: `9199900${String(numberId).padStart(5, '0')}:1@s.whatsapp.net`, name: `Dry run ${numberId}` };
        this.later(() => this.emitter.emit('connection.update', { connection: 'open' }), 50);
    }

    private later(fn: () => void, ms: number) {
        const t = setTimeout(() => {
            this.timers.delete(t);
            if (!this.closed) {
                fn();
            }
        }, ms);
        this.timers.add(t);
    }

    end(): void {
        if (this.closed) {
            return;
        }
        this.closed = true;
        for (const t of this.timers) {
            clearTimeout(t);
        }
        this.timers.clear();
        // Like Baileys: a closed socket reports "connection lost" (428).
        setImmediate(() => this.emitter.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: 428 } } } }));
    }

    async logout(): Promise<void> {
        this.end();
    }

    async requestPairingCode(): Promise<string> {
        return 'DRYRUN00';
    }

    async sendMessage(jid: string): Promise<{ key: { id: string } }> {
        await new Promise((r) => setTimeout(r, between(this.opts.latencyMs, this.rnd)));
        if (this.closed) {
            throw new Error('Connection Closed');
        }
        if (this.rnd() < this.opts.failRate) {
            throw new Error('dry_run_simulated_failure');
        }
        const id = 'DRY' + randomBytes(8).toString('hex').toUpperCase();
        this.sent++;
        const key = { id, fromMe: true, remoteJid: jid };
        this.later(() => this.emitter.emit('messages.update', [{ key, update: { status: 3 } }]), between(this.opts.deliverMs, this.rnd));
        if (this.rnd() < this.opts.readRate) {
            this.later(() => this.emitter.emit('messages.update', [{ key, update: { status: 4 } }]), between(this.opts.readMs, this.rnd));
        }

        return { key: { id } };
    }

    async onWhatsApp(...jids: string[]) {
        return jids.map((jid) => ({ jid, exists: true }));
    }
}

export function dryRunFactory(log: Logger, opts: DryRunOptions): SocketFactory {
    log.warn({ opts }, 'ENGINE_DRY_RUN is on: simulated sockets, nothing is sent to WhatsApp');

    return async (numberId) => ({
        socket: new DryRunSocket(numberId, opts),
        sessionId: numberId,
        registered: true,
        archive: async () => undefined,
    });
}
