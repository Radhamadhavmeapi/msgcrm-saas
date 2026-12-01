/**
 * Exponential backoff with jitter: base * 2^attempt, capped, then scaled by a random factor
 * in [0.5, 1.5) so many numbers reconnecting at once do not hit WhatsApp in lockstep.
 */
export function backoffDelay(attempt: number, baseMs: number, maxMs: number, random: () => number = Math.random): number {
    const exp = Math.min(maxMs, baseMs * 2 ** attempt);

    return Math.round(exp * (0.5 + random()));
}
