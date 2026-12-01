import { makeMediaFetch, parseContent, parseQuote, toBaileys } from './content.js';
import type { MediaFetch } from './content.js';
import { createServer } from 'node:http';
import type { IncomingMessage, Server, ServerResponse } from 'node:http';
import type { Logger } from 'pino';
import { verify } from './hmac.js';
import { parseOverrides } from './manager.js';
import type { SessionManager } from './manager.js';

const MAX_BODY = 64 * 1024;

class HttpError extends Error {
    constructor(
        readonly status: number,
        message: string,
    ) {
        super(message);
    }
}

function readBody(req: IncomingMessage): Promise<string> {
    return new Promise((resolve, reject) => {
        let size = 0;
        const chunks: Buffer[] = [];
        req.on('data', (c: Buffer) => {
            size += c.length;

            if (size > MAX_BODY) {
                reject(new HttpError(413, 'body_too_large'));
                req.destroy();

                return;
            }

            chunks.push(c);
        });
        req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
        req.on('error', reject);
    });
}

function send(res: ServerResponse, status: number, payload: unknown): void {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(payload));
}

/**
 * Internal API (127.0.0.1 only). Every request except GET /health must carry a valid HMAC
 * signature (see hmac.ts).
 */
export type ApiOptions = { mediaOrigin?: string; fetchMedia?: MediaFetch };

export function createApi(manager: SessionManager, secret: string, log: Logger, startedAt = new Date(), opts: ApiOptions = {}): Server {
    const fetchMedia = opts.fetchMedia ?? makeMediaFetch();

    return createServer(async (req, res) => {
        const url = new URL(req.url ?? '/', 'http://engine.local');
        const method = req.method ?? 'GET';

        try {
            const body = await readBody(req);

            if (method === 'GET' && url.pathname === '/health') {
                const sessions = manager.list();

                return send(res, 200, {
                    ok: true,
                    uptime_s: Math.round((Date.now() - startedAt.getTime()) / 1000),
                    sessions: sessions.length,
                    connected: sessions.filter((s) => s.status === 'connected').length,
                    memory_mb: Math.round(process.memoryUsage().rss / 1048576),
                });
            }

            const ok = verify(secret, { timestamp: req.headers['x-engine-timestamp'] as string, signature: req.headers['x-engine-signature'] as string }, method, url.pathname, body);

            if (!ok) {
                log.warn({ method, path: url.pathname }, 'rejected unsigned or stale request');

                return send(res, 401, { error: 'invalid_signature' });
            }

            const json = body ? JSON.parse(body) : {};
            const m = url.pathname.match(/^\/numbers(?:\/(\d+))?(?:\/(logout|reconnect|status|messages|disconnect|check|presence|read|reject-call))?$/);

            if (!m) {
                throw new HttpError(404, 'not_found');
            }

            const id = m[1] ? Number(m[1]) : null;
            const action = m[2];

            if (method === 'POST' && id === null && !action) {
                const numberId = Number(json.number_id);
                const connect = json.method === 'pairing_code' ? 'pairing_code' : 'qr';
                const phone = typeof json.phone === 'string' ? json.phone.replace(/\D/g, '') : null;

                if (!Number.isInteger(numberId) || numberId <= 0) {
                    throw new HttpError(422, 'number_id_required');
                }

                if (connect === 'pairing_code' && (!phone || phone.length < 8 || phone.length > 15)) {
                    throw new HttpError(422, 'phone_required_for_pairing');
                }

                const s = await manager.connect(numberId, connect, phone, parseOverrides(json));

                return send(res, 202, s.snapshot());
            }

            if (id === null) {
                throw new HttpError(404, 'not_found');
            }

            if (method === 'POST' && action === 'logout') {
                await manager.logout(id);

                return send(res, 200, { number_id: id, status: 'logged_out' });
            }

            if (method === 'POST' && action === 'disconnect') {
                return send(res, manager.disconnect(id) ? 200 : 404, { number_id: id, status: 'disconnected' });
            }

            if (method === 'POST' && action === 'reconnect') {
                const s = await manager.reconnect(id, parseOverrides(json));

                return send(res, 202, s.snapshot());
            }

            if (method === 'GET' && action === 'status') {
                const s = manager.get(id);

                return send(res, 200, s ? s.snapshot() : { number_id: id, status: 'idle' });
            }

            if (method === 'POST' && action === 'check') {
                const s = manager.get(id);
                const phones = Array.isArray(json.phones) ? json.phones.map(String).slice(0, 50) : [];

                if (!s) {
                    throw new HttpError(409, 'not_connected');
                }

                if (phones.length === 0) {
                    throw new HttpError(422, 'phones_required');
                }

                const result = await s.checkNumbers(phones).catch((err: Error) => {
                    throw new HttpError(err.message === 'not_connected' ? 409 : 502, err.message);
                });

                return send(res, 200, { results: result });
            }

            if (method === 'POST' && action === 'reject-call') {
                const s = manager.get(id);
                const callId = String(json.call_id ?? '');
                const fromJid = String(json.from_jid ?? '');

                if (!s || !callId || !/^[\w.:-]+@(s\.whatsapp\.net|lid)$/.test(fromJid)) {
                    throw new HttpError(s ? 422 : 409, s ? 'invalid_request' : 'not_connected');
                }

                await s.rejectCall(callId, fromJid).catch(() => undefined);

                return send(res, 200, { ok: true });
            }

            if (method === 'POST' && (action === 'presence' || action === 'read')) {
                const s = manager.get(id);
                const to = String(json.to ?? '').replace(/\D/g, '');

                if (!s || to.length < 8 || to.length > 15) {
                    throw new HttpError(s ? 422 : 409, s ? 'invalid_request' : 'not_connected');
                }

                if (action === 'presence') {
                    await s.presence(to, json.state === 'paused' ? 'paused' : 'composing').catch(() => undefined);
                } else {
                    const ids = Array.isArray(json.ids) ? json.ids.map(String).filter((x: string) => x.length > 0 && x.length <= 128).slice(0, 100) : [];
                    await s.markRead(to, ids).catch(() => undefined);
                }

                return send(res, 200, { ok: true });
            }

            if (method === 'POST' && action === 'messages') {
                const s = manager.get(id);
                const to = String(json.to ?? '').replace(/\D/g, '');

                if (!s) {
                    throw new HttpError(409, 'not_connected');
                }

                if (to.length < 8 || to.length > 15) {
                    throw new HttpError(422, 'invalid_message');
                }

                let content: Record<string, unknown>;

                try {
                    const parsed = parseContent(json.type ? json : { type: 'text', text: json.text }, opts.mediaOrigin ?? '');
                    content = await toBaileys(parsed, fetchMedia);
                } catch (err) {
                    throw new HttpError(422, err instanceof Error ? err.message : 'invalid_message');
                }

                const waMessageId = await s.sendContent(to, content, parseQuote(json, to)).catch((err: Error) => {
                    throw new HttpError(err.message === 'not_connected' ? 409 : 502, err.message);
                });

                return send(res, 202, { wa_message_id: waMessageId });
            }

            throw new HttpError(405, 'method_not_allowed');
        } catch (err) {
            const status = err instanceof HttpError ? err.status : err instanceof SyntaxError ? 400 : 500;

            if (status >= 500) {
                log.error({ err, path: url.pathname }, 'request failed');
            }

            send(res, status, { error: err instanceof Error ? err.message : 'error' });
        }
    });
}
