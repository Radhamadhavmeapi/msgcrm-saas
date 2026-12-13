import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Download, Folder, FolderPlus, HardDrive, Loader2, MoreHorizontal, Pencil, Trash2, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import type { MediaItem } from '@/components/messaging/media-picker';
import { KIND_ICON } from '@/components/messaging/media-picker';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { FilterChips } from '@/components/ui/filter-chips';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';
import { uploadProblem } from '@/lib/media-limits';

type Props = {
    media: Paginated<MediaItem>;
    folders: { id: number; name: string; media_count: number }[];
    filters: { folder?: string; kind?: string; search?: string };
    usage: { used_bytes: number; limit_bytes: number | null };
    limits: Record<string, { ext: string[]; max_mb: number }>;
    canManage: boolean;
};

export default function MediaLibrary({ media, folders, filters, usage, limits, canManage }: Props) {
    const { t } = useTrans();
    const errors = usePage().props.errors as Record<string, string>;
    const [dragging, setDragging] = useState(false);
    const [newFolder, setNewFolder] = useState(false);
    const [renaming, setRenaming] = useState<MediaItem | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const upload = useForm<{ files: File[]; folder_id: string | null }>({ files: [], folder_id: null });
    const folderForm = useForm({ name: '' });
    const renameForm = useForm({ name: '' });
    const go = (next: Record<string, string | undefined>) => router.get('/media', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v)), { preserveState: true, replace: true });
    const pct = usage.limit_bytes ? Math.min(100, Math.round((usage.used_bytes / usage.limit_bytes) * 100)) : 0;
    const [localError, setLocalError] = useState<string | null>(null);
    const uploadError = localError ?? Object.entries(errors).find(([k]) => k.startsWith('files'))?.[1];

    const send = (files: FileList | File[] | null) => {
        if (!files || !files.length) {
            return;
        }

        const problem = uploadProblem(files, t);
        if (problem) {
            setLocalError(problem);

            return;
        }

        setLocalError(null);
        upload.transform(() => ({ files: Array.from(files), folder_id: filters.folder && filters.folder !== 'none' ? filters.folder : null }));
        upload.post('/media', { forceFormData: true, preserveScroll: true });
    };

    return (
        <>
            <Head title={t('Media library')} />
            <PageBody>
                <PageHeader
                    icon={HardDrive}
                    tone="amber"
                    title={t('Media library')}
                    description={t('Images, videos, voice notes and documents for your templates and messages.')}
                    actions={
                        <>
                            <Button variant="outline" onClick={() => setNewFolder(true)}>
                                <FolderPlus />
                                {t('New folder')}
                            </Button>
                            <Button variant="gradient" onClick={() => input.current?.click()} disabled={upload.processing}>
                                {upload.processing ? <Loader2 className="animate-spin" /> : <Upload />}
                                {t('Upload')}
                            </Button>
                            <input ref={input} type="file" multiple className="sr-only" onChange={(e) => send(e.target.files)} />
                        </>
                    }
                />
                <div className="grid gap-6 lg:grid-cols-[240px_1fr]">
                    <aside className="grid h-fit gap-4">
                        <nav aria-label={t('Folders')} className="grid gap-0.5">
                            {[{ id: '', name: t('All files') }, { id: 'none', name: t('No folder') }, ...folders.map((f) => ({ id: String(f.id), name: f.name, count: f.media_count }))].map((f) => (
                                <div key={f.id} className="group flex items-center">
                                    <button
                                        type="button"
                                        onClick={() => go({ folder: f.id || undefined })}
                                        aria-current={(filters.folder ?? '') === f.id ? 'page' : undefined}
                                        className="nav-item flex h-9 flex-1 items-center gap-2 rounded-lg px-2.5 text-left text-sm text-muted-foreground"
                                    >
                                        <Folder className="size-4" />
                                        <span className="flex-1 truncate">{f.name}</span>
                                        {'count' in f && <span className="text-xs tabular">{f.count}</span>}
                                    </button>
                                    {canManage && 'count' in f && (
                                        <button type="button" className="ml-1 rounded p-1 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive-foreground focus:opacity-100" aria-label={t('Delete :name', { name: f.name })} onClick={() => confirm(t('Delete the folder ":name"? Its files are kept.', { name: f.name })) && router.delete(`/media/folders/${f.id}`)}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </nav>
                        <section className="grid gap-2 rounded-2xl border bg-card/80 p-4 text-sm">
                            <div className="flex items-center justify-between">
                                <span className="font-medium">{t('Storage')}</span>
                                <span className="text-xs text-muted-foreground tabular">
                                    {formatBytes(usage.used_bytes)} / {usage.limit_bytes ? formatBytes(usage.limit_bytes) : t('Unlimited')}
                                </span>
                            </div>
                            {usage.limit_bytes && (
                                <div className="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('Storage')}>
                                    <div className={cn('h-full rounded-full', pct > 90 ? 'bg-destructive' : 'bg-brand-gradient')} style={{ width: `${pct}%` }} />
                                </div>
                            )}
                            <ul className="mt-1 grid gap-1 text-[11px] text-muted-foreground">
                                {Object.entries(limits).map(([k, l]) => (
                                    <li key={k}>
                                        <span className="capitalize">{t(k.charAt(0).toUpperCase() + k.slice(1))}</span>: {l.ext.join(', ')} · {t('max :mb MB', { mb: l.max_mb })}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </aside>
                    <div
                        className={cn('grid content-start gap-4 rounded-2xl', dragging && 'ring-2 ring-[color-mix(in_oklab,var(--primary)_55%,transparent)] ring-offset-4 ring-offset-background')}
                        onDragOver={(e) => {
                            e.preventDefault();
                            setDragging(true);
                        }}
                        onDragLeave={() => setDragging(false)}
                        onDrop={(e) => {
                            e.preventDefault();
                            setDragging(false);
                            send(e.dataTransfer.files);
                        }}
                    >
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <SearchInput value={filters.search ?? ''} placeholder={t('Search files')} />
                            <FilterChips
                                label={t('Filter by type')}
                                value={filters.kind ?? null}
                                onChange={(kind) => go({ kind: kind ?? undefined })}
                                chips={[
                                    { value: null, label: t('All') },
                                    { value: 'image', label: t('Image') },
                                    { value: 'video', label: t('Video') },
                                    { value: 'audio', label: t('Audio') },
                                    { value: 'document', label: t('Document') },
                                ]}
                            />
                        </div>
                        {(uploadError || errors.media) && <InputError message={uploadError ?? errors.media} />}
                        {media.data.length === 0 ? (
                            <EmptyState icon={Upload} title={t('No files here yet')} description={t('Drag files here or use Upload. JPG/PNG images, MP4 videos, MP3/OGG audio and PDF/Office documents.')} />
                        ) : (
                            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                                {media.data.map((m) => {
                                    const Icon = KIND_ICON[m.kind];

                                    return (
                                        <li key={m.id} className="group relative overflow-hidden rounded-2xl border bg-card/80 shadow-soft">
                                            <a href={m.url} target="_blank" rel="noreferrer" className="flex aspect-[4/3] items-center justify-center bg-surface-2">
                                                {m.thumb_url ? <img src={m.thumb_url} alt={m.name} className="size-full object-cover" loading="lazy" /> : <Icon className="size-10 text-muted-foreground" />}
                                            </a>
                                            <div className="flex items-center gap-1 p-2.5">
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-medium">{m.name}</span>
                                                    <span className="text-[11px] text-muted-foreground">{formatBytes(m.size)}</span>
                                                </span>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" className="size-7" aria-label={t('Actions')}>
                                                            <MoreHorizontal className="size-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem onSelect={() => { setRenaming(m); renameForm.setData('name', m.name); }}>
                                                            <Pencil className="mr-2" />
                                                            {t('Rename')}
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem asChild>
                                                            <a href={`${m.url}?download=1`}>
                                                                <Download className="mr-2" />
                                                                {t('Download')}
                                                            </a>
                                                        </DropdownMenuItem>
                                                        {folders.length > 0 && <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Move to')}</DropdownMenuLabel>}
                                                        {folders.filter((f) => f.id !== m.folder_id).map((f) => (
                                                            <DropdownMenuItem key={f.id} onSelect={() => router.patch(`/media/${m.id}`, { folder_id: f.id }, { preserveScroll: true })}>
                                                                <Folder className="mr-2" />
                                                                {f.name}
                                                            </DropdownMenuItem>
                                                        ))}
                                                        {m.folder_id && (
                                                            <DropdownMenuItem onSelect={() => router.patch(`/media/${m.id}`, { folder_id: null }, { preserveScroll: true })}>{t('No folder')}</DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-destructive-foreground" onSelect={() => confirm(t('Delete ":name"?', { name: m.name })) && router.delete(`/media/${m.id}`, { preserveScroll: true })}>
                                                            <Trash2 className="mr-2" />
                                                            {t('Delete')}
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                        <Pagination page={media} />
                    </div>
                </div>
            </PageBody>
            <Dialog open={newFolder} onOpenChange={setNewFolder}>
                <DialogContent className="rounded-2xl sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{t('New folder')}</DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            folderForm.post('/media/folders', { onSuccess: () => { folderForm.reset(); setNewFolder(false); } });
                        }}
                        className="grid gap-4"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="folder-name">{t('Name')}</Label>
                            <Input id="folder-name" value={folderForm.data.name} onChange={(e) => folderForm.setData('name', e.target.value)} required autoFocus />
                            <InputError message={folderForm.errors.name} />
                        </div>
                        <DialogFooter>
                            <Button type="submit" variant="gradient" disabled={folderForm.processing}>
                                {t('Create folder')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog open={!!renaming} onOpenChange={(o) => !o && setRenaming(null)}>
                <DialogContent className="rounded-2xl sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{t('Rename')}</DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            renameForm.patch(`/media/${renaming?.id}`, { preserveScroll: true, onSuccess: () => setRenaming(null) });
                        }}
                        className="grid gap-4"
                    >
                        <Input value={renameForm.data.name} onChange={(e) => renameForm.setData('name', e.target.value)} required aria-label={t('Name')} />
                        <DialogFooter>
                            <Button type="submit" variant="gradient" disabled={renameForm.processing}>
                                {t('Save')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

MediaLibrary.layout = { breadcrumbs: [{ title: 'Media library', href: '/media' }] };
