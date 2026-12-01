import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Loader2, Sparkles, ArrowLeft, Bell, BellOff, Building2, CalendarClock, Check, Copy, History, ListPlus, Mail, MessageSquare, MoreHorizontal, Pencil, ShieldCheck, StickyNote, Trash2, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { initials, StageDot, TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { Timeline } from '@/components/ui/timeline';
import { useClipboard } from '@/hooks/use-clipboard';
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
type Note = { id: number; body: string; user: string | null; user_id: number | null; created_at: string };
type Task = { id: number; title: string; due_at: string | null; done: boolean; assignee: { id: number; name: string } | null };
type Activity = { id: number; action: string; actor: string | null; created_at: string };

type Props = ContactLookups & {
    contact: Contact;
    messages: Msg[];
    stats: { sent: number; received: number; campaigns: number };
    notes: Note[];
    tasks: Task[];
    activity: Activity[];
};

function NoteComposer({ id }: { id: number }) {
    const { t } = useTrans();
    const form = useForm({ body: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/contacts/${id}/notes`, { preserveScroll: true, onSuccess: () => form.reset() });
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

function TaskComposer({ id, members }: { id: number; members: Props['members'] }) {
    const { t } = useTrans();
    const form = useForm({ title: '', due_at: '', user_id: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, due_at: d.due_at || null, user_id: d.user_id || null }));
        form.post(`/contacts/${id}/tasks`, { preserveScroll: true, onSuccess: () => form.reset() });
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

export default function ContactShow(props: Props) {
    const { contact, messages, stats, notes, tasks, activity, stages, members, segments, fields, canManage } = props;
    const { t, locale } = useTrans();
    const [, copy] = useClipboard();
    const [editing, setEditing] = useState(false);
    const dt = (iso: string, style: 'medium' | 'short' = 'medium') => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: style, timeStyle: 'short' }).format(new Date(iso));
    const post = (url: string, data: Record<string, unknown> = {}) => router.post(url, data as Record<string, string>, { preserveScroll: true });
    const openTasks = tasks.filter((x) => !x.done).length;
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

    return (
        <>
            <Head title={contact.name || formatPhone(contact.phone)} />
            <PageBody>
                <Link href="/contacts" className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Contacts')}
                </Link>
                <div className="grid gap-6 lg:grid-cols-[340px_1fr]">
                    <aside className="grid h-fit gap-4">
                        <section className="relative overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm">
                            <div aria-hidden className="pointer-events-none absolute -top-16 -right-10 size-40 rounded-full blur-3xl" style={{ background: 'var(--tile-sky)', opacity: 0.18 }} />
                            <div className="flex items-start gap-4">
                                <span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-[color-mix(in_oklab,var(--tile-sky)_20%,transparent)] text-lg font-semibold text-[color-mix(in_oklab,var(--tile-sky)_80%,var(--foreground))]">
                                    {initials(contact.name, contact.phone)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h1 className="truncate text-xl font-semibold">{contact.name || t('Unnamed')}</h1>
                                    <button type="button" onClick={() => copy('+' + contact.phone)} className="inline-flex items-center gap-1 text-sm text-muted-foreground tabular hover:text-foreground" aria-label={t('Copy number')}>
                                        {formatPhone(contact.phone)}
                                        <Copy className="size-3" />
                                    </button>
                                    <div className="mt-2 flex flex-wrap gap-1">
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
                        </section>

                        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft backdrop-blur-sm">
                            <div className="grid gap-1.5">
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
                            <div className="flex items-center gap-2">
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
                                <div className="flex items-center gap-2">
                                    <Building2 className="size-4 text-muted-foreground" />
                                    <span className="truncate">{contact.company}</span>
                                </div>
                            )}
                            {contact.tags.length > 0 && (
                                <div className="flex flex-wrap gap-1">
                                    {contact.tags.map((tag) => (
                                        <TagPill key={tag.id} tag={tag} />
                                    ))}
                                </div>
                            )}
                            {fields.length > 0 && (
                                <dl className="grid gap-2 border-t pt-3">
                                    {fields.map((f) => {
                                        const v = contact.custom_fields[f.key];

                                        return (
                                            <div key={f.key} className="flex justify-between gap-3">
                                                <dt className="text-muted-foreground">{f.label}</dt>
                                                <dd className="truncate text-right">{v === undefined || v === null ? '—' : typeof v === 'boolean' ? (v ? t('Yes') : t('No')) : String(v)}</dd>
                                            </div>
                                        );
                                    })}
                                </dl>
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

                        <section className="grid gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft backdrop-blur-sm">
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
                    </aside>

                    <Tabs defaultValue="messages" className="min-w-0">
                        <TabsList className="w-full justify-start overflow-x-auto sm:w-fit">
                            <TabsTrigger value="messages">
                                <MessageSquare className="size-4" />
                                {t('Messages')}
                            </TabsTrigger>
                            <TabsTrigger value="notes">
                                <StickyNote className="size-4" />
                                {t('Notes')} {notes.length > 0 && <span className="text-xs text-muted-foreground tabular">{notes.length}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="tasks">
                                <CalendarClock className="size-4" />
                                {t('Tasks')} {openTasks > 0 && <span className="text-xs text-muted-foreground tabular">{openTasks}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="activity">
                                <History className="size-4" />
                                {t('Activity')}
                            </TabsTrigger>
                        </TabsList>

                        <TabsContent value="messages" className="mt-4">
                            {messages.length === 0 ? (
                                <EmptyState illustration="chat" title={t('No messages yet')} description={t('Messages with this contact from any of your numbers appear here.')} />
                            ) : (
                                <ol className="grid gap-3 rounded-2xl border bg-surface/50 p-4" aria-label={t('Message history')}>
                                    {[...messages].reverse().map((m) => (
                                        <li key={m.id} className={cn('flex', m.direction === 'out' ? 'justify-end' : 'justify-start')}>
                                            <div className={cn('max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-soft', m.direction === 'out' ? 'rounded-br-md bg-[color-mix(in_oklab,var(--primary)_16%,var(--card))]' : 'rounded-bl-md bg-card')}>
                                                <p className="break-words whitespace-pre-wrap">{m.body ?? <span className="text-muted-foreground italic">[{m.type}]</span>}</p>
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

                        <TabsContent value="notes" className="mt-4 grid gap-4">
                            <NoteComposer id={contact.id} />
                            {notes.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No notes yet.')}</p>
                            ) : (
                                <ul className="grid gap-3">
                                    {notes.map((n) => (
                                        <li key={n.id} className="group rounded-2xl border bg-card/80 p-4 shadow-soft">
                                            <p className="text-sm break-words whitespace-pre-wrap">{n.body}</p>
                                            <div className="mt-2 flex items-center justify-between text-xs text-muted-foreground">
                                                <span>
                                                    {n.user ?? t('System')} · {relativeTime(n.created_at, locale)}
                                                </span>
                                                <button
                                                    type="button"
                                                    className="opacity-60 hover:text-destructive-foreground hover:opacity-100"
                                                    aria-label={t('Delete note')}
                                                    onClick={() => confirm(t('Delete this note?')) && router.delete(`/contacts/${contact.id}/notes/${n.id}`, { preserveScroll: true })}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TabsContent>

                        <TabsContent value="tasks" className="mt-4 grid gap-4">
                            <TaskComposer id={contact.id} members={members} />
                            {tasks.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No tasks yet.')}</p>
                            ) : (
                                <ul className="grid gap-2">
                                    {tasks.map((task) => {
                                        const overdue = !task.done && task.due_at && new Date(task.due_at) < new Date(new Date().toDateString());

                                        return (
                                            <li key={task.id} className="flex items-center gap-3 rounded-xl border bg-card/80 px-3 py-2.5">
                                                <button
                                                    type="button"
                                                    role="checkbox"
                                                    aria-checked={task.done}
                                                    aria-label={task.title}
                                                    onClick={() => router.patch(`/contacts/${contact.id}/tasks/${task.id}`, {}, { preserveScroll: true })}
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
                                                <button type="button" aria-label={t('Delete task')} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => router.delete(`/contacts/${contact.id}/tasks/${task.id}`, { preserveScroll: true })}>
                                                    <Trash2 className="size-3.5" />
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </TabsContent>

                        <TabsContent value="activity" className="mt-4">
                            {activity.length === 0 ? (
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
                            )}
                        </TabsContent>
                    </Tabs>
                </div>
            </PageBody>
            <ContactFormDialog open={editing} onOpenChange={setEditing} contact={contact} lookups={props} />
        </>
    );
}

ContactShow.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }] };
