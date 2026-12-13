import { FileText, ImageIcon, Loader2, Mic, Upload, Video } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';
import { cn } from '@/lib/utils';
import { uploadProblem } from '@/lib/media-limits';

export type MediaItem = { id: number; name: string; kind: 'image' | 'video' | 'audio' | 'document'; mime: string; size: number; url: string; thumb_url: string | null; folder_id: number | null; created_at: string };

export const KIND_ICON = { image: ImageIcon, video: Video, audio: Mic, document: FileText } as const;

function xsrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

/** Pick (or upload) a file from the media library. */
export function MediaPicker({ open, onOpenChange, kinds, onPick }: { open: boolean; onOpenChange: (o: boolean) => void; kinds: string[]; onPick: (m: MediaItem) => void }) {
    const { t } = useTrans();
    const [items, setItems] = useState<MediaItem[] | null>(null);
    const [search, setSearch] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [uploading, setUploading] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const ctrl = new AbortController();
        const id = setTimeout(() => {
            fetch(`/media/picker?kind=${kinds.join(',')}&search=${encodeURIComponent(search)}`, { headers: { Accept: 'application/json' }, signal: ctrl.signal })
                .then((r) => r.json())
                .then((j) => setItems(j.data))
                .catch(() => undefined);
        }, 200);

        return () => {
            clearTimeout(id);
            ctrl.abort();
        };
    }, [open, search, kinds]);

    const upload = async (files: FileList | null) => {
        if (!files?.length) {
            return;
        }

        const problem = uploadProblem(files, t);
        if (problem) {
            setError(problem);

            return;
        }

        setUploading(true);
        setError(null);
        const fd = new FormData();
        Array.from(files).forEach((f) => fd.append('files[]', f));
        const res = await fetch('/media', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } });
        const json = await res.json().catch(() => ({}));
        setUploading(false);

        if (!res.ok) {
            setError(Object.values((json.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? json.message ?? t('Upload failed.'));

            return;
        }

        const added = (json.data as MediaItem[]).filter((m) => kinds.includes(m.kind));
        setItems((prev) => [...added, ...(prev ?? [])]);

        if (added.length === 1) {
            onPick(added[0]);
            onOpenChange(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] overflow-hidden rounded-2xl sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{t('Media library')}</DialogTitle>
                    <DialogDescription>{t('Choose a file or upload a new one.')}</DialogDescription>
                </DialogHeader>
                <div className="flex gap-2">
                    <Input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search files')} aria-label={t('Search files')} />
                    <Button type="button" variant="gradient" onClick={() => input.current?.click()} disabled={uploading}>
                        {uploading ? <Loader2 className="animate-spin" /> : <Upload />}
                        {t('Upload')}
                    </Button>
                    <input ref={input} type="file" multiple className="sr-only" onChange={(e) => upload(e.target.files)} />
                </div>
                {error && <p className="text-sm text-destructive-foreground">{error}</p>}
                <div className="grid max-h-[55vh] grid-cols-2 gap-3 overflow-y-auto p-0.5 sm:grid-cols-4">
                    {items === null && <Loader2 className="col-span-full mx-auto my-10 animate-spin text-muted-foreground" />}
                    {items?.length === 0 && <p className="col-span-full py-10 text-center text-sm text-muted-foreground">{t('No matching files yet. Upload one.')}</p>}
                    {items?.map((m) => {
                        const Icon = KIND_ICON[m.kind];

                        return (
                            <button
                                key={m.id}
                                type="button"
                                onClick={() => {
                                    onPick(m);
                                    onOpenChange(false);
                                }}
                                className={cn('group grid overflow-hidden rounded-xl border bg-card text-left hover:ring-2 hover:ring-[color-mix(in_oklab,var(--primary)_50%,transparent)]')}
                            >
                                <span className="flex aspect-square items-center justify-center bg-surface-2">
                                    {m.thumb_url ? <img src={m.thumb_url} alt="" className="size-full object-cover" loading="lazy" /> : <Icon className="size-8 text-muted-foreground" />}
                                </span>
                                <span className="truncate px-2 pt-1.5 text-xs font-medium">{m.name}</span>
                                <span className="px-2 pb-1.5 text-[11px] text-muted-foreground">{formatBytes(m.size)}</span>
                            </button>
                        );
                    })}
                </div>
            </DialogContent>
        </Dialog>
    );
}
