import pino from 'pino';
import type { Logger } from 'pino';

/**
 * Mask phone numbers: keep the first 2 and last 4 digits (91XXXXXX4321). Applied to every
 * 8-15 digit run in log output, including Baileys' own logs (JIDs carry phone numbers).
 */
export function maskPhone(value: string): string {
    return value.replace(/\d{8,15}/g, (d) => d.slice(0, 2) + 'X'.repeat(d.length - 6) + d.slice(-4));
}

/** Keys whose values must never reach the logs (message content, secrets). */
const DROP = new Set(['body', 'text', 'conversation', 'caption', 'message', 'creds', 'keys', 'password', 'secret', 'qr', 'code']);

export function scrub(value: unknown, depth = 0): unknown {
    if (depth > 6) {
        return '[depth]';
    }

    if (typeof value === 'string') {
        return maskPhone(value);
    }

    if (Array.isArray(value)) {
        return value.map((v) => scrub(v, depth + 1));
    }

    if (value instanceof Error) {
        return { type: value.name, message: maskPhone(value.message) };
    }

    if (value && typeof value === 'object') {
        if (Buffer.isBuffer(value) || value instanceof Uint8Array) {
            return `[binary ${value.length}b]`;
        }

        const out: Record<string, unknown> = {};

        for (const [k, v] of Object.entries(value)) {
            out[k] = DROP.has(k) ? '[redacted]' : scrub(v, depth + 1);
        }

        return out;
    }

    return value;
}

export function createLogger(level = 'info', destination?: pino.DestinationStream): Logger {
    return pino(
        {
            level,
            base: { svc: 'msgsaas-engine' },
            timestamp: pino.stdTimeFunctions.isoTime,
            formatters: {
                level: (label) => ({ level: label }),
                log: (obj) => scrub(obj) as Record<string, unknown>,
            },
            hooks: {
                logMethod(args, method) {
                    // Mask phone numbers in the message string too.
                    const masked = args.map((a) => (typeof a === 'string' ? maskPhone(a) : a)) as typeof args;
                    return method.apply(this, masked);
                },
            },
        },
        destination,
    );
}
