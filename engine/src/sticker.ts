import sharp from 'sharp';
import type { Metadata } from 'sharp';

/** WhatsApp sticker limits: 512×512 WebP, static ≤ 100 KB, animated ≤ 500 KB. */
export const STICKER_SIZE = 512;
export const MAX_STATIC = 100 * 1024;
export const MAX_ANIMATED = 500 * 1024;
export const MAX_INPUT = 10 * 1024 * 1024;

export type StickerResult = { data: Buffer; animated: boolean; note: string | null; width: number; height: number };
export type PackInfo = { pack: string; publisher: string; emojis?: string[] };

export class StickerError extends Error {}

/**
 * Turn a PNG / JPG / GIF / WebP into a WhatsApp sticker: 512×512 WebP on a transparent canvas (aspect kept),
 * within the size limits (quality steps down). An animated GIF / WebP stays animated when it fits in 500 KB,
 * otherwise it becomes a still sticker of the first frame (with a note). Pack metadata (name / publisher)
 * goes in the WebP EXIF the way WhatsApp reads it.
 */
export async function makeSticker(input: Buffer, pack: PackInfo): Promise<StickerResult> {
    if (!input.length || input.length > MAX_INPUT) {
        throw new StickerError('sticker_too_large');
    }
    let meta: Metadata;
    try {
        meta = await sharp(input, { animated: true }).metadata();
    } catch {
        throw new StickerError('unsupported_image');
    }
    if (!['png', 'jpeg', 'gif', 'webp'].includes(String(meta.format))) {
        throw new StickerError('unsupported_image');
    }
    const frames = meta.pages ?? 1;
    let note: string | null = null;

    if (frames > 1) {
        const animated = await encode(input, true, MAX_ANIMATED);
        if (animated) {
            return { data: withPack(animated, pack), animated: true, note: null, width: STICKER_SIZE, height: STICKER_SIZE };
        }
        note = 'animation_too_large';
    }
    const still = await encode(input, false, MAX_STATIC);
    if (!still) {
        throw new StickerError('sticker_too_large');
    }

    return { data: withPack(still, pack), animated: false, note, width: STICKER_SIZE, height: STICKER_SIZE };
}

async function encode(input: Buffer, animated: boolean, limit: number): Promise<Buffer | null> {
    for (const quality of [80, 65, 50, 35, 20]) {
        const out = await sharp(input, { animated, pages: animated ? -1 : 1 })
            .resize(STICKER_SIZE, STICKER_SIZE, { fit: 'contain', background: { r: 0, g: 0, b: 0, alpha: 0 } })
            .webp({ quality, alphaQuality: Math.max(quality, 50), effort: 4, loop: 0, ...(animated ? { minSize: true } : {}) })
            .toBuffer();
        if (out.length + 512 <= limit) {
            return out;
        }
    }

    return null;
}

/** EXIF block WhatsApp reads for sticker packs: a little-endian TIFF with one tag (0x5741) holding JSON. */
export function packExif(pack: PackInfo): Buffer {
    const json = Buffer.from(
        JSON.stringify({ 'sticker-pack-id': 'msgcrm-' + slug(pack.pack), 'sticker-pack-name': pack.pack.slice(0, 64), 'sticker-pack-publisher': pack.publisher.slice(0, 64), emojis: pack.emojis ?? [] }),
        'utf8',
    );
    const head = Buffer.from([0x49, 0x49, 0x2a, 0x00, 0x08, 0x00, 0x00, 0x00, 0x01, 0x00, 0x41, 0x57, 0x07, 0x00, 0x00, 0x00, 0x00, 0x00, 0x16, 0x00, 0x00, 0x00]);
    head.writeUInt32LE(json.length, 14);

    return Buffer.concat([head, json]);
}

const slug = (s: string) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40) || 'stickers';

/** Add (or replace) the EXIF chunk of a WebP, turning a simple VP8 / VP8L file into the extended (VP8X) form. */
export function withPack(webp: Buffer, pack: PackInfo): Buffer {
    if (webp.toString('ascii', 0, 4) !== 'RIFF' || webp.toString('ascii', 8, 12) !== 'WEBP') {
        throw new StickerError('not_webp');
    }
    const chunks: { id: string; data: Buffer }[] = [];
    for (let at = 12; at + 8 <= webp.length; ) {
        const id = webp.toString('ascii', at, at + 4);
        const size = webp.readUInt32LE(at + 4);
        chunks.push({ id, data: webp.subarray(at + 8, at + 8 + size) });
        at += 8 + size + (size % 2);
    }
    let vp8x = chunks.find((c) => c.id === 'VP8X');
    if (!vp8x) {
        const alpha = chunks.some((c) => c.id === 'VP8L' || c.id === 'ALPH');
        const data = Buffer.alloc(10);
        data[0] = alpha ? 0x10 : 0;
        data.writeUIntLE(STICKER_SIZE - 1, 4, 3);
        data.writeUIntLE(STICKER_SIZE - 1, 7, 3);
        vp8x = { id: 'VP8X', data };
        chunks.unshift(vp8x);
    } else {
        vp8x.data = Buffer.from(vp8x.data);
    }
    vp8x.data[0] = (vp8x.data[0] ?? 0) | 0x08; // EXIF present
    const body = [...chunks.filter((c) => c.id !== 'EXIF'), { id: 'EXIF', data: packExif(pack) }].map((c) => {
        const h = Buffer.alloc(8);
        h.write(c.id, 0, 'ascii');
        h.writeUInt32LE(c.data.length, 4);

        return Buffer.concat([h, c.data, c.data.length % 2 ? Buffer.alloc(1) : Buffer.alloc(0)]);
    });
    const payload = Buffer.concat([Buffer.from('WEBP', 'ascii'), ...body]);
    const riff = Buffer.alloc(8);
    riff.write('RIFF', 0, 'ascii');
    riff.writeUInt32LE(payload.length, 4);

    return Buffer.concat([riff, payload]);
}

/** Read the pack metadata back (tests and the library use it). */
export function readPack(webp: Buffer): Record<string, unknown> | null {
    for (let at = 12; at + 8 <= webp.length; ) {
        const id = webp.toString('ascii', at, at + 4);
        const size = webp.readUInt32LE(at + 4);
        if (id === 'EXIF') {
            const exif = webp.subarray(at + 8, at + 8 + size);
            const len = exif.readUInt32LE(14);
            try {
                return JSON.parse(exif.subarray(22, 22 + len).toString('utf8'));
            } catch {
                return null;
            }
        }
        at += 8 + size + (size % 2);
    }

    return null;
}
