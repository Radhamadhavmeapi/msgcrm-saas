import { Head, router } from '@inertiajs/react';
import { AlarmClock, CalendarDays, CheckCircle2, KanbanSquare, ListPlus, MessageCircle, MoreHorizontal, Phone, Plus, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { ChatDrawer } from '@/components/crm/chat-drawer';
import { CloseDealDialog } from '@/components/crm/close-deal-dialog';
import { DealDialog } from '@/components/crm/deal-dialog';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { DealCard, PipelineShared, StageRef } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import { neighboursIn, useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { initials } from '@/components/contacts/tag-pill';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Column = { stage: StageRef; deals: DealCard[]; count: number; total: number; weighted: number };
type Props = PipelineShared & { columns: Column[]; filters: { owner?: string; q?: string; source?: string; tag?: string } };

function PipelineBoard(p: Props) {
    const { t, locale } = useTrans();
    const drawer = useContactDrawer();
    const [cols, setCols] = useState(p.columns);
    const [creating, setCreating] = useState<number | null>(null);
    const [editing, setEditing] = useState<DealCard | null>(null);
    const [chat, setChat] = useState<DealCard | null>(null);
    const [task, setTask] = useState<DealCard | null>(null);
    const [closing, setClosing] = useState<{ deal: DealCard; kind: 'won' | 'lost'; stageId: number } | null>(null);
    const [dragOver, setDragOver] = useState<number | null>(null);
    useEffect(() => setCols(p.columns), [p.columns]);

    const go = (next: Record<string, string | undefined>) => router.get('/pipeline', Object.fromEntries(Object.entries({ pipeline: String(p.pipeline.id), ...p.filters, ...next }).filter(([, v]) => v)), { preserveState: true, replace: true });
    const wonStage = p.pipeline.stages.find((s) => s.type === 'won');
    const lostStage = p.pipeline.stages.find((s) => s.type === 'lost');
    const open = cols.filter((c) => c.stage.type === 'open');
    const openTotal = open.reduce((n, c) => n + c.total, 0);
    const openWeighted = open.reduce((n, c) => n + c.weighted, 0);

    /** Optimistic move; won/lost columns ask for a reason first. */
    const move = (deal: DealCard, stage: StageRef) => {
        if (deal.stage_id === stage.id) return;
        if (stage.type !== 'open') {
            setClosing({ deal, kind: stage.type, stageId: stage.id });
            return;
        }
        setCols((cs) => cs.map((c) => ({ ...c, deals: c.stage.id === stage.id ? [{ ...deal, stage_id: stage.id }, ...c.deals] : c.deals.filter((d) => d.id !== deal.id) })));
        router.post(`/deals/${deal.id}/move`, { stage_id: stage.id }, { preserveScroll: true, preserveState: true, only: ['columns'] });
    };
    const find = (id: number) => cols.flatMap((c) => c.deals).find((d) => d.id === id);

    return (
        <>
            <Head title={t('Deals pipeline')} />
            <PageBody className="max-w-none">
                <PageHeader
                    icon={KanbanSquare}
                    tone="violet"
                    title={t('Deals pipeline')}
                    description={t("Each sale you're working on, with value in ₹ and its own stages.")}
                    stats={[
                        { label: t('Open deals'), value: open.reduce((n, c) => n + c.count, 0).toLocaleString() },
                        { label: t('Pipeline value'), value: money(openTotal, p.currency, true) },
                        { label: t('Weighted value'), value: money(openWeighted, p.currency, true), hint: t('value × stage probability') },
                        { label: t('Won (30 days)'), value: money(cols.find((c) => c.stage.type === 'won')?.total ?? 0, p.currency, true) },
                    ]}
                    actions={
                        <Button variant="gradient" onClick={() => setCreating(open[0]?.stage.id ?? p.pipeline.stages[0]?.id ?? 0)}>
                            <Plus />
                            {t('New deal')}
                        </Button>
                    }
                />
                <PipelineNav current="board" pipelines={p.pipelines} pipelineId={p.pipeline.id} />
                <div className="flex flex-wrap items-center gap-2">
                    <SearchInput value={p.filters.q ?? ''} onSearch={(q: string) => go({ q: q || undefined })} placeholder={t('Search deals or contacts')} className="w-64" />
                    <Select value={p.filters.owner ?? 'all'} onValueChange={(v) => go({ owner: v === 'all' ? undefined : v })}>
                        <SelectTrigger className="h-9 w-40" aria-label={t('Owner')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All owners')}</SelectItem>
                            <SelectItem value="me">{t('My deals')}</SelectItem>
                            <SelectItem value="none">{t('No owner')}</SelectItem>
                            {p.members.map((m) => (
                                <SelectItem key={m.id} value={String(m.id)}>
                                    {m.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={p.filters.source ?? 'all'} onValueChange={(v) => go({ source: v === 'all' ? undefined : v })}>
                        <SelectTrigger className="h-9 w-44" aria-label={t('Source')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All sources')}</SelectItem>
                            {p.sources.map((s) => (
                                <SelectItem key={s} value={s}>
                                    {t(SOURCE_LABELS[s] ?? s)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {p.tags.length > 0 && (
                        <Select value={p.filters.tag ?? 'all'} onValueChange={(v) => go({ tag: v === 'all' ? undefined : v })}>
                            <SelectTrigger className="h-9 w-36" aria-label={t('Tag')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All tags')}</SelectItem>
                                {p.tags.map((tg) => (
                                    <SelectItem key={tg.id} value={String(tg.id)}>
                                        {tg.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                <p className="-mt-2 text-xs text-muted-foreground">{t('Click a deal to open its contact on the side. Drag deals between stages. Won and lost deals stay visible for 30 days.')}</p>
                <div className="flex gap-3 overflow-x-auto pb-3" role="list" aria-label={t('Pipeline stages')}>
                    {cols.map((c) => (
                        <section
                            key={c.stage.id}
                            role="listitem"
                            aria-label={c.stage.name}
                            onDragOver={(e) => {
                                e.preventDefault();
                                setDragOver(c.stage.id);
                            }}
                            onDragLeave={() => setDragOver(null)}
                            onDrop={(e) => {
                                e.preventDefault();
                                setDragOver(null);
                                const deal = find(Number(e.dataTransfer.getData('text/plain')));
                                deal && move(deal, c.stage);
                            }}
                            className={cn('flex w-72 shrink-0 flex-col gap-2 rounded-2xl border bg-surface/60 p-2.5 transition-colors', dragOver === c.stage.id && 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}
                        >
                            <header className="grid gap-1 rounded-xl px-1.5 pt-1" style={{ boxShadow: `inset 0 3px 0 ${c.stage.color}` }}>
                                <div className="flex items-center justify-between gap-2 pt-1.5 text-sm font-semibold">
                                    <span className="truncate">{c.stage.name}</span>
                                    <span className="rounded-full bg-muted px-2 text-xs font-medium tabular">{c.count}</span>
                                </div>
                                <div className="flex items-baseline justify-between gap-2 text-xs text-muted-foreground tabular">
                                    <span className="font-medium text-foreground">{money(c.total, p.currency, true)}</span>
                                    {c.stage.type === 'open' && <span title={t('Weighted value (:p% probability)', { p: c.stage.probability })}>≈ {money(c.weighted, p.currency, true)}</span>}
                                </div>
                            </header>
                            <div className="grid min-h-24 content-start gap-2">
                                {c.deals.map((d) => (
                                    <article
                                        key={d.id}
                                        draggable
                                        tabIndex={0}
                                        onDragStart={(e) => e.dataTransfer.setData('text/plain', String(d.id))}
                                        onKeyDown={(e) => {
                                            const n = Number(e.key);
                                            if (n >= 1 && n <= cols.length) move(d, cols[n - 1].stage);
                                            if (e.key === 'Enter' && e.target === e.currentTarget) {
                                                if (d.contact) drawer.open({ kind: 'deal', id: d.id });
                                                else router.visit(`/deals/${d.id}`);
                                            }
                                        }}
                                        onClick={(e) => {
                                            // A click on the card itself (not a link, button or menu) opens the deal's contact.
                                            if (d.contact && !(e.target as HTMLElement).closest('a,button,[role="menuitem"]')) drawer.open({ kind: 'deal', id: d.id });
                                        }}
                                        data-test="deal-card"
                                        data-deal={d.id}
                                        className="group grid cursor-grab gap-2 rounded-xl border bg-card p-3 shadow-soft active:cursor-grabbing"
                                        aria-label={`${d.title}, ${money(d.value, d.currency)}`}
                                    >
                                        <div className="flex items-start gap-2">
                                            <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-gradient text-[11px] font-semibold text-primary-foreground" aria-hidden>
                                                {d.contact ? initials(d.contact.name, d.contact.phone) : '—'}
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <a {...(d.contact ? drawer.link({ kind: 'deal', id: d.id }) : dealLink(d.id))} className="line-clamp-2 text-sm leading-snug font-medium hover:underline">
                                                    {d.title}
                                                </a>
                                                <p className="truncate text-xs text-muted-foreground">{d.contact ? d.contact.name || formatPhone(d.contact.phone) : t('No contact')}</p>
                                            </div>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" className="size-7 shrink-0" aria-label={t('Deal actions')}>
                                                        <MoreHorizontal className="size-4" />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuLabel className="truncate">{d.title}</DropdownMenuLabel>
                                                    {d.contact && (
                                                        <>
                                                            <DropdownMenuItem onSelect={() => setChat(d)}>
                                                                <MessageCircle className="mr-2 size-4" />
                                                                {t('WhatsApp chat')}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem asChild>
                                                                <a href={`tel:+${d.contact.phone}`}>
                                                                    <Phone className="mr-2 size-4" />
                                                                    {t('Call')}
                                                                </a>
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                                    <DropdownMenuItem onSelect={() => setTask(d)}>
                                                        <ListPlus className="mr-2 size-4" />
                                                        {t('Add task')}
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSub>
                                                        <DropdownMenuSubTrigger>{t('Move to stage')}</DropdownMenuSubTrigger>
                                                        <DropdownMenuSubContent>
                                                            {p.pipeline.stages.filter((s) => s.id !== d.stage_id).map((s) => (
                                                                <DropdownMenuItem key={s.id} onSelect={() => move(d, s)}>
                                                                    <span className="mr-2 size-2 rounded-full" style={{ background: s.color }} />
                                                                    {s.name}
                                                                </DropdownMenuItem>
                                                            ))}
                                                        </DropdownMenuSubContent>
                                                    </DropdownMenuSub>
                                                    <DropdownMenuSeparator />
                                                    {wonStage && d.status !== 'won' && (
                                                        <DropdownMenuItem onSelect={() => setClosing({ deal: d, kind: 'won', stageId: wonStage.id })}>
                                                            <CheckCircle2 className="mr-2 size-4 text-brand" />
                                                            {t('Mark won')}
                                                        </DropdownMenuItem>
                                                    )}
                                                    {lostStage && d.status !== 'lost' && (
                                                        <DropdownMenuItem onSelect={() => setClosing({ deal: d, kind: 'lost', stageId: lostStage.id })}>
                                                            <XCircle className="mr-2 size-4 text-destructive-foreground" />
                                                            {t('Mark lost')}
                                                        </DropdownMenuItem>
                                                    )}
                                                    <DropdownMenuItem onSelect={() => setEditing(d)}>{t('Edit')}</DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                            <span className="font-semibold text-foreground tabular">{money(d.value, d.currency)}</span>
                                            {d.expected_close_on && (
                                                <span className={cn('inline-flex items-center gap-1', d.status === 'open' && new Date(d.expected_close_on) < new Date(new Date().toDateString()) && 'text-destructive-foreground')}>
                                                    <CalendarDays className="size-3" />
                                                    {new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d.expected_close_on))}
                                                </span>
                                            )}
                                            {d.overdue_tasks > 0 && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-destructive/15 px-1.5 font-medium text-destructive-foreground" title={t(':n overdue tasks', { n: d.overdue_tasks })}>
                                                    <AlarmClock className="size-3" />
                                                    {d.overdue_tasks}
                                                </span>
                                            )}
                                        </div>
                                        <div className="flex items-center justify-between gap-2 text-[11px] text-muted-foreground">
                                            <span className="truncate">{d.owner?.name ?? t('No owner')}</span>
                                            {d.contact?.last_message_at && (
                                                <span className="inline-flex shrink-0 items-center gap-1" title={t('Last WhatsApp message')}>
                                                    <MessageCircle className="size-3" />
                                                    {relativeTime(d.contact.last_message_at, locale)}
                                                </span>
                                            )}
                                        </div>
                                        {d.close_reason && <p className="truncate text-[11px] text-muted-foreground">{d.close_reason}</p>}
                                    </article>
                                ))}
                                {c.stage.type === 'open' && (
                                    <button type="button" onClick={() => setCreating(c.stage.id)} className="nav-item flex items-center justify-center gap-1 rounded-xl border border-dashed py-2 text-xs text-muted-foreground">
                                        <Plus className="size-3.5" />
                                        {t('Add deal')}
                                    </button>
                                )}
                            </div>
                        </section>
                    ))}
                </div>
            </PageBody>
            {creating !== null && <DealDialog open onClose={() => setCreating(null)} stages={p.pipeline.stages} members={p.members} tags={p.tags} sources={p.sources} currency={p.currency} defaultStageId={creating} />}
            {editing && <DealDialog open onClose={() => setEditing(null)} stages={p.pipeline.stages} members={p.members} tags={p.tags} sources={p.sources} currency={p.currency} deal={editing} />}
            {task && <TaskDialog open onClose={() => setTask(null)} url={`/deals/${task.id}/tasks`} members={p.members} />}
            {closing && <CloseDealDialog dealId={closing.deal.id} kind={closing.kind} stageId={closing.stageId} reasons={closing.kind === 'won' ? p.reasons.won : p.reasons.lost} onClose={() => setClosing(null)} />}
            <ChatDrawer contactId={chat?.contact?.id ?? null} title={chat ? `${chat.contact?.name || formatPhone(chat.contact?.phone ?? '')} · ${chat.title}` : undefined} onClose={() => setChat(null)} />
        </>
    );
}

/** Deal page link for a deal with no contact (Inertia visit on a plain click, new tab with Ctrl/Cmd). */
function dealLink(id: number) {
    return {
        href: `/deals/${id}`,
        onClick: (e: React.MouseEvent) => {
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            router.visit(`/deals/${id}`);
        },
    };
}

PipelineBoard.layout = { breadcrumbs: [{ title: 'Deals pipeline', href: '/pipeline' }] };

export default withContactDrawer(PipelineBoard, (p, target) => neighboursIn(p.columns.map((c) => c.deals.filter((d) => d.contact).map((d) => ({ kind: 'deal' as const, id: d.id }))), target));
