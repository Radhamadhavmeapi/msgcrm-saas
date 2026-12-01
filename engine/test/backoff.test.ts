import { describe, expect, it } from 'vitest';
import { backoffDelay } from '../src/backoff.js';

describe('backoffDelay', () => {
    it('grows exponentially within jitter bounds and caps at max', () => {
        for (let attempt = 0; attempt < 12; attempt++) {
            const exp = Math.min(60000, 1000 * 2 ** attempt);
            expect(backoffDelay(attempt, 1000, 60000, () => 0)).toBe(Math.round(exp * 0.5));
            expect(backoffDelay(attempt, 1000, 60000, () => 0.999999)).toBeLessThanOrEqual(Math.round(exp * 1.5));
        }
    });

    it('is random (jitter)', () => {
        const values = new Set(Array.from({ length: 20 }, () => backoffDelay(3, 1000, 60000)));
        expect(values.size).toBeGreaterThan(1);
    });
});
