import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { EngineEvent } from "../src/callbacks.js";
import { SessionManager } from "../src/manager.js";
import type { SocketFactory } from "../src/session.js";
import { captureLogger, FakeSocket, tick } from "./helpers.js";

/** A fake socket with Baileys' raw ws frames and a ping (query) that can be made to fail. */
class HealthSocket extends FakeSocket {
    frames = { listeners: [] as ((f: any) => void)[] };
    ws = {
        on: (_e: string, l: (f: any) => void) =>
            void this.frames.listeners.push(l),
    };
    pingFails = false;
    pings = 0;
    statusFails = false;
    statusQueries: string[] = [];
    async fetchStatus(jid: string) {
        this.statusQueries.push(jid);
        if (this.statusFails) {
            throw new Error("timed out");
        }

        return [{ id: jid, status: { status: "Hey there" } }];
    }
    async query() {
        this.pings++;
        if (this.pingFails) {
            throw new Error("timed out");
        }

        return {};
    }
    frame(tag: string, attrs: Record<string, string> = {}) {
        this.frames.listeners.forEach((l) => l({ tag, attrs }));
    }
}

function setup() {
    const sockets: HealthSocket[] = [];
    const repaired: string[] = [];
    const archived: string[] = [];
    const device = { linked: true as boolean | null };
    const events: { id: number; event: EngineEvent; data: any }[] = [];
    const factory: SocketFactory = async () => {
        const socket = new HealthSocket();
        sockets.push(socket);

        return {
            socket,
            sessionId: 1,
            registered: true,
            archive: async (r) => void archived.push(r),
            repair: async (jid) => void repaired.push(jid),
            linked: async () => device.linked,
        };
    };
    const { log } = captureLogger();
    const manager = new SessionManager(
        factory,
        (id, event, data) => events.push({ id, event, data }),
        log,
        {
            reconnect: { baseMs: 1000, maxMs: 60000, maxAttempts: 3 },
            qrMaxRefreshes: 2,
            pairingTimeoutMs: 120000,
            random: () => 0.5,
        },
    );

    return { manager, sockets, events, repaired, archived, device };
}

async function open(s: HealthSocket) {
    s.user = { id: "919152346237:3@s.whatsapp.net" };
    s.emit("connection.update", { connection: "open" });
    await tick();
    await tick();
}

describe('Socket health (real "connected")', () => {
    beforeEach(() =>
        vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] }),
    );
    afterEach(() => vi.useRealTimers());

    it("silent socket whose ping fails is soft-reconnected (same login, shown as reconnecting); a live one is left alone", async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        expect(session.status).toBe("connected");
        expect(sockets[0]!.pings).toBe(1); // connected only after a ping answered

        // Frames keep arriving: healthy, nothing happens.
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame("iq");
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(1);

        // Silent for 3+ minutes and the ping fails -> soft reconnect.
        sockets[0]!.pingFails = true;
        await vi.advanceTimersByTimeAsync(240000);

        expect(sockets).toHaveLength(2);
        expect(sockets[0]!.ended).toBe(1);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(events.find((e) => e.event === "disconnected")).toMatchObject({
            data: { will_retry: true, reason: "stale_socket" },
        });
        expect(
            events.find((e) => e.event === "disconnected")!.data.down_since,
        ).toBeTruthy();
        expect(session.status).toBe("connecting");

        await open(sockets[1]!);
        expect(session.status).toBe("connected");
    });

    it("a chat message stuck in Baileys for 3 minutes triggers a soft reconnect; delivered ones and statuses do not", async () => {
        const { manager, sockets, events } = setup();
        await manager.connect(5, "qr", null);
        await open(sockets[0]!);

        sockets[0]!.frame("message", { from: "919111111111@s.whatsapp.net" });
        sockets[0]!.emit("messages.upsert", { type: "notify", messages: [] });
        sockets[0]!.frame("message", { from: "status@broadcast" });
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame("iq");
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(1);

        sockets[0]!.frame("message", { from: "919111111111@s.whatsapp.net" });
        for (let i = 0; i < 8; i++) {
            sockets[0]!.frame("iq");
            await vi.advanceTimersByTimeAsync(30000);
        }
        expect(sockets).toHaveLength(2);
        expect(events.find((e) => e.event === "disconnected")).toMatchObject({
            data: { reason: "stalled" },
        });
    });

    it("a socket that never answers its first ping is not reported connected", async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(7, "qr", null);
        sockets[0]!.pingFails = true;
        await open(sockets[0]!);

        expect(session.status).toBe("connecting");
        expect(events.some((e) => e.event === "connected")).toBe(false);
        await vi.advanceTimersByTimeAsync(5000);
        expect(sockets).toHaveLength(2);
    });

    it("repeated decrypt failures from one contact reset only that contact session (no logout)", async () => {
        const { manager, sockets, repaired } = setup();
        await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        const stub = (jid: string, err: string) => ({
            key: { remoteJid: jid, id: "X", fromMe: false },
            messageStubType: 2,
            messageStubParameters: [err],
        });

        sockets[0]!.emit("messages.upsert", {
            type: "notify",
            messages: [stub("919111111111@s.whatsapp.net", "Bad MAC")],
        });
        sockets[0]!.emit("messages.upsert", {
            type: "notify",
            messages: [
                stub(
                    "120363000000000000@g.us",
                    "No session found to decrypt message",
                ),
            ],
        });
        expect(repaired).toEqual([]);
        sockets[0]!.emit("messages.upsert", {
            type: "notify",
            messages: [stub("919111111111@s.whatsapp.net", "Bad MAC")],
        });
        await tick();

        expect(repaired).toEqual(["919111111111@s.whatsapp.net"]);
        expect(sockets[0]!.loggedOut).toBe(0);
        expect(sockets).toHaveLength(1);
    });

    it("a linked device WhatsApp dropped (logs in, answers pings, receives nothing) is never shown connected: one soft reconnect, then re-link needed", async () => {
        const { manager, sockets, events, archived, device } = setup();
        const session = await manager.connect(3, "qr", null);
        device.linked = false;
        await open(sockets[0]!);

        expect(events.some((e) => e.event === "connected")).toBe(false);
        expect(events.at(-1)).toMatchObject({
            event: "disconnected",
            data: { will_retry: true, reason: "not_receiving" },
        });
        await vi.advanceTimersByTimeAsync(5000);
        expect(sockets).toHaveLength(2);

        await open(sockets[1]!);
        expect(session.status).toBe("logged_out");
        expect(events.at(-1)).toMatchObject({
            event: "logged_out",
            data: { reason: "relink_needed" },
        });
        expect(archived).toEqual(["device_unlinked"]);
        expect(sockets[1]!.loggedOut).toBe(0); // never a logout call: the login is just not used any more
        await vi.advanceTimersByTimeAsync(600000);
        expect(sockets).toHaveLength(2);
    });

    it("silence alone is normal: a number quiet for 30 min (no other number active) is probed silently, re-probed every 30 min, never reconnected, nothing sent", async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        const minute = async () => {
            sockets[0]!.frame("iq"); // keep-alives only: no customer writes
            await vi.advanceTimersByTimeAsync(60000);
        };

        for (let i = 0; i < 29; i++) await minute();
        expect(sockets[0]!.statusQueries).toEqual([]);
        for (let i = 0; i < 3; i++) await minute();
        expect(sockets[0]!.statusQueries).toEqual([
            "919152346237@s.whatsapp.net",
        ]); // own JID
        for (let i = 0; i < 31; i++) await minute();
        expect(sockets[0]!.statusQueries).toHaveLength(2);

        expect(events.some((e) => e.event === "disconnected")).toBe(false);
        expect(sockets).toHaveLength(1);
        expect(sockets[0]!.sent).toEqual([]); // never a test / heartbeat message
        expect(session.snapshot()).toMatchObject({
            alarms: [],
            last_probe: { ok: true, linked: true, answered: true },
        });
    });

    it("a probe that fails gets one soft reconnect and an immediate re-probe; failing again is evidence (probe_failed), no reconnect loop", async () => {
        const { manager, sockets, events } = setup();
        const session = await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        sockets[0]!.statusFails = true;
        for (let i = 0; i < 32; i++) {
            sockets[0]!.frame("iq");
            await vi.advanceTimersByTimeAsync(60000);
        }
        expect(events.find((e) => e.event === "disconnected")).toMatchObject({
            data: { reason: "probe_failed" },
        });
        expect(session.alarms()).toEqual([]); // one failure is not evidence yet
        expect(sockets).toHaveLength(2);

        sockets[1]!.statusFails = true;
        await open(sockets[1]!);
        await vi.advanceTimersByTimeAsync(31000);
        expect(sockets[1]!.statusQueries).toHaveLength(1); // probed right after the reconnect, not 30 min later
        expect(session.alarms()).toMatchObject([{ type: "probe_failed" }]);
        expect(session.status).toBe("connected");

        for (let i = 0; i < 40; i++) {
            sockets[1]!.frame("iq");
            await vi.advanceTimersByTimeAsync(60000);
        }
        expect(sockets).toHaveLength(2); // no further reconnects

        sockets[1]!.frame("message", { from: "919111111111@s.whatsapp.net" }); // WhatsApp delivers again
        expect(session.alarms()).toEqual([]);
    });

    it("outbound messages without any delivery receipt for 15 min (3+, to 2+ chats) are evidence; one receipt clears it", async () => {
        const { manager, sockets } = setup();
        const session = await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        await session.sendText("919111111111", "a");
        await session.sendText("919222222222", "b");
        await session.sendText("919111111111", "c");
        await vi.advanceTimersByTimeAsync(14 * 60000);
        expect(session.alarms()).toEqual([]);
        await vi.advanceTimersByTimeAsync(60000);
        expect(session.alarms()).toMatchObject([{ type: "no_receipts" }]);

        sockets[0]!.emit("messages.update", [
            { key: { id: "WAMID1", fromMe: true }, update: { status: 3 } },
        ]);
        expect(session.alarms()).toEqual([]);

        // One contact whose phone is off is not evidence.
        for (const t of ["x", "y", "z"])
            await session.sendText("919333333333", t);
        await vi.advanceTimersByTimeAsync(20 * 60000);
        expect(session.alarms()).toEqual([]);
    });

    it("5+ undecryptable messages in 10 min are evidence (decrypt_errors); fewer, or spread out, are not", async () => {
        const { manager, sockets } = setup();
        const session = await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        const stub = (jid: string) => ({
            key: { remoteJid: jid, id: "X", fromMe: false },
            messageStubType: 2,
            messageStubParameters: ["No session found to decrypt message"],
        });
        for (let i = 0; i < 4; i++)
            sockets[0]!.emit("messages.upsert", {
                type: "notify",
                messages: [stub(`12036300000000000${i}@g.us`)],
            });
        expect(session.alarms()).toEqual([]);
        await vi.advanceTimersByTimeAsync(11 * 60000);
        sockets[0]!.emit("messages.upsert", {
            type: "notify",
            messages: [stub("919111111111@s.whatsapp.net")],
        });
        expect(session.alarms()).toEqual([]);
        for (let i = 0; i < 4; i++)
            sockets[0]!.emit("messages.upsert", {
                type: "notify",
                messages: [stub("919222222222@s.whatsapp.net")],
            });
        expect(session.alarms()).toMatchObject([{ type: "decrypt_errors" }]);
        expect(session.snapshot().alarms).toHaveLength(1);
    });

    it("a quiet number dropped from the device list: one soft reconnect, then re-link needed", async () => {
        const { manager, sockets, events, device } = setup();
        await manager.connect(3, "qr", null);
        await open(sockets[0]!);
        device.linked = false;
        for (let i = 0; i < 32; i++) {
            sockets[0]!.frame("iq");
            await vi.advanceTimersByTimeAsync(60000);
        }
        expect(events.find((e) => e.event === "disconnected")).toMatchObject({
            id: 3,
            data: { reason: "not_receiving" },
        });
    });
});
