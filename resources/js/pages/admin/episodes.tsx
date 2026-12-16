import { Head, router } from '@inertiajs/react';
import { ArrowDownUp, Check, ChevronsUpDown, Clapperboard, ExternalLink, Facebook, Film, Instagram, ListChecks, Loader2, MoreHorizontal, Pencil, Plus, RefreshCw, Send, Table2, Trash2, Undo2, Upload, X, Youtube } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { useAsk } from '@/components/admin/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { errorOf, ist, istInput, mb, numberFromName, pad, sendJson, uploadChunked } from '@/lib/episodes';
import { formatBytes } from '@/lib/template';
import { cn } from '@/lib/utils';

type Episode = {
    id: number; video_type: string; type_label: string; episode_no: number | null; label: string; slug: string; title: string; description: string;
    industry: string | null; feature: string | null; instagram_url: string | null; youtube_url: string | null; facebook_url: string | null;
    help_slug: string | null; transcript: string; status: 'draft' | 'scheduled' | 'published'; publish_at: string | null; published_at: string | null;
    show_on_home: boolean; video_status: 'none' | 'queued' | 'compressing' | 'ready' | 'failed'; video_error: string | null; video_bytes: number | null;
    original_bytes: number | null; duration_sec: number | null; video_url: string | null; cover_url: string | null; cover_auto: boolean; has_cover: boolean;
    views: number; ever_published: boolean; youtube_import: boolean;
};
type VideoTypeOption = { key: string; label: string; section: string; numbered: boolean };
type Tags = { industry: string[]; feature: string[] };
type Guide = { slug: string; title: string; section: string };
type Rebuild = {
    configured: boolean; repo: string; last_sent_at: string | null;
    last: { status: 'queued' | 'sent' | 'failed' | 'skipped'; reason: string | null; error: string | null; at: string } | null;
    run: { status: string; conclusion: string | null; url: string; updated_at: string; name: string | null } | null;
};
type Props = {
    episodes: Episode[]; nextNo: number; types: VideoTypeOption[]; tags: Tags; guides: Guide[]; rebuild: Rebuild; storageBytes: number;
    playlist: string; docsBase: string; maxVideoMb: number; chunkBytes: number;
};

const selectCls = 'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring/50';
const reload = () => router.reload({ only: ['episodes', 'nextNo', 'rebuild', 'storageBytes', 'tags'] });

/** Admin → Website → Episodes: short videos for msgcrm.in (served by /api/public/episodes; the site rebuilds by itself). */
export default function Episodes(props: Props) {
    const { episodes, types, rebuild, storageBytes } = props;
    const { t } = useTrans();
    const ask = useAsk();
    const [typeFilter, setTypeFilter] = useState('');
    const [editing, setEditing] = useState<Episode | 'new' | null>(null);
    const [dialog, setDialog] = useState<'bulk' | 'grid' | 'lists' | 'renumber' | 'youtube' | null>(null);
    const shown = useMemo(() => episodes.filter((e) => !typeFilter || e.video_type === typeFilter), [episodes, typeFilter]);
    const busy = episodes.some((e) => e.video_status === 'queued' || e.video_status === 'compressing') || rebuild.last?.status === 'queued' || rebuild.run?.status === 'in_progress' || rebuild.run?.status === 'queued';

    // While a video compresses or the website rebuilds, keep the page fresh
    useEffect(() => {
        if (!busy || editing || dialog) return;
        const id = window.setInterval(reload, 5000);
        return () => window.clearInterval(id);
    }, [busy, editing, dialog]);

    const act = async (method: 'POST' | 'DELETE', url: string, done: string) => {
        const r = await sendJson(method, url);
        if (r.ok) toast.success(done);
        else toast.error(errorOf(r.data, t('Something went wrong.')));
        reload();
    };
    const rebuildNow = async () => {
        const r = await sendJson<{ result: string }>('POST', '/admin/episodes/rebuild');
        if (!r.ok) toast.error(errorOf(r.data, t('Something went wrong.')));
        else if (r.data.result === 'sent') toast.success(t('Website rebuild started.'));
        else if (r.data.result === 'skipped') toast.warning(t('Not connected: add LANDING_DISPATCH_TOKEN to .env.'));
        else toast.error(t('GitHub refused the rebuild. See the status bar.'));
        reload();
    };

    const published = episodes.filter((e) => e.status === 'published').length;

    return (
        <>
            <Head title={t('Episodes')} />
            <PageBody>
                <PageHeader icon={Clapperboard} tone="emerald" title={t('Episodes')} description={t('Short videos for the website (msgcrm.in): one business problem solved in each.')}
                    stats={[{ label: t('Videos'), value: episodes.length }, { label: t('Published'), value: published }, { label: t('Storage used'), value: formatBytes(storageBytes) }]}
                    actions={<>
                        <Button variant="outline" onClick={() => setDialog('youtube')} data-test="ep-youtube"><Youtube />{t('Import from YouTube')}</Button>
                        <Button variant="outline" onClick={() => setDialog('bulk')} data-test="ep-bulk"><Upload />{t('Bulk upload videos')}</Button>
                        <Button variant="gradient" onClick={() => setEditing('new')} data-test="ep-new"><Plus />{t('Add video')}</Button>
                    </>} />

                <div className="flex flex-wrap items-center gap-2 rounded-2xl border bg-card/80 px-4 py-3 text-sm shadow-soft" data-test="ep-rebuild">
                    <RefreshCw className={cn('size-4 shrink-0', busy && 'animate-spin')} />
                    <span className="flex-1"><RebuildText rebuild={rebuild} /></span>
                    {rebuild.run?.url && <a href={rebuild.run.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground">GitHub<ExternalLink className="size-3" /></a>}
                    <Button size="sm" variant="outline" onClick={() => ask(t('Rebuild the website now?'), rebuildNow, { destructive: false, confirmLabel: t('Rebuild now') })}>{t('Rebuild website')}</Button>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label={t('Type')} className={cn(selectCls, 'w-56')} value={typeFilter} onChange={(e) => setTypeFilter(e.target.value)} data-test="ep-type-filter">
                        <option value="">{t('All types (:n)', { n: episodes.length })}</option>
                        {types.map((ty) => <option key={ty.key} value={ty.key}>{t(ty.label)} ({episodes.filter((e) => e.video_type === ty.key).length})</option>)}
                    </select>
                    <div className="ml-auto flex flex-wrap gap-2">
                        <Button size="sm" variant="outline" onClick={() => setDialog('grid')} disabled={!episodes.length}><Table2 />{t('Quick edit')}</Button>
                        <Button size="sm" variant="outline" onClick={() => setDialog('lists')}><ListChecks />{t('Industry & feature lists')}</Button>
                        <Button size="sm" variant="outline" onClick={() => setDialog('renumber')} disabled={!episodes.some((e) => e.video_type === 'episode')}><ArrowDownUp />{t('Renumber episodes')}</Button>
                    </div>
                </div>

                {!episodes.length ? <EmptyState icon={Clapperboard} title={t('No episodes yet')} description={t('Add one, import the YouTube playlist, or bulk-upload EP01.mp4, EP02.mp4…')} />
                    : !shown.length ? <EmptyState icon={Clapperboard} title={t('No video of this type')} description={t('Pick another type, or All types.')} />
                    : (
                        <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                            <table className="w-full text-sm" data-test="episodes-table">
                                <thead className="text-xs text-muted-foreground"><tr className="border-b">
                                    <th className="w-16 px-3 py-2 text-left font-medium">{t('Cover')}</th><th className="px-3 py-2 text-left font-medium">{t('Title')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Type')}</th><th className="px-3 py-2 text-left font-medium">{t('Industry')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Feature')}</th><th className="px-3 py-2 text-left font-medium">{t('Links')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Status')}</th><th className="px-3 py-2 text-right font-medium">{t('Views')}</th><th className="w-10" />
                                </tr></thead>
                                <tbody>
                                    {shown.map((e) => (
                                        <tr key={e.id} className="border-b align-top last:border-0" data-test={`ep-row-${e.id}`}>
                                            <td className="px-3 py-2">{e.cover_url ? <img src={e.cover_url} alt="" className="h-16 w-9 rounded object-cover" loading="lazy" /> : <div className="flex h-16 w-9 items-center justify-center rounded bg-muted"><Film className="size-4 text-muted-foreground" /></div>}</td>
                                            <td className="px-3 py-2">
                                                <div className="font-medium">{e.episode_no != null && <span className="mr-1 text-muted-foreground">{e.label} ·</span>}{e.title || <span className="text-muted-foreground">{t('(no title yet)')}</span>}</div>
                                                <VideoState e={e} />
                                            </td>
                                            <td className="px-3 py-2">{e.episode_no != null ? t('Episode') : <Badge variant="secondary">{t(e.type_label)}</Badge>}</td>
                                            <td className="px-3 py-2">{e.industry || '—'}</td>
                                            <td className="px-3 py-2">{e.feature || '—'}</td>
                                            <td className="px-3 py-2"><Links e={e} docsBase={props.docsBase} /></td>
                                            <td className="px-3 py-2"><StatusBadge e={e} /></td>
                                            <td className="px-3 py-2 text-right tabular-nums">{e.views.toLocaleString('en-IN')}</td>
                                            <td className="px-3 py-2">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={t('Actions')}><MoreHorizontal /></Button></DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem onClick={() => setEditing(e)}><Pencil />{t('Edit')}</DropdownMenuItem>
                                                        {e.status !== 'published' && <DropdownMenuItem onClick={() => ask(t('Publish :label now?', { label: e.label }), () => act('POST', `/admin/episodes/${e.id}/publish?when=now`, t('Published: the website updates in a few minutes.')), { destructive: false, confirmLabel: t('Publish') })}><Send />{t('Publish now')}</DropdownMenuItem>}
                                                        {e.status !== 'draft' && <DropdownMenuItem onClick={() => ask(t('Unpublish :label?', { label: e.label }), () => act('POST', `/admin/episodes/${e.id}/unpublish`, t('Unpublished: the website updates in a few minutes.')), { confirmLabel: t('Unpublish') })}><Undo2 />{t('Unpublish')}</DropdownMenuItem>}
                                                        {e.video_status === 'failed' && <DropdownMenuItem onClick={() => act('POST', `/admin/episodes/${e.id}/retry-video`, t('Compressing again.'))}><RefreshCw />{t('Retry compression')}</DropdownMenuItem>}
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-destructive" onClick={() => ask(t('Delete :label and its video?', { label: e.label }), () => act('DELETE', `/admin/episodes/${e.id}`, t('Deleted.')), { confirmLabel: t('Delete') })}><Trash2 />{t('Delete')}</DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
            </PageBody>

            {editing && <Editor {...props} episode={editing === 'new' ? null : editing} onClose={() => { setEditing(null); reload(); }} />}
            {dialog === 'bulk' && <BulkUpload {...props} onClose={() => { setDialog(null); reload(); }} />}
            {dialog === 'grid' && <QuickEdit episodes={shown} tags={props.tags} onClose={() => { setDialog(null); reload(); }} />}
            {dialog === 'lists' && <ListsEditor tags={props.tags} onClose={() => { setDialog(null); reload(); }} />}
            {dialog === 'renumber' && <Renumber episodes={episodes.filter((e) => e.video_type === 'episode')} onClose={() => { setDialog(null); reload(); }} />}
            {dialog === 'youtube' && <YoutubeImport playlist={props.playlist} onClose={() => { setDialog(null); reload(); }} />}
        </>
    );
}

function RebuildText({ rebuild }: { rebuild: Rebuild }) {
    const { t } = useTrans();
    if (!rebuild.configured) return <>{t('Website rebuild is not connected: add LANDING_DISPATCH_TOKEN to .env (repo :repo).', { repo: rebuild.repo })}</>;
    const run = rebuild.run;
    const runText = !run ? null : run.status !== 'completed' ? t('building now…') : run.conclusion === 'success' ? t('build succeeded') : t('build :result', { result: run.conclusion ?? run.status });

    return (
        <>
            {t('Website: last rebuilt :time IST', { time: rebuild.last_sent_at ? ist(rebuild.last_sent_at) : '—' })}
            {runText && <span className={cn('ml-1', run?.conclusion && run.conclusion !== 'success' ? 'text-destructive' : 'text-muted-foreground')}>({runText})</span>}
            {rebuild.last?.status === 'queued' && <span className="ml-1 text-muted-foreground">{t('· a rebuild is queued')}</span>}
            {rebuild.last?.status === 'failed' && <span className="ml-1 text-destructive">{t('· last request failed: :error', { error: rebuild.last.error ?? '' })}</span>}
        </>
    );
}

function StatusBadge({ e }: { e: Episode }) {
    const { t } = useTrans();
    if (e.status === 'published') return <Badge variant="brand">{t('Published')}</Badge>;
    if (e.status === 'scheduled') return <Badge variant="secondary" title={ist(e.publish_at)}>{t('Scheduled')} · {ist(e.publish_at)}</Badge>;

    return <Badge variant="outline">{t('Draft')}</Badge>;
}

function VideoState({ e }: { e: Episode }) {
    const { t } = useTrans();
    if (e.video_status === 'queued' || e.video_status === 'compressing') return <span className="inline-flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400"><Loader2 className="size-3 animate-spin" />{t('Compressing…')}</span>;
    if (e.video_status === 'failed') return <span className="text-xs text-destructive" title={e.video_error ?? ''}>{t('Compression failed')}</span>;
    if (e.video_status === 'ready') return <span className="text-xs text-muted-foreground">{mb(e.video_bytes)}{e.duration_sec ? ` · ${Math.round(e.duration_sec)} s` : ''}</span>;

    return <span className="text-xs text-muted-foreground">{e.youtube_url ? t('YouTube only (no video uploaded)') : t('No video')}</span>;
}

function Links({ e, docsBase }: { e: Episode; docsBase: string }) {
    const { t } = useTrans();
    const items = [
        e.instagram_url && { href: e.instagram_url, icon: Instagram, label: 'Instagram' },
        e.youtube_url && { href: e.youtube_url, icon: Youtube, label: 'YouTube' },
        e.facebook_url && { href: e.facebook_url, icon: Facebook, label: 'Facebook' },
    ].filter(Boolean) as { href: string; icon: typeof Instagram; label: string }[];
    if (!items.length && !e.help_slug) return <span className="text-muted-foreground">—</span>;

    return (
        <span className="flex flex-wrap items-center gap-2">
            {items.map((l) => <a key={l.label} href={l.href} target="_blank" rel="noreferrer" title={l.label} aria-label={l.label} className="text-muted-foreground hover:text-foreground"><l.icon className="size-4" /></a>)}
            {e.help_slug && <a href={docsBase + e.help_slug} target="_blank" rel="noreferrer" className="text-xs underline" title={t('Docs article')}>{e.help_slug}</a>}
        </span>
    );
}

// ---------------------------------------------------------------------------------------------------------------

function GuidePicker({ guides, value, onChange }: { guides: Guide[]; value: string; onChange: (v: string) => void }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const current = guides.find((g) => g.slug === value);
    const sections = useMemo(() => [...new Set(guides.map((g) => g.section))], [guides]);

    return (
        <div className="flex gap-1">
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button id="ep-guide" variant="outline" role="combobox" aria-expanded={open} className="flex-1 justify-between font-normal" data-test="ep-guide">
                        <span className="truncate">{current ? current.title : value || t('Pick a guide…')}</span><ChevronsUpDown className="opacity-50" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent className="w-[--radix-popover-trigger-width] min-w-80 p-0" align="start">
                    <Command>
                        <CommandInput placeholder={t('Search guides…')} />
                        <CommandList>
                            <CommandEmpty>{t('No guide found.')}</CommandEmpty>
                            {sections.map((s) => (
                                <CommandGroup key={s} heading={s}>
                                    {guides.filter((g) => g.section === s).map((g) => (
                                        <CommandItem key={g.slug} value={`${g.title} ${g.slug} ${s}`} onSelect={() => { onChange(g.slug); setOpen(false); }}>
                                            <Check className={cn('size-4', g.slug === value ? 'opacity-100' : 'opacity-0')} />{g.title}
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            ))}
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
            {value && <Button variant="ghost" size="icon" aria-label={t('Clear')} onClick={() => onChange('')}><X /></Button>}
        </div>
    );
}

function TagSelect({ id, list, value, onChange }: { id?: string; list: string[]; value: string; onChange: (v: string) => void }) {
    const all = [...new Set([...list, ...(value ? [value] : [])])];

    return (
        <select id={id} className={selectCls} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">—</option>
            {all.map((x) => <option key={x}>{x}</option>)}
        </select>
    );
}

function Editor({ episode, nextNo, types, tags, guides, maxVideoMb, chunkBytes, onClose }: Props & { episode: Episode | null; onClose: () => void }) {
    const { t } = useTrans();
    const [f, setF] = useState({
        video_type: episode?.video_type ?? 'episode', episode_no: String(episode?.episode_no ?? nextNo), title: episode?.title ?? '', description: episode?.description ?? '',
        industry: episode?.industry ?? '', feature: episode?.feature ?? '', instagram_url: episode?.instagram_url ?? '', youtube_url: episode?.youtube_url ?? '',
        facebook_url: episode?.facebook_url ?? '', help_slug: episode?.help_slug ?? '', transcript: episode?.transcript ?? '', show_on_home: episode?.show_on_home ?? true,
    });
    const [when, setWhen] = useState<'draft' | 'now' | 'schedule'>(episode?.status === 'published' ? 'now' : episode?.status === 'scheduled' ? 'schedule' : 'draft');
    const [at, setAt] = useState(istInput(episode?.publish_at));
    const [video, setVideo] = useState<File | null>(null);
    const [cover, setCover] = useState<File | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [pct, setPct] = useState(0);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (k: keyof typeof f, v: string | boolean) => setF((x) => ({ ...x, [k]: v }));
    const numbered = !!types.find((ty) => ty.key === f.video_type)?.numbered;
    const tooBig = !!video && video.size > maxVideoMb * 1048576;
    const err = (k: string) => errors[k] && <p className="text-xs text-destructive">{errors[k]}</p>;

    const save = async () => {
        if (tooBig) return;
        if (when === 'schedule' && !at) { setErrors({ at: t('Pick the date and time (IST).') }); return; }
        setErrors({});
        try {
            setBusy(t('Saving…'));
            const body = { ...f, episode_no: numbered ? f.episode_no : null };
            const r = episode ? await sendJson<{ episode: Episode }>('PUT', `/admin/episodes/${episode.id}`, body) : await sendJson<{ episode: Episode }>('POST', '/admin/episodes', body);
            if (!r.ok) {
                setErrors(Object.fromEntries(Object.entries(r.data.errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v])));
                throw new Error(errorOf(r.data, t('Could not save.')));
            }
            let e = r.data.episode;
            if (video) { setBusy(t('Uploading the video (:size)…', { size: mb(video.size) })); setPct(0); e = (await uploadChunked(`/admin/episodes/${e.id}/upload/video`, video, chunkBytes, {}, setPct)).episode as Episode; }
            if (cover) { setBusy(t('Uploading the cover…')); setPct(0); e = (await uploadChunked(`/admin/episodes/${e.id}/upload/cover`, cover, chunkBytes, {}, setPct)).episode as Episode; }
            if (when !== 'draft' || e.status !== 'draft') {
                setBusy(t('Publishing…'));
                const p = await sendJson<{ episode: Episode }>('POST', `/admin/episodes/${e.id}/publish`, { when, at: when === 'schedule' ? at : null });
                if (!p.ok) throw new Error(errorOf(p.data, t('Saved, but not published.')));
                e = p.data.episode;
            }
            toast.success(e.status === 'published' ? t('Saved and published: the website updates in a few minutes.') : e.status === 'scheduled' ? t('Scheduled for :time IST.', { time: ist(e.publish_at) }) : t('Saved as a draft.'));
            onClose();
        } catch (ex) {
            toast.error((ex as Error).message);
        } finally {
            setBusy(null);
        }
    };
    const dropCover = async () => {
        if (!episode) return;
        const r = await sendJson('DELETE', `/admin/episodes/${episode.id}/cover`);
        if (r.ok) { toast.success(t('Cover removed: a frame of the video is used.')); onClose(); } else toast.error(errorOf(r.data, t('Something went wrong.')));
    };

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !busy) onClose(); }}>
            <DialogContent className="max-h-[94dvh] overflow-y-auto sm:max-w-3xl" data-test="episode-editor">
                <DialogHeader>
                    <DialogTitle>{episode ? t('Edit :label', { label: episode.label }) : t('Add video')}</DialogTitle>
                    <DialogDescription>{episode?.ever_published ? t('Address: :slug. It has been live: a new number or type gives it a new address and the old one forwards.', { slug: episode.slug }) : t('The address follows the title until the video is first published.')}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 sm:grid-cols-[180px_120px_1fr]">
                    <div className="grid gap-1.5"><Label htmlFor="ep-type">{t('Video type')}</Label>
                        <select id="ep-type" className={selectCls} value={f.video_type} onChange={(e) => set('video_type', e.target.value)} data-test="ep-type">
                            {types.map((ty) => <option key={ty.key} value={ty.key}>{t(ty.label)}</option>)}
                        </select>{err('video_type')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-no">{t('Episode no.')}</Label>
                        {numbered ? <Input id="ep-no" type="number" min={1} max={9999} value={f.episode_no} onChange={(e) => set('episode_no', e.target.value)} data-test="ep-no" /> : <Input id="ep-no" value="—" disabled />}
                        <p className="text-xs text-muted-foreground">{numbered ? t('Next free: :n', { n: nextNo }) : t('Episodes only')}</p>{err('episode_no')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-title">{t('Title (the problem)')}</Label>
                        <Input id="ep-title" maxLength={160} value={f.title} onChange={(e) => set('title', e.target.value)} data-test="ep-title" />{err('title')}</div>
                </div>
                <div className="grid gap-1.5"><Label htmlFor="ep-desc">{t('Short description')}</Label><Textarea id="ep-desc" rows={3} maxLength={5000} value={f.description} onChange={(e) => set('description', e.target.value)} />{err('description')}</div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-1.5"><Label htmlFor="ep-ind">{t('Industry')}</Label><TagSelect id="ep-ind" list={tags.industry} value={f.industry} onChange={(v) => set('industry', v)} />{err('industry')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-feat">{t('Feature')}</Label><TagSelect id="ep-feat" list={tags.feature} value={f.feature} onChange={(v) => set('feature', v)} />{err('feature')}</div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-1.5"><Label htmlFor="ep-video">{t('Video (MP4, up to :mb MB)', { mb: maxVideoMb })}</Label>
                        <Input id="ep-video" type="file" accept="video/mp4,video/quicktime,.mp4,.mov" onChange={(e) => setVideo(e.target.files?.[0] ?? null)} data-test="ep-video" />
                        <p className={cn('text-xs', tooBig ? 'text-destructive' : 'text-muted-foreground')}>{tooBig ? t('This file is :size: at most :mb MB.', { size: mb(video!.size), mb: maxVideoMb }) : episode?.video_status === 'ready' ? t('Current: :size (choose a file to replace it).', { size: mb(episode.video_bytes) }) : t('Compressed on the server to 720×1280 (H.264, faststart), about 3–5 MB.')}</p>{err('video')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-cover">{t('Cover image (optional)')}</Label>
                        <Input id="ep-cover" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setCover(e.target.files?.[0] ?? null)} />
                        <p className="text-xs text-muted-foreground">{episode?.has_cover && !episode.cover_auto ? <>{t('Now: your image.')} <button type="button" className="underline" onClick={dropCover}>{t('Use a video frame instead')}</button></> : t('Empty = a frame taken from the video.')}</p>{err('cover')}</div>
                </div>
                {episode?.video_url && <video src={episode.video_url} poster={episode.cover_url ?? undefined} controls playsInline preload="none" className="max-h-72 w-fit rounded border" />}
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="grid gap-1.5"><Label htmlFor="ep-ig">{t('Instagram reel URL')}</Label><Input id="ep-ig" value={f.instagram_url} placeholder="https://www.instagram.com/reel/…" onChange={(e) => set('instagram_url', e.target.value)} />{err('instagram_url')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-yt">{t('YouTube URL')}</Label><Input id="ep-yt" value={f.youtube_url} placeholder="https://www.youtube.com/watch?v=…" onChange={(e) => set('youtube_url', e.target.value)} />{err('youtube_url')}</div>
                    <div className="grid gap-1.5"><Label htmlFor="ep-fb">{t('Facebook URL')}</Label><Input id="ep-fb" value={f.facebook_url} placeholder="https://www.facebook.com/…" onChange={(e) => set('facebook_url', e.target.value)} />{err('facebook_url')}</div>
                </div>
                <div className="grid gap-1.5"><Label htmlFor="ep-guide">{t('Docs article')}</Label><GuidePicker guides={guides} value={f.help_slug} onChange={(v) => set('help_slug', v)} />{err('help_slug')}</div>
                <div className="grid gap-1.5"><Label htmlFor="ep-tr">{t('Transcript (optional)')}</Label><Textarea id="ep-tr" rows={4} value={f.transcript} onChange={(e) => set('transcript', e.target.value)} />{err('transcript')}</div>
                <label className="flex items-center gap-2 text-sm"><Checkbox checked={f.show_on_home} onCheckedChange={(c) => set('show_on_home', !!c)} />{t('Show on the homepage (latest 12)')}</label>
                <div className="grid gap-2 rounded-xl border p-3">
                    <div className="flex flex-wrap gap-4 text-sm">
                        {(['draft', 'now', 'schedule'] as const).map((w) => (
                            <label key={w} className="flex items-center gap-1.5"><input type="radio" name="ep-when" checked={when === w} onChange={() => setWhen(w)} data-test={`ep-when-${w}`} />{{ draft: t('Draft'), now: t('Publish now'), schedule: t('Schedule') }[w]}</label>
                        ))}
                    </div>
                    {when === 'schedule' && <div className="flex items-center gap-2"><Input type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} className="max-w-xs" aria-label={t('Publish at (IST)')} /><span className="text-sm text-muted-foreground">IST</span></div>}
                    {err('at')}{err('publish')}{err('publish_at')}
                    <p className="text-xs text-muted-foreground">{t('Times are India time (IST). A video still compressing goes live as soon as it is ready.')}</p>
                </div>
                {busy && <div className="grid gap-1"><p className="text-sm">{busy}</p>{pct > 0 && pct < 100 && <div className="h-2 overflow-hidden rounded bg-muted"><div className="h-full bg-brand transition-all" style={{ width: `${pct}%` }} /></div>}</div>}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={!!busy}>{t('Cancel')}</Button>
                    <Button variant="gradient" onClick={save} disabled={!!busy || tooBig} data-test="ep-save">{busy && <Loader2 className="animate-spin" />}{t('Save')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

// ---------------------------------------------------------------------------------------------------------------

type BulkRow = { file: File; no: number | null; kind: 'video' | 'cover' | null; state: 'ready' | 'uploading' | 'done' | 'failed' | 'skip'; pct: number; note: string };

function BulkUpload({ episodes, maxVideoMb, chunkBytes, onClose }: Props & { onClose: () => void }) {
    const { t } = useTrans();
    const [rows, setRows] = useState<BulkRow[]>([]);
    const [running, setRunning] = useState(false);
    const [over, setOver] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const byNo = useMemo(() => new Map(episodes.filter((e) => e.episode_no != null).map((e) => [e.episode_no!, e])), [episodes]);

    const pick = (files: FileList | File[] | null) => {
        const list = [...(files ?? [])].map((file): BulkRow => {
            const no = numberFromName(file.name);
            const kind = /^video\//.test(file.type) || /\.(mp4|mov)$/i.test(file.name) ? 'video' : /^image\/(jpeg|png|webp)$/.test(file.type) ? 'cover' : null;
            const bad = !no ? t('No episode number in the name (EP01.mp4)') : !kind ? t('Not an MP4 video or an image') : kind === 'video' && file.size > maxVideoMb * 1048576 ? t('Over :mb MB', { mb: maxVideoMb }) : '';
            return { file, no, kind, state: bad ? 'skip' : 'ready', pct: 0, note: bad };
        });
        // Videos first, so a cover always finds its episode
        setRows(list.sort((a, b) => (a.kind === b.kind ? (a.no ?? 0) - (b.no ?? 0) : a.kind === 'video' ? -1 : 1)));
    };
    const start = async () => {
        setRunning(true);
        for (let i = 0; i < rows.length; i++) {
            if (rows[i].state !== 'ready') continue;
            const upd = (p: Partial<BulkRow>) => setRows((rs) => rs.map((r, j) => (j === i ? { ...r, ...p } : r)));
            upd({ state: 'uploading' });
            try {
                const r = await uploadChunked('/admin/episodes/bulk-upload', rows[i].file, chunkBytes, { episode_no: String(rows[i].no), kind: rows[i].kind! }, (pct) => upd({ pct }));
                upd({ state: 'done', pct: 100, note: r.created ? t('new draft') : t('saved') });
            } catch (ex) {
                upd({ state: 'failed', note: (ex as Error).message });
            }
        }
        setRunning(false);
    };
    const ready = rows.filter((r) => r.state === 'ready').length;
    const finished = rows.some((r) => r.state === 'done' || r.state === 'failed');

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !running) onClose(); }}>
            <DialogContent className="max-h-[94dvh] overflow-y-auto sm:max-w-3xl" data-test="episode-bulk">
                <DialogHeader>
                    <DialogTitle>{t('Bulk upload videos')}</DialogTitle>
                    <DialogDescription>{t('Drop many MP4s (and cover images) at once. The episode number comes from the file name: EP01.mp4, EP 1.mp4, ep-01.mp4. Check the preview, then upload.')}</DialogDescription>
                </DialogHeader>
                <input ref={input} type="file" multiple accept="video/mp4,video/quicktime,.mp4,.mov,image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => pick(e.target.files)} />
                <button type="button" disabled={running} onClick={() => input.current?.click()} onDragOver={(e) => { e.preventDefault(); setOver(true); }} onDragLeave={() => setOver(false)}
                    onDrop={(e) => { e.preventDefault(); setOver(false); pick(e.dataTransfer.files); }}
                    className={cn('grid place-items-center gap-1 rounded-xl border-2 border-dashed p-6 text-sm text-muted-foreground', over && 'border-brand bg-brand/5')}>
                    <Upload className="size-5" />{t('Drop files here or click to choose')}
                </button>
                {rows.length > 0 && (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm" data-test="ep-bulk-preview">
                            <thead className="text-xs text-muted-foreground"><tr className="border-b">
                                <th className="px-3 py-2 text-left font-medium">{t('File')}</th><th className="px-3 py-2 text-left font-medium">{t('Episode')}</th>
                                <th className="px-3 py-2 text-left font-medium">{t('Goes to')}</th><th className="px-3 py-2 text-right font-medium">{t('Status')}</th>
                            </tr></thead>
                            <tbody>
                                {rows.map((r, i) => {
                                    const match = r.no ? byNo.get(r.no) : undefined;
                                    return (
                                        <tr key={i} className="border-b last:border-0">
                                            <td className="max-w-56 truncate px-3 py-2" title={r.file.name}>{r.kind === 'cover' ? '🖼' : '🎬'} {r.file.name} <span className="text-xs text-muted-foreground">· {mb(r.file.size)}</span></td>
                                            <td className="px-3 py-2 font-medium">{r.no ? `EP ${pad(r.no)}` : '—'}</td>
                                            <td className="px-3 py-2 text-xs">{!r.no ? '—' : match ? <>{match.title || t('(no title yet)')}{r.kind === 'video' && match.video_status === 'ready' && <span className="text-amber-600 dark:text-amber-400"> · {t('replaces its video')}</span>}</> : <span className="text-muted-foreground">{t('new draft')}</span>}</td>
                                            <td className={cn('w-44 px-3 py-2 text-right text-xs', (r.state === 'failed' || r.state === 'skip') && 'text-destructive')}>
                                                {r.state === 'uploading' ? <div className="h-2 overflow-hidden rounded bg-muted"><div className="h-full bg-brand" style={{ width: `${r.pct}%` }} /></div> : r.state === 'done' ? `✓ ${r.note}` : r.state === 'ready' ? t('ready') : r.note}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
                {finished && !running && <p className="text-sm">{t('Videos are compressed in the background. Then fill in each draft and publish.')}</p>}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={running}>{t('Close')}</Button>
                    <Button variant="gradient" onClick={start} disabled={running || !ready} data-test="ep-bulk-start">{running && <Loader2 className="animate-spin" />}{t('Upload :n files', { n: ready })}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

// ---------------------------------------------------------------------------------------------------------------

type GridRow = { id: number; instagram_url: string; youtube_url: string; facebook_url: string; industry: string; feature: string };

/** Fill Instagram / YouTube / Facebook links, industry and feature for many videos at once. */
function QuickEdit({ episodes, tags, onClose }: { episodes: Episode[]; tags: Tags; onClose: () => void }) {
    const { t } = useTrans();
    const start = useMemo(() => Object.fromEntries(episodes.map((e) => [e.id, { id: e.id, instagram_url: e.instagram_url ?? '', youtube_url: e.youtube_url ?? '', facebook_url: e.facebook_url ?? '', industry: e.industry ?? '', feature: e.feature ?? '' }])) as Record<number, GridRow>, [episodes]);
    const [rows, setRows] = useState(start);
    const [errors, setErrors] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const changed = Object.values(rows).filter((r) => JSON.stringify(r) !== JSON.stringify(start[r.id]));
    const set = (id: number, k: keyof GridRow, v: string) => setRows((x) => ({ ...x, [id]: { ...x[id], [k]: v } }));
    const save = async () => {
        setBusy(true);
        const r = await sendJson<{ saved: number; errors: Record<number, string> }>('PUT', '/admin/episodes/grid', { rows: changed });
        setBusy(false);
        if (r.ok) { toast.success(t(':n saved.', { n: r.data.saved })); onClose(); return; }
        setErrors(r.data.errors ?? {});
        toast.error(t(':n saved, :bad need a fix.', { n: r.data.saved ?? 0, bad: Object.keys(r.data.errors ?? {}).length }));
    };

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !busy) onClose(); }}>
            <DialogContent className="max-h-[94dvh] overflow-y-auto sm:max-w-6xl" data-test="episode-grid">
                <DialogHeader><DialogTitle>{t('Quick edit')}</DialogTitle><DialogDescription>{t('Fill links, industry and feature for many videos, then save once.')}</DialogDescription></DialogHeader>
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-xs text-muted-foreground"><tr className="border-b">
                            <th className="px-2 py-2 text-left font-medium">{t('Video')}</th><th className="px-2 py-2 text-left font-medium">Instagram</th><th className="px-2 py-2 text-left font-medium">YouTube</th>
                            <th className="px-2 py-2 text-left font-medium">Facebook</th><th className="px-2 py-2 text-left font-medium">{t('Industry')}</th><th className="px-2 py-2 text-left font-medium">{t('Feature')}</th>
                        </tr></thead>
                        <tbody>
                            {episodes.map((e) => (
                                <tr key={e.id} className="border-b align-top last:border-0">
                                    <td className="max-w-48 px-2 py-1.5"><div className="truncate font-medium" title={e.title}>{e.label} · {e.title || t('(no title yet)')}</div>{errors[e.id] && <p className="text-xs text-destructive">{errors[e.id]}</p>}</td>
                                    {(['instagram_url', 'youtube_url', 'facebook_url'] as const).map((k) => <td key={k} className="min-w-44 px-2 py-1.5"><Input className="h-8" value={rows[e.id][k]} onChange={(ev) => set(e.id, k, ev.target.value)} aria-label={`${k} ${e.label}`} /></td>)}
                                    <td className="min-w-36 px-2 py-1.5"><TagSelect list={tags.industry} value={rows[e.id].industry} onChange={(v) => set(e.id, 'industry', v)} /></td>
                                    <td className="min-w-36 px-2 py-1.5"><TagSelect list={tags.feature} value={rows[e.id].feature} onChange={(v) => set(e.id, 'feature', v)} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>{t('Cancel')}</Button>
                    <Button variant="gradient" onClick={save} disabled={busy || !changed.length} data-test="ep-grid-save">{busy && <Loader2 className="animate-spin" />}{t('Save :n changes', { n: changed.length })}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ListsEditor({ tags, onClose }: { tags: Tags; onClose: () => void }) {
    const { t } = useTrans();
    const [text, setText] = useState({ industry: tags.industry.join('\n'), feature: tags.feature.join('\n') });
    const [busy, setBusy] = useState(false);
    const save = async () => {
        setBusy(true);
        for (const k of ['industry', 'feature'] as const) {
            const r = await sendJson('PUT', `/admin/episodes/tags/${k}`, { names: text[k].split('\n').map((s) => s.trim()).filter(Boolean) });
            if (!r.ok) { toast.error(errorOf(r.data, t('Something went wrong.'))); setBusy(false); return; }
        }
        toast.success(t('Lists saved.'));
        onClose();
    };

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !busy) onClose(); }}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader><DialogTitle>{t('Industry & feature lists')}</DialogTitle><DialogDescription>{t('One per line. Videos keep their word if you remove it here.')}</DialogDescription></DialogHeader>
                <div className="grid gap-4 sm:grid-cols-2">
                    {(['industry', 'feature'] as const).map((k) => (
                        <div key={k} className="grid gap-1.5"><Label htmlFor={`ep-list-${k}`}>{k === 'industry' ? t('Industries') : t('Features')}</Label>
                            <Textarea id={`ep-list-${k}`} rows={12} value={text[k]} onChange={(e) => setText((x) => ({ ...x, [k]: e.target.value }))} /></div>
                    ))}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>{t('Cancel')}</Button>
                    <Button variant="gradient" onClick={save} disabled={busy}>{t('Save lists')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Renumber Episodes: type the numbers, or number them by date (first posted = lowest number in use). */
function Renumber({ episodes, onClose }: { episodes: Episode[]; onClose: () => void }) {
    const { t } = useTrans();
    const sorted = useMemo(() => [...episodes].sort((a, b) => (a.episode_no ?? 0) - (b.episode_no ?? 0)), [episodes]);
    const [nos, setNos] = useState<Record<number, string>>(() => Object.fromEntries(sorted.map((e) => [e.id, String(e.episode_no ?? '')])));
    const [busy, setBusy] = useState(false);
    const posted = (e: Episode) => (e.published_at ? Date.parse(e.published_at) : Number.MAX_SAFE_INTEGER - 1e6 + e.id);
    const byDate = () => {
        const first = Math.min(...sorted.map((e) => e.episode_no ?? 1));
        const order = [...sorted].sort((a, b) => posted(a) - posted(b) || (a.episode_no ?? 0) - (b.episode_no ?? 0));
        setNos(Object.fromEntries(order.map((e, i) => [e.id, String(first + i)])));
    };
    const values = sorted.map((e) => Number(nos[e.id]));
    const dup = values.find((n, i) => values.indexOf(n) !== i);
    const bad = values.some((n) => !Number.isInteger(n) || n < 1 || n > 9999);
    const changes = sorted.filter((e) => Number(nos[e.id]) !== e.episode_no);
    const save = async () => {
        setBusy(true);
        const r = await sendJson<{ changed: unknown[] }>('PUT', '/admin/episodes/renumber', { order: changes.map((e) => ({ id: e.id, episode_no: Number(nos[e.id]) })) });
        setBusy(false);
        if (r.ok) { toast.success(t(':n renumbered.', { n: r.data.changed.length })); onClose(); } else toast.error(errorOf(r.data, t('Something went wrong.')));
    };

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !busy) onClose(); }}>
            <DialogContent className="max-h-[94dvh] overflow-y-auto sm:max-w-2xl" data-test="episode-renumber">
                <DialogHeader><DialogTitle>{t('Renumber episodes')}</DialogTitle><DialogDescription>{t('Episodes only. Every number must be different. A live episode that gets a new number gets a new address; the old one forwards.')}</DialogDescription></DialogHeader>
                <Button variant="outline" size="sm" className="w-fit" onClick={byDate}>{t('Number by posting date')}</Button>
                <div className="divide-y rounded-xl border text-sm">
                    {sorted.map((e) => (
                        <div key={e.id} className="flex items-center gap-3 px-3 py-2">
                            <Input type="number" min={1} max={9999} className="w-20" value={nos[e.id]} aria-label={t('Number for :title', { title: e.title })} onChange={(ev) => setNos((x) => ({ ...x, [e.id]: ev.target.value }))} />
                            <span className="flex-1 truncate">{e.title || t('(no title yet)')}</span>
                            <span className="text-xs text-muted-foreground">{Number(nos[e.id]) !== e.episode_no ? t('was :label', { label: e.label }) : ''}</span>
                        </div>
                    ))}
                </div>
                {dup ? <p className="text-sm text-destructive">{t('Two episodes would be EP :n.', { n: pad(dup) })}</p> : bad ? <p className="text-sm text-destructive">{t('Episode number: a whole number from 1 to 9999.')}</p> : null}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>{t('Cancel')}</Button>
                    <Button variant="gradient" onClick={save} disabled={busy || !!dup || bad || !changes.length}>{t('Save :n changes', { n: changes.length })}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function YoutubeImport({ playlist, onClose }: { playlist: string; onClose: () => void }) {
    const { t } = useTrans();
    const [value, setValue] = useState(playlist);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<{ found: number; skipped: number; imported: { episode_no: number; title: string }[] } | null>(null);
    const run = async () => {
        setBusy(true);
        const r = await sendJson<NonNullable<typeof result>>('POST', '/admin/episodes/import-youtube', { playlist: value });
        setBusy(false);
        if (r.ok) setResult(r.data); else toast.error(errorOf(r.data, t('Something went wrong.')));
    };

    return (
        <Dialog open onOpenChange={(o) => { if (!o && !busy) onClose(); }}>
            <DialogContent className="sm:max-w-xl" data-test="episode-youtube">
                <DialogHeader><DialogTitle>{t('Import from YouTube playlist')}</DialogTitle>
                    <DialogDescription>{t('Each new video becomes a Draft episode with its title, description, YouTube link, date and thumbnail. Numbers follow the date (oldest first). Videos already here are skipped.')}</DialogDescription></DialogHeader>
                <div className="grid gap-1.5"><Label htmlFor="ep-playlist">{t('Playlist link or id')}</Label><Input id="ep-playlist" value={value} onChange={(e) => setValue(e.target.value)} placeholder="https://www.youtube.com/playlist?list=…" /></div>
                {result && (
                    <div className="grid gap-2 rounded-xl border p-3 text-sm" data-test="ep-youtube-result">
                        <p>{t('Found :found, imported :n, skipped :skipped (already here).', { found: result.found, n: result.imported.length, skipped: result.skipped })}</p>
                        {result.imported.length > 0 && <ul className="max-h-56 overflow-y-auto text-xs text-muted-foreground">{result.imported.map((i) => <li key={i.episode_no}>EP {pad(i.episode_no)} · {i.title}</li>)}</ul>}
                    </div>
                )}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>{t('Close')}</Button>
                    <Button variant="gradient" onClick={run} disabled={busy || !value.trim()}>{busy && <Loader2 className="animate-spin" />}{t('Import')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
