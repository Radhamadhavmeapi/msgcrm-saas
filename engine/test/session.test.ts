import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { EngineEvent } from '../src/callbacks.js';
import { SessionManager } from '../src/manager.js';
import { describeMessage, interactiveOf, metaOf, phoneFromJid, quotedIdOf, unwrapMessage } from '../src/session.js';
import type { SocketFactory } from '../src/session.js';
import { captureLogger, FakeSocket, tick } from './helpers.js';

const closeWith = (code: number) => ({ connection: 'close', lastDisconnect: { error: { output: { statusCode: code } } } });

function setup(registered = false, extra: Record<string, unknown> = {}) {
    const sockets: FakeSocket[] = [];
    const archived: string[] = [];
    const events: { id: number; event: EngineEvent; data: any }[] = [];
    const factory: SocketFactory = async () => {
        const socket = new FakeSocket();
        sockets.push(socket);

        return { socket, sessionId: 1, registered, archive: async (r) => void archived.push(r) };
    };
    const { log, raw } = captureLogger();
    const manager = new SessionManager(factory, (id, event, data) => events.push({ id, event, data }), log, {
        reconnect: { baseMs: 1000, maxMs: 60000, maxAttempts: 3 },
        qrMaxRefreshes: 2,
        pairingTimeoutMs: 120000,
        random: () => 0.5,
        ...extra,
    });

    return { manager, sockets, archived, events, raw };
}

describe('Session lifecycle (Baileys mocked)', () => {
    beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] }));
    afterEach(() => vi.useRealTimers());

    it('relays QR codes and stops after too many refreshes', async () => {
        const { manager, sockets, events } = setup();
        await manager.connect(10, 'qr', null);

        sockets[0]!.emit('connection.update', { qr: 'QR-1' });
        sockets[0]!.emit('connection.update', { qr: 'QR-2' });
        await tick();
        expect(events.filter((e) => e.event === 'qr').map((e) => e.data.qr)).toEqual(['QR-1', 'QR-2']);

        sockets[0]!.emit('connection.update', { qr: 'QR-3' });
        await tick();
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { gave_up: true, reason: 'qr_timeout' } });
        expect(sockets[0]!.ended).toBe(1);
    });

    it('a never-linked number that times out (408) stops as qr_timeout instead of reconnecting', async () => {
        const { manager, sockets, events } = setup(false);
        await manager.connect(20, 'qr', null);
        sockets[0]!.emit('connection.update', { qr: 'QR-1' });
        sockets[0]!.emit('connection.update', closeWith(408));
        await tick();
        await vi.advanceTimersByTimeAsync(600000);

        expect(sockets).toHaveLength(1);
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { gave_up: true, reason: 'qr_timeout' } });
        expect(events.some((e) => e.data?.will_retry)).toBe(false);
    });

    it('a linked number that times out (408) still reconnects', async () => {
        const { manager, sockets } = setup(true);
        await manager.connect(21, 'qr', null);
        sockets[0]!.emit('connection.update', closeWith(408));
        await tick();
        await vi.advanceTimersByTimeAsync(5000);

        expect(sockets).toHaveLength(2);
    });

    it('requests a pairing code once for the given phone, without sending QR', async () => {
        const { manager, sockets, events } = setup();
        await manager.connect(11, 'pairing_code', '919876543210');

        sockets[0]!.emit('connection.update', { qr: 'QR-1' });
        sockets[0]!.emit('connection.update', { qr: 'QR-2' });
        await tick();

        expect(sockets[0]!.pairingRequests).toEqual(['919876543210']);
        expect(events.map((e) => e.event)).toEqual(['pairing_code']);
        expect(events[0]!.data.code).toBe('ABCD1234');
    });

    it('reports connected with the phone from the JID', async () => {
        const { manager, sockets, events } = setup();
        const s = await manager.connect(12, 'qr', null);
        sockets[0]!.user = { id: '919876543210:5@s.whatsapp.net', name: 'Shop' };
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();

        expect(s.status).toBe('connected');
        expect(events.at(-1)).toMatchObject({ event: 'connected', data: { phone: '919876543210', name: 'Shop' } });
    });

    it('restarts at once on 515 (restart required after linking)', async () => {
        const { manager, sockets } = setup();
        await manager.connect(13, 'qr', null);
        sockets[0]!.emit('connection.update', closeWith(515));
        await tick();
        await tick();
        expect(sockets).toHaveLength(2);
    });

    it('reconnects with backoff and gives up after N attempts', async () => {
        const { manager, sockets, events } = setup(true);
        const s = await manager.connect(14, 'qr', null);

        for (let i = 0; i < 3; i++) {
            sockets.at(-1)!.emit('connection.update', closeWith(428));
            await tick();
            expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { will_retry: true, attempt: i + 1 } });
            // delay = base * 2^i * (0.5 + 0.5)
            await vi.advanceTimersByTimeAsync(1000 * 2 ** i);
        }

        expect(sockets).toHaveLength(4);
        sockets.at(-1)!.emit('connection.update', closeWith(428));
        await tick();

        expect(s.status).toBe('disconnected');
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { will_retry: false, gave_up: true, reason: 'max_retries' } });
    });

    it('a transient 500 stream error reconnects with the same auth state', async () => {
        const { manager, sockets, events, archived } = setup(true);
        const s = await manager.connect(21, 'qr', null);
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();

        sockets[0]!.emit('connection.update', closeWith(500));
        await tick();
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { will_retry: true } });
        await vi.advanceTimersByTimeAsync(1000);
        expect(sockets).toHaveLength(2);
        sockets[1]!.emit('connection.update', { connection: 'open' });
        await tick();

        expect(s.status).toBe('connected');
        expect(archived).toHaveLength(0);
    });

    it('archives the session only after repeated 500s without opening', async () => {
        const { manager, sockets, events, archived } = setup(true);
        const s = await manager.connect(22, 'qr', null);

        for (let i = 0; i < 2; i++) {
            sockets.at(-1)!.emit('connection.update', closeWith(500));
            await tick();
            await vi.advanceTimersByTimeAsync(1000 * 2 ** i);
        }
        sockets.at(-1)!.emit('connection.update', closeWith(500));
        await tick();

        expect(s.status).toBe('disconnected');
        expect(archived).toHaveLength(1);
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { gave_up: true, reason: 'bad_session' } });
    });

    it('interactive: auto = native (no extra text), the text menu only when refused; native mode errors; text mode', async () => {
        const buildMessage = (_jid: string, message: Record<string, unknown>) => ({ key: { id: 'INT1' }, message });
        const { manager, sockets } = setup(true, { buildMessage });
        const s = await manager.connect(30, 'qr', null);
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();
        const content = { __interactive: { kind: 'buttons', body: 'Pick', buttons: [{ id: 'y', title: 'Yes' }] }, __fallback: 'Pick\n1. Yes' };

        expect(await s.send('919800000001', content)).toEqual({ id: 'INT1', delivery: 'native' });
        expect(sockets[0]!.relayed).toHaveLength(1);
        expect((sockets[0]!.relayed[0]!.message as any).viewOnceMessage.message.interactiveMessage.body.text).toBe('Pick');
        expect(sockets[0]!.sent).toHaveLength(0);

        sockets[0]!.relayFails = true;
        expect(await s.send('919800000001', content)).toEqual({ id: 'WAMID1', delivery: 'fallback' });
        expect(sockets[0]!.sent.map((m) => m.text)).toEqual(['Pick\n1. Yes']);
        await expect(s.send('919800000001', { ...content, __mode: 'native' })).rejects.toThrow('interactive_failed');

        sockets[0]!.relayFails = false;
        expect(await s.send('919800000001', { ...content, __mode: 'text' })).toMatchObject({ delivery: 'text' });
        expect(sockets[0]!.relayed).toHaveLength(1);

        await s.sendToJid('120363@g.us', content);
        expect(sockets[0]!.sent.at(-1)!.content).toEqual({ text: 'Pick\n1. Yes' });
    });

    it('a WhatsApp logout archives the auth state and does not reconnect', async () => {
        const { manager, sockets, events, archived } = setup(true);
        const s = await manager.connect(15, 'qr', null);
        sockets[0]!.emit('connection.update', closeWith(401));
        await tick();
        await vi.advanceTimersByTimeAsync(600000);

        expect(archived).toEqual(['logged_out']);
        expect(s.status).toBe('logged_out');
        expect(sockets).toHaveLength(1);
        expect(events.at(-1)?.event).toBe('logged_out');
    });

    it('user logout unlinks and archives (soft logout)', async () => {
        const { manager, sockets, archived, events } = setup(true);
        await manager.connect(16, 'qr', null);
        await manager.logout(16);

        expect(sockets[0]!.loggedOut).toBe(1);
        expect(archived).toEqual(['user_logout']);
        expect(events.at(-1)).toMatchObject({ event: 'logged_out', data: { reason: 'user_logout' } });
        expect(manager.get(16)).toBeUndefined();
    });

    it('forwards incoming direct messages, skips groups/own, never logs the body', async () => {
        const { manager, sockets, events, raw } = setup(true);
        await manager.connect(17, 'qr', null);
        sockets[0]!.emit('messages.upsert', {
            type: 'notify',
            messages: [
                { key: { id: 'A', remoteJid: '919876543210@s.whatsapp.net' }, pushName: 'Ravi', message: { conversation: 'secret order 42' }, messageTimestamp: 1700000000 },
                { key: { id: 'B', remoteJid: '1203630@g.us' }, message: { conversation: 'group' } },
                { key: { id: 'C', remoteJid: '919876543210@s.whatsapp.net', fromMe: true }, message: { conversation: 'mine' } },
                { key: { id: 'D', remoteJid: '12345@lid', remoteJidAlt: '918888777766@s.whatsapp.net' }, message: { extendedTextMessage: { text: 'via lid' } } },
            ],
        });

        const incoming = events.filter((e) => e.event === 'message.incoming');
        expect(incoming.map((e) => e.data.wa_message_id)).toEqual(['A', 'D']);
        expect(incoming[0]!.data).toMatchObject({ from: '919876543210', body: 'secret order 42', type: 'text', push_name: 'Ravi' });
        expect(incoming[1]!.data.from).toBe('918888777766');
        expect(raw.join('')).not.toContain('secret order 42');
    });

    it('forwards messages delivered late (append) flagged offline, skips protocol messages, unwraps view-once', async () => {
        const { manager, sockets, events } = setup(true);
        await manager.connect(19, 'qr', null);
        sockets[0]!.emit('messages.upsert', {
            type: 'append',
            messages: [
                { key: { id: 'L1', remoteJid: '919876543210@s.whatsapp.net' }, message: { conversation: 'sent while reconnecting' }, messageTimestamp: 1700000000 },
                { key: { id: 'L2', remoteJid: '919876543210@s.whatsapp.net' }, message: { protocolMessage: { type: 0 } } },
                { key: { id: 'L3', remoteJid: '919876543210@s.whatsapp.net' }, message: { viewOnceMessageV2: { message: { imageMessage: { caption: 'once', mimetype: 'image/jpeg' } } } } },
            ],
        });
        const incoming = events.filter((e) => e.event === 'message.incoming');
        expect(incoming.map((e) => e.data.wa_message_id)).toEqual(['L1', 'L3']);
        expect(incoming[0]!.data).toMatchObject({ body: 'sent while reconnecting', offline: true });
        expect(incoming[1]!.data).toMatchObject({ type: 'image', body: 'once' });

        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [{ key: { id: 'N1', remoteJid: '919876543210@s.whatsapp.net' }, message: { conversation: 'live' } }] });
        expect(events.at(-1)!.data).toMatchObject({ wa_message_id: 'N1', offline: false });
    });

    it('reads menu replies as "title (id)" and menus as text with their rows and buttons', () => {
        expect(describeMessage({ listResponseMessage: { title: 'Pricing', singleSelectReply: { selectedRowId: 'plans_1' } } })).toBe('Pricing (plans_1)');
        expect(describeMessage({ buttonsResponseMessage: { selectedDisplayText: 'Yes', selectedButtonId: 'yes' } })).toBe('Yes');
        expect(describeMessage({ templateButtonReplyMessage: { selectedDisplayText: 'Book now', selectedId: 'book' } })).toBe('Book now (book)');
        expect(describeMessage({ interactiveResponseMessage: { nativeFlowResponseMessage: { paramsJson: '{"id":"opt_2","title":"Talk to sales"}' } } })).toBe('Talk to sales (opt_2)');
        expect(describeMessage({ listMessage: { title: 'Menu', description: 'Pick one', buttonText: 'Open', sections: [{ title: 'Plans', rows: [{ title: 'Starter', description: '₹599' }, { title: 'Premium' }] }] } }))
            .toBe('Menu\nPick one\n*Plans*\n• Starter — ₹599\n• Premium\n[Open]');
        expect(describeMessage({ interactiveMessage: { body: { text: 'Welcome!' }, footer: { text: 'Acme' }, nativeFlowMessage: { buttons: [{ buttonParamsJson: '{"display_text":"Shop"}' }] } } })).toBe('Welcome!\nAcme\n▫️ Shop');
        expect(describeMessage({ templateMessage: { hydratedTemplate: { hydratedContentText: 'Your order shipped', hydratedButtons: [{ urlButton: { displayText: 'Track' } }] } } })).toBe('Your order shipped\n▫️ Track');
        expect(describeMessage({ buttonsMessage: { contentText: 'Choose', buttons: [{ buttonText: { displayText: 'A' } }] } })).toBe('Choose\n▫️ A');
        expect(describeMessage({ conversation: 'plain' })).toBeNull();
        expect(unwrapMessage({ ephemeralMessage: { message: { listMessage: { title: 'x' } } } })).toEqual({ listMessage: { title: 'x' } });
    });

    it('gives menus and menu replies their structure, and the quoted message id', () => {
        expect(interactiveOf({ listResponseMessage: { title: 'Premium', singleSelectReply: { selectedRowId: '2' }, contextInfo: { stanzaId: 'ORIG1' } } })).toEqual({ kind: 'reply', choice: { title: 'Premium', id: '2' } });
        expect(quotedIdOf({ listResponseMessage: { contextInfo: { stanzaId: 'ORIG1' } } })).toBe('ORIG1');
        expect(quotedIdOf({ conversation: 'hi' })).toBeNull();
        expect(interactiveOf({ interactiveMessage: { body: { text: 'Hi' }, nativeFlowMessage: { buttons: [{ name: 'cta_url', buttonParamsJson: '{"display_text":"Shop","url":"https://x.in"}' }, { name: 'cta_copy', buttonParamsJson: '{"display_text":"Copy code","copy_code":"SAVE20"}' }] } } }))
            .toMatchObject({ kind: 'cta', body: 'Hi', buttons: [{ type: 'url', title: 'Shop', url: 'https://x.in' }, { type: 'copy', title: 'Copy code', code: 'SAVE20' }] });
        expect(interactiveOf({ interactiveMessage: { body: { text: 'Menu' }, nativeFlowMessage: { buttons: [{ name: 'single_select', buttonParamsJson: '{"title":"Open","sections":[{"title":"Plans","rows":[{"id":"1","title":"Starter"}]}]}' }] } } }))
            .toMatchObject({ kind: 'list', button_text: 'Open', sections: [{ title: 'Plans', rows: [{ id: '1', title: 'Starter' }] }] });
        expect(interactiveOf({ listMessage: { description: 'Pick', buttonText: 'View', sections: [{ rows: [{ rowId: 'a', title: 'A' }] }] } })).toMatchObject({ kind: 'list', body: 'Pick', sections: [{ rows: [{ id: 'a', title: 'A' }] }] });
        expect(interactiveOf({ conversation: 'plain' })).toBeNull();
    });

    it('reads location pins and contact cards', () => {
        expect(metaOf({ locationMessage: { degreesLatitude: 19.07, degreesLongitude: 72.87, name: 'Shop', address: 'MG Road' } })).toEqual({ lat: 19.07, lng: 72.87, name: 'Shop', address: 'MG Road', live: false });
        expect(metaOf({ contactMessage: { displayName: 'Ravi', vcard: 'BEGIN:VCARD\nTEL;type=CELL;waid=919876543210:+91 98765 43210\nEND:VCARD' } })).toEqual({ name: 'Ravi', phone: '919876543210' });
        expect(metaOf({ conversation: 'x' })).toBeNull();
    });

    it('reactions are reported on the message they react to, not as messages', async () => {
        const { manager, sockets, events } = setup(true);
        await manager.connect(20, 'qr', null);
        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [{ key: { id: 'R1', remoteJid: '919876543210@s.whatsapp.net' }, message: { reactionMessage: { key: { id: 'OURS1', fromMe: true }, text: '👍' } } }] });
        expect(events.filter((e) => e.event === 'message.incoming')).toHaveLength(0);
        expect(events.at(-1)).toMatchObject({ event: 'message.reaction', data: { from: '919876543210', wa_message_id: 'OURS1', emoji: '👍' } });
    });

    it('maps delivery receipts to message.status', async () => {
        const { manager, sockets, events } = setup(true);
        await manager.connect(18, 'qr', null);
        sockets[0]!.emit('messages.update', [
            { key: { id: 'M1', fromMe: true }, update: { status: 3 } },
            { key: { id: 'M1', fromMe: true }, update: { status: 4 } },
            { key: { id: 'X', fromMe: false }, update: { status: 4 } },
        ]);

        expect(events.map((e) => e.data)).toEqual([
            { wa_message_id: 'M1', status: 'delivered' },
            { wa_message_id: 'M1', status: 'read' },
        ]);
    });

    it('restores sessions in staggered batches', async () => {
        const { manager, sockets } = setup(true);
        const p = manager.restore([1, 2, 3, 4, 5].map((numberId) => ({ numberId })), 2, 3000);
        await tick();
        expect(sockets).toHaveLength(2);
        await vi.advanceTimersByTimeAsync(3000);
        expect(sockets).toHaveLength(4);
        await vi.advanceTimersByTimeAsync(3000);
        await p;
        expect(sockets).toHaveLength(5);
    });

    it('stopAll closes sockets without logging out (graceful shutdown)', async () => {
        const { manager, sockets } = setup(true);
        await manager.connect(19, 'qr', null);
        manager.stopAll();
        expect(sockets[0]!.ended).toBe(1);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(manager.get(19)?.status).toBe('stopped');
    });

    it('parses phones only from user JIDs', () => {
        expect(phoneFromJid('919876543210:3@s.whatsapp.net')).toBe('919876543210');
        expect(phoneFromJid('1203630@g.us')).toBeNull();
        expect(phoneFromJid(undefined)).toBeNull();
    });
});

describe('per-connection overrides', () => {
    it('uses qr_max_refreshes / max_attempts from Laravel, bounded', async () => {
        const { parseOverrides } = await import('../src/manager.js');
        expect(parseOverrides({ qr_max_refreshes: 3, max_attempts: 5 })).toEqual({ qrMaxRefreshes: 3, maxAttempts: 5 });
        expect(parseOverrides({ qr_max_refreshes: 0, max_attempts: 'x' })).toEqual({ qrMaxRefreshes: undefined, maxAttempts: undefined });

        const { manager, sockets, events } = setup();
        await manager.connect(30, 'qr', null, { qrMaxRefreshes: 1 });
        sockets[0]!.emit('connection.update', { qr: 'A' });
        sockets[0]!.emit('connection.update', { qr: 'B' });
        await tick();
        expect(events.map((e) => e.event)).toEqual(['qr', 'disconnected']);
    });
});

describe('force disconnect', () => {
    it('stops the session without logging out or archiving', async () => {
        const { manager, sockets, archived, events } = setup(true);
        await manager.connect(40, 'qr', null);
        expect(manager.disconnect(40)).toBe(true);
        expect(sockets[0]!.ended).toBe(1);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(archived).toEqual([]);
        expect(events.at(-1)).toMatchObject({ event: 'disconnected', data: { gave_up: true, reason: 'admin_disconnect' } });
        expect(manager.disconnect(999)).toBe(false);
    });
});

describe('profile photo', () => {
    it('sends the avatar URL with connected, and tolerates failures', async () => {
        const { manager, sockets, events } = setup();
        await manager.connect(50, 'qr', null);
        sockets[0]!.user = { id: '919876543210:2@s.whatsapp.net' };
        (sockets[0] as any).profilePictureUrl = async (jid: string) => (jid === '919876543210@s.whatsapp.net' ? 'https://pps.whatsapp.net/x.jpg' : undefined);
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();
        await tick();
        expect(events.at(-1)).toMatchObject({ event: 'connected', data: { avatar_url: 'https://pps.whatsapp.net/x.jpg' } });

        await manager.connect(51, 'qr', null);
        sockets[1]!.user = { id: '919876543211@s.whatsapp.net' };
        (sockets[1] as any).profilePictureUrl = async () => {
            throw new Error('item-not-found');
        };
        sockets[1]!.emit('connection.update', { connection: 'open' });
        await tick();
        await tick();
        expect(events.at(-1)).toMatchObject({ event: 'connected', data: { avatar_url: null } });
    });
});

describe('number check', () => {
    it('reports which phones are on WhatsApp, without sending anything', async () => {
        const { manager, sockets } = setup();
        const s = await manager.connect(60, 'qr', null);
        sockets[0]!.user = { id: '919876543210:2@s.whatsapp.net' };
        (sockets[0] as any).onWhatsApp = async (...jids: string[]) => jids.map((jid) => ({ jid, exists: jid.startsWith('9111') }));
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();

        expect(await s.checkNumbers(['+91 11111 11111', '919222222222', 'abc'])).toEqual({ '911111111111': true, '919222222222': false });
        expect(sockets[0]!.sent).toHaveLength(0);
    });
});

describe('inbox helpers', () => {
    it('reports media and calls, quotes replies, marks read and sends presence', async () => {
        const media: string[] = [];
        const { manager, sockets, events } = setup(false, { onMedia: (_n: number, id: string) => media.push(id) });
        const s = await manager.connect(70, 'qr', null);
        const sock = sockets[0]! as any;
        sock.user = { id: '919876543210:2@s.whatsapp.net' };
        const reads: unknown[] = [];
        const presence: unknown[] = [];
        sock.readMessages = async (keys: unknown[]) => void reads.push(...keys);
        sock.sendPresenceUpdate = async (type: string, jid: string) => void presence.push([type, jid]);
        sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();

        sockets[0]!.emit('messages.upsert', { type: 'notify', messages: [{ key: { id: 'M1', remoteJid: '919111111111@s.whatsapp.net' }, message: { imageMessage: { mimetype: 'image/jpeg', caption: 'Look', fileLength: 1234 } } }] });
        expect(events.at(-1)).toMatchObject({ event: 'message.incoming', data: { type: 'image', body: 'Look', media: { mime: 'image/jpeg', size: 1234 } } });
        expect(media).toEqual(['M1']);

        sockets[0]!.emit('call', [{ id: 'C1', from: '919111111111@s.whatsapp.net', status: 'offer' }]);
        expect(events.at(-1)).toMatchObject({ event: 'call.incoming', data: { call_id: 'C1', from: '919111111111' } });

        await s.markRead('919111111111', ['M1']);
        await s.presence('919111111111', 'composing');
        expect(reads).toEqual([{ remoteJid: '919111111111@s.whatsapp.net', id: 'M1', fromMe: false }]);
        expect(presence).toEqual([['composing', '919111111111@s.whatsapp.net']]);

        await s.sendContent('919111111111', { text: 'Yes' }, { quoted: { key: { id: 'M1' } } });
        expect(sockets[0]!.sent.at(-1)?.content).toEqual({ text: 'Yes' });
    });
});

describe('linked-device name (white-label partners)', () => {
    it('accepts a clean brand name and drops anything else', async () => {
        const { parseOverrides } = await import('../src/manager.js');
        expect(parseOverrides({ browser_name: 'Sharma Connect' }).browserName).toBe('Sharma Connect');
        expect(parseOverrides({ browser_name: '<b>Evil</b>\n' }).browserName).toBe('bEvilb');
        expect(parseOverrides({ browser_name: 'x'.repeat(80) }).browserName).toHaveLength(40);
        expect(parseOverrides({}).browserName).toBeUndefined();
        expect(parseOverrides({ browser_name: '   ' }).browserName).toBeUndefined();
    });
});

describe('typing and presence', () => {
    beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] }));
    afterEach(() => vi.useRealTimers());

    const connected = async (id: number) => {
        const env = setup(true);
        const s = await env.manager.connect(id, 'qr', null);
        const sock = env.sockets[0]! as any;
        const calls: string[] = [];
        sock.sendPresenceUpdate = async (type: string, jid: string) => void calls.push(`${type}:${jid}`);
        sock.presenceSubscribe = async (jid: string) => void calls.push(`subscribe:${jid}`);
        const origSend = sock.sendMessage.bind(sock);
        sock.sendMessage = async (jid: string, content: Record<string, unknown>) => {
            calls.push(`send:${jid}`);
            return origSend(jid, content);
        };
        env.sockets[0]!.emit('connection.update', { connection: 'open' });
        await tick();

        return { ...env, s, sock, calls };
    };

    it('shows typing for the given time, sends, then stops typing', async () => {
        const { s, calls } = await connected(80);
        const done = s.sendWithTyping('919111111111', { text: 'Hi there' }, undefined, { ms: 1500, state: 'composing' });
        await vi.advanceTimersByTimeAsync(0);
        expect(calls).toEqual(['subscribe:919111111111@s.whatsapp.net', 'composing:919111111111@s.whatsapp.net']);
        await vi.advanceTimersByTimeAsync(1499);
        expect(calls).not.toContain('send:919111111111@s.whatsapp.net');
        await vi.advanceTimersByTimeAsync(1);
        await done;
        expect(calls.slice(2)).toEqual(['send:919111111111@s.whatsapp.net', 'paused:919111111111@s.whatsapp.net']);
    });

    it('uses "recording" for voice notes, caps the wait at 5 s and still sends when presence fails', async () => {
        const { s, sock, calls } = await connected(81);
        sock.sendPresenceUpdate = async () => {
            throw new Error('presence failed');
        };
        const done = s.sendWithTyping('919111111111', { text: 'x' }, undefined, { ms: 60000, state: 'recording' });
        await vi.advanceTimersByTimeAsync(5000);
        expect(await done).not.toBeNull();
        expect(calls).toContain('send:919111111111@s.whatsapp.net');

        const { s: s2, calls: c2 } = await connected(82);
        const rec = s2.sendWithTyping('919222222222', { text: 'y' }, undefined, { ms: 900, state: 'recording' });
        await vi.advanceTimersByTimeAsync(900);
        await rec;
        expect(c2).toContain('recording:919222222222@s.whatsapp.net');
    });

    it('forwards the contact\'s presence once per change', async () => {
        const { sockets, events } = await connected(83);
        const emit = (state: string, lastSeen?: number) => sockets[0]!.emit('presence.update', { id: '919111111111@s.whatsapp.net', presences: { '919111111111@s.whatsapp.net': { lastKnownPresence: state, lastSeen } } });
        emit('composing');
        emit('composing');
        emit('paused');
        emit('unavailable', 1700000000);
        sockets[0]!.emit('presence.update', { id: '1203630@g.us', presences: { x: { lastKnownPresence: 'composing' } } });
        const p = events.filter((e) => e.event === 'presence').map((e) => e.data);
        expect(p).toEqual([
            { from: '919111111111', state: 'composing', last_seen: null },
            { from: '919111111111', state: 'paused', last_seen: null },
            { from: '919111111111', state: 'unavailable', last_seen: 1700000000 },
        ]);
    });
});
