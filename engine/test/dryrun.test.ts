import { describe, expect, it, vi } from 'vitest';
import { assertDryRunAllowed, DryRunSocket, dryRunOptionsFromEnv } from '../src/dryrun.js';

const opts = { latencyMs: [1, 2] as [number, number], failRate: 0, deliverMs: [5, 5] as [number, number], readRate: 1, readMs: [10, 10] as [number, number] };

describe('dry-run mode', () => {
    it('is refused on anything but a dev/test database', () => {
        expect(() => assertDryRunAllowed('msgsaas')).toThrow(/refused/);
        expect(() => assertDryRunAllowed('msgsaas_prod')).toThrow(/refused/);
        expect(() => assertDryRunAllowed('msgsaas_dev')).not.toThrow();
        expect(() => assertDryRunAllowed('msgsaas_load_test')).not.toThrow();
    });

    it('opens, sends with an id, then reports delivered and read', async () => {
        const s = new DryRunSocket(7, opts);
        const events: any[] = [];
        s.ev.on('connection.update', (u) => events.push(['conn', u.connection]));
        s.ev.on('messages.update', (u) => events.push(['status', u[0].update.status]));
        await new Promise((r) => setTimeout(r, 70));
        expect(events[0]).toEqual(['conn', 'open']);
        expect(s.user?.id).toBe('919990000007:1@s.whatsapp.net');

        const r = await s.sendMessage('919800000001@s.whatsapp.net');
        expect(r.key.id).toMatch(/^DRY[0-9A-F]{16}$/);
        await new Promise((r) => setTimeout(r, 30));
        expect(events.slice(1)).toEqual([['status', 3], ['status', 4]]);
    });

    it('fails sends at the configured rate and stops after end()', async () => {
        const s = new DryRunSocket(1, { ...opts, failRate: 1 }, () => 0);
        await expect(s.sendMessage('x@s.whatsapp.net')).rejects.toThrow('dry_run_simulated_failure');
        const closed = vi.fn();
        s.ev.on('connection.update', (u) => u.connection === 'close' && closed(u.lastDisconnect.error.output.statusCode));
        s.end();
        await new Promise((r) => setImmediate(r));
        expect(closed).toHaveBeenCalledWith(428);
        await expect(new DryRunSocket(2, opts).sendMessage('x')).resolves.toBeTruthy();
    });

    it('reads options from env', () => {
        expect(dryRunOptionsFromEnv({ ENGINE_DRY_RUN_LATENCY_MS: '10-20', ENGINE_DRY_RUN_FAIL_RATE: '0.05' }).latencyMs).toEqual([10, 20]);
        expect(dryRunOptionsFromEnv({}).failRate).toBe(0.01);
    });
});
