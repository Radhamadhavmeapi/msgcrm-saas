import { Link, router, useForm, usePage } from '@inertiajs/react';
import { InteractiveCard, sentAsText } from '@/components/inbox/interactive-card';
import { Loader2, Sparkles, Wand2, ArrowRightLeft, BadgeIndianRupee, Bell, BellOff, Building2, CalendarClock, Check, CheckCircle2, Copy, FileText, Handshake, History, ListPlus, Mail, Megaphone, MessageCircle, MessageSquare, MoreHorizontal, Paperclip, Pencil, Phone, Plus, ShieldCheck, SlidersHorizontal, StickyNote, Trash2, Trophy, UserRound, XCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { AddToPipelineButton } from '@/components/crm/add-to-pipeline';
import { ChatDrawer } from '@/components/crm/chat-drawer';
import { HeatBadge } from '@/components/crm/heat-badge';
import type { LeadDetails } from '@/components/crm/lead-details';
import { isLeadNote, LeadDetailsCard, parseLeadNote } from '@/components/crm/lead-details';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { DealCard, StageRef } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import type { MediaItem } from '@/components/messaging/media-picker';
import { useContactDrawer } from '@/components/contacts/contact-drawer';
import { initials, StageDot, TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ScrollTabsList, Tabs, TabsContent, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { Timeline } from '@/components/ui/timeline';
import { useClipboard } from '@/hooks/use-clipboard';
import { DetailList } from '@/components/ui/detail-list';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { CurrentWorkspace } from '@/types';
import type { ContactLookups, ContactRow } from '@/types/contacts';

type Contact = ContactRow & {
    custom_fields: Record<string, unknown>;
    opted_in_at: string | null;
    opt_in_source: string | null;
    opted_out_at: string | null;
    opt_out_source: string | null;
    wa_checked_at: string | null;
};
type Msg = { id: number; direction: 'in' | 'out'; type: string; body: string | null; status: string; source: string | null; number: string | null; created_at: string };
type Note = { id: number; body: string; user: string | null; user_id: number | null; created_at: string; deal?: { id: number; title: string } | null };
type Task = { id: number; title: string; due_at: string | null; done: boolean; assignee: { id: number; name: string } | null };
type Activity = { id: number; action: string; actor: string | null; created_at: string };

type TimelineEntry = { id: string; kind: string; at: string; user: string | null; data: Record<string, any> };
type CampaignRow = { id: number; campaign_id: number; name: string | null; kind: string | null; status: string; sent_at: string | null; read_at: string | null; replied_at: string | null };
type Crm = {
    crm: { score: number; heat: 'hot' | 'warm' | 'cold'; source: string | null; company_id: number | null; company_name: string | null; last_incoming_at: string | null; conversation_id: number | null };
    deals: (DealCard & { pipeline?: string | null })[];
    campaigns: CampaignRow[];
    files: MediaItem[];
    timeline: TimelineEntry[];
    pipeline: { id: number; stages: StageRef[] } | null;
    currency: string;
    sources: string[];
    companies: { id: number; name: string }[];
};
export type ContactProfileData = Crm & ContactLookups & {
    contact: Contact;
    messages: Msg[];
    stats: { sent: number; received: number; campaigns: number };
    notes: Note[];
    tasks: Task[];
    activity: Activity[];
    /** Marketing-site lead linked to this contact (platform workspace), as a key–value card. */
    lead?: LeadDetails | null;
};
type Props = ContactProfileData;

function NoteComposer({ url }: { url: string }) {
    const { t } = useTrans();
    const form = useForm({ body: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <Textarea value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Add a note for your team…')} rows={3} aria-label={t('Note')} />
            <InputError message={form.errors.body} />
            <div className="flex justify-end">
                <Button type="submit" size="sm" disabled={!form.data.body.trim() || form.processing}>
                    {t('Add note')}
                </Button>
            </div>
        </form>
    );
}

function TaskComposer({ url, members }: { url: string; members: Props['members'] }) {
    const { t } = useTrans();
    const form = useForm({ title: '', due_at: '', user_id: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, due_at: d.due_at || null, user_id: d.user_id || null }));
        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]">
            <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder={t('e.g. Send price list')} aria-label={t('Task')} required />
            <Input type="date" value={form.data.due_at} onChange={(e) => form.setData('due_at', e.target.value)} aria-label={t('Due date')} className="sm:w-40" />
            <Select value={form.data.user_id || 'me'} onValueChange={(v) => form.setData('user_id', v === 'me' ? '' : v)}>
                <SelectTrigger className="sm:w-36" aria-label={t('Assign to')}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="me">{t('Me')}</SelectItem>
                    {members.map((m) => (
                        <SelectItem key={m.id} value={String(m.id)}>
                            {m.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Button type="submit" disabled={form.processing}>
                {t('Add task')}
            </Button>
            <InputError message={form.errors.title || form.errors.user_id} />
        </form>
    );
}

function AiSummary({ contactId }: { contactId: number }) {
    const { t } = useTrans();
    const ws = usePage().props.workspace as CurrentWorkspace | undefined;
    const [summary, setSummary] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    if (!ws?.ai) {
        return null;
    }

    const run = async () => {
        setBusy(true);
        setError(null);
        const res = await postJson<{ summary: string }>(`/contacts/${contactId}/ai-summary`);
        setBusy(false);
        res.ok ? setSummary(res.data.summary) : setError(firstError(res.data, t('The AI could not help right now.')));
    };

    return (
        <section className="grid gap-2 rounded-2xl border-gradient-ai p-5 text-sm shadow-soft">
            <div className="flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-1.5 font-medium">
                    <Sparkles className="size-4 text-ai" />
                    {t('AI summary')}
                </h2>
                <Button size="sm" variant="ghost" onClick={run} disabled={busy}>
                    {busy ? <Loader2 className="size-3.5 animate-spin" /> : summary ? t('Refresh') : t('Summarise chat')}
                </Button>
            </div>
            {summary ? <p className="whitespace-pre-wrap text-muted-foreground">{summary}</p> : <p className="text-xs text-muted-foreground">{t('A quick recap of this customer\'s recent WhatsApp conversation.')}</p>}
            {error && <p className="text-xs text-destructive-foreground">{error}</p>}
        </section>
    );
}

/** A deal name as a link that opens the deal drawer (or the deal page when there is no drawer). */
function DealLink({ id, title, className }: { id: number; title: string; className?: string }) {
    const drawer = useContactDrawer();

    return (
        <a {...drawer.link({ kind: 'deal', id })} className={cn('font-medium hover:underline', className)}>
            {title}
        </a>
    );
}

/** A note's text: the automatic marketing-lead summary becomes the lead details card, anything else wraps. */
function NoteBody({ body }: { body: string }) {
    const lead = isLeadNote(body) ? parseLeadNote(body) : null;

    return lead ? <LeadDetailsCard lead={lead} compact className="mt-1" /> : <span className="whitespace-pre-wrap [overflow-wrap:anywhere]">{body}</span>;
}

/** Everything that happened with this contact, newest first: messages, notes, tasks, deal events. Notes added on a deal carry its name. */
export function ContactTimeline({ entries }: { entries: TimelineEntry[] }) {
    const { t, locale } = useTrans();
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
    if (entries.length === 0) {
        return <p className="text-sm text-muted-foreground">{t('Nothing yet.')}</p>;
    }
    const view = (e: TimelineEntry): { icon: typeof History; text: React.ReactNode; tone?: string } => {
        const x = e.data;
        const deal = x.deal_id ? <DealLink id={x.deal_id} title={x.deal ?? `#${x.deal_id}`} /> : null;
        switch (e.kind) {
            case 'message': return { icon: x.direction === 'in' ? MessageCircle : MessageSquare, text: x.interactive && !sentAsText(x.interactive) ? <span className="block max-w-sm rounded-xl border bg-card px-2.5 py-1.5">{x.direction === 'in' ? '← ' : '→ '}<InteractiveCard i={x.interactive} compact /></span> : <span className="whitespace-pre-wrap">{x.direction === 'in' ? '← ' : '→ '}{x.body}{x.source === 'campaign' || x.source === 'quick_send' ? <Badge variant="outline" className="ml-1 h-4 px-1 text-[9px]">{t('Campaign')}</Badge> : null}</span>, tone: x.direction === 'in' ? 'text-brand' : undefined };
            case 'note': return { icon: StickyNote, text: <>{deal && <Badge variant="outline" className="mr-1 h-5 max-w-full px-1.5 text-[10px] font-normal" data-test="note-deal-tag"><Handshake className="size-3" />{deal}</Badge>}<NoteBody body={x.body} /></>, tone: 'text-[var(--tile-amber)]' };
            case 'task': return { icon: CalendarClock, text: t('Task: :title', { title: x.title }) };
            case 'task_done': return { icon: CheckCircle2, text: t('Task done: :title', { title: x.title }), tone: 'text-brand' };
            case 'deal_created': return { icon: Handshake, text: <>{t('Deal created')}: {deal}</> };
            case 'deal_stage': case 'deal_reopened': return { icon: ArrowRightLeft, text: <>{deal} · {x.from ?? '—'} → {x.to}</> };
            case 'deal_won': return { icon: Trophy, text: <>{t('Won')}: {deal}{x.reason ? ` (${x.reason})` : ''}</>, tone: 'text-brand' };
            case 'deal_lost': return { icon: XCircle, text: <>{t('Lost')}: {deal}{x.reason ? ` (${x.reason})` : ''}</>, tone: 'text-destructive-foreground' };
            case 'deal_quotation': return { icon: FileText, text: <>{t('Quotation :number sent', { number: x.number })} · {deal}</> };
            case 'deal_payment': return { icon: BadgeIndianRupee, text: <>{t('Payment received: :amount', { amount: money(Number(x.amount), 'INR') })} · {deal}</>, tone: 'text-brand' };
            default: return { icon: History, text: e.kind };
        }
    };

    return (
        <ol className="grid min-w-0 gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft" data-test="contact-timeline">
            {entries.map((e) => {
                const v = view(e);

                return (
                    <li key={e.id} className="flex min-w-0 gap-3 text-sm">
                        <span className={cn('mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-muted', v.tone)}>
                            <v.icon className="size-3.5" />
                        </span>
                        <div className="min-w-0 flex-1 [overflow-wrap:anywhere] break-words">
                            <div className="min-w-0">{v.text}</div>
                            <p className="text-[11px] text-muted-foreground">{fmt(e.at)}{e.user ? ` · ${e.user}` : ''}</p>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

/** Notes tab (contact view and deal drawer): composer + list. `postUrl` lets the deal drawer add notes on the deal. */
export function ContactNotesPanel({ contactId, notes, postUrl }: { contactId: number; notes: Note[]; postUrl?: string }) {
    const { t, locale } = useTrans();

    return (
        <div className="grid min-w-0 gap-4">
            <NoteComposer url={postUrl ?? `/contacts/${contactId}/notes`} />
            {notes.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No notes yet.')}</p>
            ) : (
                <ul className="grid min-w-0 gap-3">
                    {notes.map((n) => (
                        <li key={n.id} className="group min-w-0 rounded-2xl border bg-card/80 p-4 shadow-soft">
                            {n.deal && (
                                <Badge variant="outline" className="mb-1.5 h-5 max-w-full px-1.5 text-[10px] font-normal">
                                    <Handshake className="size-3" />
                                    <DealLink id={n.deal.id} title={n.deal.title} className="truncate" />
                                </Badge>
                            )}
                            <div className="text-sm break-words">
                                <NoteBody body={n.body} />
                            </div>
                            <div className="mt-2 flex items-center justify-between text-xs text-muted-foreground">
                                <span>
                                    {n.user ?? t('System')} · {relativeTime(n.created_at, locale)}
                                </span>
                                <button
                                    type="button"
                                    className="opacity-60 hover:text-destructive-foreground hover:opacity-100"
                                    aria-label={t('Delete note')}
                                    onClick={() => confirm(t('Delete this note?')) && router.delete(`/contacts/${contactId}/notes/${n.id}`, { preserveScroll: true })}
                                >
                                    <Trash2 className="size-3.5" />
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** Tasks tab (contact view and deal drawer). `postUrl` lets the deal drawer add tasks on the deal. */
export function ContactTasksPanel({ contactId, tasks, members, postUrl }: { contactId: number; tasks: Task[]; members: Props['members']; postUrl?: string }) {
    const { t, locale } = useTrans();

    return (
        <div className="grid min-w-0 gap-4">
            <TaskComposer url={postUrl ?? `/contacts/${contactId}/tasks`} members={members} />
            {tasks.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No tasks yet.')}</p>
            ) : (
                <ul className="grid min-w-0 gap-2">
                    {tasks.map((task) => {
                        const overdue = !task.done && task.due_at && new Date(task.due_at) < new Date(new Date().toDateString());

                        return (
                            <li key={task.id} className="flex min-w-0 items-center gap-3 rounded-xl border bg-card/80 px-3 py-2.5">
                                <button
                                    type="button"
                                    role="checkbox"
                                    aria-checked={task.done}
                                    aria-label={task.title}
                                    onClick={() => router.patch(`/contacts/${contactId}/tasks/${task.id}`, {}, { preserveScroll: true })}
                                    className={cn('flex size-5 shrink-0 items-center justify-center rounded-md border', task.done && 'border-transparent bg-brand-gradient text-primary-foreground')}
                                >
                                    {task.done && <Check className="size-3.5" />}
                                </button>
                                <div className="min-w-0 flex-1">
                                    <p className={cn('truncate text-sm', task.done && 'text-muted-foreground line-through')}>{task.title}</p>
                                    <p className={cn('text-xs text-muted-foreground', overdue && 'text-destructive-foreground')}>
                                        {task.due_at ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(task.due_at)) : t('No due date')}
                                        {task.assignee && ` · ${task.assignee.name}`}
                                    </p>
                                </div>
                                <button type="button" aria-label={t('Delete task')} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => router.delete(`/contacts/${contactId}/tasks/${task.id}`, { preserveScroll: true })}>
                                    <Trash2 className="size-3.5" />
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

/** Files tab: photos, documents and voice notes from chats and deals. */
export function ContactFilesPanel({ files, wide = false }: { files: MediaItem[]; wide?: boolean }) {
    const { t } = useTrans();

    return files.length === 0 ? (
        <p className="text-sm text-muted-foreground">{t('Photos, documents and voice notes from chats and deals appear here.')}</p>
    ) : (
        <ul className={cn('grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-3', wide && 'lg:grid-cols-4')}>
            {files.map((f) => (
                <li key={f.id} className="min-w-0 overflow-hidden rounded-xl border bg-card/80">
                    <a href={f.url} target="_blank" rel="noreferrer" className="flex aspect-[4/3] items-center justify-center bg-surface-2">
                        {f.thumb_url ? <img src={f.thumb_url} alt={f.name} className="size-full object-cover" loading="lazy" /> : <Paperclip className="size-6 text-muted-foreground" />}
                    </a>
                    <p className="truncate p-2 text-xs">{f.name}</p>
                </li>
            ))}
        </ul>
    );
}

/** Audit tab: who changed what on the contact (stage changes made by the deal sync rules say "auto"). */
export function ContactAuditPanel({ activity }: { activity: Activity[] }) {
    const { t, locale } = useTrans();
    const actionLabel: Record<string, string> = {
        'contact.created': t('Contact created'),
        'contact.updated': t('Details updated'),
        'contact.stage_changed': t('Stage changed'),
        'contact.opted_out': t('Opted out'),
        'contact.opted_in': t('Opted in'),
        'contact.note_added': t('Note added'),
        'contact.note_deleted': t('Note deleted'),
        'contact.task_added': t('Task added'),
        'contact.merged': t('Duplicates merged in'),
    };

    return activity.length === 0 ? (
        <p className="text-sm text-muted-foreground">{t('No activity yet.')}</p>
    ) : (
        <Timeline
            items={activity.map((a) => ({
                id: a.id,
                icon: a.action.includes('opted') ? BellOff : a.action.includes('note') ? StickyNote : a.action.includes('task') ? CalendarClock : History,
                tone: a.action.includes('opted_out') ? 'rose' : a.action.includes('note') ? 'amber' : 'sky',
                title: actionLabel[a.action] ?? a.action,
                body: a.actor ?? t('System'),
                time: relativeTime(a.created_at, locale),
            }))}
        />
    );
}

/** Small "auto" mark next to a stage the contact/deal sync rules set. */
export function AutoStageIcon({ className }: { className?: string }) {
    const { t } = useTrans();

    return (
        <span className={cn('inline-flex text-muted-foreground', className)} title={t('Set automatically from their deals')} aria-label={t('Set automatically from their deals')} data-test="stage-auto">
            <Wand2 className="size-3" />
        </span>
    );
}

/**
 * The whole contact view (header with stats and quick actions, then Timeline / Deals / Notes / Tasks / Campaigns /
 * Files / Fields / Messages / Audit tabs). Used by the contact page (pages/contacts/show.tsx) and by the contact
 * drawer (components/contacts/contact-drawer.tsx). Actions use Inertia visits that redirect back, so whatever page
 * is underneath reloads its props (a board card updates at once); the drawer refetches its own data after them.
 */
export function ContactProfile({ data: props, variant = 'page', highlightDealId = null }: { data: ContactProfileData; variant?: 'page' | 'drawer'; highlightDealId?: number | null }) {
    const { contact, messages, stats, notes, tasks, activity, stages, members, segments, fields, canManage } = props;
    const drawer = variant === 'drawer';
    const drawerCtx = useContactDrawer();
    const Title = drawer ? 'h2' : 'h1';
    const patch = (data: Record<string, unknown>) => router.patch(`/contacts/${contact.id}/crm`, data as never, { preserveScroll: true, preserveState: true });
    const { t, locale } = useTrans();
    const [, copy] = useClipboard();
    const [editing, setEditing] = useState(false);
    const [tab, setTab] = useState(highlightDealId ? 'deals' : 'timeline');
    const [chatOpen, setChatOpen] = useState(false);
    const [taskOpen, setTaskOpen] = useState(false);
    const dt = (iso: string, style: 'medium' | 'short' = 'medium') => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: style, timeStyle: 'short' }).format(new Date(iso));
    const post = (url: string, data: Record<string, unknown> = {}) => router.post(url, data as Record<string, string>, { preserveScroll: true });
    const openTasks = tasks.filter((x) => !x.done).length;
    const openDeals = props.deals.filter((d) => d.status === 'open');

    return (
        <>
                <div className={cn('grid min-w-0 grid-cols-[minmax(0,1fr)]', drawer ? 'gap-4' : 'gap-6')}>
                    <section className={cn('relative min-w-0 overflow-hidden border bg-card/80 shadow-soft backdrop-blur-sm', drawer ? 'rounded-2xl p-4' : 'rounded-3xl p-5')}>
                            <div aria-hidden className="pointer-events-none absolute -top-16 -right-10 size-40 rounded-full blur-3xl" style={{ background: 'var(--tile-sky)', opacity: 0.18 }} />
                            <div className="flex items-start gap-4">
                                <span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-[color-mix(in_oklab,var(--tile-sky)_20%,transparent)] text-lg font-semibold text-[color-mix(in_oklab,var(--tile-sky)_80%,var(--foreground))]">
                                    {initials(contact.name, contact.phone)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <Title className="truncate text-xl font-semibold">{contact.name || t('Unnamed')}</Title>
                                    <button type="button" onClick={() => copy('+' + contact.phone)} className="inline-flex items-center gap-1 text-sm text-muted-foreground tabular hover:text-foreground" aria-label={t('Copy number')}>
                                        {formatPhone(contact.phone)}
                                        <Copy className="size-3" />
                                    </button>
                                    {openDeals.length > 0 && (
                                        <div className="mt-2 flex min-w-0 flex-wrap gap-1" data-test="contact-deal-badges">
                                            {openDeals.slice(0, 3).map((d) => (
                                                <a key={d.id} {...drawerCtx.link({ kind: 'deal', id: d.id })} className="inline-flex max-w-full min-w-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] hover:bg-accent" data-test="deal-badge" data-deal={d.id}>
                                                    <span className="size-1.5 shrink-0 rounded-full" style={{ background: d.stage?.color }} />
                                                    <span className="truncate">{d.pipeline ? `${d.pipeline} · ` : ''}{d.stage?.name}</span>
                                                    <span className="shrink-0 font-medium tabular">· {money(d.value, d.currency, true)}</span>
                                                </a>
                                            ))}
                                            {openDeals.length > 3 && <span className="text-[11px] text-muted-foreground">+{openDeals.length - 3}</span>}
                                        </div>
                                    )}
                                    <div className="mt-2 flex flex-wrap items-center gap-1">
                                        <HeatBadge score={props.crm.score} heat={props.crm.heat} />
                                        {contact.stage && <Badge variant="secondary">{contact.stage.name}{contact.stage_auto && <AutoStageIcon />}</Badge>}
                                        {contact.owner && <Badge variant="outline">{t('Owner: :name', { name: contact.owner.name })}</Badge>}
                                        {props.crm.company_name && <Badge variant="outline">{props.crm.company_name}</Badge>}
                                        {props.crm.source && <Badge variant="outline">{t(SOURCE_LABELS[props.crm.source] ?? props.crm.source)}</Badge>}
                                        {contact.opted_out ? <Badge variant="destructive">{t('Opted out')}</Badge> : <Badge variant="brand">{t('Subscribed')}</Badge>}
                                        {contact.on_whatsapp === true && <Badge variant="outline">{t('On WhatsApp')}</Badge>}
                                        {contact.on_whatsapp === false && <Badge variant="outline">{t('Not on WhatsApp')}</Badge>}
                                    </div>
                                </div>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" aria-label={t('Actions')}>
                                            <MoreHorizontal />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem onSelect={() => setEditing(true)}>
                                            <Pencil className="mr-2" />
                                            {t('Edit')}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem onSelect={() => post('/contacts/bulk', { action: 'check_whatsapp', ids: [contact.id] })}>
                                            <ShieldCheck className="mr-2" />
                                            {t('Check WhatsApp')}
                                        </DropdownMenuItem>
                                        {segments.filter((s) => s.type === 'static').map((s) => (
                                            <DropdownMenuItem key={s.id} onSelect={() => post('/contacts/bulk', { action: 'segment', ids: [contact.id], value: s.id })}>
                                                <ListPlus className="mr-2" />
                                                {t('Add to :name', { name: s.name })}
                                            </DropdownMenuItem>
                                        ))}
                                        {canManage && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem className="text-destructive-foreground" onSelect={() => confirm(t('Delete this contact?')) && router.delete(`/contacts/${contact.id}`)}>
                                                    <Trash2 className="mr-2" />
                                                    {t('Delete')}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                            <dl className="mt-5 grid grid-cols-3 gap-2 border-t pt-4 text-center">
                                <div>
                                    <dt className="text-[11px] text-muted-foreground">{t('Sent')}</dt>
                                    <dd className="text-lg font-semibold tabular">{stats.sent}</dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] text-muted-foreground">{t('Received')}</dt>
                                    <dd className="text-lg font-semibold tabular">{stats.received}</dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] text-muted-foreground">{t('Campaigns')}</dt>
                                    <dd className="text-lg font-semibold tabular">{stats.campaigns}</dd>
                                </div>
                            </dl>
                        
                            <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                                <Button size="sm" variant="gradient" onClick={() => setChatOpen(true)}>
                                    <MessageCircle className="size-4" />
                                    {t('Chat')}
                                </Button>
                                {props.pipeline && <AddToPipelineButton contactId={contact.id} />}
                                <Button size="sm" variant="outline" onClick={() => setTaskOpen(true)}>
                                    <CalendarClock className="size-4" />
                                    {t('Add task')}
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => setTab('notes')}>
                                    <StickyNote className="size-4" />
                                    {t('Add note')}
                                </Button>
                                <Button size="sm" variant="ghost" asChild>
                                    <a href={`tel:+${contact.phone}`}>
                                        <Phone className="size-4" />
                                        {t('Call')}
                                    </a>
                                </Button>
                            </div>
                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                <Select value={contact.stage ? String(contact.stage.id) : 'none'} onValueChange={(v) => patch({ lifecycle_stage_id: v === 'none' ? null : Number(v) })}>
                                    <SelectTrigger className="h-8 w-full" aria-label={t('Stage')} data-test="contact-stage">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('No stage')}</SelectItem>
                                        {stages.map((s) => (
                                            <SelectItem key={s.id} value={String(s.id)}>
                                                <StageDot color={s.color} />
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select value={contact.owner ? String(contact.owner.id) : 'none'} onValueChange={(v) => patch({ owner_id: v === 'none' ? null : Number(v) })}>
                                    <SelectTrigger className="h-8 w-full" aria-label={t('Owner')} data-test="contact-owner">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('Unassigned')}</SelectItem>
                                        {members.map((m) => (
                                            <SelectItem key={m.id} value={String(m.id)}>
                                                {m.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </section>

                    <Tabs value={tab} onValueChange={setTab} className="min-w-0">
                        <ScrollTabsList aria-label={t('Contact sections')}>
                            <TabsTrigger value="timeline">
                                <History className="size-4" />
                                {t('Timeline')}
                            </TabsTrigger>
                            <TabsTrigger value="deals">
                                <Handshake className="size-4" />
                                {t('Deals')} {props.deals.length > 0 && <span className="text-xs text-muted-foreground tabular">{props.deals.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="notes">
                                <StickyNote className="size-4" />
                                {t('Notes')} {notes.length > 0 && <span className="text-xs text-muted-foreground tabular">{notes.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="tasks">
                                <CalendarClock className="size-4" />
                                {t('Tasks')} {openTasks > 0 && <span className="text-xs text-muted-foreground tabular">{openTasks}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="campaigns">
                                <Megaphone className="size-4" />
                                {t('Campaigns')}
                            </TabsTrigger>
                            <TabsTrigger value="files">
                                <Paperclip className="size-4" />
                                {t('Files')}
                            </TabsTrigger>
                            <TabsTrigger value="fields">
                                <SlidersHorizontal className="size-4" />
                                {t('Fields')}
                            </TabsTrigger>
                            <TabsTrigger value="messages">
                                <MessageSquare className="size-4" />
                                {t('Messages')}
                            </TabsTrigger>
                            <TabsTrigger value="activity">
                                <ShieldCheck className="size-4" />
                                {t('Audit')}
                            </TabsTrigger>
                        </ScrollTabsList>


                        <TabsContent value="timeline" className="mt-4 min-w-0">
                            <ContactTimeline entries={props.timeline} />
                        </TabsContent>

                        <TabsContent value="deals" className="mt-4 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-3">
                            {props.pipeline && <AddToPipelineButton contactId={contact.id} className="w-fit" variant="gradient" />}
                            {props.deals.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No deals with this contact yet.')}</p>
                            ) : (
                                <ul className="grid min-w-0 gap-2">
                                    {props.deals.map((d) => (
                                        <li key={d.id} data-highlight={d.id === highlightDealId || undefined} className={cn('flex min-w-0 flex-wrap items-center gap-3 rounded-xl border bg-card/80 p-3 text-sm shadow-soft', d.id === highlightDealId && 'border-[color-mix(in_oklab,var(--primary)_60%,transparent)] ring-2 ring-[color-mix(in_oklab,var(--primary)_25%,transparent)]')}>
                                            <span className="size-2.5 shrink-0 rounded-full" style={{ background: d.stage?.color }} />
                                            <a {...drawerCtx.link({ kind: 'deal', id: d.id })} className="min-w-0 flex-1 truncate font-medium hover:underline" data-test="contact-deal-link">{d.title}</a>
                                            <span className="text-muted-foreground">{d.stage?.name}</span>
                                            {d.status !== 'open' && <Badge variant={d.status === 'won' ? 'success' : 'muted'}>{d.status === 'won' ? t('Won') : t('Lost')}</Badge>}
                                            <span className="font-semibold tabular">{money(d.value, d.currency)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TabsContent>

                        <TabsContent value="campaigns" className="mt-4 min-w-0">
                            {props.campaigns.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('This contact has not been in any campaign yet.')}</p>
                            ) : (
                                <ul className="grid gap-2">
                                    {props.campaigns.map((c) => (
                                        <li key={c.id} className="flex flex-wrap items-center gap-3 rounded-xl border bg-card/80 p-3 text-sm">
                                            <Link href={`/campaigns/${c.campaign_id}`} className="min-w-0 flex-1 truncate font-medium hover:underline">{c.name ?? '#' + c.campaign_id}</Link>
                                            <Badge variant="secondary">{t(`status.${c.status}`)}</Badge>
                                            <span className="text-xs text-muted-foreground">{c.sent_at ? dt(c.sent_at, 'short') : t('Not sent')}</span>
                                            {c.read_at && <Badge variant="outline">{t('Read')}</Badge>}
                                            {c.replied_at && <Badge variant="success">{t('Replied')}</Badge>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TabsContent>

                        <TabsContent value="files" className="mt-4 min-w-0">
                            <ContactFilesPanel files={props.files} wide={!drawer} />
                        </TabsContent>

                        <TabsContent value="fields" className={cn('mt-4 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4', !drawer && 'lg:max-w-xl')}>
                            {props.lead && <LeadDetailsCard lead={props.lead} />}
                            <section className="grid min-w-0 gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft">
                                <span className="text-xs text-muted-foreground">{t('Company')}</span>
                                <Select value={props.crm.company_id ? String(props.crm.company_id) : 'none'} onValueChange={(v) => router.patch(`/contacts/${contact.id}/crm`, { company_id: v === 'none' ? null : Number(v) }, { preserveScroll: true })}>
                                    <SelectTrigger aria-label={t('Company')}><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{contact.company ? t(':name (not linked)', { name: contact.company }) : t('No company')}</SelectItem>
                                        {props.companies.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </section>

    
                            <section className="grid min-w-0 gap-3 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft backdrop-blur-sm">
                                <div className="grid min-w-0 gap-1.5">
                                    <span className="text-xs text-muted-foreground">{t('Stage')}</span>
                                    <Select value={contact.stage ? String(contact.stage.id) : 'none'} onValueChange={(v) => post(`/contacts/${contact.id}/stage`, { stage: v })}>
                                        <SelectTrigger aria-label={t('Stage')}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">{t('No stage')}</SelectItem>
                                            {stages.map((s) => (
                                                <SelectItem key={s.id} value={String(s.id)}>
                                                    <StageDot color={s.color} />
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="flex min-w-0 items-center gap-2">
                                    <UserRound className="size-4 text-muted-foreground" />
                                    <span className="text-muted-foreground">{t('Owner')}:</span>
                                    <span className="truncate">{contact.owner?.name ?? t('Unassigned')}</span>
                                </div>
                                {contact.email && (
                                    <a href={`mailto:${contact.email}`} className="flex items-center gap-2 hover:underline">
                                        <Mail className="size-4 text-muted-foreground" />
                                        <span className="truncate">{contact.email}</span>
                                    </a>
                                )}
                                {contact.company && (
                                    <div className="flex min-w-0 items-center gap-2">
                                        <Building2 className="size-4 text-muted-foreground" />
                                        <span className="truncate">{contact.company}</span>
                                    </div>
                                )}
                                <div className="grid gap-1.5" role="group" aria-label={t('Tags')}>
                                    <span className="text-xs text-muted-foreground">{t('Tags')}</span>
                                    <div className="flex flex-wrap gap-1">
                                        {props.tags.map((tg) => {
                                            const on = contact.tags.some((x) => x.id === tg.id);

                                            return (
                                                <button key={tg.id} type="button" aria-pressed={on} data-test="contact-tag" onClick={() => patch({ tags: on ? contact.tags.filter((x) => x.id !== tg.id).map((x) => x.id) : [...contact.tags.map((x) => x.id), tg.id] })} className={cn('rounded-full', !on && 'opacity-45 hover:opacity-80')}>
                                                    <TagPill tag={tg} />
                                                </button>
                                            );
                                        })}
                                        {props.tags.length === 0 && <span className="text-xs text-muted-foreground">{t('No tags yet.')}</span>}
                                    </div>
                                </div>
                                {fields.length > 0 && (
                                    <DetailList
                                        className="border-t pt-3"
                                        items={fields.map((f) => {
                                            const v = contact.custom_fields[f.key];
    
                                            return { key: f.key, label: f.label, value: v === undefined || v === null || v === '' ? '—' : typeof v === 'boolean' ? (v ? t('Yes') : t('No')) : String(v) };
                                        })}
                                    />
                                )}
                                <div className="grid grid-cols-2 gap-2">
                                    <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                                        <Pencil className="size-3.5" />
                                        {t('Edit details')}
                                    </Button>
                                    <Button variant="gradient" size="sm" onClick={() => router.post(`/live-chat/start/${contact.id}`)}>
                                        <MessageSquare className="size-3.5" />
                                        {t('Open chat')}
                                    </Button>
                                </div>
                            </section>
    
                            <AiSummary contactId={contact.id} />
    
                            <section className="grid min-w-0 gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft backdrop-blur-sm">
                                <h2 className="font-medium">{t('Consent')}</h2>
                                {contact.opted_out_at ? (
                                    <p className="text-muted-foreground">
                                        {t('Opted out :date via :source.', { date: dt(contact.opted_out_at), source: contact.opt_out_source ?? '—' })} {t('No messages will be sent to this contact.')}
                                    </p>
                                ) : contact.opted_in_at ? (
                                    <p className="text-muted-foreground">{t('Opted in :date via :source.', { date: dt(contact.opted_in_at), source: contact.opt_in_source ?? '—' })}</p>
                                ) : (
                                    <p className="text-muted-foreground">{t('No opt-in recorded. Message only people who agreed to hear from you.')}</p>
                                )}
                                <div className="flex gap-2">
                                    {contact.opted_out ? (
                                        <Button size="sm" variant="outline" onClick={() => confirm(t('Only opt a contact back in if they asked you to.')) && post(`/contacts/${contact.id}/opt`, { status: 'in', source: 'manual' })}>
                                            <Bell className="size-3.5" />
                                            {t('Opt back in')}
                                        </Button>
                                    ) : (
                                        <>
                                            <Button size="sm" variant="outline" onClick={() => post(`/contacts/${contact.id}/opt`, { status: 'out' })}>
                                                <BellOff className="size-3.5" />
                                                {t('Opt out')}
                                            </Button>
                                            {!contact.opted_in_at && (
                                                <Button size="sm" variant="ghost" onClick={() => post(`/contacts/${contact.id}/opt`, { status: 'in', source: 'manual' })}>
                                                    {t('Record opt-in')}
                                                </Button>
                                            )}
                                        </>
                                    )}
                                </div>
                            </section>
                        
                        </TabsContent>

                        <TabsContent value="messages" className="mt-4 min-w-0">
                            {messages.length === 0 ? (
                                <EmptyState illustration="chat" title={t('No messages yet')} description={t('Messages with this contact from any of your numbers appear here.')} />
                            ) : (
                                <ol className="grid gap-3 rounded-2xl border bg-surface/50 p-4" aria-label={t('Message history')}>
                                    {[...messages].reverse().map((m) => (
                                        <li key={m.id} className={cn('flex', m.direction === 'out' ? 'justify-end' : 'justify-start')}>
                                            <div className={cn('max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-soft', m.direction === 'out' ? 'rounded-br-md bg-[color-mix(in_oklab,var(--primary)_16%,var(--card))]' : 'rounded-bl-md bg-card')}>
                                                <p className="whitespace-pre-wrap [overflow-wrap:anywhere] break-words">{m.body ?? <span className="text-muted-foreground italic">[{m.type}]</span>}</p>
                                                <p className="mt-1 flex items-center justify-end gap-1.5 text-[10px] text-muted-foreground">
                                                    {m.number && <span>{m.number}</span>}
                                                    {m.source === 'campaign' && <Badge variant="outline" className="h-4 px-1 text-[9px]">{t('Campaign')}</Badge>}
                                                    <time dateTime={m.created_at}>{dt(m.created_at, 'short')}</time>
                                                    {m.direction === 'out' && <span>{m.status}</span>}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </TabsContent>

                        <TabsContent value="notes" className="mt-4 min-w-0">
                            <ContactNotesPanel contactId={contact.id} notes={notes} />
                        </TabsContent>

                        <TabsContent value="tasks" className="mt-4 min-w-0">
                            <ContactTasksPanel contactId={contact.id} tasks={tasks} members={members} />
                        </TabsContent>

                        <TabsContent value="activity" className="mt-4 min-w-0">
                            <ContactAuditPanel activity={activity} />
                        </TabsContent>
                    </Tabs>
                </div>
            <ContactFormDialog open={editing} onOpenChange={setEditing} contact={contact} lookups={props} />
            <ChatDrawer contactId={chatOpen ? contact.id : null} onClose={() => setChatOpen(false)} />
            {taskOpen && <TaskDialog open onClose={() => setTaskOpen(false)} url="/tasks" members={members} extra={{ contact_id: contact.id }} />}
        </>
    );
}
