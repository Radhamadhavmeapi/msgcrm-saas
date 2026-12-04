import { Loader2, Search, Star, Sticker as StickerIcon, Tag, Trash2, Upload } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useTrans } from '@/hooks/use-trans';
import { firstError } from '@/lib/http';
import { cn } from '@/lib/utils';

export type StickerCard = { id: number; media_id: number; url: string | null; animated: boolean; tag: string | null; favourite: boolean; source: string; last_used_at: string | null };
type Library = { recent: StickerCard[]; favourites: StickerCard[]; library: StickerCard[] };

function xsrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

async function call<T>(method: string, url: string, body?: unknown): Promise<{ ok: boolean; data: T }> {
    const isForm = body instanceof FormData;
    const res = await fetch(url, {
        method,
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), ...(isForm || body === undefined ? {} : { 'Content-Type': 'application/json' }) },
    });

    return { ok: res.ok, data: (await res.json().catch(() => ({}))) as T };
}

/** Composer sticker tray: Recent / Favourites / Library, make a sticker from a picture, tag and favourite. */
export function StickerTray({ onSend, disabled }: { onSend: (s: StickerCard) => void; disabled?: boolean }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const [tab, setTab] = useState<keyof Library>('recent');
    const [data, setData] = useState<Library | null>(null);
    const [q, setQ] = useState('');
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const [tag, setTag] = useState('');
    const file = useRef<HTMLInputElement>(null);

    const load = useCallback(async (term = '') => {
        const r = await call<Library>('GET', `/live-chat/stickers${term ? `?q=${encodeURIComponent(term)}` : ''}`);
        if (r.ok) {
            setData(r.data);
            setTab((cur) => (cur === 'recent' && !r.data.recent.length ? 'library' : cur));
        }
    }, []);
    useEffect(() => {
        if (open && !data) void load();
    }, [open, data, load]);
    useEffect(() => {
        if (!open) return;
        const id = setTimeout(() => void load(q.trim()), 250);

        return () => clearTimeout(id);
    }, [q, open, load]);

    const make = async (f: File | undefined) => {
        if (!f) return;
        setBusy(true);
        setError(null);
        setNote(null);
        const fd = new FormData();
        fd.append('file', f);
        const r = await call<{ sticker: StickerCard; note: string | null }>('POST', '/live-chat/stickers', fd);
        setBusy(false);
        if (file.current) file.current.value = '';
        if (!r.ok) {
            setError(firstError(r.data as never, t('The sticker could not be made right now. Try again.')));

            return;
        }
        setNote(r.data.note);
        setTab('library');
        await load(q.trim());
    };
    const patch = async (s: StickerCard, body: Partial<StickerCard>) => {
        const r = await call<{ sticker: StickerCard }>('PATCH', `/live-chat/stickers/${s.id}`, body);
        if (r.ok) await load(q.trim());
    };
    const remove = async (s: StickerCard) => {
        if (!confirm(t('Remove this sticker from the library?'))) return;
        await call('DELETE', `/live-chat/stickers/${s.id}`);
        await load(q.trim());
    };

    const items = data?.[tab] ?? [];
    const tabs: { id: keyof Library; label: string }[] = [
        { id: 'recent', label: t('Recent') },
        { id: 'favourites', label: t('Favourites') },
        { id: 'library', label: t('Library') },
    ];

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button type="button" variant="ghost" size="icon" className="size-10 shrink-0 rounded-full" disabled={disabled} aria-label={t('Stickers')} title={t('Stickers')} data-test="sticker-tray-button">
                    <StickerIcon className="size-5" />
                </Button>
            </PopoverTrigger>
            <PopoverContent side="top" align="start" className="w-[min(92vw,380px)] p-2" data-test="sticker-tray">
                <div className="mb-2 flex items-center gap-1">
                    <div role="tablist" className="flex flex-1 rounded-lg bg-[var(--chat-panel)] p-0.5 text-xs">
                        {tabs.map((x) => (
                            <button key={x.id} type="button" role="tab" aria-selected={tab === x.id} onClick={() => setTab(x.id)} className={cn('flex-1 rounded-md py-1', tab === x.id ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground')}>
                                {x.label}
                            </button>
                        ))}
                    </div>
                    <Button type="button" size="sm" variant="outline" className="h-7 text-xs" onClick={() => file.current?.click()} disabled={busy} data-test="sticker-make">
                        {busy ? <Loader2 className="size-3.5 animate-spin" /> : <Upload className="size-3.5" />}
                        {t('Make sticker')}
                    </Button>
                    <input ref={file} type="file" accept="image/png,image/jpeg,image/gif,image/webp" className="sr-only" onChange={(e) => make(e.target.files?.[0])} aria-label={t('Make sticker')} />
                </div>
                <div className="relative mb-2">
                    <Search className="pointer-events-none absolute top-1/2 left-2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                    <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search by tag')} className="h-8 pl-7 text-xs" aria-label={t('Search stickers by tag')} />
                </div>
                {note && <p className="mb-2 rounded-md bg-[color-mix(in_oklab,var(--tile-amber)_15%,transparent)] px-2 py-1 text-xs">{note}</p>}
                {error && <p className="mb-2 text-xs text-destructive-foreground" role="alert">{error}</p>}
                {!data ? (
                    <Loader2 className="mx-auto my-8 size-5 animate-spin text-muted-foreground" />
                ) : items.length === 0 ? (
                    <p className="px-2 py-8 text-center text-xs text-muted-foreground">
                        {tab === 'recent' ? t('Stickers you send show here.') : tab === 'favourites' ? t('Star a sticker to keep it here.') : t('Stickers customers send you are saved here. Make your own from a PNG, JPG, GIF or WebP.')}
                    </p>
                ) : (
                    <ul className="grid max-h-72 grid-cols-4 gap-1 overflow-y-auto" aria-label={t('Stickers')}>
                        {items.map((s) => (
                            <li key={s.id} className="group relative">
                                <button type="button" onClick={() => { onSend(s); setOpen(false); }} className="flex aspect-square w-full items-center justify-center rounded-md hover:bg-accent" aria-label={s.tag ? t('Send sticker :tag', { tag: s.tag }) : t('Send sticker')} title={s.tag ?? undefined} data-test="sticker-item">
                                    {s.url && <img src={s.url} alt={s.tag ?? t('Sticker')} loading="lazy" className="size-[72px] object-contain" />}
                                </button>
                                <span className="absolute top-0 right-0 flex gap-0.5 opacity-0 group-hover:opacity-100 focus-within:opacity-100">
                                    <button type="button" onClick={() => patch(s, { favourite: !s.favourite })} className="rounded bg-card/90 p-0.5 shadow-sm" aria-label={s.favourite ? t('Remove from favourites') : t('Add to favourites')}>
                                        <Star className={cn('size-3', s.favourite && 'fill-[var(--tile-amber)] text-[var(--tile-amber)]')} />
                                    </button>
                                    <button type="button" onClick={() => { setEditing(s.id); setTag(s.tag ?? ''); }} className="rounded bg-card/90 p-0.5 shadow-sm" aria-label={t('Tag')}>
                                        <Tag className="size-3" />
                                    </button>
                                    <button type="button" onClick={() => remove(s)} className="rounded bg-card/90 p-0.5 shadow-sm" aria-label={t('Remove')}>
                                        <Trash2 className="size-3" />
                                    </button>
                                </span>
                                {s.favourite && <Star className="pointer-events-none absolute bottom-0.5 left-0.5 size-3 fill-[var(--tile-amber)] text-[var(--tile-amber)] group-hover:hidden" />}
                                {editing === s.id && (
                                    <form
                                        className="absolute inset-x-0 bottom-0 z-10"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            setEditing(null);
                                            void patch(s, { tag: tag.trim() || null });
                                        }}
                                    >
                                        <Input autoFocus value={tag} maxLength={40} onChange={(e) => setTag(e.target.value)} onBlur={() => setEditing(null)} placeholder={t('Tag')} className="h-6 px-1 text-[11px]" aria-label={t('Sticker tag')} />
                                    </form>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </PopoverContent>
        </Popover>
    );
}
