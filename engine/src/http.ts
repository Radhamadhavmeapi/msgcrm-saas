import { makeMediaFetch, parseContent, parseQuote, plain, toBaileys } from './content.js';
import { makeSticker, StickerError } from './sticker.js';
import { CHANNEL_JID, channelSummary, inviteCode, parseReactions } from './channels.js';
import type { ChannelSocket } from './channels.js';
import { GROUP_JID, groupDetails, listGroups, toJid } from './groups.js';
import type { GroupSocket } from './groups.js';
import type { MediaFetch } from './content.js';
import { createServer } from 'node:http';
import type { IncomingMessage, Server, ServerResponse } from 'node:http';
import type { Logger } from 'pino';
import { verify, ReplayGuard } from './hmac.js';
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
const phoneFromJidSafe = (jid: string) => (jid ?? '').split(/[@:]/)[0] ?? '';

/** At most one contact lookup per second per connected number (photos / business / About are WhatsApp server queries). */
const lookupChains = new Map<number, Promise<unknown>>();
export function throttled<T>(numberId: number, fn: () => Promise<T>, gapMs = 1000): Promise<T> {
    const prev = lookupChains.get(numberId) ?? Promise.resolve();
    const run = prev.then(fn, fn);
    const next = run.then(
        () => new Promise((r) => setTimeout(r, gapMs)),
        () => new Promise((r) => setTimeout(r, gapMs)),
    );
    lookupChains.set(numberId, next);
    void next.then(() => lookupChains.get(numberId) === next && lookupChains.delete(numberId));

    return run;
}

const within = <T>(p: Promise<T>, ms = 6000): Promise<T | undefined> => Promise.race([p, new Promise<undefined>((r) => setTimeout(() => r(undefined), ms))]);

export type ApiOptions = { mediaOrigin?: string; fetchMedia?: MediaFetch; dryRun?: boolean };

export function createApi(manager: SessionManager, secret: string, log: Logger, startedAt = new Date(), opts: ApiOptions = {}): Server {
    const fetchMedia = opts.fetchMedia ?? makeMediaFetch();
    const replay = new ReplayGuard();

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
                    ...(opts.dryRun ? { dry_run: true } : {}),
                });
            }

            const ok = verify(secret, { timestamp: req.headers['x-engine-timestamp'] as string, signature: req.headers['x-engine-signature'] as string }, method, url.pathname, body);

            if (!ok) {
                log.warn({ method, path: url.pathname }, 'rejected unsigned or stale request');

                return send(res, 401, { error: 'invalid_signature' });
            }

            if (method !== 'GET' && !replay.first(String(req.headers['x-engine-signature']))) {
                log.warn({ method, path: url.pathname }, 'rejected replayed request');

                return send(res, 401, { error: 'replayed_request' });
            }

            const json = body ? JSON.parse(body) : {};

            // Make a WhatsApp sticker from an uploaded picture (fetched from the app's signed media URL).
            if (method === 'POST' && url.pathname === '/stickers/convert') {
                const src = typeof json.url === 'string' ? json.url : '';
                if (!/^https?:\/\//.test(src)) {
                    throw new HttpError(422, 'invalid_url');
                }
                try {
                    const r = await makeSticker(await fetchMedia(src), { pack: String(json.pack ?? 'Stickers').slice(0, 64), publisher: String(json.publisher ?? '').slice(0, 64), emojis: Array.isArray(json.emojis) ? json.emojis.slice(0, 3).map(String) : [] });

                    return send(res, 200, { data: r.data.toString('base64'), animated: r.animated, note: r.note, size: r.data.length });
                } catch (err) {
                    throw new HttpError(422, err instanceof StickerError ? err.message : 'unsupported_image');
                }
            }
            const pm = url.pathname.match(/^\/numbers\/(\d+)\/(profile|status-post|blocklist|block|contact-info)$/);

            if (pm) {
                const s = manager.get(Number(pm[1]));
                const sock = s?.groupSocket();
                const op = pm[2];

                if (!s || !sock) {
                    throw new HttpError(409, 'not_connected');
                }

                const own = String(sock.user?.id ?? '').replace(/:\d+@/, '@');
                const guard = async <T>(fn: () => Promise<T>): Promise<T> => {
                    try {
                        return await fn();
                    } catch (err) {
                        throw new HttpError(502, (err instanceof Error ? err.message : 'error').slice(0, 120));
                    }
                };

                if (op === 'profile' && method === 'GET') {
                    const st = await guard(async () => (sock.fetchStatus ? await sock.fetchStatus(own) : null)).catch(() => null);
                    const about = Array.isArray(st) ? (st[0]?.status?.status ?? null) : (st?.status ?? null);

                    // Business vs personal: the primary phone's app ("smba"/"smbi" = WhatsApp Business),
                    // confirmed by a business profile when WhatsApp returns one.
                    const loose = sock as unknown as { authState?: { creds?: { platform?: string } }; getBusinessProfile?: (jid: string) => Promise<{ category?: string } | void> };
                    const platform = loose.authState?.creds?.platform ?? null;
                    const biz = loose.getBusinessProfile ? await loose.getBusinessProfile(own).catch(() => undefined) : undefined;
                    const business = biz ? true : platform ? /^smb/i.test(platform) : null;

                    return send(res, 200, { name: sock.user?.name ?? null, about, phone: phoneFromJidSafe(own), business, category: biz?.category ?? null, platform });
                }
                if (op === 'profile' && method === 'POST') {
                    if (typeof json.name === 'string' && json.name.trim()) {
                        await guard(() => sock.updateProfileName!(json.name.slice(0, 25)));
                    }
                    if (typeof json.about === 'string') {
                        await guard(() => sock.updateProfileStatus!(json.about.slice(0, 139)));
                    }
                    if (json.photo && typeof json.photo === 'object') {
                        const parsed = parseContent({ type: 'image', media: json.photo }, opts.mediaOrigin ?? '');
                        if (parsed.type === 'image') {
                            const buf = await fetchMedia(parsed.media.url);
                            await guard(() => sock.updateProfilePicture!(own, buf));
                        }
                    }

                    return send(res, 200, { ok: true });
                }
                if (op === 'status-post' && method === 'POST') {
                    const recipients: string[] = (Array.isArray(json.recipients) ? json.recipients : []).map(String).filter((p: string) => /^\d{8,15}$/.test(p)).slice(0, 5000);
                    if (recipients.length === 0) {
                        throw new HttpError(422, 'recipients_required');
                    }
                    let content: Record<string, unknown>;
                    try {
                        content = await toBaileys(parseContent(json, opts.mediaOrigin ?? ''), fetchMedia);
                    } catch (err) {
                        throw new HttpError(422, err instanceof Error ? err.message : 'invalid_message');
                    }
                    const color = typeof json.background === 'string' && /^#[0-9a-f]{6}$/i.test(json.background) ? json.background : '#128C7E';
                    const r = await guard(() => sock.sendMessage('status@broadcast', plain(content), { statusJidList: [own, ...recipients.map(toJid)], backgroundColor: color, font: 1 }));

                    return send(res, 202, { wa_message_id: r?.key?.id ?? null });
                }
                // Another person's public identity, as WhatsApp shows it to us: photo URL, business profile, About.
                // Hidden by their privacy settings = null (never worked around). Throttled per number.
                if (op === 'contact-info' && method === 'POST') {
                    const phone = String(json.phone ?? '').replace(/\D/g, '');
                    if (phone.length < 8 || phone.length > 15) {
                        throw new HttpError(422, 'invalid_phone');
                    }
                    const jid = toJid(phone);
                    const loose = sock as unknown as {
                        profilePictureUrl?: (jid: string, type?: 'image' | 'preview', timeoutMs?: number) => Promise<string | undefined>;
                        getBusinessProfile?: (jid: string) => Promise<any>;
                    };
                    const out = await throttled(Number(pm[1]), async () => {
                        const r: { photo_url: string | null; business: Record<string, unknown> | null; is_business: boolean | null; about: string | null } = { photo_url: null, business: null, is_business: null, about: null };
                        if (json.photo !== false && loose.profilePictureUrl) {
                            r.photo_url = (await within(loose.profilePictureUrl(jid, 'image', 5000).catch(() => undefined))) ?? null;
                        }
                        if (json.business === true && loose.getBusinessProfile) {
                            const b = await within(loose.getBusinessProfile(jid).catch(() => undefined));
                            r.is_business = Boolean(b);
                            if (b) {
                                const str = (v: unknown, n: number) => (typeof v === 'string' && v.trim() !== '' ? v.trim().slice(0, n) : null);
                                const site = Array.isArray(b.website) ? b.website[0] : b.website;
                                r.business = { category: str(b.category, 100), description: str(b.description, 500), website: str(site, 200), email: str(b.email, 150), address: str(b.address, 300) };
                            }
                        }
                        if (json.about === true && sock.fetchStatus) {
                            const st = await within(sock.fetchStatus(jid).catch(() => null));
                            const about = Array.isArray(st) ? st[0]?.status?.status : st?.status;
                            r.about = typeof about === 'string' && about.trim() !== '' ? about.slice(0, 500) : null;
                        }

                        return r;
                    });

                    return send(res, 200, out);
                }
                if (op === 'blocklist' && method === 'GET') {
                    const list = await guard(async () => (await sock.fetchBlocklist?.()) ?? []);

                    return send(res, 200, { phones: list.map((j) => phoneFromJidSafe(String(j ?? ''))).filter((p) => /^\d{6,15}$/.test(p)) });
                }
                if (op === 'block' && method === 'POST') {
                    const phone = String(json.phone ?? '').replace(/\D/g, '');
                    if (phone.length < 8 || phone.length > 15) {
                        throw new HttpError(422, 'invalid_phone');
                    }
                    await guard(() => sock.updateBlockStatus!(toJid(phone), json.action === 'unblock' ? 'unblock' : 'block'));

                    return send(res, 200, { ok: true });
                }

                throw new HttpError(405, 'method_not_allowed');
            }

            const cm = url.pathname.match(/^\/numbers\/(\d+)\/channels(?:\/(\d{5,30}@newsletter|lookup))?(?:\/(update|messages|reactions))?$/);

            if (cm) {
                const s = manager.get(Number(cm[1]));
                const sock = s?.groupSocket() as unknown as ChannelSocket | null;
                const jid = cm[2] ?? null;
                const op = cm[3] ?? null;

                if (!s || !sock) {
                    throw new HttpError(409, 'not_connected');
                }
                const run = async <T>(fn: () => Promise<T>): Promise<T> => {
                    try {
                        return await fn();
                    } catch (err) {
                        const msg = err instanceof Error ? err.message : 'channel_error';
                        throw new HttpError(/forbidden|not-authorized|401|403/i.test(msg) ? 403 : 502, msg.slice(0, 120));
                    }
                };

                if (method === 'POST' && !jid && !op) {
                    const name = String(json.name ?? '').trim().slice(0, 100);
                    if (!name) {
                        throw new HttpError(422, 'name_required');
                    }
                    const created = await run(() => sock.newsletterCreate!(name, typeof json.description === 'string' ? json.description.slice(0, 2048) : undefined));

                    return send(res, 201, { ...channelSummary(created), role: 'OWNER' });
                }
                if (method === 'POST' && jid === 'lookup') {
                    const code = inviteCode(String(json.invite ?? ''));
                    if (!code) {
                        throw new HttpError(422, 'invalid_invite');
                    }
                    const meta = await run(() => sock.newsletterMetadata!('invite', code));
                    if (!meta) {
                        throw new HttpError(404, 'channel_not_found');
                    }

                    return send(res, 200, channelSummary(meta));
                }
                if (!jid || !CHANNEL_JID.test(jid)) {
                    throw new HttpError(404, 'not_found');
                }
                if (method === 'GET' && !op) {
                    const meta = await run(() => sock.newsletterMetadata!('jid', jid));
                    if (!meta) {
                        throw new HttpError(404, 'channel_not_found');
                    }

                    return send(res, 200, channelSummary(meta));
                }
                if (method === 'POST' && op === 'update') {
                    if (typeof json.name === 'string' && json.name.trim()) {
                        await run(() => sock.newsletterUpdateName!(jid, json.name.trim().slice(0, 100)));
                    }
                    if (typeof json.description === 'string') {
                        await run(() => sock.newsletterUpdateDescription!(jid, json.description.slice(0, 2048)));
                    }
                    if (json.photo && typeof json.photo === 'object') {
                        const parsed = parseContent({ type: 'image', media: json.photo }, opts.mediaOrigin ?? '');
                        if (parsed.type === 'image') {
                            const buf = await fetchMedia(parsed.media.url);
                            await run(() => sock.newsletterUpdatePicture!(jid, buf));
                        }
                    }

                    return send(res, 200, { ok: true });
                }
                if (method === 'POST' && op === 'messages') {
                    // Channels take text, image and video (no polls, buttons or documents).
                    if (!['text', 'image', 'video'].includes(String(json.type))) {
                        throw new HttpError(422, 'unsupported_for_channels');
                    }
                    let content: Record<string, unknown>;
                    try {
                        content = await toBaileys(parseContent(json, opts.mediaOrigin ?? ''), fetchMedia);
                    } catch (err) {
                        throw new HttpError(422, err instanceof Error ? err.message : 'invalid_message');
                    }
                    const id = await run(() => s.sendToJid(jid, content));

                    return send(res, 202, { wa_message_id: id });
                }
                if (method === 'GET' && op === 'reactions') {
                    const node = await run(() => sock.newsletterFetchMessages!(jid, 20));

                    return send(res, 200, { posts: parseReactions(node) });
                }

                throw new HttpError(405, 'method_not_allowed');
            }

            const gm = url.pathname.match(/^\/numbers\/(\d+)\/groups(?:\/([\d-]{5,40}@g\.us|watch))?(?:\/(update|participants|invite|invite-reset|messages|settings|delete))?$/);

            if (gm) {
                const s = manager.get(Number(gm[1]));
                const sock = s?.groupSocket();
                const jid = gm[2] ?? null;
                const op = gm[3] ?? null;

                if (!s || !sock) {
                    throw new HttpError(409, 'not_connected');
                }

                const run = async <T>(fn: () => Promise<T>): Promise<T> => {
                    try {
                        return await fn();
                    } catch (err) {
                        const msg = err instanceof Error ? err.message : 'group_error';
                        throw new HttpError(/forbidden|not-authorized|401|403/i.test(msg) ? 403 : 502, msg.slice(0, 120));
                    }
                };

                if (method === 'GET' && !jid) {
                    return send(res, 200, { groups: await run(() => listGroups(sock)) });
                }
                if (method === 'PUT' && jid === 'watch') {
                    const jids: string[] = (Array.isArray(json.jids) ? json.jids : []).map(String);

                    return send(res, 200, { watching: s.setWatchedGroups(jids) });
                }
                if (method === 'POST' && !jid && !op) {
                    const subject = String(json.subject ?? '').slice(0, 100);
                    const phones: string[] = (Array.isArray(json.participants) ? json.participants : []).map(String).filter((p: string) => /^\d{8,15}$/.test(p)).slice(0, 50);
                    if (!subject || phones.length === 0) {
                        throw new HttpError(422, 'subject_and_participants_required');
                    }
                    const g = await run(() => sock.groupCreate!(subject, phones.map(toJid)));

                    return send(res, 201, { id: String(g?.id ?? ''), subject });
                }
                if (!jid || !GROUP_JID.test(jid)) {
                    throw new HttpError(404, 'not_found');
                }
                if (method === 'GET' && !op) {
                    return send(res, 200, await run(() => groupDetails(sock, jid)));
                }
                if (method === 'POST' && op === 'update') {
                    if (typeof json.subject === 'string' && json.subject.trim()) {
                        await run(() => sock.groupUpdateSubject!(jid, json.subject.slice(0, 100)));
                    }
                    if (typeof json.description === 'string') {
                        await run(() => sock.groupUpdateDescription!(jid, json.description.slice(0, 2048)));
                    }
                    if (json.photo && typeof json.photo === 'object') {
                        const parsed = parseContent({ type: 'image', media: json.photo }, opts.mediaOrigin ?? '');
                        if (parsed.type === 'image') {
                            const buf = await fetchMedia(parsed.media.url);
                            await run(() => sock.updateProfilePicture!(jid, buf));
                        }
                    }

                    return send(res, 200, { ok: true });
                }
                if (method === 'POST' && op === 'participants') {
                    const action = ['add', 'remove', 'promote', 'demote'].includes(json.action) ? json.action : 'add';
                    const phones: string[] = (Array.isArray(json.phones) ? json.phones : []).map(String).filter((p: string) => /^\d{8,15}$/.test(p)).slice(0, 20);
                    // Members known only by their LID (privacy) can be targeted by their group JID.
                    const jids: string[] = (Array.isArray(json.jids) ? json.jids : []).map(String).filter((j: string) => /^[\d:]{1,40}@(lid|s\.whatsapp\.net)$/.test(j)).slice(0, 20);
                    const result = await run(() => sock.groupParticipantsUpdate!(jid, [...phones.map(toJid), ...jids], action));

                    return send(res, 200, { results: (result ?? []).map((r) => ({ phone: phoneFromJidSafe(r.jid), status: String(r.status) })) });
                }
                if (method === 'POST' && op === 'settings') {
                    if (typeof json.announce === 'boolean') {
                        await run(() => sock.groupSettingUpdate!(jid, json.announce ? 'announcement' : 'not_announcement'));
                    }
                    if (typeof json.locked === 'boolean') {
                        await run(() => sock.groupSettingUpdate!(jid, json.locked ? 'locked' : 'unlocked'));
                    }

                    return send(res, 200, { ok: true });
                }
                if (method === 'POST' && op === 'delete') {
                    // Delete a member's message for everyone (needs admin).
                    const id = String(json.id ?? '');
                    const participant = String(json.participant_jid ?? '');
                    if (!id || !participant) {
                        throw new HttpError(422, 'id_and_participant_required');
                    }
                    await run(() => s.sendToJid(jid, { delete: { remoteJid: jid, fromMe: false, id, participant } }));

                    return send(res, 200, { ok: true });
                }
                if (method === 'GET' && op === 'invite') {
                    return send(res, 200, { code: await run(() => sock.groupInviteCode!(jid)) });
                }
                if (method === 'POST' && op === 'invite-reset') {
                    return send(res, 200, { code: await run(() => sock.groupRevokeInvite!(jid)) });
                }
                if (method === 'POST' && op === 'messages') {
                    let content: Record<string, unknown>;
                    try {
                        content = await toBaileys(parseContent(json, opts.mediaOrigin ?? ''), fetchMedia);
                    } catch (err) {
                        throw new HttpError(422, err instanceof Error ? err.message : 'invalid_message');
                    }
                    // @mentions (welcome messages): WhatsApp needs the member JIDs alongside "@<number>" in the text.
                    const mentions: string[] = (Array.isArray(json.mentions) ? json.mentions : []).map(String).filter((j: string) => /^[\d:]{1,40}@(lid|s\.whatsapp\.net)$/.test(j)).slice(0, 50);
                    if (mentions.length) {
                        content.mentions = mentions;
                    }
                    const id = await run(() => s.sendToJid(jid, content));

                    return send(res, 202, { wa_message_id: id });
                }

                throw new HttpError(405, 'method_not_allowed');
            }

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
                    if (json.state === 'subscribe') {
                        await s.subscribePresence(to).catch(() => undefined);
                    } else {
                        await s.presence(to, json.state === 'paused' ? 'paused' : json.state === 'recording' ? 'recording' : 'composing').catch(() => undefined);
                    }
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
                    content = await toBaileys(parsed, fetchMedia, to);
                } catch (err) {
                    throw new HttpError(422, err instanceof Error ? err.message : 'invalid_message');
                }

                // Automatic replies (bots, keywords, AI): "typing…" first, like a person. Laravel decides when.
                const t = json.typing as { ms?: unknown; state?: unknown } | undefined;
                const typing = t && typeof t === 'object' ? { ms: Math.max(0, Math.min(Number(t.ms) || 0, 5000)), state: t.state === 'recording' ? ('recording' as const) : ('composing' as const) } : null;
                const sending = typing && typing.ms > 0 ? s.sendWithTyping(to, content, parseQuote(json, to), typing) : s.send(to, content, parseQuote(json, to));
                const sent = await sending.catch((err: Error) => {
                    throw new HttpError(err.message === 'not_connected' ? 409 : 502, err.message);
                });

                return send(res, 202, { wa_message_id: sent.id, ...(sent.delivery ? { delivery: sent.delivery } : {}) });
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
