import type { Redis } from 'ioredis';
import type { Pool, ResultSetHeader, RowDataPacket } from 'mysql2/promise';
import type { AuthRepository } from './types.js';

const KEY_TTL_SECONDS = 24 * 3600;

/**
 * MariaDB-backed auth state (tables wa_sessions / wa_session_keys, created by Laravel migrations)
 * with a Redis read-through cache. Redis only ever holds the encrypted blobs.
 */
export class MariaDbAuthRepository implements AuthRepository {
    /** Writes still running (creds / keys): shutdown waits for them so no session is left half-saved. */
    private readonly inflight = new Set<Promise<unknown>>();

    private track<T>(p: Promise<T>): Promise<T> {
        this.inflight.add(p);
        const done = () => this.inflight.delete(p);
        p.then(done, done);

        return p;
    }

    /** Wait for running writes (up to timeoutMs); true = all finished. */
    async drain(timeoutMs: number): Promise<boolean> {
        const deadline = Date.now() + timeoutMs;
        while (this.inflight.size > 0 && Date.now() < deadline) {
            await Promise.race([Promise.allSettled([...this.inflight]), new Promise((r) => setTimeout(r, Math.max(0, deadline - Date.now())))]);
        }

        return this.inflight.size === 0;
    }

    pending(): number {
        return this.inflight.size;
    }

    constructor(
        private readonly db: Pool,
        private readonly redis: Redis | null,
    ) {}

    async activeSession(numberId: number) {
        const [rows] = await this.db.query<RowDataPacket[]>(
            'SELECT id, creds FROM wa_sessions WHERE wa_number_id = ? AND archived_at IS NULL ORDER BY id DESC LIMIT 1',
            [numberId],
        );

        return rows[0] ? { id: Number(rows[0].id), creds: (rows[0].creds as string | null) ?? null } : null;
    }

    async createSession(numberId: number) {
        const [res] = await this.db.query<ResultSetHeader>(
            'INSERT INTO wa_sessions (wa_number_id, registered, created_at, updated_at) VALUES (?, 0, NOW(), NOW())',
            [numberId],
        );

        return res.insertId;
    }

    saveCreds(sessionId: number, creds: string, registered: boolean): Promise<void> {
        return this.track(this.writeCreds(sessionId, creds, registered));
    }

    private async writeCreds(sessionId: number, creds: string, registered: boolean) {
        await this.db.query('UPDATE wa_sessions SET creds = ?, registered = ?, updated_at = NOW() WHERE id = ?', [creds, registered ? 1 : 0, sessionId]);
    }

    private cacheKey(sessionId: number, type: string, id: string) {
        return `k:${sessionId}:${type}:${id}`;
    }

    async getKeys(sessionId: number, type: string, ids: string[]) {
        const out: Record<string, string> = {};

        if (ids.length === 0) {
            return out;
        }

        let missing = ids;

        if (this.redis) {
            const cached = await this.redis.mget(...ids.map((id) => this.cacheKey(sessionId, type, id)));
            missing = [];
            ids.forEach((id, i) => (cached[i] ? (out[id] = cached[i] as string) : missing.push(id)));
        }

        if (missing.length > 0) {
            const [rows] = await this.db.query<RowDataPacket[]>(
                'SELECT key_id, value FROM wa_session_keys WHERE wa_session_id = ? AND type = ? AND key_id IN (?)',
                [sessionId, type, missing],
            );

            const pipe = this.redis?.pipeline();

            for (const r of rows) {
                out[r.key_id as string] = r.value as string;
                pipe?.set(this.cacheKey(sessionId, type, r.key_id as string), r.value as string, 'EX', KEY_TTL_SECONDS);
            }

            await pipe?.exec();
        }

        return out;
    }

    setKeys(sessionId: number, entries: { type: string; id: string; value: string | null }[]): Promise<void> {
        return this.track(this.writeKeys(sessionId, entries));
    }

    private async writeKeys(sessionId: number, entries: { type: string; id: string; value: string | null }[]) {
        const upserts = entries.filter((e) => e.value !== null);
        const deletes = entries.filter((e) => e.value === null);
        const conn = await this.db.getConnection();

        try {
            await conn.beginTransaction();

            if (upserts.length > 0) {
                await conn.query(
                    'INSERT INTO wa_session_keys (wa_session_id, type, key_id, value, updated_at) VALUES ? ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
                    [upserts.map((e) => [sessionId, e.type, e.id, e.value, new Date()])],
                );
            }

            for (const e of deletes) {
                await conn.query('DELETE FROM wa_session_keys WHERE wa_session_id = ? AND type = ? AND key_id = ?', [sessionId, e.type, e.id]);
            }

            await conn.commit();
        } catch (err) {
            await conn.rollback();
            throw err;
        } finally {
            conn.release();
        }

        if (this.redis) {
            const pipe = this.redis.pipeline();
            upserts.forEach((e) => pipe.set(this.cacheKey(sessionId, e.type, e.id), e.value as string, 'EX', KEY_TTL_SECONDS));
            deletes.forEach((e) => pipe.del(this.cacheKey(sessionId, e.type, e.id)));
            await pipe.exec();
        }
    }

    async archive(sessionId: number, reason: string) {
        await this.db.query('UPDATE wa_sessions SET archived_at = NOW(), archive_reason = ?, updated_at = NOW() WHERE id = ? AND archived_at IS NULL', [reason, sessionId]);
    }

    async restorable() {
        const [rows] = await this.db.query<RowDataPacket[]>(
            'SELECT s.id, s.wa_number_id FROM wa_sessions s JOIN wa_numbers n ON n.id = s.wa_number_id WHERE s.archived_at IS NULL AND s.registered = 1 AND n.deleted_at IS NULL ORDER BY s.id',
        );

        return rows.map((r) => ({ numberId: Number(r.wa_number_id), sessionId: Number(r.id) }));
    }
}
