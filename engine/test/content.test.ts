import { describe, expect, it } from 'vitest';
import { ContentError, makeMediaFetch, parseContent, toBaileys } from '../src/content.js';

const ORIGIN = 'https://login.example.com';
const buf = Buffer.from('IMG');
const fetchMedia = async () => buf;

describe('outbound content', () => {
    it('builds text, media, location, contact and poll content', async () => {
        expect(await toBaileys(parseContent({ type: 'text', text: 'Hi' }, ORIGIN), fetchMedia)).toEqual({ text: 'Hi' });
        expect(await toBaileys(parseContent({ type: 'image', media: { url: `${ORIGIN}/m/1?sig=x`, mime: 'image/jpeg' }, caption: 'Offer' }, ORIGIN), fetchMedia)).toEqual({ image: buf, caption: 'Offer', mimetype: 'image/jpeg' });
        expect(await toBaileys(parseContent({ type: 'document', media: { url: `${ORIGIN}/m/2`, mime: 'application/pdf', file_name: 'menu.pdf' } }, ORIGIN), fetchMedia)).toMatchObject({ document: buf, fileName: 'menu.pdf', mimetype: 'application/pdf' });
        expect(await toBaileys(parseContent({ type: 'location', location: { lat: 19.07, lng: 72.87, name: 'Shop' } }, ORIGIN), fetchMedia)).toEqual({ location: { degreesLatitude: 19.07, degreesLongitude: 72.87, name: 'Shop', address: undefined } });
        const contact = await toBaileys(parseContent({ type: 'contact', contact: { name: 'Asha', phone: '+91 98765 43210' } }, ORIGIN), fetchMedia);
        expect(JSON.stringify(contact)).toContain('waid=919876543210');
        expect(await toBaileys(parseContent({ type: 'poll', poll: { name: 'Pick', options: ['A', 'B'], selectable: 1 } }, ORIGIN), fetchMedia)).toEqual({ poll: { name: 'Pick', values: ['A', 'B'], selectableCount: 1 } });
    });

    it('refuses media from other origins and invalid content', () => {
        expect(() => parseContent({ type: 'image', media: { url: 'http://169.254.169.254/latest' } }, ORIGIN)).toThrow(ContentError);
        expect(() => parseContent({ type: 'image', media: { url: 'https://login.example.com.evil.com/x' } }, ORIGIN)).toThrow('media_origin_not_allowed');
        expect(() => parseContent({ type: 'text', text: '' }, ORIGIN)).toThrow('invalid_message');
        expect(() => parseContent({ type: 'poll', poll: { name: 'x', options: ['A'] } }, ORIGIN)).toThrow('invalid_poll');
        expect(() => parseContent({ type: 'location', location: { lat: 200, lng: 0 } }, ORIGIN)).toThrow('invalid_location');
        expect(() => parseContent({ type: 'sticker' }, ORIGIN)).toThrow('unsupported_type');
    });

    it('caps media size while streaming', async () => {
        const big = new Response(new Uint8Array(2048));
        const f = makeMediaFetch(1024, (async () => big) as unknown as typeof fetch);
        await expect(f(`${ORIGIN}/x`)).rejects.toThrow('media_too_large');
        const ok = makeMediaFetch(4096, (async () => new Response(new Uint8Array(10))) as unknown as typeof fetch);
        expect((await ok(`${ORIGIN}/x`)).length).toBe(10);
    });
});
