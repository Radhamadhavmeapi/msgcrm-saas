/**
 * Outbound message content: validated from Laravel's JSON, then turned into Baileys content.
 * Media is fetched only from Laravel's own origin (short-lived signed URLs), size-capped, so the
 * engine can never be used to fetch arbitrary URLs.
 */
export type MediaRef = { url: string; mime?: string; file_name?: string };

export type OutboundContent =
    | { type: 'text'; text: string }
    | { type: 'image' | 'video'; media: MediaRef; caption?: string }
    | { type: 'audio'; media: MediaRef }
    | { type: 'document'; media: MediaRef; caption?: string }
    | { type: 'location'; location: { lat: number; lng: number; name?: string; address?: string } }
    | { type: 'contact'; contact: { name: string; phone: string } }
    | { type: 'poll'; poll: { name: string; options: string[]; selectable: number } };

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
export async function toBaileys(c: OutboundContent, fetchMedia: MediaFetch): Promise<Record<string, unknown>> {
    switch (c.type) {
        case 'text':
            return { text: c.text };
        case 'image':
            return { image: await fetchMedia(c.media.url), caption: c.caption, mimetype: c.media.mime };
        case 'video':
            return { video: await fetchMedia(c.media.url), caption: c.caption, mimetype: c.media.mime };
        case 'audio':
            return { audio: await fetchMedia(c.media.url), mimetype: c.media.mime ?? 'audio/mp4' };
        case 'document':
            return { document: await fetchMedia(c.media.url), mimetype: c.media.mime ?? 'application/octet-stream', fileName: c.media.file_name ?? 'file', caption: c.caption };
        case 'location':
            return { location: { degreesLatitude: c.location.lat, degreesLongitude: c.location.lng, name: c.location.name, address: c.location.address } };
        case 'contact':
            return { contacts: { displayName: c.contact.name, contacts: [{ vcard: vcard(c.contact.name, c.contact.phone) }] } };
        case 'poll':
            return { poll: { name: c.poll.name, values: c.poll.options, selectableCount: c.poll.selectable } };
    }
}
