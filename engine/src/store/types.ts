/** Persistence for WhatsApp auth state. All values are already-encrypted strings. */
export interface AuthRepository {
    /** Current (non-archived) session for a number, if any. */
    activeSession(numberId: number): Promise<{ id: number; creds: string | null } | null>;
    createSession(numberId: number): Promise<number>;
    saveCreds(sessionId: number, creds: string, registered: boolean): Promise<void>;
    getKeys(sessionId: number, type: string, ids: string[]): Promise<Record<string, string>>;
    /** value null removes that key (normal Signal protocol churn, e.g. a used pre-key). */
    setKeys(sessionId: number, entries: { type: string; id: string; value: string | null }[]): Promise<void>;
    /** Soft logout: the session is kept (never deleted) but no longer used. */
    archive(sessionId: number, reason: string): Promise<void>;
    /** Registered, non-archived sessions to bring back after a restart. */
    restorable(): Promise<{ numberId: number; sessionId: number }[]>;
}
