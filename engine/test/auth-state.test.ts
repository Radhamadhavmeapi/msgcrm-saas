import { randomBytes } from 'node:crypto';
import { describe, expect, it } from 'vitest';
import { Cipher } from '../src/crypto.js';
import { useDbAuthState } from '../src/store/auth-state.js';
import { MemoryRepo } from './helpers.js';

describe('useDbAuthState', () => {
    it('creates fresh creds, saves them encrypted and reloads them', async () => {
        const repo = new MemoryRepo();
        const cipher = new Cipher(randomBytes(32));
        const sid = await repo.createSession(7);

        const a = await useDbAuthState(repo, cipher, sid, null);
        await a.saveCreds();

        const stored = repo.sessions.get(sid)!.creds!;
        expect(stored.startsWith('v1:')).toBe(true);
        expect(stored).not.toContain('noiseKey');

        const b = await useDbAuthState(repo, cipher, sid, stored);
        expect(Buffer.from(b.state.creds.noiseKey.private).equals(Buffer.from(a.state.creds.noiseKey.private))).toBe(true);
        expect(repo.sessions.get(sid)!.registered).toBe(false);
    });

    it('stores signal keys encrypted, reads them back and deletes on null', async () => {
        const repo = new MemoryRepo();
        const cipher = new Cipher(randomBytes(32));
        const sid = await repo.createSession(7);
        const { state } = await useDbAuthState(repo, cipher, sid, null);

        await state.keys.set({ 'pre-key': { '1': { public: Buffer.from('pub'), private: Buffer.from('priv') } } } as never);
        const blob = repo.keys.get(`${sid}:pre-key:1`)!;
        expect(blob.startsWith('v1:')).toBe(true);
        expect(blob).not.toContain('priv');

        const got = (await state.keys.get('pre-key', ['1', '2'])) as any;
        expect(Buffer.from(got['1'].private).toString()).toBe('priv');
        expect(got['2']).toBeUndefined();

        await state.keys.set({ 'pre-key': { '1': null } } as never);
        expect(repo.keys.has(`${sid}:pre-key:1`)).toBe(false);
    });

    it('revives app-state-sync-key as a proto object', async () => {
        const repo = new MemoryRepo();
        const cipher = new Cipher(randomBytes(32));
        const sid = await repo.createSession(1);
        const { state } = await useDbAuthState(repo, cipher, sid, null);

        await state.keys.set({ 'app-state-sync-key': { k1: { keyData: Buffer.from('kd') } } } as never);
        const got = (await state.keys.get('app-state-sync-key', ['k1'])) as any;
        expect(got.k1.constructor.name).toBe('AppStateSyncKeyData');
    });
});
