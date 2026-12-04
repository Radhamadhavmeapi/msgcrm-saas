import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { ChatAlertsPrompt } from '@/components/inbox/chat-alerts-prompt';
import type { SavedViewRow } from '@/components/crm/saved-views';
import { SavedViews } from '@/components/crm/saved-views';
import type { CrmContact, CrmLookups } from '@/components/inbox/crm-panel';
import { withContactDrawer } from '@/components/contacts/contact-drawer';
import { CrmPanel } from '@/components/inbox/crm-panel';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { AlarmClock, ArrowLeft, ArrowRightLeft, Bell, CheckCircle2, ChevronDown, Download, Hourglass, Languages, LayoutTemplate, ListChecks, Loader2, MessagesSquare, Paperclip, PanelRight, RotateCcw, Search, Send, Star, StickyNote, Tag, Timer, UserRound, WandSparkles, X, BarChart3 } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { StageDot, TagPill, initials } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import type { ChatMessage } from '@/components/inbox/message-bubble';
import { MessageBubble } from '@/components/inbox/message-bubble';
import type { InteractivePayload } from '@/components/inbox/interactive-composer';
import { InteractiveComposer } from '@/components/inbox/interactive-composer';
import { AiAssistMenu } from '@/components/ai/ai-assist-menu';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuCheckboxItem, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useFillHeight } from '@/hooks/use-fill-height';
import { DetailList } from '@/components/ui/detail-list';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { CurrentWorkspace } from '@/types';

type Label = { id: number; name: string; color: string };
type Conv = {
    id: number;
    phone: string;
    name: string | null;
    contact_id: number | null;
    number_id: number;
    number: string | null;
    status: 'open' | 'pending' | 'snoozed' | 'resolved';
    starred: boolean;
    snoozed_until: string | null;
    opened_at: string | null;
    csat: number | null;
    sla: { first_due: string | null; resolve_due: string | null; overdue: boolean } | null;
    assigned_to: { id: number; name: string } | null;
    unread: number;
    preview: string | null;
    last_direction: string | null;
    last_message_at: string | null;
    awaiting_since: string | null;
    labels: Label[];
    opted_out: boolean;
};
type Active = Conv & {
    messages: ChatMessage[];
    more: boolean;
    notes: { id: number; body: string; user: string | null; created_at: string }[];
    number_status: string | null;
    contact: CrmContact | null;
};
type Props = {
    conversations: { data: Conv[]; next_page_url: string | null };
    filters: { view?: string; status?: string; number?: string; label?: string; q?: string; assignee?: string };
    counts: Record<string, number>;
    active: Active | null;
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
    labels: Label[];
    members: { id: number; name: string }[];
    quickReplies: { id: number; shortcut: string; title: string; body: string; media: MediaItem | null }[];
    templates: { id: number; name: string; type: string }[];
    stages: Label[];
    canManage: boolean;
    savedViews: SavedViewRow[];
    statusCounts: Record<string, number>;
    overdue: number;
    me: { available: boolean };
    crmSettings: { sla: { first_response_minutes: number; resolution_hours: number }; csat: { enabled: boolean }; round_robin: { enabled: boolean } };
    aiReady: boolean;
} & Omit<CrmLookups, 'stages' | 'members'>;

function useClock(locale: string) {
    return useCallback(
        (iso: string) => {
            const d = new Date(iso);
            const today = new Date().toDateString() === d.toDateString();

            return new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', today ? { timeStyle: 'short' } : { day: 'numeric', month: 'short' }).format(d);
        },
        [locale],
    );
}

/** SLA clock: overdue (red) or time left for the first reply / resolution. */
function SlaBadge({ c, long = false }: { c: Conv; long?: boolean }) {
    const { t } = useTrans();
    if (!c.sla) return null;
    const due = c.sla.first_due ?? c.sla.resolve_due;
    if (!due) return null;
    const mins = Math.round((new Date(due).getTime() - Date.now()) / 60000);
    const what = c.sla.first_due ? t('reply') : t('resolve');
    const label = c.sla.overdue ? t('SLA overdue') : mins < 60 ? t(':what in :m min', { what, m: mins }) : t(':what in :h h', { what, h: Math.round(mins / 60) });

    return (
        <span className={cn('inline-flex shrink-0 items-center gap-0.5 rounded-full px-1.5 text-[10px] font-medium', c.sla.overdue ? 'bg-destructive/15 text-destructive-foreground' : mins < 15 ? 'bg-[color-mix(in_oklab,var(--tile-amber)_18%,transparent)]' : 'text-muted-foreground', long && 'mt-0.5 w-fit text-[11px]')} title={t('Service level target')}>
            <Timer className="size-3" />
            {label}
        </span>
    );
}

type Presence = { state: 'available' | 'unavailable' | 'composing' | 'recording' | 'paused'; last_seen: string | null; at: string };

/** "typing…" / "recording audio…" / "online" / "last seen …", when WhatsApp shares it (many people hide it). */
export function PresenceLine({ presence }: { presence: Presence | null }) {
    const { t, locale } = useTrans();
    if (!presence) return null;
    const label =
        presence.state === 'composing'
            ? t('typing…')
            : presence.state === 'recording'
              ? t('recording audio…')
              : presence.state === 'available' || presence.state === 'paused'
                ? t('online')
                : presence.last_seen
                  ? t('last seen :when', { when: new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: new Date(presence.last_seen).toDateString() === new Date().toDateString() ? undefined : 'medium', timeStyle: 'short' }).format(new Date(presence.last_seen)) })
                  : null;
    if (!label) return null;

    return (
        <span className={cn('block truncate text-xs', ['composing', 'recording'].includes(presence.state) ? 'font-medium text-brand' : 'text-muted-foreground')} data-test="chat-presence" aria-live="polite">
            {label}
        </span>
    );
}

function TransferDialog({ members, current, onClose, onSubmit }: { members: { id: number; name: string }[]; current: number | null; onClose: () => void; onSubmit: (to: number, note: string) => void }) {
    const { t } = useTrans();
    const [to, setTo] = useState(members.find((m) => m.id !== current)?.id ?? 0);
    const [note, setNote] = useState('');

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('Transfer chat')}</DialogTitle>
                    <DialogDescription>{t('They get a notification with your note.')}</DialogDescription>
                </DialogHeader>
                <Select value={String(to)} onValueChange={(v) => setTo(Number(v))}>
                    <SelectTrigger aria-label={t('Transfer to')}><SelectValue /></SelectTrigger>
                    <SelectContent>{members.filter((m) => m.id !== current).map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}</SelectContent>
                </Select>
                <Textarea rows={3} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('Note for them (optional)')} aria-label={t('Note')} />
                <DialogFooter>
                    <Button variant="gradient" disabled={!to} onClick={() => onSubmit(to, note)}>{t('Transfer')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function SnoozeDialog({ onClose, onSubmit }: { onClose: () => void; onSubmit: (at: string) => void }) {
    const { t } = useTrans();
    const [at, setAt] = useState('');

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('Snooze until')}</DialogTitle>
                    <DialogDescription>{t('The chat comes back to Open at that time, or earlier if the customer writes.')}</DialogDescription>
                </DialogHeader>
                <Input type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} aria-label={t('Date and time')} />
                <DialogFooter>
                    <Button variant="gradient" disabled={!at || new Date(at) <= new Date()} onClick={() => onSubmit(new Date(at).toISOString())}>{t('Snooze')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function InboxPage(props: Props) {
    const { conversations, filters, counts, numbers, labels, members, quickReplies, templates, stages, canManage } = props;
    const { t, locale } = useTrans();
    const page = usePage();
    const workspace = page.props.workspace as CurrentWorkspace | undefined;
    const me = (page.props.auth as { user: { id: number } }).user;
    const clock = useClock(locale);

    const [list, setList] = useState(conversations.data);
    const [active, setActive] = useState<Active | null>(props.active);
    const [messages, setMessages] = useState<ChatMessage[]>(props.active?.messages ?? []);
    const [more, setMore] = useState(props.active?.more ?? false);
    const [text, setText] = useState('');
    const [mode, setMode] = useState<'reply' | 'note'>('reply');
    const [replyTo, setReplyTo] = useState<ChatMessage | null>(null);
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const [composing, setComposing] = useState(false);
    const [composeError, setComposeError] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const [profile, setProfile] = useState(true);
    const [selecting, setSelecting] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const [transferring, setTransferring] = useState(false);
    const [snoozing, setSnoozing] = useState(false);
    const [suggesting, setSuggesting] = useState(false);
    const [translations, setTranslations] = useState<Record<number, string>>({});
    const statusLabel: Record<Conv['status'], string> = { open: t('Open'), pending: t('Pending'), snoozed: t('Snoozed'), resolved: t('Resolved') };
    const bulkAct = (action: string, value: number | string | null) =>
        router.post('/live-chat/bulk', { ids: selected, action, value }, { preserveScroll: true, onSuccess: () => { setSelected([]); setSelecting(false); } });
    const snoozeOptions = () => {
        const at = (d: Date) => d.toISOString();
        const inHours = (h: number) => new Date(Date.now() + h * 3600_000);
        const tomorrow = new Date(); tomorrow.setDate(tomorrow.getDate() + 1); tomorrow.setHours(9, 0, 0, 0);
        const monday = new Date(); monday.setDate(monday.getDate() + ((8 - monday.getDay()) % 7 || 7)); monday.setHours(9, 0, 0, 0);

        return [{ label: t('1 hour'), at: at(inHours(1)) }, { label: t('3 hours'), at: at(inHours(3)) }, { label: t('Tomorrow 9:00'), at: at(tomorrow) }, { label: t('Next Monday 9:00'), at: at(monday) }];
    };
    const suggest = async () => {
        if (!active) return;
        setSuggesting(true);
        const r = await postJson<{ text: string }>(`/live-chat/${active.id}/ai-suggest`);
        setSuggesting(false);
        r.ok ? setText(r.data.text) : setError(firstError(r.data, t('AI could not answer right now.')));
    };
    const translate = async (messageId: number) => {
        if (!active) return;
        const r = await postJson<{ text: string }>(`/live-chat/${active.id}/translate`, { message_id: messageId });
        r.ok ? setTranslations((x) => ({ ...x, [messageId]: r.data.text })) : setError(firstError(r.data, t('AI could not answer right now.')));
    };
    const [q, setQ] = useState(filters.q ?? '');
    const stream = useRef<HTMLDivElement>(null);
    const fill = useFillHeight<HTMLDivElement>();
    const lastTyping = useRef(0);
    const idleTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const [presence, setPresence] = useState<Presence | null>(null);
    const activeId = active?.id;

    useEffect(() => setList(conversations.data), [conversations.data]);
    useEffect(() => {
        setActive(props.active);
        setMessages(props.active?.messages ?? []);
        setMore(props.active?.more ?? false);
        setReplyTo(null);
        setError(null);
        setPresence(null);

        if (props.active) {
            // Clears unread, sends blue ticks (if on) and asks WhatsApp for their online / typing status.
            const id = props.active.id;
            postJson<{ presence: Presence | null }>(`/live-chat/${id}/read`).then((r) => r.ok && r.data.presence && setPresence(r.data.presence));
            if (props.active.unread > 0) setList((l) => l.map((c) => (c.id === id ? { ...c, unread: 0 } : c)));
        }
    }, [props.active]);
    useEcho<{ conversation_id: number } & Presence>(`workspace.${workspace?.id ?? 0}`, '.inbox.presence', (e) => e.conversation_id === activeId && setPresence(e), [workspace?.id, activeId]);
    // "typing…" only lasts while WhatsApp keeps repeating it: drop it if nothing came for 25 s.
    useEffect(() => {
        if (!presence || !['composing', 'recording'].includes(presence.state)) return;
        const id = setTimeout(() => setPresence((p) => (p ? { ...p, state: 'available' } : p)), 25000);

        return () => clearTimeout(id);
    }, [presence]);
    useEffect(() => {
        stream.current?.scrollTo({ top: stream.current.scrollHeight });
    }, [messages.length, activeId]);

    const visit = (next: Record<string, string | number | null | undefined>, only?: string[]) => {
        const query = Object.fromEntries(Object.entries({ ...filters, c: activeId, ...next }).filter(([, v]) => v !== null && v !== undefined && v !== ''));
        router.get('/live-chat', query as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true, ...(only ? { only } : {}) });
    };

    useEffect(() => {
        if (q === (filters.q ?? '')) {
            return;
        }

        const id = setTimeout(() => visit({ q, c: null }, ['conversations', 'filters']), 300);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    useEcho<{ conversation: Conv; message: ChatMessage | null }>(
        `workspace.${workspace?.id ?? 0}`,
        '.inbox.updated',
        (e) => {
            const c = e.conversation;
            const mine = activeId === c.id;
            setList((l) => {
                const rest = l.filter((x) => x.id !== c.id);
                const fits = c.status === (filters.status === 'resolved' ? 'resolved' : 'open');

                return fits ? [{ ...c, unread: mine ? 0 : c.unread }, ...rest].sort((a, b) => (b.last_message_at ?? '').localeCompare(a.last_message_at ?? '')) : rest;
            });

            if (mine) {
                setActive((a) => (a ? { ...a, ...c, unread: 0 } : a));

                if (e.message) {
                    setMessages((ms) => (ms.some((m) => m.id === e.message!.id) ? ms.map((m) => (m.id === e.message!.id ? e.message! : m)) : [...ms, e.message!]));

                    if (e.message.direction === 'in' && !document.hidden) {
                        postJson(`/live-chat/${c.id}/read`);
                    }
                }
            }
        },
        [workspace?.id, activeId, filters.status],
    );

    const open = (id: number) => visit({ c: id }, ['active', 'counts']);
    const patch = (data: Record<string, unknown>) => activeId && router.patch(`/live-chat/${activeId}`, data as Record<string, string>, { preserveScroll: true, preserveState: true, only: ['active', 'conversations', 'counts'] });

    const slash = text.startsWith('/') ? text.slice(1).toLowerCase() : null;
    const matches = slash !== null ? quickReplies.filter((r) => r.shortcut.includes(slash) || r.title.toLowerCase().includes(slash)).slice(0, 6) : [];

    const send = async (template?: number) => {
        if (!active || sending) {
            return;
        }

        setError(null);

        if (mode === 'note') {
            if (!text.trim()) {
                return;
            }

            router.post(`/live-chat/${active.id}/notes`, { body: text }, { preserveScroll: true, preserveState: true, only: ['active'], onSuccess: () => setText('') });

            return;
        }

        if (!template && !text.trim() && !media) {
            return;
        }

        setSending(true);
        const res = await postJson<{ message: ChatMessage }>(`/live-chat/${active.id}/messages`, { text: template ? null : text, media_id: template ? null : media?.id, template_id: template ?? null, reply_to: replyTo?.id ?? null });
        setSending(false);

        if (!res.ok) {
            setError(firstError(res.data, t('Could not send the message.')));

            return;
        }

        setMessages((ms) => (ms.some((m) => m.id === res.data.message.id) ? ms : [...ms, res.data.message]));
        if (idleTimer.current) clearTimeout(idleTimer.current);
        lastTyping.current = 0;
        setText('');
        setMedia(null);
        setReplyTo(null);
    };

    const sendInteractive = async (interactive: InteractivePayload) => {
        if (!active) return false;
        setComposeError(null);
        const res = await postJson<{ message: ChatMessage }>(`/live-chat/${active.id}/messages`, { interactive, reply_to: replyTo?.id ?? null });
        if (!res.ok) {
            setComposeError(firstError(res.data, t('Could not send the message.')));

            return false;
        }
        setMessages((ms) => (ms.some((m) => m.id === res.data.message.id) ? ms : [...ms, res.data.message]));
        setReplyTo(null);

        return true;
    };

    const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (matches.length && (e.key === 'Tab' || e.key === 'Enter')) {
            e.preventDefault();
            setText(matches[0].body);

            if (matches[0].media) {
                setMedia(matches[0].media);
            }

            return;
        }

        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            send();
        }
    };

    // The customer sees "typing…": one update at most every 4 s, "paused" after 6 s without a keystroke.
    const onType = (v: string) => {
        setText(v);

        if (mode !== 'reply' || !activeId || !v.trim()) return;
        if (Date.now() - lastTyping.current > 4000) {
            lastTyping.current = Date.now();
            postJson(`/live-chat/${activeId}/typing`, { state: 'composing' });
        }
        if (idleTimer.current) clearTimeout(idleTimer.current);
        const id = activeId;
        idleTimer.current = setTimeout(() => {
            lastTyping.current = 0;
            postJson(`/live-chat/${id}/typing`, { state: 'paused' });
        }, 6000);
    };
    useEffect(() => () => void (idleTimer.current && clearTimeout(idleTimer.current)), [activeId]);

    const loadOlder = async () => {
        if (!activeId || !messages.length) {
            return;
        }

        const res = await fetch(`/live-chat/${activeId}/messages?before=${messages[0].id}`, { headers: { Accept: 'application/json' } }).then((r) => r.json());
        setMessages((ms) => [...res.data, ...ms]);
        setMore(res.more);
    };

    const byId = useMemo(() => new Map(messages.map((m) => [m.id, m])), [messages]);
    const stream_ = useMemo(() => {
        const notes = (active?.notes ?? []).map((n) => ({ kind: 'note' as const, at: n.created_at, n }));
        const msgs = messages.map((m) => ({ kind: 'msg' as const, at: m.created_at, m }));

        return [...msgs, ...notes].sort((a, b) => a.at.localeCompare(b.at));
    }, [messages, active?.notes]);

    const views = [
        { id: 'all', label: t('All'), count: counts.open },
        { id: 'mine', label: t('Mine'), count: counts.mine },
        { id: 'unassigned', label: t('Unassigned'), count: counts.unassigned },
        { id: 'unread', label: t('Unread'), count: counts.unread },
        { id: 'starred', label: t('Starred'), count: 0 },
        { id: 'overdue', label: t('Overdue'), count: props.overdue },
    ];

    return (
        <>
            <Head title={t('Live Chat')} />
            <div ref={fill.ref} style={fill.style} className="flex h-[calc(100svh-4rem)] min-h-0 overflow-hidden border-t">
                {/* Conversation list */}
                <aside className={cn('flex w-full min-w-0 shrink-0 flex-col border-r bg-card/40 md:w-80', active && 'hidden md:flex')} aria-label={t('Conversations')} data-test="inbox-list">
                    {/* minmax(0,1fr): the header may never grow wider than the 320 px pane (it used to spill under the chat pane at 1280–1440 px). */}
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-2 border-b p-3" data-test="inbox-list-header">
                        <div className="flex items-center justify-between gap-2">
                            <h1 className="flex items-center gap-2 text-lg font-semibold">
                                <MessagesSquare className="size-5 text-brand" />
                                {t('Live Chat')}
                            </h1>
                            <div className="flex">
                                <Button variant="ghost" size="icon" className="size-8" asChild aria-label={t('Notification settings')} title={t('Notification settings')}>
                                    <Link href="/settings/notifications">
                                        <Bell className="size-4" />
                                    </Link>
                                </Button>
                                <Button variant="ghost" size="icon" className="size-8" asChild aria-label={t('Team performance')}>
                                    <Link href="/live-chat/stats">
                                        <BarChart3 className="size-4" />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                        <ChatAlertsPrompt />
                        <div className="flex items-center gap-2 text-xs">
                            <label className="flex items-center gap-1.5" title={props.crmSettings.round_robin.enabled ? t('Round robin only assigns chats to available agents') : undefined}>
                                <Switch checked={props.me.available} onCheckedChange={(v) => router.patch('/live-chat/availability', { available: v }, { preserveScroll: true, preserveState: true, only: ['me'] })} aria-label={t('Available for new chats')} />
                                <span className={props.me.available ? 'text-brand' : 'text-muted-foreground'}>{props.me.available ? t('Available') : t('Away')}</span>
                            </label>
                            <Button variant={selecting ? 'secondary' : 'ghost'} size="sm" className="ml-auto h-7 px-2 text-xs" onClick={() => { setSelecting((v) => !v); setSelected([]); }} data-test="inbox-select">
                                {selecting ? t('Done') : t('Select')}
                            </Button>
                            <SavedViews page="inbox" views={props.savedViews} filters={filters} onApply={(v) => router.get('/live-chat', v as Record<string, string>)} />
                        </div>
                        {selecting && selected.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1 rounded-lg border bg-card p-1.5 text-xs">
                                <span className="px-1 font-medium">{t(':n selected', { n: selected.length })}</span>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild><Button size="sm" variant="outline" className="h-7 text-xs">{t('Assign')}</Button></DropdownMenuTrigger>
                                    <DropdownMenuContent>
                                        {members.map((m) => <DropdownMenuItem key={m.id} onSelect={() => bulkAct('assign', m.id)}>{m.name}</DropdownMenuItem>)}
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem onSelect={() => bulkAct('assign', null)}>{t('Unassign')}</DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <Button size="sm" variant="outline" className="h-7 text-xs" onClick={() => bulkAct('status', 'resolved')}>{t('Resolve')}</Button>
                                {labels.length > 0 && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild><Button size="sm" variant="outline" className="h-7 text-xs">{t('Label')}</Button></DropdownMenuTrigger>
                                        <DropdownMenuContent>{labels.map((l) => <DropdownMenuItem key={l.id} onSelect={() => bulkAct('label', l.id)}><TagPill tag={l} /></DropdownMenuItem>)}</DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                                <Button size="sm" variant="ghost" className="h-7 text-xs" onClick={() => bulkAct('star', null)}><Star className="size-3" /></Button>
                            </div>
                        )}
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search name or number')} className="h-9 pl-8" aria-label={t('Search conversations')} />
                        </div>
                        <div role="tablist" className="flex flex-wrap gap-1">
                            {views.map((v) => (
                                <button
                                    key={v.id}
                                    role="tab"
                                    aria-selected={(filters.view ?? 'all') === v.id}
                                    onClick={() => visit({ view: v.id === 'all' ? null : v.id, c: null }, ['conversations', 'filters', 'counts'])}
                                    className="nav-item inline-flex h-7 shrink-0 items-center gap-1 rounded-full px-2.5 text-xs text-muted-foreground"
                                >
                                    {v.label}
                                    {v.count > 0 && <span className="tabular">{v.count}</span>}
                                </button>
                            ))}
                        </div>
                        <div className="grid grid-cols-2 gap-1.5" data-test="inbox-filters">
                            <Select value={filters.status ?? 'open'} onValueChange={(v) => visit({ status: v === 'open' ? null : v, c: null }, ['conversations', 'filters'])}>
                                <SelectTrigger className="h-8 w-full min-w-0 text-xs" aria-label={t('Status')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {(['open', 'pending', 'snoozed', 'resolved'] as const).map((st) => (
                                        <SelectItem key={st} value={st}>
                                            {statusLabel[st]} {props.statusCounts[st] ? `(${props.statusCounts[st]})` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select value={filters.assignee ?? 'all'} onValueChange={(v) => visit({ assignee: v === 'all' ? null : v, c: null }, ['conversations', 'filters'])}>
                                <SelectTrigger className="h-8 w-full min-w-0 text-xs" aria-label={t('Assignee')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('Anyone')}</SelectItem>
                                    <SelectItem value="none">{t('Unassigned')}</SelectItem>
                                    {members.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            {numbers.length > 1 && (
                                <Select value={filters.number ?? 'all'} onValueChange={(v) => visit({ number: v === 'all' ? null : v, c: null }, ['conversations', 'filters'])}>
                                    <SelectTrigger className="h-8 w-full min-w-0 text-xs" aria-label={t('Number')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All numbers')}</SelectItem>
                                        {numbers.map((n) => (
                                            <SelectItem key={n.id} value={String(n.id)}>
                                                {n.name || (n.phone ? formatPhone(n.phone) : '#' + n.id)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            {labels.length > 0 && (
                                <Select value={filters.label ?? 'all'} onValueChange={(v) => visit({ label: v === 'all' ? null : v, c: null }, ['conversations', 'filters'])}>
                                    <SelectTrigger className="h-8 w-full min-w-0 text-xs" aria-label={t('Label')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All labels')}</SelectItem>
                                        {labels.map((l) => (
                                            <SelectItem key={l.id} value={String(l.id)}>
                                                {l.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </div>
                    </div>
                    <ul className="flex-1 overflow-y-auto" role="listbox" aria-label={t('Conversations')}>
                        {list.length === 0 && <li className="p-6 text-center text-sm text-muted-foreground">{t('No conversations here. New WhatsApp messages appear instantly.')}</li>}
                        {list.map((c) => (
                            <li key={c.id} role="option" aria-selected={c.id === activeId} className="relative">
                                {selecting && (
                                    <Checkbox className="absolute top-4 left-2 z-10 bg-background" checked={selected.includes(c.id)} onCheckedChange={(on) => setSelected((x) => (on ? [...x, c.id] : x.filter((y) => y !== c.id)))} aria-label={t('Select :name', { name: c.name || c.phone })} />
                                )}
                                <button type="button" onClick={() => (selecting ? setSelected((x) => (x.includes(c.id) ? x.filter((y) => y !== c.id) : [...x, c.id])) : open(c.id))} className={cn('flex w-full gap-3 border-b px-3 py-3 text-left transition-colors hover:bg-accent/60', selecting && 'pl-8', c.id === activeId && 'bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]', c.sla?.overdue && 'border-l-2 border-l-destructive')}>
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--tile-emerald)_18%,transparent)] text-xs font-semibold">{initials(c.name, c.phone)}</span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-baseline justify-between gap-2">
                                            <span className={cn('flex min-w-0 items-center gap-1 truncate text-sm', c.unread > 0 ? 'font-semibold' : 'font-medium')}>
                                                {c.starred && <Star className="size-3 shrink-0 fill-[var(--tile-amber)] text-[var(--tile-amber)]" aria-label={t('Starred')} />}
                                                <span className="truncate">{c.name || formatPhone(c.phone)}</span>
                                            </span>
                                            <span className={cn('shrink-0 text-[11px]', c.unread > 0 ? 'text-brand' : 'text-muted-foreground')}>{c.last_message_at ? clock(c.last_message_at) : ''}</span>
                                        </span>
                                        <span className="flex items-center justify-between gap-2">
                                            <span className="truncate text-xs text-muted-foreground">
                                                {c.last_direction === 'out' && '✓ '}
                                                {c.preview}
                                            </span>
                                            {c.unread > 0 && <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-gradient px-1.5 text-[11px] font-semibold text-primary-foreground">{c.unread}</span>}
                                        </span>
                                        {(c.labels.length > 0 || c.assigned_to || c.sla || c.status === 'snoozed') && (
                                            <span className="mt-1 flex items-center gap-1">
                                                <SlaBadge c={c} />
                                                {c.status === 'snoozed' && c.snoozed_until && <span className="inline-flex items-center gap-0.5 text-[10px] text-muted-foreground"><AlarmClock className="size-3" />{clock(c.snoozed_until)}</span>}
                                                {c.labels.slice(0, 2).map((l) => (
                                                    <TagPill key={l.id} tag={l} className="h-4 px-1.5 text-[10px]" />
                                                ))}
                                                {c.assigned_to && <span className="ml-auto truncate text-[10px] text-muted-foreground">{c.assigned_to.id === me.id ? t('You') : c.assigned_to.name}</span>}
                                            </span>
                                        )}
                                    </span>
                                </button>
                            </li>
                        ))}
                        {conversations.next_page_url && (
                            <li className="p-3 text-center">
                                <Button variant="ghost" size="sm" onClick={() => router.get(conversations.next_page_url!, {}, { preserveState: true, preserveScroll: true, only: ['conversations'] })}>
                                    {t('Load more')}
                                </Button>
                            </li>
                        )}
                    </ul>
                </aside>

                {/* Chat */}
                {active ? (
                    <section className="flex min-w-0 flex-1 flex-col bg-[color-mix(in_oklab,var(--surface-2)_70%,transparent)]" aria-label={t('Chat')}>
                        <header className="flex flex-wrap items-center gap-2 border-b bg-card/80 px-3 py-2.5 backdrop-blur">
                            <Button variant="ghost" size="icon" className="size-8 md:hidden" onClick={() => visit({ c: null }, ['active'])} aria-label={t('Back')}>
                                <ArrowLeft className="size-4" />
                            </Button>
                            <span className="min-w-40 flex-1">
                                <span className="block truncate font-semibold">{active.name || formatPhone(active.phone)}</span>
                                <PresenceLine presence={presence} />
                                <span className="block truncate text-xs text-muted-foreground">
                                    {formatPhone(active.phone)} · {t('via :number', { number: active.number ?? '' })}
                                    {active.number_status !== 'connected' && <span className="text-destructive-foreground"> · {t('number not connected')}</span>}
                                    {active.status !== 'open' && <span> · {statusLabel[active.status]}{active.status === 'snoozed' && active.snoozed_until ? ` ${clock(active.snoozed_until)}` : ''}</span>}
                                    {active.csat && <span> · {t('Rated :n/5', { n: active.csat })}</span>}
                                </span>
                                <SlaBadge c={active} long />
                            </span>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="sm" className="hidden sm:inline-flex" title={t('Assign')}>
                                        <UserRound className="size-3.5" />
                                        <span className="hidden max-w-24 truncate 2xl:inline">{active.assigned_to ? (active.assigned_to.id === me.id ? t('You') : active.assigned_to.name) : t('Assign')}</span>
                                        <ChevronDown className="size-3" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem onSelect={() => patch({ assigned_to: me.id })}>{t('Assign to me')}</DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    {members.map((m) => (
                                        <DropdownMenuItem key={m.id} onSelect={() => patch({ assigned_to: m.id })}>
                                            {m.name}
                                        </DropdownMenuItem>
                                    ))}
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem onSelect={() => patch({ assigned_to: null })}>{t('Unassign')}</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" className="size-8" aria-label={t('Labels')}>
                                        <Tag className="size-3.5" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Labels')}</DropdownMenuLabel>
                                    {labels.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{canManage ? t('Create labels under Team & settings.') : t('No labels yet.')}</p>}
                                    {labels.map((l) => {
                                        const on = active.labels.some((x) => x.id === l.id);

                                        return (
                                            <DropdownMenuCheckboxItem key={l.id} checked={on} onSelect={(e) => e.preventDefault()} onCheckedChange={() => patch({ labels: on ? active.labels.filter((x) => x.id !== l.id).map((x) => x.id) : [...active.labels.map((x) => x.id), l.id] })}>
                                                <TagPill tag={l} />
                                            </DropdownMenuCheckboxItem>
                                        );
                                    })}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Download transcript')} title={t('Download transcript')} data-test="transcript-menu">
                                        <Download className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Download transcript')}</DropdownMenuLabel>
                                    <DropdownMenuItem asChild><a href={`/live-chat/${active.id}/transcript?format=pdf`}>PDF</a></DropdownMenuItem>
                                    <DropdownMenuItem asChild><a href={`/live-chat/${active.id}/transcript?format=txt`}>{t('Text (TXT)')}</a></DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button variant="ghost" size="icon" className="size-8" onClick={() => patch({ starred: !active.starred })} aria-label={active.starred ? t('Unstar') : t('Star')} aria-pressed={active.starred}>
                                <Star className={cn('size-4', active.starred && 'fill-[var(--tile-amber)] text-[var(--tile-amber)]')} />
                            </Button>
                            <Button variant="outline" size="sm" className="hidden md:inline-flex" onClick={() => setTransferring(true)} title={t('Transfer')}>
                                <ArrowRightLeft className="size-3.5" />
                                <span className="hidden 2xl:inline">{t('Transfer')}</span>
                            </Button>
                            {active.status !== 'resolved' ? (
                                <div className="flex">
                                    <Button size="sm" variant="gradient" className="rounded-r-none" onClick={() => patch({ status: 'resolved' })}>
                                        <CheckCircle2 className="size-3.5" />
                                        <span className="hidden sm:inline">{t('Resolve')}</span>
                                    </Button>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button size="sm" variant="gradient" className="rounded-l-none border-l border-white/20 px-1.5" aria-label={t('More statuses')}>
                                                <ChevronDown className="size-3.5" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            {active.status !== 'open' && <DropdownMenuItem onSelect={() => patch({ status: 'open' })}>{t('Mark open')}</DropdownMenuItem>}
                                            {active.status !== 'pending' && <DropdownMenuItem onSelect={() => patch({ status: 'pending' })}><Hourglass className="mr-2 size-4" />{t('Pending (waiting on customer)')}</DropdownMenuItem>}
                                            <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Snooze until')}</DropdownMenuLabel>
                                            {snoozeOptions().map((o) => (
                                                <DropdownMenuItem key={o.label} onSelect={() => patch({ status: 'snoozed', snoozed_until: o.at })}>
                                                    <AlarmClock className="mr-2 size-4" />
                                                    {o.label}
                                                </DropdownMenuItem>
                                            ))}
                                            <DropdownMenuItem onSelect={() => setSnoozing(true)}>{t('Pick date & time…')}</DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            ) : (
                                <Button size="sm" variant="outline" onClick={() => patch({ status: 'open' })}>
                                    <RotateCcw className="size-3.5" />
                                    <span className="hidden sm:inline">{t('Reopen')}</span>
                                </Button>
                            )}
                            <Button variant="ghost" size="icon" className="hidden size-8 lg:inline-flex" onClick={() => setProfile((p) => !p)} aria-label={t('Contact details')} aria-pressed={profile}>
                                <PanelRight className="size-4" />
                            </Button>
                        </header>

                        <div ref={stream} className="flex-1 overflow-y-auto bg-[radial-gradient(color-mix(in_oklab,var(--foreground)_6%,transparent)_1px,transparent_1px)] [background-size:16px_16px] px-3 py-4 sm:px-6" aria-live="polite">
                            {more && (
                                <div className="mb-3 text-center">
                                    <Button variant="outline" size="sm" onClick={loadOlder}>
                                        {t('Load earlier messages')}
                                    </Button>
                                </div>
                            )}
                            <div className="mx-auto grid max-w-3xl gap-2">
                                {stream_.length === 0 && <p className="py-10 text-center text-sm text-muted-foreground">{t('No messages yet. Say hello!')}</p>}
                                {stream_.map((item, i) => {
                                    const day = new Date(item.at).toDateString();
                                    const showDay = i === 0 || new Date(stream_[i - 1].at).toDateString() !== day;

                                    return (
                                        <div key={item.kind + (item.kind === 'msg' ? item.m.id : item.n.id)} className="grid gap-2">
                                            {showDay && (
                                                <div className="my-1 text-center">
                                                    <span className="rounded-full bg-card px-3 py-1 text-[11px] text-muted-foreground shadow-sm">{new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(item.at))}</span>
                                                </div>
                                            )}
                                            {item.kind === 'msg' ? (
                                                <div className="grid gap-0.5">
                                                    <MessageBubble m={item.m} quoted={item.m.reply_to ? byId.get(item.m.reply_to) : null} onReply={setReplyTo} time={new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { timeStyle: 'short' }).format(new Date(item.m.created_at))} />
                                                    {item.m.direction === 'in' && item.m.body && props.aiReady && (
                                                        translations[item.m.id] ? (
                                                            <p className="max-w-[80%] rounded-lg bg-[color-mix(in_oklab,var(--ai-from)_10%,var(--card))] px-2.5 py-1.5 text-xs"><Languages className="mr-1 inline size-3 text-ai" />{translations[item.m.id]}</p>
                                                        ) : (
                                                            <button type="button" className="w-fit px-1 text-[11px] text-muted-foreground hover:text-ai" onClick={() => translate(item.m.id)}>{t('Translate')}</button>
                                                        )
                                                    )}
                                                </div>
                                            ) : (
                                                <div className="mx-auto max-w-[85%] rounded-xl border border-[color-mix(in_oklab,var(--tile-amber)_40%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_12%,var(--card))] px-3 py-2 text-sm">
                                                    <p className="mb-0.5 flex items-center gap-1 text-[11px] font-medium text-[color-mix(in_oklab,var(--tile-amber)_80%,var(--foreground))]">
                                                        <StickyNote className="size-3" />
                                                        {t('Internal note')} · {item.n.user}
                                                    </p>
                                                    <p className="whitespace-pre-wrap">{item.n.body}</p>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <footer className="border-t bg-card/90 p-3 backdrop-blur">
                            {active.opted_out && mode === 'reply' && <p className="mb-2 rounded-lg bg-destructive/10 px-3 py-2 text-xs text-destructive-foreground">{t('This contact opted out. Replies are blocked until they are opted back in.')}</p>}
                            {replyTo && (
                                <div className="mb-2 flex items-start gap-2 rounded-lg border-l-4 border-[#06cf9c] bg-muted/60 px-3 py-2 text-xs">
                                    <span className="min-w-0 flex-1">
                                        <span className="font-medium">{t('Replying to')}</span>
                                        <span className="line-clamp-1 text-muted-foreground">{replyTo.body ?? `[${replyTo.type}]`}</span>
                                    </span>
                                    <button type="button" onClick={() => setReplyTo(null)} aria-label={t('Cancel reply')}>
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            )}
                            {media && (
                                <div className="mb-2 inline-flex items-center gap-2 rounded-lg border px-2 py-1 text-xs">
                                    <Paperclip className="size-3" />
                                    {media.name}
                                    <button type="button" onClick={() => setMedia(null)} aria-label={t('Remove attachment')}>
                                        <X className="size-3" />
                                    </button>
                                </div>
                            )}
                            {matches.length > 0 && (
                                <ul className="mb-2 overflow-hidden rounded-xl border bg-popover text-sm shadow-lg" role="listbox" aria-label={t('Quick replies')}>
                                    {matches.map((r, i) => (
                                        <li key={r.id}>
                                            <button
                                                type="button"
                                                className={cn('flex w-full gap-2 px-3 py-2 text-left hover:bg-accent', i === 0 && 'bg-accent/60')}
                                                onClick={() => {
                                                    setText(r.body);
                                                    r.media && setMedia(r.media);
                                                }}
                                            >
                                                <code className="text-xs text-brand">/{r.shortcut}</code>
                                                <span className="truncate text-muted-foreground">{r.body}</span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className={cn('flex items-end gap-1.5 rounded-2xl border bg-background p-1.5', mode === 'note' && 'border-[color-mix(in_oklab,var(--tile-amber)_55%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_8%,var(--background))]')}>
                                <div className="flex shrink-0 flex-col items-center">
                                    <div role="tablist" className="mb-1 flex overflow-hidden rounded-lg border text-[11px]">
                                        <button type="button" role="tab" aria-selected={mode === 'reply'} onClick={() => setMode('reply')} className="nav-item px-2 py-0.5">
                                            {t('Reply')}
                                        </button>
                                        <button type="button" role="tab" aria-selected={mode === 'note'} onClick={() => setMode('note')} data-tone="ai" className="nav-item px-2 py-0.5">
                                            {t('Note')}
                                        </button>
                                    </div>
                                    <div className="flex">
                                        <EmojiPicker onPick={(e) => setText((x) => x + e)} />
                                        {mode === 'reply' && <AiAssistMenu text={text} onResult={setText} onError={setError} />}
                                        {mode === 'reply' && props.aiReady && (
                                            <Button type="button" variant="ghost" size="icon" className="size-8 text-ai" onClick={suggest} disabled={suggesting} aria-label={t('Suggest a reply (AI)')} title={t('Suggest a reply (AI)')}>
                                                {suggesting ? <Loader2 className="size-4 animate-spin" /> : <WandSparkles className="size-4" />}
                                            </Button>
                                        )}
                                        {mode === 'reply' && (
                                            <>
                                                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => setPicking(true)} aria-label={t('Attach')}>
                                                    <Paperclip className="size-4" />
                                                </Button>
                                                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => setComposing(true)} aria-label={t('Interactive message')} title={t('Interactive message (buttons, list, link) — experimental on QR-connected numbers')} data-test="composer-interactive">
                                                    <ListChecks className="size-4" />
                                                </Button>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Send a template')}>
                                                            <LayoutTemplate className="size-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="start" className="max-h-72 overflow-y-auto">
                                                        <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Send a template')}</DropdownMenuLabel>
                                                        {templates.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{t('No templates yet.')}</p>}
                                                        {templates.map((tp) => (
                                                            <DropdownMenuItem key={tp.id} onSelect={() => confirm(t('Send ":name" now?', { name: tp.name })) && send(tp.id)}>
                                                                {tp.name}
                                                            </DropdownMenuItem>
                                                        ))}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </>
                                        )}
                                    </div>
                                </div>
                                <Textarea
                                    value={text}
                                    onChange={(e) => onType(e.target.value)}
                                    onKeyDown={onKey}
                                    rows={2}
                                    placeholder={mode === 'note' ? t('Internal note — @name mentions a teammate') : t('Type a message — / for quick replies')}
                                    className="max-h-40 min-h-[52px] flex-1 resize-none border-0 bg-transparent shadow-none focus-visible:ring-0"
                                    aria-label={mode === 'note' ? t('Internal note') : t('Message')}
                                />
                                <Button type="button" variant={mode === 'note' ? 'outline' : 'gradient'} size="icon" className="size-10 shrink-0 rounded-xl" onClick={() => send()} disabled={sending} aria-label={mode === 'note' ? t('Add note') : t('Send')}>
                                    {mode === 'note' ? <StickyNote className="size-4" /> : <Send className="size-4" />}
                                </Button>
                            </div>
                            {error && <p className="mt-1.5 text-xs text-destructive-foreground">{error}</p>}
                        </footer>
                    </section>
                ) : (
                    <section className="hidden flex-1 items-center justify-center md:flex">
                        <EmptyState illustration="chat" title={t('Pick a conversation')} description={t('Messages to all your numbers arrive here in real time.')} className="border-0 bg-transparent" />
                    </section>
                )}

                {/* Contact pane */}
                {active && profile && (
                    <aside className="hidden w-80 shrink-0 flex-col gap-4 overflow-y-auto border-l bg-card/40 p-4 lg:flex" aria-label={t('Contact details')}>
                        {active.contact?.opted_out && <Badge variant="destructive" className="w-fit">{t('Opted out')}</Badge>}
                        {active.contact ? (
                            <CrmPanel contact={active.contact} lookups={{ stages, members, tags: props.tags, fields: props.fields, companies: props.companies, pipeline: props.pipeline }} />
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Not saved as a contact (plan limit or deleted).')}</p>
                        )}
                        {active.awaiting_since && (
                            <p className="rounded-lg bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] px-3 py-2 text-xs">{t('Waiting for a reply since :when', { when: relativeTime(active.awaiting_since, locale) ?? '' })}</p>
                        )}
                    </aside>
                )}
            </div>
            <InteractiveComposer open={composing} onOpenChange={setComposing} onSend={sendInteractive} error={composeError} />
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image', 'video', 'audio', 'document']} onPick={setMedia} />
            {transferring && active && <TransferDialog members={members} current={active.assigned_to?.id ?? null} onClose={() => setTransferring(false)} onSubmit={(to, note) => { patch({ assigned_to: to, note }); setTransferring(false); }} />}
            {snoozing && active && <SnoozeDialog onClose={() => setSnoozing(false)} onSubmit={(at) => { patch({ status: 'snoozed', snoozed_until: at }); setSnoozing(false); }} />}
        </>
    );
}

InboxPage.layout = { breadcrumbs: [{ title: 'Live Chat', href: '/live-chat' }] };

export default withContactDrawer(InboxPage);
