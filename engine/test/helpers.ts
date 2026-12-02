import { EventEmitter } from 'node:events';
import { Writable } from 'node:stream';
import { createLogger } from '../src/logger.js';
import type { SocketLike } from '../src/session.js';
import type { AuthRepository } from '../src/store/types.js';

/** Captures log lines as parsed JSON. */
export function captureLogger(level = 'debug') {
    const lines: any[] = [];
    const raw: string[] = [];
    const dest = new Writable({
        write(chunk, _enc, cb) {
            raw.push(chunk.toString());
            lines.push(JSON.parse(chunk.toString()));
            cb();
        },
    });

    return { log: createLogger(level, dest as never), lines, raw };
}

/** Fake Baileys socket: tests drive it by emitting events. */
export class FakeSocket implements SocketLike {
    emitter = new EventEmitter();
    ev = { on: (e: string, l: (a: any) => void) => void this.emitter.on(e, l) };
    user: SocketLike['user'] = undefined;
    ended = 0;
    loggedOut = 0;
    sent: { jid: string; text: string; content?: Record<string, unknown> }[] = [];
    pairingRequests: string[] = [];
    relayed: { jid: string; message: Record<string, unknown>; id: string }[] = [];
    relayFails = false;

    async relayMessage(jid: string, message: Record<string, unknown>, options: { messageId: string }) {
        if (this.relayFails) {
            throw new Error('not-acceptable');
        }
        this.relayed.push({ jid, message, id: options.messageId });
    }

    emit(event: string, arg: unknown) {
        this.emitter.emit(event, arg);
    }

    end() {
        this.ended++;
    }

    async logout() {
        this.loggedOut++;
    }

    async requestPairingCode(phone: string) {
        this.pairingRequests.push(phone);

        return 'ABCD1234';
    }

    async sendMessage(jid: string, content: Record<string, unknown>) {
        this.sent.push({ jid, text: String(content.text ?? ''), content });

        return { key: { id: 'WAMID1' } };
    }
}

export class MemoryRepo implements AuthRepository {
    sessions = new Map<number, { numberId: number; creds: string | null; registered: boolean; archived: string | null }>();
    keys = new Map<string, string>();
    private nextId = 1;

    async activeSession(numberId: number) {
        for (const [id, s] of this.sessions) {
            if (s.numberId === numberId && !s.archived) {
                return { id, creds: s.creds };
            }
        }

        return null;
    }

    async createSession(numberId: number) {
        const id = this.nextId++;
        this.sessions.set(id, { numberId, creds: null, registered: false, archived: null });

        return id;
    }

    async saveCreds(sessionId: number, creds: string, registered: boolean) {
        Object.assign(this.sessions.get(sessionId)!, { creds, registered });
    }

    async getKeys(sessionId: number, type: string, ids: string[]) {
        const out: Record<string, string> = {};
        ids.forEach((id) => {
            const v = this.keys.get(`${sessionId}:${type}:${id}`);

            if (v) {
                out[id] = v;
            }
        });

        return out;
    }

    async setKeys(sessionId: number, entries: { type: string; id: string; value: string | null }[]) {
        for (const e of entries) {
            const k = `${sessionId}:${e.type}:${e.id}`;
            e.value === null ? this.keys.delete(k) : this.keys.set(k, e.value);
        }
    }

    async archive(sessionId: number, reason: string) {
        this.sessions.get(sessionId)!.archived = reason;
    }

    async restorable() {
        return [...this.sessions.entries()].filter(([, s]) => s.registered && !s.archived).map(([id, s]) => ({ numberId: s.numberId, sessionId: id }));
    }
}

export const tick = () => new Promise((r) => setImmediate(r));
