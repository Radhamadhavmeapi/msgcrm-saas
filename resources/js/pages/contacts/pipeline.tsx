import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, CheckSquare, KanbanSquare, ListPlus, MessageCircle, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { neighboursIn, useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { AutoStageIcon } from '@/components/contacts/contact-profile';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { initials, TagPill } from '@/components/contacts/tag-pill';
import { AddToPipelineButton, AddToPipelineDialog } from '@/components/crm/add-to-pipeline';
import { BoardFilters } from '@/components/crm/board-filters';
import { ChatDrawer } from '@/components/crm/chat-drawer';
import { DealBadges } from '@/components/crm/deal-badges';
import { TaskDialog } from '@/components/crm/task-dialog';
import { SOURCE_LABELS } from '@/components/crm/types';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Kanban } from '@/components/ui/kanban';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { ContactLookups, ContactRow } from '@/types/contacts';

type Card = ContactRow & { unread?: number; preview?: string | null };
type Column = { id: string; title: string; tone: string; total: number; items: Card[] };
type Filters = { search?: string; owner?: string; tags?: string[]; source?: string; lead_source?: string; pipeline?: string; created_from?: string; created_to?: string; unread?: string; overdue_tasks?: string; no_activity_days?: string };

type Props = ContactLookups & { columns: Column[]; filters: Filters; pipelines: { id: number; name: string }[]; canPipeline: boolean; sources: string[]; leadSources: { value: string; label: string }[] };

const DAY = 86_400_000;

function ContactsPipeline(props: Props) {
    const { t, locale } = useTrans();
    const drawer = useContactDrawer();
    const [columns, setColumns] = useState(props.columns);
    const [adding, setAdding] = useState(false);
    const [seen, setSeen] = useState(props.columns);
    const [selected, setSelected] = useState<number[]>([]);
    const [bulk, setBulk] = useState(false);
    const [chat, setChat] = useState<Card | null>(null);
    const [task, setTask] = useState<Card | null>(null);
    const f = props.filters;

    if (seen !== props.columns) {
        setSeen(props.columns);
        setColumns(props.columns);
    }

    // Filters are saved per user on the server; ?reset=1 clears them (and keeps them cleared).
    const go = (next: Partial<Filters>) => {
        const q = Object.fromEntries(Object.entries({ ...f, ...next }).filter(([, v]) => v && (!Array.isArray(v) || v.length))) as Record<string, string | string[]>;
        router.get('/contacts/pipeline', Object.keys(q).length ? q : { reset: '1' }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const move = (id: number, to: string) => {
        // Optimistic: move the card now, persist in the background.
        setColumns((cols) => {
            const card = cols.flatMap((c) => c.items).find((c) => c.id === id);

            if (!card) {
                return cols;
            }

            return cols.map((c) =>
                c.id === to
                    ? { ...c, total: c.total + 1, items: [{ ...card, stage_auto: false }, ...c.items.filter((x) => x.id !== id)] }
                    : c.items.some((x) => x.id === id)
                      ? { ...c, total: c.total - 1, items: c.items.filter((x) => x.id !== id) }
                      : c,
            );
        });
        router.post(`/contacts/${id}/stage`, { stage: to }, { preserveScroll: true, preserveState: true });
    };
    const columnOf = (id: number) => columns.findIndex((c) => c.items.some((x) => x.id === id));
    const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    /** No activity for 3+ days (people still being worked on: not Customer / Inactive). */
    const stale = (c: Card) => {
        const name = c.stage?.name.toLowerCase();
        if (name === 'customer' || name === 'inactive') return false;
        const last = new Date(c.last_message_at ?? c.created_at ?? Date.now()).getTime();

        return Date.now() - last >= 3 * DAY;
    };

    return (
        <>
            <Head title={t('Contact stages')} />
            <PageBody className="max-w-none">
                <PageHeader
                    icon={KanbanSquare}
                    tone="sky"
                    title={t('Contact stages')}
                    description={t('Where each person is in their journey (Lead → Prospect → Customer). Their deals move them along automatically.')}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/contacts/settings/stages">{t('Edit stages')}</Link>
                            </Button>
                            <Button variant="gradient" onClick={() => setAdding(true)}>
                                <Plus />
                                {t('Add contact')}
                            </Button>
                        </>
                    }
                />
                <ContactsNav canManage={props.canManage} />
                <BoardFilters
                    search={{ value: f.search ?? '', onSearch: (q) => go({ search: q || undefined }), placeholder: t('Search name, phone or business') }}
                    owner={{ value: f.owner, onChange: (v) => go({ owner: v }) }}
                    members={props.members}
                    tag={{ value: f.tags?.[0], onChange: (v) => go({ tags: v ? [v] : undefined }) }}
                    tags={props.tags}
                    source={{ value: f.source, onChange: (v) => go({ source: v, lead_source: undefined }), lead: f.lead_source, onLead: (v) => go({ lead_source: v, source: undefined }) }}
                    sources={props.sources.map((s) => ({ value: s, label: SOURCE_LABELS[s] ?? s }))}
                    leadSources={props.leadSources}
                    pipeline={props.canPipeline ? { value: f.pipeline, onChange: (v) => go({ pipeline: v }) } : undefined}
                    pipelines={props.pipelines}
                    dates={{ from: f.created_from, to: f.created_to, onChange: (from, to) => go({ created_from: from, created_to: to }) }}
                    toggles={[
                        { key: 'unread', label: t('Unread chat'), on: !!f.unread, onChange: (on) => go({ unread: on ? '1' : undefined }) },
                        { key: 'overdue', label: t('Overdue task'), on: !!f.overdue_tasks, onChange: (on) => go({ overdue_tasks: on ? '1' : undefined }) },
                        { key: 'stale', label: t('No activity in 7 days'), on: !!f.no_activity_days, onChange: (on) => go({ no_activity_days: on ? '7' : undefined }) },
                    ]}
                    active={Object.values(f).some((v) => v && (!Array.isArray(v) || v.length))}
                    onClear={() => router.get('/contacts/pipeline', { reset: '1' }, { preserveState: true, replace: true })}
                    extra={
                        props.canPipeline && (
                            <Button variant={selected.length ? 'secondary' : 'ghost'} size="sm" className="h-9" onClick={() => setSelected((s) => (s.length ? [] : columns.flatMap((c) => c.items.map((x) => x.id))))} data-test="select-all">
                                <CheckSquare className="size-4" />
                                {selected.length ? t('Clear selection') : t('Select all')}
                            </Button>
                        )
                    }
                />
                {selected.length > 0 && (
                    <div className="sticky top-2 z-10 flex flex-wrap items-center gap-2 rounded-xl border bg-card/95 px-3 py-2 text-sm shadow-soft backdrop-blur" data-test="bulk-bar">
                        <span className="font-medium">{t(':n selected', { n: selected.length })}</span>
                        <Button size="sm" variant="gradient" onClick={() => setBulk(true)} data-test="bulk-add-to-pipeline">
                            <Plus className="size-4" />
                            {t('Add to pipeline…')}
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => setSelected([])} aria-label={t('Clear selection')}>
                            <X className="size-4" />
                        </Button>
                    </div>
                )}
                <p className="-mt-2 text-xs text-muted-foreground">{t('Click a card to open the contact on the side. Drag cards between stages; with the keyboard, focus a card and press the column number. Tick cards to add several people to a pipeline at once.')}</p>
                <Kanban
                    label={t('Contact stages')}
                    columns={columns.map((c) => ({ id: c.id, title: `${c.title} · ${c.total}`, tone: c.tone, items: c.items }))}
                    onMove={move}
                    cardClassName={(c) => cn(stale(c) && 'border-amber-400/60 shadow-[inset_3px_0_0_0_rgb(251_191_36_/_0.75)]', selected.includes(c.id) && 'ring-2 ring-[color-mix(in_oklab,var(--primary)_45%,transparent)]')}
                    renderCard={(c) => {
                        const col = columnOf(c.id);
                        const next = col >= 0 && col < columns.length - 1 ? columns[col + 1] : null;

                        return (
                            <div className="grid min-w-0 gap-2" data-stale={stale(c) || undefined}>
                                {props.canPipeline && (
                                    <Checkbox
                                        checked={selected.includes(c.id)}
                                        onCheckedChange={() => toggle(c.id)}
                                        aria-label={t('Select :name', { name: c.name || formatPhone(c.phone) })}
                                        className={cn('absolute top-2 right-2 bg-card transition-opacity', selected.length ? 'opacity-100' : 'opacity-0 group-hover:opacity-100 focus-visible:opacity-100')}
                                        data-test="card-select"
                                    />
                                )}
                                <a {...drawer.link(c.id)} className="grid min-w-0 gap-2" draggable={false} data-test="stage-card" data-contact={c.id}>
                                    <span className="flex min-w-0 items-center gap-2 pr-5">
                                        <span className="relative flex size-7 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--tile-sky)_18%,transparent)] text-[11px] font-semibold">
                                            {initials(c.name, c.phone)}
                                            {(c.unread ?? 0) > 0 && <span className="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-brand ring-2 ring-card" title={`${t(':n unread', { n: c.unread ?? 0 })}${c.preview ? ` · ${c.preview}` : ''}`} data-test="unread-dot" />}
                                        </span>
                                        <span className="grid min-w-0">
                                            <span className="truncate text-sm font-medium">{c.name || t('Unnamed')}</span>
                                            <span className="truncate text-xs text-muted-foreground tabular">{formatPhone(c.phone)}</span>
                                        </span>
                                        {c.stage_auto && <AutoStageIcon className="ml-auto" />}
                                    </span>
                                    {c.tags.length > 0 && (
                                        <span className="flex min-w-0 flex-wrap gap-1">
                                            {c.tags.slice(0, 3).map((tag) => (
                                                <TagPill key={tag.id} tag={tag} />
                                            ))}
                                        </span>
                                    )}
                                </a>
                                {(c.deals?.length ?? 0) > 0 && <DealBadges deals={c.deals!} />}
                                <span className="flex justify-between text-[11px] text-muted-foreground">
                                    <span className="truncate">{c.owner?.name ?? t('Unassigned')}</span>
                                    <span className="shrink-0">{relativeTime(c.last_message_at, locale) ?? ''}</span>
                                </span>
                                <div className="pointer-events-none absolute right-2 bottom-2 flex gap-1 rounded-lg bg-card/95 p-0.5 opacity-0 shadow-sm transition-opacity group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100" data-test="card-quick-actions">
                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => setChat(c)} aria-label={t('Open chat')} title={t('Open chat')}>
                                        <MessageCircle className="size-3.5" />
                                    </Button>
                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => setTask(c)} aria-label={t('Add task')} title={t('Add task')}>
                                        <ListPlus className="size-3.5" />
                                    </Button>
                                    {props.canPipeline && <AddToPipelineButton contactId={c.id} size="icon" variant="ghost" className="size-7" />}
                                    {next && (
                                        <Button size="icon" variant="ghost" className="size-7" onClick={() => move(c.id, next.id)} aria-label={t('Move to :stage', { stage: next.title })} title={t('Move to :stage', { stage: next.title })} data-test="quick-next-stage">
                                            <ArrowRight className="size-3.5" />
                                        </Button>
                                    )}
                                </div>
                            </div>
                        );
                    }}
                />
                {columns.some((c) => c.total > c.items.length) && <p className="text-xs text-muted-foreground">{t('Each column shows its 50 most recently updated contacts. Use the list view to see everyone.')}</p>}
            </PageBody>
            <ContactFormDialog open={adding} onOpenChange={setAdding} lookups={props} />
            <AddToPipelineDialog ids={selected} open={bulk} onClose={() => setBulk(false)} onDone={() => setSelected([])} />
            <ChatDrawer contactId={chat?.id ?? null} title={chat ? chat.name || formatPhone(chat.phone) : undefined} onClose={() => setChat(null)} />
            {task && <TaskDialog open onClose={() => setTask(null)} url="/tasks" members={props.members} extra={{ contact_id: task.id }} />}
        </>
    );
}

ContactsPipeline.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Contact stages', href: '/contacts/pipeline' }] };

export default withContactDrawer(ContactsPipeline, (props, target) => neighboursIn(props.columns.map((c) => c.items.map((x) => ({ kind: 'contact' as const, id: x.id }))), target));
