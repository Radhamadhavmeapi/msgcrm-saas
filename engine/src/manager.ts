import type { Logger } from 'pino';
import type { Notify } from './callbacks.js';
import { Session } from './session.js';
import type { ConnectMethod, SessionOptions, SocketFactory } from './session.js';

/** All sessions in this process, keyed by wa_numbers.id. */
export class SessionManager {
    private sessions = new Map<number, Session>();

    constructor(
        private readonly factory: SocketFactory,
        private readonly notify: Notify,
        private readonly log: Logger,
        private readonly opts: SessionOptions,
    ) {}

    get(numberId: number): Session | undefined {
        return this.sessions.get(numberId);
    }

    list(): Session[] {
        return [...this.sessions.values()];
    }

    async connect(numberId: number, method: ConnectMethod, phone: string | null): Promise<Session> {
        this.sessions.get(numberId)?.stop();
        const session = new Session(numberId, method, phone, this.factory, this.notify, this.log, this.opts);
        this.sessions.set(numberId, session);
        await session.start();

        return session;
    }

    async reconnect(numberId: number): Promise<Session> {
        return this.connect(numberId, 'qr', null);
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
