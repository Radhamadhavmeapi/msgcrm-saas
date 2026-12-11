/**
 * Engine-wide limit for reconnects WE start (health watchdog: stale / stalled / not receiving), never for drops WhatsApp
 * causes (those retry with jittered backoff). One number at a time, at least `gapMs` apart, at most `max` per `windowMs`:
 * a probe that misjudges the whole engine (e.g. WhatsApp slow for everyone) can then never bounce all numbers at once.
 * A refused reconnect is only postponed: the health check asks again on a later run.
 */
export type GateOptions = { gapMs: number; max: number; windowMs: number };

export const DEFAULT_GATE: GateOptions = { gapMs: 30_000, max: 3, windowMs: 10 * 60_000 };

export class ReconnectGate {
    private granted: number[] = [];

    constructor(
        private readonly opts: GateOptions = DEFAULT_GATE,
        private readonly now: () => number = Date.now,
    ) {}

    /** true = this reconnect may run now (and is counted); false = wait (`retryInMs()` says how long, at least). */
    tryAcquire(): boolean {
        const t = this.now();
        this.granted = this.granted.filter((g) => t - g < this.opts.windowMs);
        const last = this.granted[this.granted.length - 1];

        if ((last !== undefined && t - last < this.opts.gapMs) || this.granted.length >= this.opts.max) {
            return false;
        }

        this.granted.push(t);

        return true;
    }

    retryInMs(): number {
        const t = this.now();
        const live = this.granted.filter((g) => t - g < this.opts.windowMs);
        const last = live[live.length - 1];
        const gap = last === undefined ? 0 : this.opts.gapMs - (t - last);
        const window = live.length >= this.opts.max ? this.opts.windowMs - (t - live[0]!) : 0;

        return Math.max(0, gap, window);
    }
}
