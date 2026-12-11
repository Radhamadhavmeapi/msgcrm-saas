import { readFileSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

/** Minimal .env loader (KEY=VALUE, optional quotes). Real env vars win. */
export function loadEnvFile(path: string): void {
    if (!existsSync(path)) {
        return;
    }

    for (const line of readFileSync(path, 'utf8').split('\n')) {
        const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);

        if (!m || line.trimStart().startsWith('#')) {
            continue;
        }

        const [, key, raw] = m as unknown as [string, string, string];
        const value = raw.replace(/^(['"])(.*)\1$/, '$2');

        if (process.env[key] === undefined) {
            process.env[key] = value;
        }
    }
}

function required(name: string): string {
    const v = process.env[name];

    if (!v) {
        throw new Error(`Missing required env ${name}`);
    }

    return v;
}

export type Config = ReturnType<typeof loadConfig>;

export function loadConfig() {
    const here = dirname(fileURLToPath(import.meta.url));
    loadEnvFile(process.env.ENGINE_ENV_FILE ?? join(here, '..', '.env'));

    const authKey = Buffer.from(required('ENGINE_AUTH_KEY'), 'base64');

    if (authKey.length !== 32) {
        throw new Error('ENGINE_AUTH_KEY must be 32 bytes, base64-encoded');
    }

    return {
        host: process.env.ENGINE_HOST ?? '127.0.0.1',
        port: Number(process.env.ENGINE_PORT ?? 8090),
        secret: required('ENGINE_SECRET'),
        authKey,
        callbackUrl: required('ENGINE_CALLBACK_URL'),
        // Resolve the callback host to this address (same server) instead of public DNS.
        callbackResolve: process.env.ENGINE_CALLBACK_RESOLVE ?? '',
        db: {
            host: process.env.DB_HOST ?? '127.0.0.1',
            port: Number(process.env.DB_PORT ?? 3306),
            database: required('DB_DATABASE'),
            user: required('DB_USERNAME'),
            password: required('DB_PASSWORD'),
        },
        redis: {
            host: process.env.REDIS_HOST ?? '127.0.0.1',
            port: Number(process.env.REDIS_PORT ?? 6379),
            password: process.env.REDIS_PASSWORD || undefined,
            db: Number(process.env.REDIS_DB ?? 5),
            keyPrefix: process.env.ENGINE_REDIS_PREFIX ?? 'msgsaas:engine:',
        },
        reconnect: {
            baseMs: Number(process.env.ENGINE_RECONNECT_BASE_MS ?? 2000),
            maxMs: Number(process.env.ENGINE_RECONNECT_MAX_MS ?? 300000),
            maxAttempts: Number(process.env.ENGINE_RECONNECT_MAX_ATTEMPTS ?? 8),
            // Numbers dropped together (a WhatsApp-side blip) come back spread over this window, not in the same second.
            spreadMs: Number(process.env.ENGINE_RECONNECT_SPREAD_MS ?? 15000),
        },
        restore: {
            batchSize: Number(process.env.ENGINE_RESTORE_BATCH ?? 5),
            batchDelayMs: Number(process.env.ENGINE_RESTORE_DELAY_MS ?? 3000),
        },
        qrMaxRefreshes: Number(process.env.ENGINE_QR_MAX_REFRESHES ?? 6),
        pairingTimeoutMs: Number(process.env.ENGINE_PAIRING_TIMEOUT_MS ?? 180000),
        logLevel: process.env.ENGINE_LOG_LEVEL ?? 'info',
    };
}
