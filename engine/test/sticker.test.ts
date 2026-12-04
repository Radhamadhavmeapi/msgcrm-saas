import sharp from 'sharp';
import { describe, expect, it } from 'vitest';
import { MAX_ANIMATED, MAX_STATIC, makeSticker, readPack, StickerError } from '../src/sticker.js';

const pack = { pack: 'Patel Sweets', publisher: 'MsgCRM' };
const png = (w: number, h: number, alpha = true) =>
    sharp({ create: { width: w, height: h, channels: 4, background: { r: 255, g: 80, b: 0, alpha: alpha ? 0.5 : 1 } } }).png().toBuffer();
const noise = (w: number, h: number, seed: number) => {
    const raw = Buffer.alloc(w * h * 3);
    let x = seed;
    for (let i = 0; i < raw.length; i++) raw[i] = (x = (x * 1103515245 + 12345) & 0x7fffffff) >> 16;
    return raw;
};
const gif = async (frames: number, w: number, noisy: boolean) => {
    const pics = await Promise.all(
        Array.from({ length: frames }, (_, i) =>
            noisy ? sharp(noise(w, w, i + 1), { raw: { width: w, height: w, channels: 3 } }).png().toBuffer() : sharp({ create: { width: w, height: w, channels: 4, background: { r: i * 40, g: 120, b: 200, alpha: 1 } } }).png().toBuffer(),
        ),
    );
    return sharp(pics, { join: { animated: true } }).gif({ delay: 100 }).toBuffer();
};

describe('stickers', () => {
    it('makes a 512×512 WebP that keeps transparency, keeps the aspect, and carries the pack name', async () => {
        const s = await makeSticker(await png(800, 400), pack);
        const meta = await sharp(s.data).metadata();
        expect(meta).toMatchObject({ format: 'webp', width: 512, height: 512, hasAlpha: true });
        expect(s.animated).toBe(false);
        expect(s.data.length).toBeLessThanOrEqual(MAX_STATIC);
        // Letterboxed (aspect kept): the top-left corner is fully transparent.
        const { data } = await sharp(s.data).raw().toBuffer({ resolveWithObject: true });
        expect(data[3]).toBe(0);
        expect(readPack(s.data)).toMatchObject({ 'sticker-pack-name': 'Patel Sweets', 'sticker-pack-publisher': 'MsgCRM' });
        // JPG works too (no transparency to keep, still a 512 canvas).
        const j = await makeSticker(await sharp({ create: { width: 300, height: 300, channels: 3, background: '#09f' } }).jpeg().toBuffer(), pack);
        expect((await sharp(j.data).metadata()).width).toBe(512);
    });

    it('keeps a GIF animated', async () => {
        const s = await makeSticker(await gif(4, 200, false), pack);
        const meta = await sharp(s.data, { animated: true }).metadata();
        expect(s.animated).toBe(true);
        expect(meta.pages).toBe(4);
        expect(meta.pageHeight).toBe(512);
        expect(s.data.length).toBeLessThanOrEqual(MAX_ANIMATED);
        expect(readPack(s.data)).toMatchObject({ 'sticker-pack-name': 'Patel Sweets' });
    });

    it('stays within the size limits: quality steps down, a too-big animation becomes a still sticker with a note', async () => {
        const big = await sharp(noise(1600, 1600, 7), { raw: { width: 1600, height: 1600, channels: 3 } }).png().toBuffer();
        const s = await makeSticker(big, pack);
        expect(s.data.length).toBeLessThanOrEqual(MAX_STATIC);

        const heavy = await makeSticker(await gif(24, 512, true), pack);
        expect(heavy.animated).toBe(false);
        expect(heavy.note).toBe('animation_too_large');
        expect(heavy.data.length).toBeLessThanOrEqual(MAX_STATIC);
    }, 60000);

    it('refuses what is not a picture, or too large', async () => {
        await expect(makeSticker(Buffer.from('not an image'), pack)).rejects.toBeInstanceOf(StickerError);
        await expect(makeSticker(Buffer.alloc(11 * 1024 * 1024), pack)).rejects.toThrow('sticker_too_large');
    });
});
