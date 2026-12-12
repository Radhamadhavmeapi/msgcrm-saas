import type { Delivery } from "./content.js";
import { interactiveMessage, isInteractive, plain } from "./content.js";
import type { InteractiveSend } from "./content.js";
import type { Logger } from "pino";
import { backoffDelay } from "./backoff.js";
import type { ReconnectGate } from "./reconnect-gate.js";
import type { Notify } from "./callbacks.js";

export type ConnectMethod = "qr" | "pairing_code";
export type SessionStatus =
    | "idle"
    | "connecting"
    | "qr"
    | "pairing"
    | "connected"
    | "disconnected"
    | "logged_out"
    | "stopped";

/** The parts of a Baileys socket this class uses (lets tests pass a fake). */
export interface SocketLike {
    ev: { on(event: string, listener: (arg: any) => void): void };
    user?: { id?: string; name?: string; lid?: string } | undefined;
    end(error?: Error): void;
    logout(msg?: string): Promise<void>;
    requestPairingCode(phone: string): Promise<string>;
    sendMessage(
        jid: string,
        content: Record<string, unknown>,
        options?: Record<string, unknown>,
    ): Promise<{ key?: { id?: string | null } } | undefined>;
    sendPresenceUpdate?(
        type:
            "available" | "unavailable" | "composing" | "recording" | "paused",
        jid?: string,
    ): Promise<void>;
    presenceSubscribe?(jid: string): Promise<void>;
    readMessages?(
        keys: { remoteJid: string; id: string; fromMe: boolean }[],
    ): Promise<void>;
    rejectCall?(callId: string, callFrom: string): Promise<void>;
    profilePictureUrl?(
        jid: string,
        type?: "image" | "preview",
        timeoutMs?: number,
    ): Promise<string | undefined>;
    onWhatsApp?(
        ...jids: string[]
    ): Promise<{ jid: string; exists: unknown }[] | undefined>;
    /** USync status ("about") query: used on our own JID as the quiet-number probe (any answer = WhatsApp serves this device). */
    fetchStatus?(...jids: string[]): Promise<any>;
    relayMessage?(
        jid: string,
        message: Record<string, unknown>,
        options: { messageId: string },
    ): Promise<unknown>;
    /** Raw WebSocket: every decoded frame is emitted as 'frame' (health tracking). */
    ws?: { on(event: string, listener: (arg: any) => void): void };
    /** Raw IQ query (used for the health ping). */
    query?(
        node: { tag: string; attrs: Record<string, string>; content?: unknown },
        timeoutMs?: number,
    ): Promise<unknown>;
}

/** Builds the WAMessage for relayMessage (Baileys' generateWAMessageFromContent; injectable for tests). */
export type MessageBuilder = (
    jid: string,
    message: Record<string, unknown>,
    options: { userJid: string },
) => { key: { id?: string | null }; message?: Record<string, unknown> | null };

export type SocketFactory = (
    numberId: number,
    extra?: { browserName?: string },
) => Promise<{
    socket: SocketLike;
    sessionId: number;
    registered: boolean;
    archive: (reason: string) => Promise<void>;
    repair?: (jid: string) => Promise<void>;
    /** Is this linked device still on the account's device list at WhatsApp? null = could not tell. */
    linked?: () => Promise<boolean | null>;
}>;

/**
 * Real health of a "connected" socket (all ms):
 *  - stale: no frame at all from WhatsApp for `staleMs` (keep-alive replies arrive every 30 s on a live socket) -> ping; no answer -> soft reconnect;
 *  - stalled: a chat message reached the socket but Baileys has not delivered it after `stallMs` (its processing queue is stuck) -> soft reconnect;
 *  - "connected" is only reported after a ping succeeds on the freshly opened socket.
 * A soft reconnect keeps the saved login (no logout, no QR): the socket is closed and opened again with the same credentials.
 */
export type HealthOptions = {
    checkMs: number;
    staleMs: number;
    stallMs: number;
    pingTimeoutMs: number;
    stallCooldownMs: number;
    silentMs: number;
};

/**
 * silentMs: silence alone is normal (no customer wrote). A connected number that received nothing (message / receipt /
 * presence) for this long is probed silently, again every silentMs while quiet; nothing is ever sent to anyone:
 *  - still on WhatsApp's device list (USync devices of our own account), and
 *  - a status query to its own JID answers.
 * Probe OK -> nothing. Probe fails -> one soft reconnect, probed again right after it; fails again -> alarm `probe_failed`.
 * Not on the device list -> one soft reconnect; still not listed -> "re-link needed" (only a new QR link fixes it).
 */
export const DEFAULT_HEALTH: HealthOptions = {
    checkMs: 30000,
    staleMs: 180000,
    stallMs: 180000,
    pingTimeoutMs: 15000,
    stallCooldownMs: 600000,
    silentMs: 30 * 60000,
};

/** Evidence that a "connected" number does not work (shown in /status `alarms`; Laravel alerts on these, never on silence). */
export type AlarmType = "probe_failed" | "no_receipts" | "decrypt_errors";
export type Alarm = { type: AlarmType; since: string; detail: string };

/** Outbound: ≥ NO_RECEIPT_MIN 1:1 messages (to ≥ 2 chats) with no delivery receipt at all for NO_RECEIPT_MS -> `no_receipts`. */
export const NO_RECEIPT_MIN = 3;
export const NO_RECEIPT_MS = 15 * 60000;
/** DECRYPT_ALARM_MIN messages that could not be decrypted within DECRYPT_ALARM_MS -> `decrypt_errors`. */
export const DECRYPT_ALARM_MIN = 5;
export const DECRYPT_ALARM_MS = 10 * 60000;

/**
 * Stanzas that mean WhatsApp is delivering to this number. Not notifications: WhatsApp sends some to every socket at login,
 * even to a linked device it no longer delivers messages to.
 */
const INBOUND_TAGS = new Set([
    "message",
    "receipt",
    "presence",
    "chatstate",
    "call",
]);

/** Decryption errors that a fresh Signal session fixes (1:1 chats). */
const REPAIRABLE =
    /bad mac|no session|no matching sessions|invalid prekey|invalid message/i;

/** Failures from the same contact (within REPAIR_WINDOW_MS) before its session is reset. */
const REPAIR_AFTER = 2;
const REPAIR_WINDOW_MS = 30 * 60 * 1000;

export type SessionOptions = {
    /** spreadMs: extra random 0..spreadMs on every drop-reconnect, so numbers dropped together don't come back together. */
    reconnect: {
        baseMs: number;
        maxMs: number;
        maxAttempts: number;
        spreadMs?: number;
    };
    qrMaxRefreshes: number;
    /** Linked-device name for white-label partners (default: Chrome on Mac OS). */
    browserName?: string;
    pairingTimeoutMs: number;
    random?: () => number;
    /** Download + forward incoming media (index.ts wires Baileys' downloader and the upload callback). */
    onMedia?: (
        numberId: number,
        waMessageId: string,
        message: unknown,
        size: number,
    ) => void;
    /** Baileys' generateWAMessageFromContent (index.ts); interactive messages need it. */
    buildMessage?: MessageBuilder;
    /** Health watchdog timings (DEFAULT_HEALTH when omitted). */
    health?: Partial<HealthOptions>;
    /** Engine-wide limit for watchdog-started reconnects (set by SessionManager; none = unlimited, tests). */
    softGate?: ReconnectGate;
};

// Baileys DisconnectReason codes
const LOGGED_OUT = 401;
const FORBIDDEN = 403;
const BAD_SESSION = 500;
const RESTART_REQUIRED = 515;
const REPLACED = 440;
const TIMED_OUT = 408;
/** Consecutive 500 closes (no successful open between them) before the session counts as bad. */
const BAD_SESSION_LIMIT = 3;

const STATUS_MAP: Record<number, string> = {
    0: "failed",
    2: "sent",
    3: "delivered",
    4: "read",
    5: "read",
};

/** Text of a tapped native-flow button / list row (title, else id), for automation and Live Chat. */
const WRAPPERS = [
    "ephemeralMessage",
    "viewOnceMessage",
    "viewOnceMessageV2",
    "viewOnceMessageV2Extension",
    "documentWithCaptionMessage",
    "editedMessage",
];

/** The real content of a message: view-once, disappearing, edited and captioned-document messages wrap it. */
export function unwrapMessage(msg: any): any {
    let m = msg;
    for (let i = 0; i < 4 && m; i++) {
        const key = WRAPPERS.find((k) => m[k]?.message);
        if (!key) break;
        m = m[key].message;
    }
    return m;
}

const lines = (
    ...parts: (string | null | undefined | false)[]
): string | null => {
    const out = parts
        .map((p) => (typeof p === "string" ? p.trim() : ""))
        .filter((p) => p !== "");
    return out.length ? out.join("\n") : null;
};

/** "Title (id)" for a menu choice; just one of them when the other is missing or the same. */
const choice = (title: unknown, id: unknown): string | null => {
    const t = typeof title === "string" ? title.trim() : "";
    const i = typeof id === "string" ? id.trim() : "";
    return t && i && t.toLowerCase() !== i.toLowerCase()
        ? `${t} (${i})`
        : t || i || null;
};

const buttonLabel = (paramsJson: unknown): string | null => {
    try {
        const p = JSON.parse(String(paramsJson ?? "{}"));
        return p.display_text ?? p.title ?? null;
    } catch {
        return null;
    }
};

/**
 * Readable text for menus and menu replies: the chosen row / button as "Title (id)", and for list, button,
 * interactive and template messages their text plus the rows / buttons. Null when there is nothing to show.
 */
export function describeMessage(msg: any): string | null {
    if (!msg) return null;
    if (msg.listResponseMessage) {
        const r = msg.listResponseMessage;
        return choice(r.title, r.singleSelectReply?.selectedRowId);
    }
    if (msg.buttonsResponseMessage) {
        const r = msg.buttonsResponseMessage;
        return choice(r.selectedDisplayText, r.selectedButtonId);
    }
    if (msg.templateButtonReplyMessage) {
        const r = msg.templateButtonReplyMessage;
        return choice(r.selectedDisplayText, r.selectedId);
    }
    if (msg.interactiveResponseMessage) {
        const r = msg.interactiveResponseMessage;
        try {
            const p = JSON.parse(
                r.nativeFlowResponseMessage?.paramsJson ?? "{}",
            );
            return (
                choice(p.title ?? p.display_text ?? r.body?.text, p.id) ??
                r.body?.text ??
                null
            );
        } catch {
            return r.body?.text ?? null;
        }
    }
    if (msg.listMessage) {
        const l = msg.listMessage;
        const rows = (l.sections ?? []).flatMap((sec: any) => [
            sec.title ? `*${sec.title}*` : null,
            ...(sec.rows ?? []).map((r: any) =>
                r.title
                    ? `• ${r.title}${r.description ? ` — ${r.description}` : ""}`
                    : null,
            ),
        ]);
        return lines(
            l.title,
            l.description,
            ...rows,
            l.footerText,
            l.buttonText ? `[${l.buttonText}]` : null,
        );
    }
    if (msg.buttonsMessage) {
        const b = msg.buttonsMessage;
        return lines(
            b.text,
            b.contentText,
            b.footerText,
            ...(b.buttons ?? []).map((x: any) =>
                x.buttonText?.displayText
                    ? `▫️ ${x.buttonText.displayText}`
                    : null,
            ),
        );
    }
    if (msg.interactiveMessage) {
        const i = msg.interactiveMessage;
        return lines(
            i.header?.title,
            i.body?.text,
            i.footer?.text,
            ...(i.nativeFlowMessage?.buttons ?? []).map((x: any) => {
                const label = buttonLabel(x.buttonParamsJson);
                return label ? `▫️ ${label}` : null;
            }),
        );
    }
    if (msg.templateMessage) {
        const t =
            msg.templateMessage.hydratedTemplate ??
            msg.templateMessage.hydratedFourRowTemplate ??
            msg.templateMessage.interactiveMessageTemplate ??
            {};
        return lines(
            t.hydratedTitleText,
            t.hydratedContentText ?? t.body?.text,
            t.hydratedFooterText,
            ...(t.hydratedButtons ?? []).map((x: any) => {
                const label =
                    x.quickReplyButton?.displayText ??
                    x.urlButton?.displayText ??
                    x.callButton?.displayText;
                return label ? `▫️ ${label}` : null;
            }),
        );
    }
    return null;
}

export type TypingState = "composing" | "recording";

const cut = (v: unknown, max: number): string | undefined =>
    typeof v === "string" && v.trim() !== ""
        ? v.trim().slice(0, max)
        : undefined;

/**
 * Structured content of a menu (list / buttons / interactive / template) or a menu reply, so Live Chat can draw it like
 * WhatsApp does: header, body, footer, button rows, list sections. Null for other messages.
 */
export function interactiveOf(msg: any): Record<string, unknown> | null {
    if (!msg) return null;
    const btns = (arr: any[], f: (x: any) => Record<string, unknown> | null) =>
        arr.map(f).filter(Boolean).slice(0, 10);
    if (msg.listResponseMessage) {
        const r = msg.listResponseMessage;
        return {
            kind: "reply",
            choice: {
                title: cut(r.title, 100),
                id: cut(r.singleSelectReply?.selectedRowId, 200),
            },
        };
    }
    if (msg.buttonsResponseMessage) {
        const r = msg.buttonsResponseMessage;
        return {
            kind: "reply",
            choice: {
                title: cut(r.selectedDisplayText, 100),
                id: cut(r.selectedButtonId, 200),
            },
        };
    }
    if (msg.templateButtonReplyMessage) {
        const r = msg.templateButtonReplyMessage;
        return {
            kind: "reply",
            choice: {
                title: cut(r.selectedDisplayText, 100),
                id: cut(r.selectedId, 200),
            },
        };
    }
    if (msg.interactiveResponseMessage) {
        const r = msg.interactiveResponseMessage;
        let p: any = {};
        try {
            p = JSON.parse(r.nativeFlowResponseMessage?.paramsJson ?? "{}");
        } catch {
            p = {};
        }
        return {
            kind: "reply",
            choice: {
                title: cut(p.title ?? p.display_text ?? r.body?.text, 100),
                id: cut(p.id, 200),
            },
        };
    }
    if (msg.listMessage) {
        const l = msg.listMessage;
        return {
            kind: "list",
            header: cut(l.title, 60),
            body: cut(l.description, 1024) ?? "",
            footer: cut(l.footerText, 60),
            button_text: cut(l.buttonText, 20) ?? "Options",
            sections: (l.sections ?? [])
                .slice(0, 10)
                .map((sec: any) => ({
                    title: cut(sec.title, 24),
                    rows: (sec.rows ?? [])
                        .slice(0, 10)
                        .map((r: any) => ({
                            id: cut(r.rowId, 200),
                            title: cut(r.title, 24) ?? "",
                            description: cut(r.description, 72),
                        })),
                })),
        };
    }
    if (msg.buttonsMessage) {
        const b = msg.buttonsMessage;
        return {
            kind: "buttons",
            body: cut(b.contentText ?? b.text, 1024) ?? "",
            footer: cut(b.footerText, 60),
            buttons: btns(b.buttons ?? [], (x) =>
                x.buttonText?.displayText
                    ? {
                          title: cut(x.buttonText.displayText, 25),
                          id: cut(x.buttonId, 200),
                      }
                    : null,
            ),
        };
    }
    if (msg.interactiveMessage) {
        const i = msg.interactiveMessage;
        const flow = (i.nativeFlowMessage?.buttons ?? []) as any[];
        const parsed = flow.map((x) => {
            try {
                return {
                    name: x.name as string,
                    p: JSON.parse(x.buttonParamsJson ?? "{}"),
                };
            } catch {
                return { name: x.name as string, p: {} as any };
            }
        });
        const select = parsed.find((x) => x.name === "single_select");
        if (select) {
            return {
                kind: "list",
                header: cut(i.header?.title, 60),
                body: cut(i.body?.text, 1024) ?? "",
                footer: cut(i.footer?.text, 60),
                button_text: cut(select.p.title, 20) ?? "Options",
                sections: (select.p.sections ?? [])
                    .slice(0, 10)
                    .map((sec: any) => ({
                        title: cut(sec.title, 24),
                        rows: (sec.rows ?? [])
                            .slice(0, 10)
                            .map((r: any) => ({
                                id: cut(r.id, 200),
                                title: cut(r.title, 24) ?? "",
                                description: cut(r.description, 72),
                            })),
                    })),
            };
        }
        const buttons = btns(parsed, (x) => {
            const title = cut(x.p.display_text, 25);
            if (!title) return null;
            return x.name === "cta_url"
                ? { type: "url", title, url: cut(x.p.url, 2000) }
                : x.name === "cta_copy"
                  ? { type: "copy", title, code: cut(x.p.copy_code, 60) }
                  : x.name === "cta_call"
                    ? { type: "call", title, phone: cut(x.p.phone_number, 20) }
                    : { title, id: cut(x.p.id, 200) };
        });
        return {
            kind: buttons.some((b: any) => b.type) ? "cta" : "buttons",
            header: cut(i.header?.title, 60),
            body: cut(i.body?.text, 1024) ?? "",
            footer: cut(i.footer?.text, 60),
            buttons,
        };
    }
    if (msg.templateMessage) {
        const t =
            msg.templateMessage.hydratedTemplate ??
            msg.templateMessage.hydratedFourRowTemplate ??
            {};
        const buttons = btns(t.hydratedButtons ?? [], (x) =>
            x.urlButton
                ? {
                      type: "url",
                      title: cut(x.urlButton.displayText, 25),
                      url: cut(x.urlButton.url, 2000),
                  }
                : x.callButton
                  ? {
                        type: "call",
                        title: cut(x.callButton.displayText, 25),
                        phone: cut(x.callButton.phoneNumber, 20),
                    }
                  : x.quickReplyButton
                    ? {
                          title: cut(x.quickReplyButton.displayText, 25),
                          id: cut(x.quickReplyButton.id, 200),
                      }
                    : null,
        );
        return {
            kind: buttons.some((b: any) => b.type) ? "cta" : "buttons",
            header: cut(t.hydratedTitleText, 60),
            body: cut(t.hydratedContentText, 1024) ?? "",
            footer: cut(t.hydratedFooterText, 60),
            buttons,
        };
    }
    return null;
}

/** Location pin or contact card details, so Live Chat can draw them. Null for other messages. */
export function metaOf(msg: any): Record<string, unknown> | null {
    const loc = msg?.locationMessage ?? msg?.liveLocationMessage;
    if (
        loc &&
        Number.isFinite(Number(loc.degreesLatitude)) &&
        Number.isFinite(Number(loc.degreesLongitude))
    ) {
        return {
            lat: Number(loc.degreesLatitude),
            lng: Number(loc.degreesLongitude),
            name: cut(loc.name, 200) ?? null,
            address: cut(loc.address, 300) ?? null,
            live: Boolean(msg.liveLocationMessage),
        };
    }
    const card =
        msg?.contactMessage ?? msg?.contactsArrayMessage?.contacts?.[0];
    if (card) {
        const phone =
            /waid=(\d{6,15})/.exec(String(card.vcard ?? ""))?.[1] ??
            /TEL[^:]*:\+?([\d\s-]{6,20})/
                .exec(String(card.vcard ?? ""))?.[1]
                ?.replace(/\D/g, "") ??
            null;
        return { name: cut(card.displayName, 100) ?? null, phone };
    }
    return null;
}

/** The id of the message this one replies to (quoted), if any. */
export function quotedIdOf(msg: any): string | null {
    for (const v of Object.values(msg ?? {})) {
        const id = (v as any)?.contextInfo?.stanzaId;
        if (typeof id === "string" && id.length > 0 && id.length <= 128)
            return id;
    }
    return null;
}

export function phoneFromJid(jid: string | undefined | null): string | null {
    const m = jid?.match(/^(\d{6,15})(?::\d+)?@s\.whatsapp\.net$/);

    return m ? (m[1] as string) : null;
}

/**
 * One WhatsApp number: owns its Baileys socket, reconnects with backoff, reports everything to
 * Laravel through `notify`. Never logs message content; phones are masked by the logger.
 */
export class Session {
    status: SessionStatus = "idle";
    phone: string | null = null;
    connectedAt: Date | null = null;
    lastError: string | null = null;
    private socket: SocketLike | null = null;
    /** Groups whose messages Laravel wants (moderation / keyword replies). Others are never forwarded. */
    private watchedGroups = new Set<string>();
    private attempts = 0;
    /** Consecutive 500 closes without a successful open in between. */
    private badSessionCloses = 0;
    private qrCount = 0;
    private pairingRequested = false;
    private timer: NodeJS.Timeout | null = null;
    private stopping = false;
    private generation = 0;
    /** Health: last frame of any kind, last inbound stanza, last successful ping (epoch ms). */
    lastFrameAt = 0;
    lastInboundAt: number | null = null;
    lastPingOkAt: number | null = null;
    /** First chat message received since Baileys last delivered one (null = nothing waiting). */
    private pendingSince: number | null = null;
    private healthTimer: NodeJS.Timeout | null = null;
    private lastSoftReconnectAt = 0;
    softReconnects = 0;
    private repair: ((jid: string) => Promise<void>) | null = null;
    private linkedCheck: (() => Promise<boolean | null>) | null = null;
    /** Last device-list answer (null = not checked / unknown). */
    linked: boolean | null = null;
    /** Consecutive "not on WhatsApp's device list" answers (reset when it is listed). */
    private unlinkedStrikes = 0;
    /** When this number started being watched: silence counts from here until something arrives (soft reconnects don't reset it). */
    private readonly watchSince = Date.now();
    private lastProbeAt = 0;
    /** Quiet-number probe: consecutive failures (a reconnect in between does not reset it), last result, probe right after a reconnect. */
    private probeFailures = 0;
    private probeDue = false;
    lastProbe: {
        at: string;
        ok: boolean;
        linked: boolean | null;
        answered: boolean;
    } | null = null;
    private probeFailedSince: number | null = null;
    /** 1:1 messages sent since the last delivery receipt (bounded). */
    private unconfirmed: { at: number; to: string }[] = [];
    private lastDeliveryAt: number | null = null;
    /** Every undecryptable message (any chat), for the decrypt_errors alarm. */
    private decryptTimes: number[] = [];
    private decryptFailures = new Map<string, number[]>();

    constructor(
        readonly numberId: number,
        private method: ConnectMethod,
        private pairingPhone: string | null,
        private readonly factory: SocketFactory,
        private readonly notify: Notify,
        private readonly log: Logger,
        private readonly opts: SessionOptions,
    ) {}

    snapshot() {
        const iso = (t: number | null) =>
            t ? new Date(t).toISOString() : null;

        return {
            number_id: this.numberId,
            status: this.status,
            phone: this.phone,
            connected_at: this.connectedAt?.toISOString() ?? null,
            last_error: this.lastError,
            method: this.method,
            last_frame_at: iso(this.lastFrameAt || null),
            last_inbound_at: iso(this.lastInboundAt),
            last_ping_ok_at: iso(this.lastPingOkAt),
            silent_since: iso(this.lastInboundAt ?? this.watchSince),
            linked: this.linked,
            soft_reconnects: this.softReconnects,
            last_probe: this.lastProbe,
            last_delivery_at: iso(this.lastDeliveryAt),
            alarms: this.alarms(),
        };
    }

    /** Evidence that this number does not work (never silence alone). */
    alarms(now = Date.now()): Alarm[] {
        const out: Alarm[] = [];
        const iso = (t: number) => new Date(t).toISOString();
        if (this.probeFailures >= 2 && this.probeFailedSince !== null) {
            out.push({
                type: "probe_failed",
                since: iso(this.probeFailedSince),
                detail: `Probe failed ${this.probeFailures} times in a row, also after a soft reconnect (device list / own status query got no answer).`,
            });
        }
        const u = this.unconfirmed;
        if (
            u.length >= NO_RECEIPT_MIN &&
            now - u[0]!.at >= NO_RECEIPT_MS &&
            new Set(u.map((m) => m.to)).size >= 2
        ) {
            out.push({
                type: "no_receipts",
                since: iso(u[0]!.at),
                detail: `${u.length} messages sent to ${new Set(u.map((m) => m.to)).size} chats, no delivery receipt for ${Math.round((now - u[0]!.at) / 60000)} min.`,
            });
        }
        const d = (this.decryptTimes = this.decryptTimes.filter(
            (t) => now - t < DECRYPT_ALARM_MS,
        ));
        if (d.length >= DECRYPT_ALARM_MIN) {
            out.push({
                type: "decrypt_errors",
                since: iso(d[0]!),
                detail: `${d.length} messages could not be decrypted in the last 10 min.`,
            });
        }

        return out;
    }

    /** A 1:1 message went out: counts until a delivery receipt arrives (no_receipts alarm). */
    private trackSent(jid: string): void {
        this.unconfirmed.push({ at: Date.now(), to: jid });
        if (this.unconfirmed.length > 200) {
            this.unconfirmed.splice(0, this.unconfirmed.length - 200);
        }
    }

    async start(): Promise<void> {
        this.stopping = false;
        this.clearTimer();
        const gen = ++this.generation;
        this.status = "connecting";
        this.qrCount = 0;
        this.pairingRequested = false;

        const { socket, registered, archive, repair, linked } =
            await this.factory(this.numberId, {
                browserName: this.opts.browserName,
            });

        if (gen !== this.generation) {
            socket.end();

            return;
        }

        this.socket = socket;
        this.archive = archive;
        this.repair = repair ?? null;
        this.linkedCheck = linked ?? null;
        this.lastFrameAt = Date.now();
        this.pendingSince = null;

        if (registered) {
            // Restoring a linked device: no QR / pairing code needed.
            this.method = "qr";
            this.pairingPhone = null;
        }

        socket.ev.on(
            "connection.update",
            (u) => void this.onConnectionUpdate(u, gen, registered),
        );
        socket.ev.on("messages.upsert", (u) => {
            this.pendingSince = null; // Baileys delivered: its processing queue is moving
            this.onMessages(u);
        });
        socket.ws?.on(
            "frame",
            (frame) => gen === this.generation && this.onFrame(frame),
        );
        socket.ev.on("messages.update", (u) => this.onStatusUpdates(u));
        socket.ev.on("call", (calls) => this.onCalls(calls));
        socket.ev.on("presence.update", (u) => this.onPresence(u));
        socket.ev.on("group-participants.update", (u) =>
            this.onGroupParticipants(u),
        );
    }

    private archive: (reason: string) => Promise<void> = async () => undefined;

    private async onConnectionUpdate(
        u: {
            connection?: string;
            qr?: string;
            lastDisconnect?: { error?: any };
        },
        gen: number,
        registered: boolean,
    ): Promise<void> {
        if (gen !== this.generation) {
            return;
        }

        if (u.qr && !registered) {
            if (this.method === "pairing_code") {
                await this.requestPairingCode();
            } else {
                this.qrCount++;

                if (this.qrCount > this.opts.qrMaxRefreshes) {
                    this.log.info(
                        { numberId: this.numberId },
                        "qr not scanned in time",
                    );
                    this.giveUp("qr_timeout");

                    return;
                }

                this.status = "qr";
                this.notify(this.numberId, "qr", {
                    qr: u.qr,
                    refresh: this.qrCount,
                    expires_in: 20,
                });
            }
        }

        if (u.connection === "open") {
            // "Connected" only when the socket also answers a ping.
            if (!(await this.ping()) && gen === this.generation) {
                this.softReconnect("ping_failed", Date.now(), true);

                return;
            }
            if (gen !== this.generation) {
                return;
            }
            // Still a linked device of this account? (a dropped one can log in and answer pings but receives nothing)
            if (
                (await this.checkLinked()) === false &&
                gen === this.generation
            ) {
                this.onUnlinked(Date.now());

                return;
            }
            if (gen !== this.generation) {
                return;
            }
            this.clearTimer();
            this.attempts = 0;
            this.badSessionCloses = 0;
            this.status = "connected";
            this.connectedAt = new Date();
            this.lastError = null;
            this.phone = phoneFromJid(this.socket?.user?.id);
            this.log.info(
                { numberId: this.numberId, phone: this.phone },
                "connected",
            );
            this.scheduleHealth(gen);
            const avatar = await this.profilePhoto();
            this.notify(this.numberId, "connected", {
                phone: this.phone,
                name: this.socket?.user?.name ?? null,
                avatar_url: avatar,
            });

            return;
        }

        if (u.connection === "close") {
            const code = Number(
                u.lastDisconnect?.error?.output?.statusCode ??
                    u.lastDisconnect?.error?.statusCode ??
                    0,
            );
            this.socket = null;
            this.stopHealth();

            if (this.stopping) {
                return;
            }

            await this.onClose(code, registered);
        }
    }

    private async onClose(code: number, registered = true): Promise<void> {
        if (code === TIMED_OUT && !registered) {
            // Never linked: WhatsApp ran out of QR codes / the pairing code expired (nobody scanned).
            // Reconnecting would only show new codes nobody looks at, so stop and let the customer press Connect.
            this.giveUp(
                this.method === "pairing_code"
                    ? "pairing_timeout"
                    : "qr_timeout",
            );

            return;
        }

        if (code === LOGGED_OUT) {
            // Unlinked from the phone (or we logged out): keep the auth state, archived.
            await this.archive("logged_out");
            this.status = "logged_out";
            this.log.info(
                { numberId: this.numberId },
                "logged out; auth state archived",
            );
            this.notify(this.numberId, "logged_out", { reason: "logged_out" });

            return;
        }

        if (code === RESTART_REQUIRED) {
            // Normal right after linking: reconnect at once with the new creds.
            await this.start();

            return;
        }

        if (code === BAD_SESSION) {
            // Baileys reports every unrecognised stream:error as 500, including transient ones
            // (e.g. an ack for a status update). Retry like any other drop; only archive the auth
            // state when the session cannot open again several times in a row.
            this.badSessionCloses++;

            if (this.badSessionCloses >= BAD_SESSION_LIMIT) {
                await this.archive("bad_session");
                this.giveUp("bad_session");

                return;
            }

            this.scheduleReconnect(code);

            return;
        }

        if (code === REPLACED || code === FORBIDDEN) {
            this.giveUp(code === REPLACED ? "replaced" : "forbidden");

            return;
        }

        this.scheduleReconnect(code);
    }

    private scheduleReconnect(code: number): void {
        if (this.attempts >= this.opts.reconnect.maxAttempts) {
            this.giveUp("max_retries");

            return;
        }

        const random = this.opts.random ?? Math.random;
        const delay =
            backoffDelay(
                this.attempts,
                this.opts.reconnect.baseMs,
                this.opts.reconnect.maxMs,
                random,
            ) + Math.round(random() * (this.opts.reconnect.spreadMs ?? 0));
        this.attempts++;
        this.status = "connecting";
        this.lastError = `closed_${code || "unknown"}`;
        this.log.warn(
            {
                numberId: this.numberId,
                closeCode: code,
                attempt: this.attempts,
                delayMs: delay,
            },
            "connection closed, reconnecting",
        ); // not 'code': the logger redacts that key (pairing codes)
        this.notify(this.numberId, "disconnected", {
            will_retry: true,
            attempt: this.attempts,
            retry_in_ms: delay,
            reason: this.lastError,
        });
        this.timer = setTimeout(
            () => void this.start().catch((err) => this.onStartError(err)),
            delay,
        );
    }

    onStartError(err: unknown): void {
        this.log.error(
            { numberId: this.numberId, err },
            "session start failed",
        );
        this.scheduleReconnect(0);
    }

    private giveUp(reason: string): void {
        this.clearTimer();
        this.stopHealth();
        this.stopping = true;
        this.socket?.end();
        this.socket = null;
        this.status = "disconnected";
        this.lastError = reason;
        this.log.warn({ numberId: this.numberId, reason }, "giving up");
        this.notify(this.numberId, "disconnected", {
            will_retry: false,
            gave_up: true,
            reason,
        });
    }

    private get health(): HealthOptions {
        return { ...DEFAULT_HEALTH, ...(this.opts.health ?? {}) };
    }

    /** Every decoded frame from WhatsApp (Baileys' ws 'frame' event). */
    private onFrame(frame: any): void {
        const now = Date.now();
        this.lastFrameAt = now;
        const tag =
            frame && !(frame instanceof Uint8Array)
                ? String(frame.tag ?? "")
                : "";

        if (!INBOUND_TAGS.has(tag)) {
            return;
        }

        this.lastInboundAt = now;
        if (tag === "message" && this.probeFailures > 0) {
            this.probeFailures = 0; // WhatsApp delivers to this device: the failed probe was the query, not the number
            this.probeFailedSince = null;
        }

        // Status updates are acked and dropped by Baileys (shouldIgnoreJid): they never reach messages.upsert.
        if (
            tag === "message" &&
            frame.attrs?.from !== "status@broadcast" &&
            this.pendingSince === null
        ) {
            this.pendingSince = now;
        }
    }

    /** One ping (IQ w:p) to WhatsApp; true when it answers in time. Sockets without query() (tests) count as healthy. */
    async ping(): Promise<boolean> {
        const socket = this.socket;

        if (!socket?.query) {
            return true;
        }

        try {
            await Promise.race([
                socket.query(
                    {
                        tag: "iq",
                        attrs: {
                            to: "s.whatsapp.net",
                            type: "get",
                            xmlns: "w:p",
                        },
                        content: [{ tag: "ping", attrs: {} }],
                    },
                    this.health.pingTimeoutMs,
                ),
                new Promise((_, reject) =>
                    setTimeout(
                        () => reject(new Error("ping_timeout")),
                        this.health.pingTimeoutMs + 1000,
                    ),
                ),
            ]);
            this.lastPingOkAt = Date.now();
            this.lastFrameAt = Math.max(this.lastFrameAt, this.lastPingOkAt);

            return true;
        } catch {
            return false;
        }
    }

    /** Probe: status query to our own JID (USync); any answer counts. Sockets without fetchStatus use the ping. */
    async selfQuery(): Promise<boolean> {
        const socket = this.socket;
        const own = socket?.user?.id?.replace(/:\d+@/, "@");
        if (!socket?.fetchStatus || !own) {
            return this.ping();
        }
        try {
            await Promise.race([
                socket.fetchStatus(own),
                new Promise((_, reject) =>
                    setTimeout(
                        () => reject(new Error("probe_timeout")),
                        this.health.pingTimeoutMs,
                    ),
                ),
            ]);
            this.lastPingOkAt = Date.now();

            return true;
        } catch {
            return false;
        }
    }

    private scheduleHealth(gen: number): void {
        this.stopHealth();
        this.healthTimer = setTimeout(
            () =>
                void this.checkHealth(gen).finally(
                    () =>
                        gen === this.generation &&
                        this.status === "connected" &&
                        this.scheduleHealth(gen),
                ),
            this.health.checkMs,
        );
    }

    private stopHealth(): void {
        if (this.healthTimer) {
            clearTimeout(this.healthTimer);
            this.healthTimer = null;
        }
    }

    /** Stale socket (silent, ping fails) or stuck processing -> soft reconnect. */
    async checkHealth(gen = this.generation): Promise<void> {
        if (
            gen !== this.generation ||
            this.status !== "connected" ||
            !this.socket
        ) {
            return;
        }

        const h = this.health;
        const now = Date.now();

        if (this.pendingSince !== null && now - this.pendingSince > h.stallMs) {
            if (
                now - this.lastSoftReconnectAt >= h.stallCooldownMs &&
                this.gate("stalled")
            ) {
                this.softReconnect("stalled", this.pendingSince);

                return;
            }
        }

        const quietSince = this.lastInboundAt ?? this.watchSince;
        if (
            this.probeDue ||
            (now - quietSince > h.silentMs &&
                now - this.lastProbeAt > h.silentMs)
        ) {
            this.probeDue = false;
            this.lastProbeAt = now;
            const linked = await this.checkLinked();
            const answered = linked !== false && (await this.selfQuery());

            if (gen !== this.generation || this.status !== "connected") {
                return;
            }
            this.lastProbe = {
                at: new Date(now).toISOString(),
                ok: linked !== false && answered,
                linked,
                answered,
            };
            if (linked === false) {
                this.onUnlinked(quietSince);

                return;
            }
            if (!answered) {
                this.probeFailures++;
                this.probeFailedSince ??= now;
                this.log.warn(
                    {
                        numberId: this.numberId,
                        failures: this.probeFailures,
                        quietMin: Math.round((now - quietSince) / 60000),
                    },
                    "quiet-number probe failed",
                );
                if (this.probeFailures >= 2) {
                    return; // evidence (alarm probe_failed): Laravel alerts; probed again every silentMs
                }
                if (this.gate("probe_failed")) {
                    this.probeDue = true; // probe again as soon as the new socket is up
                    this.softReconnect("probe_failed", quietSince);
                } else {
                    this.probeFailures--;
                    this.probeAgainIn(now);
                }

                return;
            }
            if (this.probeFailures > 0) {
                this.log.info(
                    { numberId: this.numberId, failures: this.probeFailures },
                    "quiet-number probe answers again",
                );
            }
            this.probeFailures = 0;
            this.probeFailedSince = null;
            this.log.info(
                {
                    numberId: this.numberId,
                    quietMin: Math.round((now - quietSince) / 60000),
                },
                "quiet but linked and answering: healthy",
            );
        }

        if (now - this.lastFrameAt > h.staleMs) {
            const since = this.lastFrameAt;
            const ok = await this.ping();

            if (
                !ok &&
                gen === this.generation &&
                this.status === "connected" &&
                this.gate("stale_socket")
            ) {
                this.softReconnect("stale_socket", since);
            }
        }
    }

    /**
     * Close this socket and open it again with the saved login (no logout, no QR). Laravel shows the number as
     * reconnecting and counts the time since `since` as downtime.
     */
    softReconnect(reason: string, since: number, withBackoff = false): void {
        const socket = this.socket;
        this.log.warn(
            { numberId: this.numberId, reason, silentMs: Date.now() - since },
            "unhealthy socket, soft reconnect",
        );
        this.lastSoftReconnectAt = Date.now();
        this.softReconnects++;
        this.generation++; // the old socket's close event is ignored
        this.socket = null;
        this.stopHealth();
        this.clearTimer();
        try {
            socket?.end(new Error(reason));
        } catch {
            // already closed
        }
        this.status = "connecting";
        this.lastError = reason;
        if (withBackoff && this.attempts >= this.opts.reconnect.maxAttempts) {
            this.giveUp(reason);

            return;
        }
        // A socket that never answers its first ping retries with backoff (attempts reset only on a healthy open).
        const delay = withBackoff
            ? backoffDelay(
                  this.attempts,
                  this.opts.reconnect.baseMs,
                  this.opts.reconnect.maxMs,
                  this.opts.random,
              )
            : 0;
        if (withBackoff) {
            this.attempts++;
        }
        this.notify(this.numberId, "disconnected", {
            will_retry: true,
            attempt: Math.max(1, this.attempts),
            retry_in_ms: delay,
            reason,
            down_since: new Date(since).toISOString(),
        });
        this.timer = setTimeout(
            () => void this.start().catch((err) => this.onStartError(err)),
            delay,
        );
    }

    /** Ask WhatsApp whether this device is still on the account's device list (null = could not tell: no action). */
    private async checkLinked(): Promise<boolean | null> {
        if (!this.linkedCheck) {
            return null;
        }
        try {
            const linked = await Promise.race([
                this.linkedCheck(),
                new Promise<null>((r) =>
                    setTimeout(() => r(null), this.health.pingTimeoutMs),
                ),
            ]);
            this.linked = linked;
            if (linked === true) {
                this.unlinkedStrikes = 0;
            }

            return linked;
        } catch {
            return null;
        }
    }

    /** Not on the device list: first time one soft reconnect ("not receiving"), again after it -> re-link needed. */
    private onUnlinked(since: number): void {
        this.unlinkedStrikes++;

        if (this.unlinkedStrikes >= 2) {
            void this.relinkNeeded();

            return;
        }

        if (!this.gate("not_receiving")) {
            this.unlinkedStrikes--; // not acted on: the next probe counts again
            this.probeAgainIn(Date.now());

            return;
        }

        this.softReconnect("not_receiving", since, true);
    }

    /** Engine-wide limit for reconnects the watchdog starts (ReconnectGate): false = postponed, logged. */
    private gate(reason: string): boolean {
        const g = this.opts.softGate;
        if (!g || g.tryAcquire()) {
            return true;
        }
        this.log.info(
            { numberId: this.numberId, reason, retryInMs: g.retryInMs() },
            "soft reconnect postponed: engine-wide limit (1 per 30 s, 3 per 10 min)",
        );

        return false;
    }

    /** A probe whose reconnect was postponed runs again once the gate may allow it (not a full silentMs later). */
    private probeAgainIn(now: number): void {
        const wait = Math.max(60_000, this.opts.softGate?.retryInMs() ?? 0);
        this.lastProbeAt = now - this.health.silentMs + wait;
    }

    /**
     * WhatsApp dropped this linked device: it can still log in but nothing is delivered to it. Stop it, archive the session
     * (kept, never deleted; not restored again) and tell Laravel: the customer sees "Re-link needed" with the Connect button.
     */
    private async relinkNeeded(): Promise<void> {
        this.log.warn(
            { numberId: this.numberId },
            "linked device dropped by WhatsApp: re-link needed",
        );
        this.stopping = true;
        this.clearTimer();
        this.stopHealth();
        this.generation++;
        const socket = this.socket;
        this.socket = null;
        try {
            socket?.end(new Error("relink_needed"));
        } catch {
            // already closed
        }
        await this.archive("device_unlinked").catch((err) =>
            this.log.error({ numberId: this.numberId, err }, "archive failed"),
        );
        this.status = "logged_out";
        this.lastError = "relink_needed";
        this.notify(this.numberId, "logged_out", { reason: "relink_needed" });
    }

    /**
     * A 1:1 message that could not be decrypted (Bad MAC / No session): after REPAIR_AFTER failures from the same contact,
     * reset our Signal session with them. Their phone then builds a fresh one (Baileys asks for a resend with our keys);
     * the number stays logged in.
     */
    private onDecryptFailure(jid: string, error: string): void {
        if (
            !this.repair ||
            !REPAIRABLE.test(error) ||
            !(jid.endsWith("@s.whatsapp.net") || jid.endsWith("@lid"))
        ) {
            return;
        }

        const now = Date.now();
        const recent = (this.decryptFailures.get(jid) ?? []).filter(
            (t) => now - t < REPAIR_WINDOW_MS,
        );
        recent.push(now);
        this.decryptFailures.set(jid, recent);

        if (this.decryptFailures.size > 1000) {
            this.decryptFailures.clear();
        }

        if (recent.length !== REPAIR_AFTER) {
            return; // repair once per burst
        }

        this.repair(jid).then(
            () =>
                this.log.warn(
                    { numberId: this.numberId, jid, error },
                    "decrypt failures: contact session reset",
                ),
            (err) =>
                this.log.error(
                    { numberId: this.numberId, jid, err },
                    "contact session reset failed",
                ),
        );
    }

    /** The number's own WhatsApp profile photo (best effort, never blocks for long). */
    private async profilePhoto(): Promise<string | null> {
        const jid = this.socket?.user?.id?.replace(/:\d+@/, "@");

        if (!jid || !this.socket?.profilePictureUrl) {
            return null;
        }

        try {
            return (
                (await Promise.race([
                    this.socket.profilePictureUrl(jid, "image", 4000),
                    new Promise<undefined>((r) =>
                        setTimeout(() => r(undefined), 4000),
                    ),
                ])) ?? null
            );
        } catch {
            return null; // no photo, or privacy settings hide it
        }
    }

    private async requestPairingCode(): Promise<void> {
        if (this.pairingRequested || !this.socket || !this.pairingPhone) {
            return;
        }

        this.pairingRequested = true;

        try {
            const code = await this.socket.requestPairingCode(
                this.pairingPhone,
            );
            this.status = "pairing";
            this.notify(this.numberId, "pairing_code", {
                code,
                expires_in: Math.round(this.opts.pairingTimeoutMs / 1000),
            });
            this.timer = setTimeout(
                () =>
                    this.status === "pairing" && this.giveUp("pairing_timeout"),
                this.opts.pairingTimeoutMs,
            );
        } catch (err) {
            this.log.error(
                { numberId: this.numberId, err },
                "pairing code request failed",
            );
            this.giveUp("pairing_failed");
        }
    }

    private onMessages(u: { type?: string; messages?: any[] }): void {
        // 'append' = delivered late (sent while this socket was reconnecting or down) or a retried decryption: real messages
        // that used to be dropped. Laravel de-duplicates by wa_message_id and skips auto-replies for stale ones (`offline`).
        if (u.type !== "notify" && u.type !== "append") {
            return;
        }

        for (const m of u.messages ?? []) {
            const key = m.key ?? {};

            // CIPHERTEXT stub (messageStubType 2): this message could not be decrypted.
            if (!key.fromMe && m.messageStubType === 2 && !m.message) {
                if (key.remoteJid !== "status@broadcast") {
                    this.decryptTimes.push(Date.now());
                    if (this.decryptTimes.length > 500) {
                        this.decryptTimes.splice(0, 250);
                    }
                }
                this.onDecryptFailure(
                    String(key.remoteJid ?? ""),
                    String(m.messageStubParameters?.[0] ?? ""),
                );
                continue;
            }

            if (key.fromMe || !m.message) {
                continue;
            }

            // Direct chats; groups only when watched (no status or newsletters). LID chats carry the phone in remoteJidAlt.
            const jid: string = key.remoteJid ?? "";
            const phone = phoneFromJid(jid) ?? phoneFromJid(key.remoteJidAlt);

            if (jid.endsWith("@g.us")) {
                if (this.watchedGroups.has(jid)) {
                    this.onGroupMessage(m);
                }
                continue;
            }
            if (!jid.endsWith("@s.whatsapp.net") && !jid.endsWith("@lid")) {
                continue;
            }

            const msg = unwrapMessage(m.message);
            if (!msg) {
                continue;
            }
            // A reaction to a message: not a message of its own, Live Chat shows it on the message it reacts to.
            if (msg.reactionMessage) {
                const r = msg.reactionMessage;
                if (phone && r.key?.id) {
                    this.notify(this.numberId, "message.reaction", {
                        from: phone,
                        wa_message_id: String(r.key.id),
                        emoji:
                            typeof r.text === "string"
                                ? r.text.slice(0, 16)
                                : "",
                    });
                }
                continue;
            }
            const type =
                msg.conversation || msg.extendedTextMessage
                    ? "text"
                    : (Object.keys(msg)
                          .find(
                              (k) =>
                                  k.endsWith("Message") &&
                                  k !== "senderKeyDistributionMessage",
                          )
                          ?.replace("Message", "") ?? "unknown");
            if (type === "protocol") {
                continue; // deletes, edits and chat settings: not a message to show
            }
            const body: string | null =
                msg.conversation ??
                msg.extendedTextMessage?.text ??
                msg.imageMessage?.caption ??
                msg.videoMessage?.caption ??
                msg.documentMessage?.caption ??
                describeMessage(msg) ??
                (msg.locationMessage
                    ? [
                          "📍",
                          msg.locationMessage.name,
                          msg.locationMessage.address,
                      ]
                          .filter(Boolean)
                          .join(" ")
                    : null) ??
                (msg.contactMessage?.displayName
                    ? `👤 ${msg.contactMessage.displayName}`
                    : null) ??
                msg.pollUpdateMessage?.vote?.selectedOptions?.[0] ??
                null;

            const media = [
                "image",
                "video",
                "audio",
                "document",
                "sticker",
                "ptv",
            ].includes(type)
                ? msg[`${type}Message`]
                : null;

            this.notify(this.numberId, "message.incoming", {
                wa_message_id: key.id,
                media: media
                    ? {
                          mime: media.mimetype ?? null,
                          file_name: media.fileName ?? null,
                          size: Number(media.fileLength ?? 0) || null,
                      }
                    : null,
                from: phone,
                from_jid: jid,
                push_name: m.pushName ?? null,
                type,
                body,
                timestamp: Number(
                    m.messageTimestamp ?? Math.floor(Date.now() / 1000),
                ),
                offline: u.type === "append",
                interactive: interactiveOf(msg),
                quoted_id: quotedIdOf(msg),
                meta: metaOf(msg),
            });

            if (media && this.opts.onMedia) {
                this.opts.onMedia(
                    this.numberId,
                    key.id,
                    m,
                    Number(media.fileLength ?? 0),
                );
            }
        }
    }

    setWatchedGroups(jids: string[]): number {
        this.watchedGroups = new Set(
            jids.filter((j) => /^[\d-]{5,40}@g\.us$/.test(j)).slice(0, 500),
        );

        return this.watchedGroups.size;
    }

    /** A message in a watched group: text + sender only (for moderation and keyword replies). */
    private onGroupMessage(m: any): void {
        const key = m.key ?? {};
        const msg = m.message ?? {};
        const participant: string = key.participant ?? "";
        const type =
            msg.conversation || msg.extendedTextMessage
                ? "text"
                : (Object.keys(msg)
                      .find((k) => k.endsWith("Message"))
                      ?.replace("Message", "") ?? "unknown");
        const body: string | null =
            msg.conversation ??
            msg.extendedTextMessage?.text ??
            msg.imageMessage?.caption ??
            msg.videoMessage?.caption ??
            msg.documentMessage?.caption ??
            null;

        this.notify(this.numberId, "group.message", {
            group_jid: key.remoteJid,
            wa_message_id: key.id,
            from:
                phoneFromJid(key.participantAlt) ??
                phoneFromJid(key.participantPn) ??
                phoneFromJid(participant),
            participant_jid: participant,
            push_name: m.pushName ?? null,
            type,
            body: body ? String(body).slice(0, 2000) : null,
            timestamp: Number(
                m.messageTimestamp ?? Math.floor(Date.now() / 1000),
            ),
        });
    }

    /** Joins, leaves, promotions and demotions in any group this number is in. */
    private onGroupParticipants(u: any): void {
        const action = String(u?.action ?? "");
        if (
            !u?.id ||
            !["add", "remove", "promote", "demote"].includes(action)
        ) {
            return;
        }
        const members = (
            Array.isArray(u.participants) ? u.participants : []
        ).map((p: any) =>
            typeof p === "string"
                ? { phone: phoneFromJid(p), jid: p }
                : {
                      phone:
                          phoneFromJid(p?.phoneNumber) ?? phoneFromJid(p?.id),
                      jid: String(p?.id ?? ""),
                  },
        );
        const me = [this.socket?.user?.id, this.socket?.user?.lid]
            .filter(Boolean)
            .map((j) => String(j).replace(/:\d+@/, "@"));

        this.notify(this.numberId, "group.participants", {
            group_jid: String(u.id),
            action,
            members: members
                .filter((p: { jid: string }) => p.jid)
                .slice(0, 256),
            by: phoneFromJid(u.authorPn) ?? phoneFromJid(u.author) ?? null,
            includes_me: members.some((p: { jid: string }) =>
                me.includes(p.jid.replace(/:\d+@/, "@")),
            ),
        });
    }

    /** Incoming WhatsApp calls (Laravel may reject + auto-reply: missed-call automation). */
    private onCalls(calls: any[]): void {
        for (const c of calls ?? []) {
            if (c?.status !== "offer" || c.isGroup) {
                continue;
            }

            const phone = phoneFromJid(c.from) ?? phoneFromJid(c.callerPn);

            if (phone) {
                this.notify(this.numberId, "call.incoming", {
                    call_id: String(c.id),
                    from: phone,
                    from_jid: String(c.from),
                    video: Boolean(c.isVideo),
                });
            }
        }
    }

    async rejectCall(callId: string, fromJid: string): Promise<void> {
        if (this.status === "connected" && this.socket?.rejectCall) {
            await this.socket.rejectCall(callId, fromJid);
        }
    }

    private onStatusUpdates(updates: any[]): void {
        for (const u of updates ?? []) {
            const status = STATUS_MAP[u.update?.status as number];

            if (u.key?.fromMe && u.key?.id && status) {
                if (status === "delivered" || status === "read") {
                    this.lastDeliveryAt = Date.now();
                    this.unconfirmed = [];
                }
                this.notify(this.numberId, "message.status", {
                    wa_message_id: u.key.id,
                    status,
                });
            }
        }
    }

    async sendText(to: string, text: string): Promise<string | null> {
        return this.sendContent(to, { text });
    }

    /** Send any Baileys content (already built by content.ts) to a phone (digits). */
    async sendContent(
        to: string,
        content: Record<string, unknown>,
        options?: Record<string, unknown>,
    ): Promise<string | null> {
        return (await this.send(to, content, options)).id;
    }

    /** Send and report how an interactive message went out (native / fallback / text); null for other content. */
    async send(
        to: string,
        content: Record<string, unknown>,
        options?: Record<string, unknown>,
    ): Promise<{ id: string | null; delivery: Delivery | null }> {
        if (this.status !== "connected" || !this.socket) {
            throw new Error("not_connected");
        }

        const jid = `${to.replace(/\D/g, "")}@s.whatsapp.net`;

        if (isInteractive(content)) {
            return this.sendInteractive(jid, content, options);
        }

        const res = await this.socket.sendMessage(jid, content, options);
        this.trackSent(jid);

        return { id: res?.key?.id ?? null, delivery: null };
    }

    /**
     * Interactive buttons / list / CTA. QR-linked numbers are not the official API: WhatsApp may refuse native
     * interactive messages, so by mode: auto = native, and the numbered text menu only if it is refused;
     * native = native or error ('interactive_failed'); text = the numbered text menu only.
     */
    private async sendInteractive(
        jid: string,
        content: InteractiveSend,
        options?: Record<string, unknown>,
    ): Promise<{ id: string | null; delivery: Delivery }> {
        const socket = this.socket!;
        const mode = content.__mode ?? "auto";

        if (mode !== "text") {
            try {
                if (!socket.relayMessage || !this.opts.buildMessage) {
                    throw new Error("interactive_unsupported");
                }
                const msg = this.opts.buildMessage(
                    jid,
                    {
                        viewOnceMessage: {
                            message: {
                                messageContextInfo: {
                                    deviceListMetadata: {},
                                    deviceListMetadataVersion: 2,
                                },
                                interactiveMessage: interactiveMessage(
                                    content.__interactive,
                                ),
                            },
                        },
                    },
                    { userJid: socket.user?.id ?? "" },
                );
                if (!msg.key.id || !msg.message) {
                    throw new Error("interactive_build_failed");
                }
                await socket.relayMessage(jid, msg.message, {
                    messageId: msg.key.id,
                });
                this.trackSent(jid);

                return { id: msg.key.id, delivery: "native" };
            } catch (err) {
                const reason = err instanceof Error ? err.message : String(err);
                this.log.warn(
                    { numberId: this.numberId, err: reason, mode },
                    "native interactive message refused",
                );
                if (mode === "native") {
                    throw new Error("interactive_failed");
                }
            }
        }

        const res = await socket.sendMessage(
            jid,
            { text: content.__fallback },
            options,
        );
        this.trackSent(jid);

        return {
            id: res?.key?.id ?? null,
            delivery: mode === "text" ? "text" : "fallback",
        };
    }

    /** Raw socket for group operations (only while connected). */
    groupSocket(): import("./groups.js").GroupSocket | null {
        return this.status === "connected" && this.socket
            ? (this.socket as import("./groups.js").GroupSocket)
            : null;
    }

    /** Send to any JID (groups). */
    async sendToJid(
        jid: string,
        content: Record<string, unknown>,
    ): Promise<string | null> {
        if (this.status !== "connected" || !this.socket) {
            throw new Error("not_connected");
        }

        const res = await this.socket.sendMessage(jid, plain(content)); // groups: interactive -> text fallback

        return res?.key?.id ?? null;
    }

    /** "typing…" / "recording audio…" / stop, in one chat (best effort). */
    async presence(to: string, state: TypingState | "paused"): Promise<void> {
        if (this.status === "connected" && this.socket?.sendPresenceUpdate) {
            await this.socket.sendPresenceUpdate(
                state,
                `${to.replace(/\D/g, "")}@s.whatsapp.net`,
            );
        }
    }

    /**
     * Ask WhatsApp for this contact's presence (online / last seen / typing): updates arrive as
     * `presence` events while the subscription lasts. Best effort: many people hide it.
     */
    async subscribePresence(to: string): Promise<void> {
        if (this.status === "connected" && this.socket?.presenceSubscribe) {
            await this.socket.presenceSubscribe(
                `${to.replace(/\D/g, "")}@s.whatsapp.net`,
            );
        }
    }

    /**
     * Human-like automatic reply: "typing…" (or "recording audio…") for `ms`, send, then stop.
     * Presence failures never block the message; presence updates are not messages (no rate limit).
     */
    async sendWithTyping(
        to: string,
        content: Record<string, unknown>,
        options: Record<string, unknown> | undefined,
        typing: { ms: number; state: TypingState },
    ): Promise<{ id: string | null; delivery: Delivery | null }> {
        await this.subscribePresence(to).catch(() => undefined);
        await this.presence(to, typing.state).catch(() => undefined);
        await new Promise((r) =>
            setTimeout(r, Math.max(0, Math.min(typing.ms, 5000))),
        );
        try {
            return await this.send(to, content, options);
        } finally {
            await this.presence(to, "paused").catch(() => undefined);
        }
    }

    private lastPresence = new Map<string, string>();

    /** The contact's presence (only for chats we subscribed to): forwarded so Live Chat shows "typing… / online". */
    private onPresence(u: {
        id?: string;
        presences?: Record<
            string,
            { lastKnownPresence?: string; lastSeen?: number }
        >;
    }): void {
        const phone = phoneFromJid(u.id);
        if (!phone || !u.presences) {
            return;
        }
        const p = Object.values(u.presences)[0];
        const state = p?.lastKnownPresence;
        if (
            !state ||
            ![
                "available",
                "unavailable",
                "composing",
                "recording",
                "paused",
            ].includes(state)
        ) {
            return;
        }
        const key = `${state}:${p.lastSeen ?? ""}`;
        if (this.lastPresence.get(phone) === key) {
            return; // WhatsApp repeats "composing" every few seconds while they type
        }
        this.lastPresence.set(phone, key);
        if (this.lastPresence.size > 2000) {
            this.lastPresence.clear();
        }
        this.notify(this.numberId, "presence", {
            from: phone,
            state,
            last_seen: typeof p.lastSeen === "number" ? p.lastSeen : null,
        });
    }

    /** Blue ticks for incoming messages an agent has seen (best effort). */
    async markRead(from: string, ids: string[]): Promise<void> {
        if (
            this.status === "connected" &&
            this.socket?.readMessages &&
            ids.length
        ) {
            await this.socket.readMessages(
                ids.map((id) => ({
                    remoteJid: `${from.replace(/\D/g, "")}@s.whatsapp.net`,
                    id,
                    fromMe: false,
                })),
            );
        }
    }

    /** Which of these phones (digits) have WhatsApp. Read-only lookup, nothing is sent. */
    async checkNumbers(phones: string[]): Promise<Record<string, boolean>> {
        if (this.status !== "connected" || !this.socket?.onWhatsApp) {
            throw new Error("not_connected");
        }

        const digits = [
            ...new Set(
                phones
                    .map((p) => p.replace(/\D/g, ""))
                    .filter((p) => p.length >= 8 && p.length <= 15),
            ),
        ];
        const found =
            (await this.socket.onWhatsApp(
                ...digits.map((d) => `${d}@s.whatsapp.net`),
            )) ?? [];
        const on = new Set(
            found
                .filter((r) => r.exists)
                .map((r) => r.jid.split(/[@:]/)[0] ?? ""),
        );

        return Object.fromEntries(digits.map((d) => [d, on.has(d)]));
    }

    /** Resolve once connected (or after the timeout). */
    async waitUntilConnected(timeoutMs: number): Promise<boolean> {
        const until = Date.now() + timeoutMs;

        while (Date.now() < until) {
            if (this.status === "connected") {
                return true;
            }

            await new Promise((r) => setTimeout(r, 200));
        }

        return this.status === "connected";
    }

    /** User-initiated logout: unlink from WhatsApp, archive the auth state (never deleted). */
    async logout(): Promise<void> {
        this.stopping = true;
        this.clearTimer();
        this.stopHealth();
        const socket = this.socket;
        this.socket = null;

        try {
            await socket?.logout();
        } catch (err) {
            this.log.warn(
                { numberId: this.numberId, err },
                "logout call failed; archiving anyway",
            );
        }

        await this.archive("user_logout");
        this.status = "logged_out";
        this.notify(this.numberId, "logged_out", { reason: "user_logout" });
    }

    /** Admin force-disconnect: stop the socket and retries, report it, keep the session. */
    forceDisconnect(): void {
        this.stop();
        this.status = "disconnected";
        this.lastError = "admin_disconnect";
        this.notify(this.numberId, "disconnected", {
            will_retry: false,
            gave_up: true,
            reason: "admin_disconnect",
        });
    }

    /** Graceful stop (shutdown): close the socket, keep the session for restore. */
    stop(): void {
        this.stopping = true;
        this.clearTimer();
        this.stopHealth();
        this.socket?.end();
        this.socket = null;
        this.status = "stopped";
    }

    private clearTimer(): void {
        if (this.timer) {
            clearTimeout(this.timer);
            this.timer = null;
        }
    }
}
