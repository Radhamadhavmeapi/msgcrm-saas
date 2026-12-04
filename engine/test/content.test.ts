import { describe, expect, it } from 'vitest';
import { ContentError, makeMediaFetch, parseContent, toBaileys } from '../src/content.js';
import { interactiveMessage, isInteractive, plain } from '../src/content.js';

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
        expect(() => parseContent({ type: 'carousel' }, ORIGIN)).toThrow('unsupported_type');
    });

    it('caps media size while streaming', async () => {
        const big = new Response(new Uint8Array(2048));
        const f = makeMediaFetch(1024, (async () => big) as unknown as typeof fetch);
        await expect(f(`${ORIGIN}/x`)).rejects.toThrow('media_too_large');
        const ok = makeMediaFetch(4096, (async () => new Response(new Uint8Array(10))) as unknown as typeof fetch);
        expect((await ok(`${ORIGIN}/x`)).length).toBe(10);
    });
});

describe('interactive (beta)', () => {
    const base = { type: 'interactive', fallback: 'Pick one:\n1. Yes\n2. No' };

    it('validates buttons, CTA and lists and keeps the text fallback', () => {
        const b = parseContent({ ...base, interactive: { kind: 'buttons', body: 'Pick one', buttons: [{ id: 'yes', title: 'Yes' }, { id: 'no', title: 'No' }] } }, 'http://app');
        expect(b).toMatchObject({ type: 'interactive', fallback: base.fallback, interactive: { kind: 'buttons', buttons: [{ title: 'Yes' }, { title: 'No' }] } });

        expect(() => parseContent({ ...base, interactive: { kind: 'buttons', body: 'x', buttons: [1, 2, 3, 4].map((n) => ({ id: String(n), title: String(n) })) } }, 'http://app')).toThrow('invalid_interactive');
        expect(() => parseContent({ ...base, interactive: { kind: 'cta', body: 'x', buttons: [{ type: 'url', title: 'Site', url: 'javascript:alert(1)' }] } }, 'http://app')).toThrow('invalid_interactive');
        expect(() => parseContent({ type: 'interactive', interactive: { kind: 'buttons', body: 'x', buttons: [{ title: 'A' }] } }, 'http://app')).toThrow('invalid_interactive');

        const l = parseContent({ ...base, interactive: { kind: 'list', body: 'Menu', button_text: 'View', sections: [{ title: 'Sweets', rows: [{ id: 'kaju', title: 'Kaju katli', description: '₹900/kg' }] }] } }, 'http://app');
        expect(l).toMatchObject({ interactive: { kind: 'list', button_text: 'View', sections: [{ rows: [{ id: 'kaju' }] }] } });
    });

    it('sends a sticker as a real sticker', async () => {
        const c = parseContent({ type: 'sticker', media: { url: 'http://app/m/1', mime: 'image/webp' } }, 'http://app');
        expect(await toBaileys(c, async () => Buffer.from('RIFF'))).toEqual({ sticker: Buffer.from('RIFF'), mimetype: 'image/webp' });
    });

    it('builds reactions (and removing one) for the chat', async () => {
        const r = parseContent({ type: 'reaction', reaction: { id: 'M1', from_me: false, emoji: '❤️' } }, 'http://app');
        expect(await toBaileys(r, async () => Buffer.alloc(0), '919800000001')).toEqual({ react: { text: '❤️', key: { remoteJid: '919800000001@s.whatsapp.net', id: 'M1', fromMe: false } } });
        expect(parseContent({ type: 'reaction', reaction: { id: 'M1', emoji: '' } }, 'http://app')).toMatchObject({ reaction: { emoji: '' } });
        expect(() => parseContent({ type: 'reaction', reaction: { emoji: '👍' } }, 'http://app')).toThrow('invalid_reaction');
    });

    it('accepts copy-code CTA buttons and the delivery mode', async () => {
        const c = parseContent({ ...base, interactive_mode: 'text', interactive: { kind: 'cta', body: 'Your code', buttons: [{ type: 'url', title: 'Buy', url: 'https://x.in' }, { type: 'copy', title: 'Copy code', code: 'MSGCRM20' }] } }, 'http://app');
        expect(c).toMatchObject({ mode: 'text', interactive: { buttons: [{ type: 'url' }, { type: 'copy', code: 'MSGCRM20' }] } });
        const msg = interactiveMessage((c as Extract<typeof c, { type: 'interactive' }>).interactive) as any;
        expect(msg.nativeFlowMessage.buttons.map((b: any) => b.name)).toEqual(['cta_url', 'cta_copy']);
        expect(JSON.parse(msg.nativeFlowMessage.buttons[1].buttonParamsJson).copy_code).toBe('MSGCRM20');
        expect(((await toBaileys(c, async () => Buffer.alloc(0))) as any).__mode).toBe('text');
        expect(parseContent({ ...base, interactive: { kind: 'buttons', body: 'x', buttons: [{ title: 'A' }] } }, 'http://app')).toMatchObject({ mode: 'auto' });
        expect(() => parseContent({ ...base, interactive: { kind: 'cta', body: 'x', buttons: [{ type: 'copy', title: 'Copy' }] } }, 'http://app')).toThrow('invalid_interactive');
    });

    it('builds native-flow buttons and falls back to text where interactive is impossible', async () => {
        const c = parseContent({ ...base, interactive: { kind: 'cta', body: 'Visit us', buttons: [{ type: 'url', title: 'Website', url: 'https://example.com' }, { type: 'call', title: 'Call', phone: '+91 98765 43210' }] } }, 'http://app');
        const content = await toBaileys(c, async () => Buffer.alloc(0));
        expect(isInteractive(content)).toBe(true);
        expect(plain(content)).toEqual({ text: base.fallback });

        const msg = interactiveMessage((c as Extract<typeof c, { type: 'interactive' }>).interactive) as any;
        expect(msg.body.text).toBe('Visit us');
        expect(msg.nativeFlowMessage.buttons.map((b: any) => b.name)).toEqual(['cta_url', 'cta_call']);
        expect(JSON.parse(msg.nativeFlowMessage.buttons[1].buttonParamsJson).phone_number).toBe('+919876543210');
    });
});
