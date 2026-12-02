import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Copy, ExternalLink, FileText, ImageIcon, LayoutTemplate, List, MapPin, MessageSquareText, Mic, MoreHorizontal, Pencil, Plus, Reply, Send, Sparkles, Trash2, UserRound, Video } from 'lucide-react';
import type { MediaItem } from '@/components/messaging/media-picker';
import { EmptyState } from '@/components/empty-state';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { FilterChips } from '@/components/ui/filter-chips';
import { IconTile } from '@/components/ui/icon-tile';
import type { TileTone } from '@/components/ui/icon-tile';
import { useTrans } from '@/hooks/use-trans';
import { renderTemplate, SAMPLE_VARS, waFormat } from '@/lib/template';
import type { Paginated } from '@/types';

type Tpl = { id: number; name: string; type: string; body: string | null; payload: Record<string, any>; media: MediaItem | null; updated_at: string };

const META: Record<string, { icon: typeof FileText; tone: TileTone }> = {
    text: { icon: MessageSquareText, tone: 'emerald' },
    image: { icon: ImageIcon, tone: 'sky' },
    video: { icon: Video, tone: 'violet' },
    audio: { icon: Mic, tone: 'amber' },
    document: { icon: FileText, tone: 'rose' },
    location: { icon: MapPin, tone: 'teal' },
    contact: { icon: UserRound, tone: 'indigo' },
    poll: { icon: BarChart3, tone: 'amber' },
    buttons: { icon: Reply, tone: 'rose' },
    cta: { icon: ExternalLink, tone: 'rose' },
    list: { icon: List, tone: 'rose' },
};

export default function Templates({ templates, filters, counts, canManage }: { templates: Paginated<Tpl>; filters: { type?: string; search?: string }; counts: Record<string, number>; canManage: boolean }) {
    const { t, locale } = useTrans();
    const labels: Record<string, string> = { text: t('Text'), image: t('Image'), video: t('Video'), audio: t('Audio'), document: t('Document'), location: t('Location'), contact: t('Contact card'), poll: t('Poll'), buttons: t('Reply buttons'), cta: t('Link / call buttons'), list: t('List') };
    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    const summary = (x: Tpl) =>
        x.type === 'poll' ? `📊 ${x.payload.question ?? ''}` : x.type === 'location' ? `📍 ${x.payload.name ?? `${x.payload.lat}, ${x.payload.lng}`}` : x.type === 'contact' ? `👤 ${x.payload.name ?? ''}` : renderTemplate(x.body, SAMPLE_VARS, () => 0);

    return (
        <>
            <Head title={t('Templates')} />
            <PageBody>
                <PageHeader
                    icon={LayoutTemplate}
                    tone="violet"
                    title={t('Templates')}
                    description={t('Reusable messages with personal variables, spintax and media, ready for Quick Send and campaigns.')}
                    stats={total > 0 ? [{ label: t('Templates'), value: total }, { label: t('Text'), value: counts.text ?? 0 }, { label: t('With media'), value: (counts.image ?? 0) + (counts.video ?? 0) + (counts.audio ?? 0) + (counts.document ?? 0) }, { label: t('Polls & more'), value: (counts.poll ?? 0) + (counts.location ?? 0) + (counts.contact ?? 0) + (counts.buttons ?? 0) + (counts.cta ?? 0) + (counts.list ?? 0) }] : undefined}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/media">{t('Media library')}</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href="/templates/gallery" data-test="open-gallery">
                                    <Sparkles />
                                    {t('Gallery')}
                                </Link>
                            </Button>
                            <Button variant="gradient" asChild>
                                <Link href="/templates/create">
                                    <Plus />
                                    {t('New template')}
                                </Link>
                            </Button>
                        </>
                    }
                />
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <SearchInput value={filters.search ?? ''} placeholder={t('Search templates')} />
                    <FilterChips
                        label={t('Filter by type')}
                        value={filters.type ?? null}
                        onChange={(type) => router.get('/templates', { ...(filters.search ? { search: filters.search } : {}), ...(type ? { type } : {}) }, { preserveState: true, replace: true })}
                        chips={[{ value: null, label: t('All'), count: total }, ...Object.keys(META).filter((k) => counts[k]).map((k) => ({ value: k, label: labels[k], count: counts[k] }))]}
                    />
                </div>
                {templates.data.length === 0 ? (
                    <EmptyState
                        icon={LayoutTemplate}
                        title={filters.type || filters.search ? t('No templates match') : t('No templates yet')}
                        description={t('Save your offers, greetings and follow-ups once and reuse them everywhere.')}
                        action={
                            <Button variant="gradient" asChild>
                                <Link href="/templates/create">{t('New template')}</Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {templates.data.map((x) => {
                            const m = META[x.type];

                            return (
                                <li key={x.id} className="group relative flex flex-col gap-3 overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift">
                                    <div className="flex items-start gap-3">
                                        <IconTile icon={m.icon} tone={m.tone} />
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/templates/${x.id}/edit`} className="block truncate font-semibold after:absolute after:inset-0">
                                                {x.name}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {labels[x.type]} · {relativeTime(x.updated_at, locale)}
                                            </p>
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button variant="ghost" size="icon" className="relative z-10 size-8" aria-label={t('Actions')}>
                                                    <MoreHorizontal className="size-4" />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem asChild>
                                                    <Link href={`/templates/${x.id}/edit`}>
                                                        <Pencil className="mr-2" />
                                                        {t('Edit')}
                                                    </Link>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem asChild>
                                                    <Link href={`/quick-send?template=${x.id}`}>
                                                        <Send className="mr-2" />
                                                        {t('Send with Quick Send')}
                                                    </Link>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem onSelect={() => router.post(`/templates/${x.id}/duplicate`)}>
                                                    <Copy className="mr-2" />
                                                    {t('Duplicate')}
                                                </DropdownMenuItem>
                                                {canManage && (
                                                    <>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-destructive-foreground" onSelect={() => confirm(t('Delete the template ":name"?', { name: x.name })) && router.delete(`/templates/${x.id}`, { preserveScroll: true })}>
                                                            <Trash2 className="mr-2" />
                                                            {t('Delete')}
                                                        </DropdownMenuItem>
                                                    </>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                    {x.media?.thumb_url && <img src={x.media.thumb_url} alt="" className="h-32 w-full rounded-xl object-cover" loading="lazy" />}
                                    <p className="line-clamp-4 text-sm break-words whitespace-pre-wrap text-muted-foreground" dangerouslySetInnerHTML={{ __html: waFormat(summary(x) || (x.media ? x.media.name : '')) }} />
                                </li>
                            );
                        })}
                    </ul>
                )}
                <Pagination page={templates} />
            </PageBody>
        </>
    );
}

Templates.layout = { breadcrumbs: [{ title: 'Templates', href: '/templates' }] };
