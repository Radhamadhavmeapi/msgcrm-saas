import { BufferJSON, initAuthCreds, proto } from 'baileys';
import type { AuthenticationCreds, AuthenticationState, SignalDataTypeMap } from 'baileys';
import type { Cipher } from '../crypto.js';
import type { AuthRepository } from './types.js';

/**
 * Baileys auth state backed by the repository: creds + Signal keys are JSON (BufferJSON) and
 * AES-256-GCM encrypted before they leave the process. No files are written.
 */
export async function useDbAuthState(repo: AuthRepository, cipher: Cipher, sessionId: number, storedCreds: string | null) {
    const aad = (type: string, id: string) => `${sessionId}:${type}:${id}`;
    const encode = (value: unknown, type: string, id: string) => cipher.encrypt(JSON.stringify(value, BufferJSON.replacer), aad(type, id));
    const decode = (blob: string, type: string, id: string) => JSON.parse(cipher.decrypt(blob, aad(type, id)), BufferJSON.reviver);

    const creds: AuthenticationCreds = storedCreds ? decode(storedCreds, 'creds', 'creds') : initAuthCreds();

    const state: AuthenticationState = {
        creds,
        keys: {
            get: async <T extends keyof SignalDataTypeMap>(type: T, ids: string[]) => {
                const blobs = await repo.getKeys(sessionId, type, ids);
                const data: { [id: string]: SignalDataTypeMap[T] } = {};

                for (const id of ids) {
                    const blob = blobs[id];

                    if (!blob) {
                        continue;
                    }

                    let value = decode(blob, type, id);

                    if (type === 'app-state-sync-key' && value) {
                        value = proto.Message.AppStateSyncKeyData.fromObject(value);
                    }

                    data[id] = value;
                }

                return data;
            },
            set: async (data) => {
                const entries: { type: string; id: string; value: string | null }[] = [];

                for (const type of Object.keys(data) as (keyof SignalDataTypeMap)[]) {
                    for (const [id, value] of Object.entries(data[type] ?? {})) {
                        entries.push({ type, id, value: value ? encode(value, type, id) : null });
                    }
                }

                if (entries.length > 0) {
                    await repo.setKeys(sessionId, entries);
                }
            },
        },
    };

    const saveCreds = async () => {
        await repo.saveCreds(sessionId, encode(state.creds, 'creds', 'creds'), Boolean(state.creds.registered || state.creds.me));
    };

    return { state, saveCreds };
}
