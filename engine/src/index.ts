import { downloadMediaMessage, generateWAMessageFromContent, isJidStatusBroadcast, jidDecode, makeWASocket, USyncQuery, USyncUser } from 'baileys';
import { Redis } from 'ioredis';
import { createPool } from 'mysql2/promise';
import { CallbackClient } from './callbacks.js';
import { loadConfig } from './config.js';
import { Cipher } from './crypto.js';
import { assertDryRunAllowed, dryRunFactory, dryRunOptionsFromEnv } from './dryrun.js';
import { createApi } from './http.js';
import { createLogger } from './logger.js';
import { SessionManager } from './manager.js';
import { ackStatusStanzas } from './status-ack.js';
import type { SocketFactory, SocketLike } from './session.js';
import { useDbAuthState } from './store/auth-state.js';
import { MariaDbAuthRepository } from './store/mariadb.js';

const config = loadConfig();
const log = createLogger(config.logLevel);
const db = createPool({ ...config.db, connectionLimit: 10, charset: 'utf8mb4', timezone: 'Z' });
const redis = new Redis({ ...config.redis, lazyConnect: false, maxRetriesPerRequest: 2 });
const repo = new MariaDbAuthRepository(db, redis);
const cipher = new Cipher(config.authKey);
const callbacks = new CallbackClient(config.callbackUrl, config.secret, log.child({ mod: 'callbacks' }));

// Baileys logs at warn+ only, through our scrubbing logger (phones masked, content dropped).
const baileysLog = log.child({ mod: 'baileys' }, { level: 'warn' });

const dryRun = process.env.ENGINE_DRY_RUN === '1';
if (dryRun) {
    assertDryRunAllowed(config.db.database);
}

const realFactory: SocketFactory = async (numberId, extra) => {
    const existing = await repo.activeSession(numberId);
    const sessionId = existing?.id ?? (await repo.createSession(numberId));
    const { state, saveCreds } = await useDbAuthState(repo, cipher, sessionId, existing?.creds ?? null);

    const socket = makeWASocket({
        auth: state,
        logger: baileysLog as never,
        // The phone lists a linked device by browser[0] (browser[1] only picks the icon): "MsgCRM", or the partner's brand
        // for white-label customers. Until 11 Dec 2026 this was ['Mac OS', 'Chrome' | brand], shown as "Mac OS".
        // Only new links get the new name; linked numbers keep theirs (no re-pair).
        browser: [extra?.browserName ?? 'MsgCRM', 'Chrome', '14.4.1'],
        markOnlineOnConnect: false,
        // Keep Baileys' default history policy (no FULL sync): the initial bootstrap carries the
        // LID mappings Baileys 7 needs. History arrives as "append" upserts, which we ignore.
        syncFullHistory: false,
        generateHighQualityLinkPreview: false,
        getMessage: async () => undefined,
        // Status updates (stories) are never used here. Baileys decrypted each one inside its single message queue:
        // a status it could not decrypt held that queue (retry + 60 s timeouts), so chat messages waited behind it and
        // the status was never acked; WhatsApp then closed the stream 50 min after connecting (stream:error
        // <ack class="status">, ~25 drops a day per number). Ignored JIDs are acked at once and skip the queue.
        shouldIgnoreJid: (jid: string) => isJidStatusBroadcast(jid),
    });

    socket.ev.on('creds.update', () => {
        saveCreds().catch((err) => log.error({ numberId, err }, 'saving creds failed'));
    });

    ackStatusStanzas(socket, log, numberId); // else WhatsApp drops every number 50 min after connect

    return {
        socket: socket as unknown as SocketLike,
        sessionId,
        registered: Boolean(state.creds.me),
        archive: (reason) => repo.archive(sessionId, reason),
        // Our own account's device list at WhatsApp, read raw (Baileys' helpers leave out our own device).
        linked: async () => {
            const me = jidDecode(state.creds.me?.id ?? '');
            if (!me?.user) {
                return null;
            }
            const q = new USyncQuery().withContext('message').withDeviceProtocol().withUser(new USyncUser().withId(`${me.user}@s.whatsapp.net`));
            const res = (await (socket as unknown as { executeUSyncQuery(q: USyncQuery): Promise<any> }).executeUSyncQuery(q)) as { list?: { devices?: { deviceList?: { id: number }[] } }[] } | undefined;
            const list = res?.list?.[0]?.devices?.deviceList;

            return Array.isArray(list) ? list.some((d) => Number(d.id) === Number(me.device ?? 0)) : null;
        },
        // Reset our Signal session with one contact (repeated Bad MAC / No session): the login itself is untouched.
        repair: async (jid: string) => {
            const addr = (socket as unknown as { signalRepository: { jidToSignalProtocolAddress(j: string): string } }).signalRepository.jidToSignalProtocolAddress(jid);
            await state.keys.set({ session: { [addr]: null } } as never);
        },
    };
};

const factory: SocketFactory = dryRun ? dryRunFactory(log, dryRunOptionsFromEnv()) : realFactory;

const manager = new SessionManager(factory, callbacks.notify, log, {
    reconnect: config.reconnect,
    qrMaxRefreshes: config.qrMaxRefreshes,
    pairingTimeoutMs: config.pairingTimeoutMs,
    buildMessage: (jid, message, options) => generateWAMessageFromContent(jid, message as never, options) as never,
    // Received media: download (max 16 MB) and forward to Laravel after the message callback.
    onMedia: (numberId, waMessageId, message, size) => {
        if (size > 16 * 1024 * 1024) {
            return;
        }

        void (async () => {
            try {
                const buffer = (await downloadMediaMessage(message as never, 'buffer', {})) as Buffer;
                const inner = (message as { message?: Record<string, { mimetype?: string; fileName?: string }> }).message ?? {};
                const part = Object.values(inner).find((v) => v && typeof v === 'object' && 'mimetype' in v);

                if (buffer.length <= 16 * 1024 * 1024) {
                    callbacks.notify(numberId, 'message.media', { wa_message_id: waMessageId, mime: part?.mimetype ?? 'application/octet-stream', file_name: part?.fileName ?? null, data: buffer.toString('base64') });
                }
            } catch (err) {
                log.warn({ numberId, err: (err as Error).message }, 'media download failed');
            }
        })();
    },
});

const server = createApi(manager, config.secret, log.child({ mod: 'api' }), new Date(), { mediaOrigin: new URL(config.callbackUrl).origin, dryRun });

server.listen(config.port, config.host, async () => {
    log.info({ host: config.host, port: config.port }, 'engine listening');

    if (dryRun) {
        return; // simulated numbers are connected through the API by the load test
    }

    try {
        const restorable = await repo.restorable();
        await manager.restore(restorable, config.restore.batchSize, config.restore.batchDelayMs);
    } catch (err) {
        log.error({ err }, 'session restore failed');
    }
});

// Memory every 5 min (PM2 restarts the engine at max_memory_restart): the trend shows a leak long before a restart.
const memory = () => {
    const m = process.memoryUsage();

    return { rssMb: Math.round(m.rss / 1048576), heapMb: Math.round(m.heapUsed / 1048576), externalMb: Math.round(m.external / 1048576) };
};
const memoryTimer = setInterval(() => {
    const sessions = manager.list();
    log.info({ ...memory(), sessions: sessions.length, connected: sessions.filter((x) => x.status === 'connected').length }, 'memory');
}, 5 * 60_000);
memoryTimer.unref();

let shuttingDown = false;

async function shutdown(signal: string): Promise<void> {
    if (shuttingDown) {
        return;
    }

    shuttingDown = true;
    log.info({ signal, ...memory() }, 'shutting down: closing sockets (sessions kept for restore)');
    server.close();
    clearInterval(memoryTimer);
    // 1. close every socket cleanly (no new frames -> no new key writes), 2. let last creds / Signal-key writes finish,
    // 3. flush callbacks to Laravel. All within PM2's kill_timeout (15 s); a session is never cut mid-write.
    manager.stopAll();
    await new Promise((r) => setTimeout(r, 300)); // events already queued by the closing sockets
    const saved = await repo.drain(5000);
    log.info({ saved, pending: repo.pending() }, saved ? 'session state saved' : 'session state: writes still pending at timeout');
    await Promise.race([callbacks.flush(), new Promise((r) => setTimeout(r, 6000))]);
    await db.end().catch(() => undefined);
    redis.disconnect();
    process.exit(0);
}

process.on('SIGTERM', () => void shutdown('SIGTERM'));
process.on('SIGINT', () => void shutdown('SIGINT'));
process.on('unhandledRejection', (err) => log.error({ err }, 'unhandled rejection'));
