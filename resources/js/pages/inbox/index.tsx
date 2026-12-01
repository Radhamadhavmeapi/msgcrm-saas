import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { ArrowLeft, Bell, BellOff, CheckCircle2, ChevronDown, LayoutTemplate, MessagesSquare, Paperclip, PanelRight, RotateCcw, Search, Send, StickyNote, Tag, UserRound, X, BarChart3 } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { StageDot, TagPill, initials } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import type { ChatMessage } from '@/components/inbox/message-bubble';
import { MessageBubble } from '@/components/inbox/message-bubble';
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
    status: 'open' | 'resolved';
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
    contact: { id: number; name: string | null; phone: string; email: string | null; company: string | null; tags: Label[]; stage: Label | null; opted_out: boolean; created_at: string | null; conversations: number } | null;
};
type Props = {
    conversations: { data: Conv[]; next_page_url: string | null };
    filters: { view?: string; status?: string; number?: string; label?: string; q?: string };
    counts: Record<string, number>;
    active: Active | null;
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
    labels: Label[];
    members: { id: number; name: string }[];
    quickReplies: { id: number; shortcut: string; title: string; body: string; media: MediaItem | null }[];
    templates: { id: number; name: string; type: string }[];
    stages: Label[];
    canManage: boolean;
};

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

export default function InboxPage(props: Props) {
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
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const [profile, setProfile] = useState(true);
    const [q, setQ] = useState(filters.q ?? '');
    const [notify, setNotify] = useState(typeof Notification !== 'undefined' && Notification.permission === 'granted');
    const stream = useRef<HTMLDivElement>(null);
    const fill = useFillHeight<HTMLDivElement>();
    const lastTyping = useRef(0);
    const activeId = active?.id;

    useEffect(() => setList(conversations.data), [conversations.data]);
    useEffect(() => {
        setActive(props.active);
        setMessages(props.active?.messages ?? []);
        setMore(props.active?.more ?? false);
        setReplyTo(null);
        setError(null);

        if (props.active && props.active.unread > 0) {
            postJson(`/live-chat/${props.active.id}/read`);
            setList((l) => l.map((c) => (c.id === props.active!.id ? { ...c, unread: 0 } : c)));
        }
    }, [props.active]);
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

            if (e.message?.direction === 'in' && notify && (document.hidden || !mine)) {
                try {
                    new Notification(c.name || formatPhone(c.phone), { body: e.message.body ?? t('New message'), tag: `conv-${c.id}` }).onclick = () => {
                        window.focus();
                        visit({ c: c.id }, ['active', 'counts']);
                    };
                } catch {
                    /* notifications unsupported */
                }
            }
        },
        [workspace?.id, activeId, notify, filters.status],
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
        setText('');
        setMedia(null);
        setReplyTo(null);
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

    const onType = (v: string) => {
        setText(v);

        if (mode === 'reply' && activeId && Date.now() - lastTyping.current > 8000 && v.trim()) {
            lastTyping.current = Date.now();
            postJson(`/live-chat/${activeId}/typing`);
        }
    };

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
    ];

    return (
        <>
            <Head title={t('Live Chat')} />
            <div ref={fill.ref} style={fill.style} className="flex h-[calc(100svh-4rem)] min-h-0 overflow-hidden border-t">
                {/* Conversation list */}
                <aside className={cn('flex w-full shrink-0 flex-col border-r bg-card/40 md:w-80', active && 'hidden md:flex')} aria-label={t('Conversations')}>
                    <div className="grid gap-2 border-b p-3">
                        <div className="flex items-center justify-between gap-2">
                            <h1 className="flex items-center gap-2 text-lg font-semibold">
                                <MessagesSquare className="size-5 text-brand" />
                                {t('Live Chat')}
                            </h1>
                            <div className="flex">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-8"
                                    aria-label={notify ? t('Desktop notifications on') : t('Turn on desktop notifications')}
                                    title={notify ? t('Desktop notifications on') : t('Turn on desktop notifications')}
                                    onClick={() => typeof Notification !== 'undefined' && Notification.requestPermission().then((p) => setNotify(p === 'granted'))}
                                >
                                    {notify ? <Bell className="size-4" /> : <BellOff className="size-4" />}
                                </Button>
                                <Button variant="ghost" size="icon" className="size-8" asChild aria-label={t('Team performance')}>
                                    <Link href="/live-chat/stats">
                                        <BarChart3 className="size-4" />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search name or number')} className="h-9 pl-8" aria-label={t('Search conversations')} />
                        </div>
                        <div role="tablist" className="flex gap-1 overflow-x-auto">
                            {views.map((v) => (
                                <button
                                    key={v.id}
                                    role="tab"
                                    aria-selected={(filters.view ?? 'all') === v.id}
                                    onClick={() => visit({ view: v.id === 'all' ? null : v.id, c: null }, ['conversations', 'filters', 'counts'])}
                                    className={cn('inline-flex h-7 shrink-0 items-center gap-1 rounded-full px-2.5 text-xs', (filters.view ?? 'all') === v.id ? 'bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}
                                >
                                    {v.label}
                                    {v.count > 0 && <span className="tabular">{v.count}</span>}
                                </button>
                            ))}
                        </div>
                        <div className="flex gap-1.5">
                            <Select value={filters.status ?? 'open'} onValueChange={(v) => visit({ status: v === 'open' ? null : v, c: null }, ['conversations', 'filters'])}>
                                <SelectTrigger className="h-8 flex-1 text-xs" aria-label={t('Status')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="open">{t('Open')}</SelectItem>
                                    <SelectItem value="resolved">{t('Resolved')}</SelectItem>
                                </SelectContent>
                            </Select>
                            {numbers.length > 1 && (
                                <Select value={filters.number ?? 'all'} onValueChange={(v) => visit({ number: v === 'all' ? null : v, c: null }, ['conversations', 'filters'])}>
                                    <SelectTrigger className="h-8 flex-1 text-xs" aria-label={t('Number')}>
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
                                    <SelectTrigger className="h-8 flex-1 text-xs" aria-label={t('Label')}>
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
                            <li key={c.id} role="option" aria-selected={c.id === activeId}>
                                <button type="button" onClick={() => open(c.id)} className={cn('flex w-full gap-3 border-b px-3 py-3 text-left transition-colors hover:bg-accent/60', c.id === activeId && 'bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]')}>
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--tile-emerald)_18%,transparent)] text-xs font-semibold">{initials(c.name, c.phone)}</span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-baseline justify-between gap-2">
                                            <span className={cn('truncate text-sm', c.unread > 0 ? 'font-semibold' : 'font-medium')}>{c.name || formatPhone(c.phone)}</span>
                                            <span className={cn('shrink-0 text-[11px]', c.unread > 0 ? 'text-brand' : 'text-muted-foreground')}>{c.last_message_at ? clock(c.last_message_at) : ''}</span>
                                        </span>
                                        <span className="flex items-center justify-between gap-2">
                                            <span className="truncate text-xs text-muted-foreground">
                                                {c.last_direction === 'out' && '✓ '}
                                                {c.preview}
                                            </span>
                                            {c.unread > 0 && <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-gradient px-1.5 text-[11px] font-semibold text-primary-foreground">{c.unread}</span>}
                                        </span>
                                        {(c.labels.length > 0 || c.assigned_to) && (
                                            <span className="mt-1 flex items-center gap-1">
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
                        <header className="flex items-center gap-2 border-b bg-card/80 px-3 py-2.5 backdrop-blur">
                            <Button variant="ghost" size="icon" className="size-8 md:hidden" onClick={() => visit({ c: null }, ['active'])} aria-label={t('Back')}>
                                <ArrowLeft className="size-4" />
                            </Button>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-semibold">{active.name || formatPhone(active.phone)}</span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {formatPhone(active.phone)} · {t('via :number', { number: active.number ?? '' })}
                                    {active.number_status !== 'connected' && <span className="text-destructive-foreground"> · {t('number not connected')}</span>}
                                </span>
                            </span>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="sm" className="hidden sm:inline-flex">
                                        <UserRound className="size-3.5" />
                                        <span className="max-w-24 truncate">{active.assigned_to ? (active.assigned_to.id === me.id ? t('You') : active.assigned_to.name) : t('Assign')}</span>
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
                            {active.status === 'open' ? (
                                <Button size="sm" variant="gradient" onClick={() => patch({ status: 'resolved' })}>
                                    <CheckCircle2 className="size-3.5" />
                                    <span className="hidden sm:inline">{t('Resolve')}</span>
                                </Button>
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
                                                <MessageBubble m={item.m} quoted={item.m.reply_to ? byId.get(item.m.reply_to) : null} onReply={setReplyTo} time={new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { timeStyle: 'short' }).format(new Date(item.m.created_at))} />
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
                                        <button type="button" role="tab" aria-selected={mode === 'reply'} onClick={() => setMode('reply')} className={cn('px-2 py-0.5', mode === 'reply' && 'bg-accent font-medium')}>
                                            {t('Reply')}
                                        </button>
                                        <button type="button" role="tab" aria-selected={mode === 'note'} onClick={() => setMode('note')} className={cn('px-2 py-0.5', mode === 'note' && 'bg-accent font-medium')}>
                                            {t('Note')}
                                        </button>
                                    </div>
                                    <div className="flex">
                                        <EmojiPicker onPick={(e) => setText((x) => x + e)} />
                                        {mode === 'reply' && <AiAssistMenu text={text} onResult={setText} onError={setError} />}
                                        {mode === 'reply' && (
                                            <>
                                                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => setPicking(true)} aria-label={t('Attach')}>
                                                    <Paperclip className="size-4" />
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
                                    placeholder={mode === 'note' ? t('Internal note (only your team sees this)') : t('Type a message — / for quick replies')}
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
                    <aside className="hidden w-72 shrink-0 flex-col gap-4 overflow-y-auto border-l bg-card/40 p-4 lg:flex" aria-label={t('Contact details')}>
                        <div className="flex flex-col items-center gap-2 text-center">
                            <span className="flex size-16 items-center justify-center rounded-2xl bg-[color-mix(in_oklab,var(--tile-sky)_20%,transparent)] text-lg font-semibold">{initials(active.name, active.phone)}</span>
                            <p className="font-semibold">{active.name || t('Unnamed')}</p>
                            <p className="text-sm text-muted-foreground tabular">{formatPhone(active.phone)}</p>
                            {active.contact?.opted_out && <Badge variant="destructive">{t('Opted out')}</Badge>}
                        </div>
                        {active.contact ? (
                            <>
                                <div className="grid gap-1.5">
                                    <span className="text-xs text-muted-foreground">{t('Stage')}</span>
                                    <Select value={active.contact.stage ? String(active.contact.stage.id) : 'none'} onValueChange={(v) => router.post(`/contacts/${active.contact!.id}/stage`, { stage: v }, { preserveScroll: true, preserveState: true, only: ['active'] })}>
                                        <SelectTrigger className="h-8" aria-label={t('Stage')}>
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
                                {active.contact.tags.length > 0 && (
                                    <div className="flex flex-wrap gap-1">
                                        {active.contact.tags.map((tg) => (
                                            <TagPill key={tg.id} tag={tg} />
                                        ))}
                                    </div>
                                )}
                                <dl className="grid gap-1.5 text-sm">
                                    {active.contact.email && (
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">{t('Email')}</dt>
                                            <dd className="truncate">{active.contact.email}</dd>
                                        </div>
                                    )}
                                    {active.contact.company && (
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">{t('Company')}</dt>
                                            <dd className="truncate">{active.contact.company}</dd>
                                        </div>
                                    )}
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">{t('Contact since')}</dt>
                                        <dd>{active.contact.created_at ? relativeTime(active.contact.created_at, locale) : '—'}</dd>
                                    </div>
                                </dl>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={`/contacts/${active.contact.id}`}>{t('Open full profile')}</Link>
                                </Button>
                            </>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Not saved as a contact (plan limit or deleted).')}</p>
                        )}
                        {active.awaiting_since && (
                            <p className="rounded-lg bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] px-3 py-2 text-xs">{t('Waiting for a reply since :when', { when: relativeTime(active.awaiting_since, locale) ?? '' })}</p>
                        )}
                    </aside>
                )}
            </div>
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image', 'video', 'audio', 'document']} onPick={setMedia} />
        </>
    );
}

InboxPage.layout = { breadcrumbs: [{ title: 'Live Chat', href: '/live-chat' }] };
