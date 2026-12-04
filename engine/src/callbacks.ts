import type { Logger } from 'pino';
import { signedHeaders } from './hmac.js';

export type EngineEvent =
    | 'qr'
    | 'pairing_code'
    | 'connected'
    | 'disconnected'
    | 'logged_out'
    | 'message.incoming'
    | 'message.status'
    | 'message.media'
    | 'call.incoming'
    | 'group.message'
    | 'group.participants'
    | 'presence'
    | 'message.reaction';

export type Notify = (numberId: number, event: EngineEvent, data?: Record<string, unknown>) => void;

type FetchLike = (url: string, init: { method: string; headers: Record<string, string>; body: string; signal?: AbortSignal }) => Promise<{ ok: boolean; status: number }>;

/**
 * Signed callbacks to Laravel (/internal/engine/events). Delivered in order per number;
 * failed deliveries retry with backoff (1s, 2s, 4s, ... up to 6 tries).
 */
export class CallbackClient {
    private chains = new Map<number, Promise<void>>();

    constructor(
        private readonly url: string,
        private readonly secret: string,
        private readonly log: Logger,
        private readonly fetcher: FetchLike = fetch as unknown as FetchLike,
        private readonly retryBaseMs = 1000,
        private readonly maxTries = 6,
    ) {}

    notify: Notify = (numberId, event, data = {}) => {
        const prev = this.chains.get(numberId) ?? Promise.resolve();
        const next = prev.then(() => this.deliver(numberId, event, data)).catch(() => undefined);
        this.chains.set(numberId, next);
    };

    /** Wait for all queued callbacks (used on shutdown and in tests). */
    async flush(): Promise<void> {
        await Promise.all([...this.chains.values()]);
    }

    private async deliver(numberId: number, event: EngineEvent, data: Record<string, unknown>): Promise<void> {
        const body = JSON.stringify({ event, number_id: numberId, data, sent_at: new Date().toISOString() });
        const path = new URL(this.url).pathname;

        for (let attempt = 0; attempt < this.maxTries; attempt++) {
            try {
                const res = await this.fetcher(this.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...signedHeaders(this.secret, 'POST', path, body) },
                    body,
                    signal: AbortSignal.timeout(10000),
                });

                if (res.ok) {
                    return;
                }

                // 4xx other than 429: retrying will not help.
                if (res.status >= 400 && res.status < 500 && res.status !== 429) {
                    this.log.error({ numberId, event, status: res.status }, 'callback rejected');

                    return;
                }

                this.log.warn({ numberId, event, status: res.status, attempt }, 'callback failed, retrying');
            } catch (err) {
                this.log.warn({ numberId, event, err, attempt }, 'callback error, retrying');
            }

            await new Promise((r) => setTimeout(r, this.retryBaseMs * 2 ** attempt));
        }

        this.log.error({ numberId, event }, 'callback dropped after retries');
    }
}
