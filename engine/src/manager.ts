import type { Logger } from 'pino';
import type { Notify } from './callbacks.js';
import { ReconnectGate } from './reconnect-gate.js';
import { Session } from './session.js';
import type { ConnectMethod, SessionOptions, SocketFactory } from './session.js';

/** Per-connection limits sent by Laravel (Admin -> Settings -> WhatsApp). */
export type SessionOverrides = { qrMaxRefreshes?: number; maxAttempts?: number; browserName?: string };

export function parseOverrides(json: Record<string, unknown>): SessionOverrides {
    const n = (v: unknown, max: number) => (Number.isInteger(v) && (v as number) >= 1 && (v as number) <= max ? (v as number) : undefined);

    // Name shown under "Linked devices" on the phone (white-label partners' brand); letters, digits, spaces, . & ' - only.
    const name = typeof json.browser_name === 'string' ? json.browser_name.replace(/[^\p{L}\p{N} .&'-]/gu, '').trim().slice(0, 40) : '';

    return { qrMaxRefreshes: n(json.qr_max_refreshes, 60), maxAttempts: n(json.max_attempts, 100), browserName: name || undefined };
}

/** All sessions in this process, keyed by wa_numbers.id. */
export class SessionManager {
    private sessions = new Map<number, Session>();
    /** Shared by all numbers: the watchdog reconnects one number at a time (see ReconnectGate). */
    private readonly gate: ReconnectGate;

    constructor(
        private readonly factory: SocketFactory,
        private readonly notify: Notify,
        private readonly log: Logger,
        private readonly opts: SessionOptions,
    ) {
        this.gate = opts.softGate ?? new ReconnectGate();
    }

    get(numberId: number): Session | undefined {
        return this.sessions.get(numberId);
    }

    list(): Session[] {
        return [...this.sessions.values()];
    }

    async connect(numberId: number, method: ConnectMethod, phone: string | null, overrides: SessionOverrides = {}): Promise<Session> {
        this.sessions.get(numberId)?.stop();
        const opts: SessionOptions = {
            ...this.opts,
            qrMaxRefreshes: overrides.qrMaxRefreshes ?? this.opts.qrMaxRefreshes,
            reconnect: { ...this.opts.reconnect, maxAttempts: overrides.maxAttempts ?? this.opts.reconnect.maxAttempts },
            browserName: overrides.browserName ?? this.opts.browserName,
            softGate: this.gate,
            othersActive: (id, windowMs) => this.list().some((s) => s.numberId !== id && s.status === 'connected' && s.lastInboundAt !== null && Date.now() - s.lastInboundAt < windowMs),
        };
        const session = new Session(numberId, method, phone, this.factory, this.notify, this.log, opts);
        this.sessions.set(numberId, session);
        await session.start();

        return session;
    }

    async reconnect(numberId: number, overrides: SessionOverrides = {}): Promise<Session> {
        return this.connect(numberId, 'qr', null, overrides);
    }

    async logout(numberId: number): Promise<void> {
        const session = this.sessions.get(numberId) ?? new Session(numberId, 'qr', null, this.factory, this.notify, this.log, this.opts);

        if (!this.sessions.has(numberId)) {
            // Not running in this process: open it just long enough to unlink and archive.
            // WhatsApp only accepts the unlink on an open connection.
            await session.start().catch(() => undefined);
            await session.waitUntilConnected(15000);
        }

        await session.logout();
        this.sessions.delete(numberId);
    }

    /**
     * Admin "force disconnect": close the socket and stop retrying, but keep the session (not a
     * logout; it is restored on the next engine start or a reconnect).
     */
    disconnect(numberId: number): boolean {
        const s = this.sessions.get(numberId);

        if (!s) {
            return false;
        }

        s.forceDisconnect();

        return true;
    }

    /** Bring back linked sessions after a restart, a few at a time. */
    async restore(items: { numberId: number }[], batchSize: number, delayMs: number): Promise<void> {
        for (let i = 0; i < items.length; i += batchSize) {
            const batch = items.slice(i, i + batchSize);
            this.log.info({ batch: i / batchSize + 1, size: batch.length, total: items.length }, 'restoring sessions');
            await Promise.all(batch.map((it) => this.connect(it.numberId, 'qr', null).catch((err) => this.log.error({ numberId: it.numberId, err }, 'restore failed'))));

            if (i + batchSize < items.length) {
                await new Promise((r) => setTimeout(r, delayMs));
            }
        }
    }

    stopAll(): void {
        for (const s of this.sessions.values()) {
            s.stop();
        }
    }
}
