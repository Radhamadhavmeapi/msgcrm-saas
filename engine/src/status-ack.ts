import type { Logger } from 'pino';

type RawSocket = { ws: { on(event: string, fn: (node: unknown) => void): void }; sendMessageAck(node: unknown): Promise<void> };

/**
 * Ack every top-level <status> stanza. Baileys 7.0.0 has no handler for them, so they were never acked and WhatsApp ended
 * the stream 50 min after each connect (stream:error <ack class="status">): all numbers dropped together, every 50 min.
 * shouldIgnoreJid does not cover them (that only sees <message> stanzas from status@broadcast). WhiskeySockets/Baileys#2858.
 */
export function ackStatusStanzas(socket: unknown, log: Logger, numberId: number): void {
    const raw = socket as RawSocket;
    raw.ws.on('CB:status', (node) => {
        raw.sendMessageAck(node).catch((err) => log.warn({ numberId, err: (err as Error).message }, 'status ack failed'));
    });
}
