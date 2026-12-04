import { Head, router } from '@inertiajs/react';
import { AlarmClock, ArrowRight, CalendarClock, CalendarDays, CheckCircle2, Clock3, Eye, EyeOff, KanbanSquare, ListPlus, MessageCircle, MoreHorizontal, Phone, Plus, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { BoardFilters } from '@/components/crm/board-filters';
import { ChatDrawer } from '@/components/crm/chat-drawer';
import { CloseDealDialog } from '@/components/crm/close-deal-dialog';
import { DealDialog } from '@/components/crm/deal-dialog';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { DealCard, PipelineShared, StageRef } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import { neighboursIn, useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { initials } from '@/components/contacts/tag-pill';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type BoardDeal = DealCard & { next_task_at: string | null; last_activity_at: string | null; chat: { unread: number; preview: string | null; conversation_id: number } | null };
type Column = { stage: StageRef; deals: BoardDeal[]; count: number; total: number; weighted: number };
type Filters = { owner?: string; q?: string; source?: string; lead_source?: string; tag?: string; created_from?: string; created_to?: string; unread?: string; overdue?: string; stale?: string; closed?: string };
type Props = PipelineShared & { columns: Column[]; filters: Filters; leadSources: { value: string; label: string }[]; wonRecent: number; closedCount: number };

const DAY = 86_400_000;
/** Whole days since an ISO time (0 = today). */
const daysSince = (iso: string | null) => (iso ? Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / DAY)) : null);

function PipelineBoard(p: Props) {
    const { t, locale } = useTrans();
    const drawer = useContactDrawer();
    const [cols, setCols] = useState(p.columns);
    const [creating, setCreating] = useState<number | null>(null);
    const [editing, setEditing] = useState<DealCard | null>(null);
    const [chat, setChat] = useState<BoardDeal | null>(null);
    const [task, setTask] = useState<BoardDeal | null>(null);
    const [closing, setClosing] = useState<{ deal: DealCard; kind: 'won' | 'lost'; stageId: number } | null>(null);
    const [dragOver, setDragOver] = useState<number | null>(null);
    useEffect(() => setCols(p.columns), [p.columns]);

    // Filters are saved per user on the server; ?reset=1 clears them. An empty filter set still sends reset so a
    // cleared board does not bring the saved filters back.
    const go = (next: Record<string, string | undefined>) => {
        const q = Object.fromEntries(Object.entries({ ...p.filters, ...next }).filter(([, v]) => v)) as Record<string, string>;
        router.get('/pipeline', { pipeline: String(p.pipeline.id), ...(Object.keys(q).length ? q : { reset: '1' }) }, { preserveState: true, preserveScroll: true, replace: true });
    };
    const f = p.filters;
    const nextStage = (d: BoardDeal) => {
        const opens = p.pipeline.stages.filter((s) => s.type === 'open');
        const i = opens.findIndex((s) => s.id === d.stage_id);

        return i >= 0 && i < opens.length - 1 ? opens[i + 1] : undefined;
    };
    const wonStage = p.pipeline.stages.find((s) => s.type === 'won');
    const lostStage = p.pipeline.stages.find((s) => s.type === 'lost');
    const open = cols.filter((c) => c.stage.type === 'open');
    const openTotal = open.reduce((n, c) => n + c.total, 0);
    const openWeighted = open.reduce((n, c) => n + c.weighted, 0);

    /** Optimistic move; won/lost columns ask for a reason first. */
    const move = (deal: BoardDeal, stage: StageRef) => {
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
                        { label: t('Won (30 days)'), value: money(p.wonRecent, p.currency, true) },
                    ]}
                    actions={
                        <Button variant="gradient" onClick={() => setCreating(open[0]?.stage.id ?? p.pipeline.stages[0]?.id ?? 0)}>
                            <Plus />
                            {t('New deal')}
                        </Button>
                    }
                />
                <PipelineNav current="board" pipelines={p.pipelines} pipelineId={p.pipeline.id} />
                <BoardFilters
                    search={{ value: f.q ?? '', onSearch: (q) => go({ q: q || undefined }), placeholder: t('Search name, phone, business or deal') }}
                    owner={{ value: f.owner, onChange: (v) => go({ owner: v }) }}
                    members={p.members}
                    tag={{ value: f.tag, onChange: (v) => go({ tag: v }) }}
                    tags={p.tags}
                    source={{ value: f.source, onChange: (v) => go({ source: v, lead_source: undefined }), lead: f.lead_source, onLead: (v) => go({ lead_source: v, source: undefined }) }}
                    sources={p.sources.map((s) => ({ value: s, label: SOURCE_LABELS[s] ?? s }))}
                    leadSources={p.leadSources}
                    dates={{ from: f.created_from, to: f.created_to, onChange: (from, to) => go({ created_from: from, created_to: to }) }}
                    toggles={[
                        { key: 'unread', label: t('Unread chat'), on: !!f.unread, onChange: (on) => go({ unread: on ? '1' : undefined }) },
                        { key: 'overdue', label: t('Overdue task'), on: !!f.overdue, onChange: (on) => go({ overdue: on ? '1' : undefined }) },
                        { key: 'stale', label: t('No activity in 7 days'), on: !!f.stale, onChange: (on) => go({ stale: on ? '1' : undefined }) },
                    ]}
                    active={Object.keys(f).some((k) => k !== 'closed' && f[k as keyof Filters])}
                    onClear={() => go({ q: undefined, owner: undefined, tag: undefined, source: undefined, lead_source: undefined, created_from: undefined, created_to: undefined, unread: undefined, overdue: undefined, stale: undefined })}
                    extra={
                        <Button variant="ghost" size="sm" className="h-9" onClick={() => go({ closed: f.closed ? undefined : '1' })} aria-pressed={!!f.closed} data-test="toggle-closed">
                            {f.closed ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            {f.closed ? t('Hide won / lost') : t('Show won / lost (:n)', { n: p.closedCount })}
                        </Button>
                    }
                />

                <p className="-mt-2 text-xs text-muted-foreground">{t('Click a deal to open it on the side (chat first). Drag deals between stages; ↑/↓ in the drawer moves through a column. Won and lost (last 30 days) are behind "Show won / lost".')}</p>
                <div className="-mx-1 flex snap-x snap-mandatory gap-3 overflow-x-auto px-1 pb-3 md:snap-none" role="list" aria-label={t('Pipeline stages')} data-test="deals-board">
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
                            data-test="deal-column"
                            data-count={c.count}
                            data-total={c.total}
                            className={cn('flex w-[85vw] max-w-80 shrink-0 snap-start flex-col gap-2 rounded-2xl border bg-surface/60 p-2.5 transition-colors sm:w-72', dragOver === c.stage.id && 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}
                        >
                            <header className="grid gap-1 rounded-xl px-1.5 pt-1" style={{ boxShadow: `inset 0 3px 0 ${c.stage.color}` }}>
                                <div className="flex items-center justify-between gap-2 pt-1.5 text-sm font-semibold">
                                    <span className="truncate">{c.stage.name}</span>
                                    <span className="rounded-full bg-muted px-2 text-xs font-medium tabular" data-test="column-count">{c.count}</span>
                                </div>
                                <div className="flex items-baseline justify-between gap-2 text-xs text-muted-foreground tabular">
                                    <span className="font-medium text-foreground" data-test="column-total">{money(c.total, p.currency, true)}</span>
                                    {c.stage.type === 'open' && <span title={t('Weighted value (:p% probability)', { p: c.stage.probability })}>≈ {money(c.weighted, p.currency, true)}</span>}
                                </div>
                            </header>
                            <div className="grid min-h-24 content-start gap-2">
                                {c.deals.map((d) => {
                                    const idle = daysSince(d.last_activity_at);
                                    const stale = d.status === 'open' && idle !== null && idle >= 3;
                                    const due = d.next_task_at ? new Date(d.next_task_at) : null;
                                    const overdue = !!due && due.getTime() < Date.now();
                                    const next = nextStage(d);

                                    return (
                                        <article
                                            key={d.id}
                                            draggable
                                            tabIndex={0}
                                            onDragStart={(e) => e.dataTransfer.setData('text/plain', String(d.id))}
                                            onKeyDown={(e) => {
                                                const n = Number(e.key);
                                                if (n >= 1 && n <= cols.length) move(d, cols[n - 1].stage);
                                                if (e.key === 'Enter' && e.target === e.currentTarget) drawer.open({ kind: 'deal', id: d.id });
                                            }}
                                            onClick={(e) => {
                                                // A click on the card itself (not a link, button or menu) opens the deal drawer.
                                                if (!(e.target as HTMLElement).closest('a,button,[role="menuitem"]')) drawer.open({ kind: 'deal', id: d.id });
                                            }}
                                            data-test="deal-card"
                                            data-deal={d.id}
                                            data-stale={stale || undefined}
                                            className={cn('group relative grid min-w-0 cursor-grab gap-2 rounded-xl border bg-card p-3 shadow-soft active:cursor-grabbing', stale && 'border-amber-400/60 shadow-[inset_3px_0_0_0_rgb(251_191_36_/_0.75)]')}
                                            aria-label={`${d.title}, ${money(d.value, d.currency)}`}
                                        >
                                            <div className="flex min-w-0 items-start gap-2">
                                                <span className="relative flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-gradient text-[11px] font-semibold text-primary-foreground" aria-hidden>
                                                    {d.contact ? initials(d.contact.name, d.contact.phone) : '—'}
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <a {...drawer.link({ kind: 'deal', id: d.id })} className="line-clamp-2 text-sm leading-snug font-medium [overflow-wrap:anywhere] hover:underline">
                                                        {d.title}
                                                    </a>
                                                    {d.contact ? (
                                                        <p className="flex min-w-0 items-center gap-1 text-xs text-muted-foreground">
                                                            <span className="truncate">{d.contact.name || t('Unnamed')}</span>
                                                            <span className="shrink-0 tabular">· {formatPhone(d.contact.phone)}</span>
                                                        </p>
                                                    ) : (
                                                        <p className="text-xs text-muted-foreground">{t('No contact')}</p>
                                                    )}
                                                </div>
                                                {d.chat && d.chat.unread > 0 && (
                                                    <span className="mt-1 size-2.5 shrink-0 rounded-full bg-brand ring-2 ring-card" title={`${t(':n unread', { n: d.chat.unread })}${d.chat.preview ? ` · ${d.chat.preview}` : ''}`} aria-label={t(':n unread messages', { n: d.chat.unread })} data-test="unread-dot" />
                                                )}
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
                                                    <span className={cn('inline-flex items-center gap-1', d.status === 'open' && new Date(d.expected_close_on) < new Date(new Date().toDateString()) && 'text-destructive-foreground')} title={t('Expected close')}>
                                                        <CalendarDays className="size-3" />
                                                        {new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d.expected_close_on))}
                                                    </span>
                                                )}
                                                {due && (
                                                    <span className={cn('inline-flex items-center gap-1', overdue && 'font-medium text-destructive-foreground')} title={overdue ? t('Next task is overdue') : t('Next task due')} data-test="next-task" data-overdue={overdue || undefined}>
                                                        {overdue ? <AlarmClock className="size-3" /> : <CalendarClock className="size-3" />}
                                                        {new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(due)}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex min-w-0 items-center justify-between gap-2 text-[11px] text-muted-foreground">
                                                <span className="truncate">{d.owner?.name ?? t('No owner')}</span>
                                                {idle !== null && (
                                                    <span className={cn('inline-flex shrink-0 items-center gap-1', stale && 'text-amber-600 dark:text-amber-400')} title={t('Days since the last activity')} data-test="idle-days">
                                                        <Clock3 className="size-3" />
                                                        {idle === 0 ? t('today') : t(':nd', { n: idle })}
                                                    </span>
                                                )}
                                            </div>
                                            {d.close_reason && <p className="truncate text-[11px] text-muted-foreground">{d.close_reason}</p>}
                                            {/* Quick actions on hover / focus: chat, add task, next stage. */}
                                            <div className="pointer-events-none absolute right-2 bottom-2 flex gap-1 rounded-lg bg-card/95 p-0.5 opacity-0 shadow-sm transition-opacity group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100" data-test="card-quick-actions">
                                                {d.contact && (
                                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => drawer.open({ kind: 'deal', id: d.id })} aria-label={t('Open chat')} title={t('Open chat')}>
                                                        <MessageCircle className="size-3.5" />
                                                    </Button>
                                                )}
                                                <Button size="icon" variant="ghost" className="size-7" onClick={() => setTask(d)} aria-label={t('Add task')} title={t('Add task')}>
                                                    <ListPlus className="size-3.5" />
                                                </Button>
                                                {next && d.status === 'open' && (
                                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => move(d, next)} aria-label={t('Move to :stage', { stage: next.name })} title={t('Move to :stage', { stage: next.name })} data-test="quick-next-stage">
                                                        <ArrowRight className="size-3.5" />
                                                    </Button>
                                                )}
                                            </div>
                                        </article>
                                    );
                                })}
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

PipelineBoard.layout = { breadcrumbs: [{ title: 'Deals pipeline', href: '/pipeline' }] };

export default withContactDrawer(PipelineBoard, (p, target) => neighboursIn(p.columns.map((c) => c.deals.map((d) => ({ kind: 'deal' as const, id: d.id }))), target));
