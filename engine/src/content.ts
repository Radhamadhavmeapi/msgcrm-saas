/**
 * Outbound message content: validated from Laravel's JSON, then turned into Baileys content.
 * Media is fetched only from Laravel's own origin (short-lived signed URLs), size-capped, so the
 * engine can never be used to fetch arbitrary URLs.
 */
export type MediaRef = { url: string; mime?: string; file_name?: string };

export type OutboundContent =
    | { type: 'text'; text: string }
    | { type: 'image' | 'video'; media: MediaRef; caption?: string }
    | { type: 'audio'; media: MediaRef; ptt?: boolean }
    | { type: 'sticker'; media: MediaRef }
    | { type: 'document'; media: MediaRef; caption?: string }
    | { type: 'location'; location: { lat: number; lng: number; name?: string; address?: string } }
    | { type: 'contact'; contact: { name: string; phone: string } }
    | { type: 'poll'; poll: { name: string; options: string[]; selectable: number } }
    | { type: 'interactive'; interactive: Interactive; fallback: string; mode: InteractiveMode }
    | { type: 'reaction'; reaction: { id: string; from_me: boolean; emoji: string } };

/**
 * auto: native buttons/list; the numbered text menu only when WhatsApp refuses it. native: native only (fails when refused).
 * text: the numbered text menu only.
 */
export type InteractiveMode = 'auto' | 'native' | 'text';

/** How an interactive message went out: native, fallback (auto, native refused), text (text mode). */
export type Delivery = 'native' | 'fallback' | 'text';

/** Quick-reply buttons, call-to-action buttons (URL / call / copy code) or a list, with a numbered-text fallback. */
export type Interactive = {
    kind: 'buttons' | 'cta' | 'list';
    body: string;
    header?: string;
    footer?: string;
    buttons?: { id?: string; title: string; type?: 'url' | 'call' | 'copy'; url?: string; phone?: string; code?: string }[];
    button_text?: string;
    sections?: { title?: string; rows: { id: string; title: string; description?: string }[] }[];
};

/** Marker returned by toBaileys for interactive content: Session sends it natively and/or as the fallback text. */
export type InteractiveSend = { __interactive: Interactive; __fallback: string; __mode?: InteractiveMode };

export function isInteractive(content: Record<string, unknown>): content is Record<string, unknown> & InteractiveSend {
    return typeof content.__fallback === 'string' && typeof content.__interactive === 'object';
}

/** Where interactive messages are not possible (groups, status): the fallback text only. */
export function plain(content: Record<string, unknown>): Record<string, unknown> {
    return isInteractive(content) ? { text: content.__fallback } : content;
}

/** WhatsApp native-flow interactiveMessage for Baileys' relayMessage. */
export function interactiveMessage(i: Interactive): Record<string, unknown> {
    const json = (o: unknown) => JSON.stringify(o);
    const buttons =
        i.kind === 'list'
            ? [{ name: 'single_select', buttonParamsJson: json({ title: i.button_text ?? 'Options', sections: (i.sections ?? []).map((s) => ({ title: s.title ?? '', rows: s.rows.map((r) => ({ id: r.id, title: r.title, description: r.description ?? '' })) })) }) }]
            : (i.buttons ?? []).map((b, n) =>
                  i.kind === 'buttons'
                      ? { name: 'quick_reply', buttonParamsJson: json({ display_text: b.title, id: b.id ?? String(n + 1) }) }
                      : b.type === 'call'
                        ? { name: 'cta_call', buttonParamsJson: json({ display_text: b.title, phone_number: `+${b.phone}`, id: `call_${n}` }) }
                        : b.type === 'copy'
                          ? { name: 'cta_copy', buttonParamsJson: json({ display_text: b.title, copy_code: b.code, id: `copy_${n}` }) }
                          : { name: 'cta_url', buttonParamsJson: json({ display_text: b.title, url: b.url, merchant_url: b.url }) },
              );

    return {
        header: { title: i.header ?? '', hasMediaAttachment: false },
        body: { text: i.body },
        ...(i.footer ? { footer: { text: i.footer } } : {}),
        nativeFlowMessage: { buttons, messageParamsJson: '' },
    };
}

export class ContentError extends Error {}

const MAX_TEXT = 4096;

const str = (v: unknown, max: number): string | undefined => (typeof v === 'string' && v.length > 0 ? v.slice(0, max) : undefined);

export function parseContent(json: Record<string, unknown>, mediaOrigin: string): OutboundContent {
    const type = String(json.type ?? 'text');

    const media = (): MediaRef => {
        const m = (json.media ?? {}) as Record<string, unknown>;
        const url = String(m.url ?? '');
        let parsed: URL;

        try {
            parsed = new URL(url);
        } catch {
            throw new ContentError('invalid_media_url');
        }

        if (parsed.origin !== mediaOrigin) {
            throw new ContentError('media_origin_not_allowed');
        }

        return { url, mime: str(m.mime, 100), file_name: str(m.file_name, 200) };
    };

    switch (type) {
        case 'text': {
            const text = str(json.text, MAX_TEXT + 1);

            if (!text || text.length > MAX_TEXT) {
                throw new ContentError('invalid_message');
            }

            return { type, text };
        }
        case 'image':
        case 'video':
        case 'document':
            return { type, media: media(), caption: str(json.caption, 1024) };
        case 'audio':
            return { type, media: media(), ptt: json.ptt === true };
        case 'sticker':
            return { type, media: media() };
        case 'location': {
            const l = (json.location ?? {}) as Record<string, unknown>;
            const lat = Number(l.lat);
            const lng = Number(l.lng);

            if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) {
                throw new ContentError('invalid_location');
            }

            return { type, location: { lat, lng, name: str(l.name, 200), address: str(l.address, 300) } };
        }
        case 'contact': {
            const c = (json.contact ?? {}) as Record<string, unknown>;
            const name = str(c.name, 100);
            const phone = String(c.phone ?? '').replace(/\D/g, '');

            if (!name || phone.length < 8 || phone.length > 15) {
                throw new ContentError('invalid_contact');
            }

            return { type, contact: { name, phone } };
        }
        case 'poll': {
            const p = (json.poll ?? {}) as Record<string, unknown>;
            const name = str(p.name, 255);
            const options = Array.isArray(p.options) ? p.options.map((o) => String(o).slice(0, 100)).filter(Boolean) : [];
            const selectable = Math.max(0, Math.min(options.length, Number(p.selectable ?? 1) || 0));

            if (!name || options.length < 2 || options.length > 12 || new Set(options).size !== options.length) {
                throw new ContentError('invalid_poll');
            }

            return { type, poll: { name, options, selectable } };
        }
        case 'interactive': {
            const i = (json.interactive ?? {}) as Record<string, any>;
            const fallback = str(json.fallback, MAX_TEXT);
            const kind = i.kind;
            const body = str(i.body, 1024);
            const short = (v: unknown, max: number) => (typeof v === 'string' ? v.slice(0, max) : '');

            if (!fallback || !body || !['buttons', 'cta', 'list'].includes(kind)) {
                throw new ContentError('invalid_interactive');
            }

            const out: Interactive = { kind, body, header: str(i.header, 60), footer: str(i.footer, 60) };

            if (kind === 'list') {
                const sections = (Array.isArray(i.sections) ? i.sections : []).slice(0, 10).map((sec: any) => ({
                    title: short(sec?.title, 24),
                    rows: (Array.isArray(sec?.rows) ? sec.rows : []).map((r: any) => ({ id: short(r?.id, 200), title: short(r?.title, 24), description: short(r?.description, 72) })).filter((r: any) => r.id && r.title),
                }));
                const rows = sections.reduce((n: number, sec: any) => n + sec.rows.length, 0);
                if (rows < 1 || rows > 10) {
                    throw new ContentError('invalid_interactive');
                }
                out.sections = sections;
                out.button_text = short(i.button_text, 20) || 'Options';
            } else {
                const buttons = (Array.isArray(i.buttons) ? i.buttons : []).map((b: any) => ({
                    id: short(b?.id, 200),
                    title: short(b?.title, 25),
                    type: b?.type === 'call' ? ('call' as const) : b?.type === 'url' ? ('url' as const) : b?.type === 'copy' ? ('copy' as const) : undefined,
                    url: short(b?.url, 2000),
                    phone: String(b?.phone ?? '').replace(/\D/g, ''),
                    code: short(b?.code, 60),
                }));
                const ok =
                    kind === 'buttons'
                        ? buttons.length >= 1 && buttons.length <= 3 && buttons.every((b: any) => b.title)
                        : buttons.length >= 1 && buttons.length <= 2 && buttons.every((b: any) => b.title && (b.type === 'url' ? /^https?:\/\//.test(b.url) : b.type === 'call' ? b.phone.length >= 8 : b.type === 'copy' && b.code.length > 0));
                if (!ok) {
                    throw new ContentError('invalid_interactive');
                }
                out.buttons = buttons;
            }

            const mode: InteractiveMode = json.interactive_mode === 'native' || json.interactive_mode === 'text' ? json.interactive_mode : 'auto';

            return { type, interactive: out, fallback, mode };
        }
        case 'reaction': {
            const r = (json.reaction ?? {}) as Record<string, unknown>;
            const id = str(r.id, 128);
            const emoji = typeof r.emoji === 'string' ? r.emoji.slice(0, 16) : '';

            if (!id || (emoji !== '' && [...emoji].length > 4)) {
                throw new ContentError('invalid_reaction');
            }

            return { type, reaction: { id, from_me: Boolean(r.from_me), emoji } };
        }
        default:
            throw new ContentError('unsupported_type');
    }
}

/** Optional quoted message (reply): Baileys only needs the key and a text stub. */
export function parseQuote(json: Record<string, unknown>, to: string): Record<string, unknown> | undefined {
    const q = json.quote as Record<string, unknown> | undefined;

    if (!q || typeof q.id !== 'string' || q.id.length === 0 || q.id.length > 128) {
        return undefined;
    }

    return {
        quoted: {
            key: { remoteJid: `${to}@s.whatsapp.net`, id: q.id, fromMe: Boolean(q.from_me) },
            message: { conversation: String(q.text ?? '').slice(0, 1000) },
        },
    };
}

export type MediaFetch = (url: string) => Promise<Buffer>;

/** Fetch a media file (Laravel signed URL) with a timeout and a byte cap. */
export function makeMediaFetch(maxBytes = 100 * 1024 * 1024, fetcher: typeof fetch = fetch): MediaFetch {
    return async (url) => {
        const res = await fetcher(url, { redirect: 'error', signal: AbortSignal.timeout(60000) });

        if (!res.ok || !res.body) {
            throw new ContentError(`media_fetch_failed_${res.status}`);
        }

        const declared = Number(res.headers.get('content-length') ?? 0);

        if (declared > maxBytes) {
            throw new ContentError('media_too_large');
        }

        const chunks: Buffer[] = [];
        let total = 0;

        for await (const chunk of res.body as unknown as AsyncIterable<Uint8Array>) {
            total += chunk.byteLength;

            if (total > maxBytes) {
                throw new ContentError('media_too_large');
            }

            chunks.push(Buffer.from(chunk));
        }

        return Buffer.concat(chunks);
    };
}

const vcard = (name: string, phone: string) =>
    ['BEGIN:VCARD', 'VERSION:3.0', `FN:${name.replace(/[\r\n;]/g, ' ')}`, `TEL;type=CELL;type=VOICE;waid=${phone}:+${phone}`, 'END:VCARD'].join('\n');

/** Baileys AnyMessageContent for this content (media fetched into memory). */
export async function toBaileys(c: OutboundContent, fetchMedia: MediaFetch, to = ''): Promise<Record<string, unknown>> {
    switch (c.type) {
        case 'text':
            return { text: c.text };
        case 'image':
            return { image: await fetchMedia(c.media.url), caption: c.caption, mimetype: c.media.mime };
        case 'video':
            return { video: await fetchMedia(c.media.url), caption: c.caption, mimetype: c.media.mime };
        case 'audio':
            // A voice note (ptt) must be Ogg/Opus to play as one; anything else goes as an audio file.
            return { audio: await fetchMedia(c.media.url), mimetype: c.ptt ? 'audio/ogg; codecs=opus' : (c.media.mime ?? 'audio/mp4'), ...(c.ptt ? { ptt: true } : {}) };
        case 'sticker':
            return { sticker: await fetchMedia(c.media.url), mimetype: 'image/webp' };
        case 'document':
            return { document: await fetchMedia(c.media.url), mimetype: c.media.mime ?? 'application/octet-stream', fileName: c.media.file_name ?? 'file', caption: c.caption };
        case 'location':
            return { location: { degreesLatitude: c.location.lat, degreesLongitude: c.location.lng, name: c.location.name, address: c.location.address } };
        case 'contact':
            return { contacts: { displayName: c.contact.name, contacts: [{ vcard: vcard(c.contact.name, c.contact.phone) }] } };
        case 'poll':
            return { poll: { name: c.poll.name, values: c.poll.options, selectableCount: c.poll.selectable } };
        case 'interactive':
            return { __interactive: c.interactive, __fallback: c.fallback, __mode: c.mode } satisfies InteractiveSend;
        case 'reaction': // empty emoji removes our reaction
            return { react: { text: c.reaction.emoji, key: { remoteJid: `${to}@s.whatsapp.net`, id: c.reaction.id, fromMe: c.reaction.from_me } } };
    }
}
