import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { AlarmClock, ArrowLeft, ArrowRightLeft, BarChart3, Bell, BellOff, CheckCircle2, ChevronDown, ChevronUp, ChevronsDown, Contact, Download, FileText, Headphones, Hourglass, ImageIcon, Info, Languages, LayoutTemplate, ListChecks, Loader2, MapPin, MoreVertical, PanelRight, Paperclip, Pin, PinOff, Plus, RotateCcw, Search, Send, Settings2, ShieldAlert, Star, StickyNote, Tag, Timer, UserRound, WandSparkles, X } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { AiAssistMenu } from '@/components/ai/ai-assist-menu';
import { withContactDrawer } from '@/components/contacts/contact-drawer';
import { TagPill, initials } from '@/components/contacts/tag-pill';
import type { SavedViewRow } from '@/components/crm/saved-views';
import { SavedViews } from '@/components/crm/saved-views';
import { EmptyState } from '@/components/empty-state';
import { ChatAlertsPrompt } from '@/components/inbox/chat-alerts-prompt';
import { ContactCardDialog, ForwardDialog, LocationDialog, MessageInfoDialog } from '@/components/inbox/chat-dialogs';
import { Lightbox, MicButton, RecordingBar, useVoiceRecorder } from '@/components/inbox/chat-media';
import type { CrmContact, CrmLookups } from '@/components/inbox/crm-panel';
import { CrmPanel } from '@/components/inbox/crm-panel';
import { IdentityHistory, KnownBadge, NameMismatch, RiskBanner, SuspiciousFlag, useSensitiveConfirm } from '@/components/inbox/safety-hints';
import type { SafetyInfo } from '@/components/inbox/safety-hints';
import type { NumberBadgeData } from '@/components/inbox/number-badge';
import { NUMBER_DOT, NumberBadge, numberTag } from '@/components/inbox/number-badge';
import type { InteractivePayload } from '@/components/inbox/interactive-composer';
import { InteractiveComposer } from '@/components/inbox/interactive-composer';
import type { BubbleAction, ChatMessage } from '@/components/inbox/message-bubble';
import { MessageBubble, Ticks } from '@/components/inbox/message-bubble';
import { StickerTray } from '@/components/inbox/sticker-tray';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuCheckboxItem, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useFillHeight } from '@/hooks/use-fill-height';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { CurrentWorkspace } from '@/types';
import { formatDateTime } from '@/lib/time';

type Label = { id: number; name: string; color: string };
type Conv = {
    id: number;
    phone: string;
    name: string | null;
    contact_id: number | null;
    number_id: number;
    number: string | null;
    number_badge: NumberBadgeData | null;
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
    pinned?: boolean;
    muted?: boolean;
    last_status?: string | null;
    saved_name?: string | null;
    wa_name?: string | null;
    photo?: string | null;
    business?: boolean;
    safety?: SafetyInfo | null;
};
type Identity = Pick<Conv, 'saved_name' | 'wa_name' | 'photo' | 'business'>;
type Active = Conv & {
    messages: ChatMessage[];
    more: boolean;
    notes: { id: number; body: string; user: string | null; created_at: string }[];
    number_status: string | null;
    other_chats: { id: number; status: string; unread: number; number_badge: NumberBadgeData | null }[];
    contact: CrmContact | null;
};
type Props = {
    conversations: { data: Conv[]; next_page_url: string | null };
    pinned?: Conv[];
    filters: { view?: string; status?: string; number?: string; numbers?: number[]; label?: string; q?: string; assignee?: string };
    counts: Record<string, number>;
    active: Active | null;
    numbers: (NumberBadgeData & { name: string | null; status: string; unread: number })[];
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

/** "All numbers" + each number (multi-select) with its unread chats; the choice is saved per user. */
function NumberFilter({ numbers, picked, onChange }: { numbers: Props['numbers']; picked: number[]; onChange: (ids: number[]) => void }) {
    const { t } = useTrans();
    const label = picked.length === 0 ? t('All numbers') : picked.length === 1 ? (numbers.find((n) => n.id === picked[0])?.nickname ?? t('1 number')) : t(':n numbers', { n: picked.length });

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm" className="h-8 w-full min-w-0 justify-start truncate text-xs font-normal" aria-label={t('Number')} data-test="number-filter">
                    <span className="truncate">{label}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuCheckboxItem checked={picked.length === 0} onSelect={(e) => e.preventDefault()} onCheckedChange={() => onChange([])}>
                    {t('All numbers')}
                </DropdownMenuCheckboxItem>
                <DropdownMenuSeparator />
                {numbers.map((n) => (
                    <DropdownMenuCheckboxItem key={n.id} checked={picked.includes(n.id)} onSelect={(e) => e.preventDefault()} onCheckedChange={(on) => onChange(on ? [...picked, n.id] : picked.filter((x) => x !== n.id))} data-test="number-filter-item">
                        <span className={cn('mr-1.5 size-2 shrink-0 rounded-full', NUMBER_DOT[n.color])} />
                        <span className="min-w-0 flex-1 truncate">{numberTag(n)}</span>
                        {n.unread > 0 && <span className="ml-2 rounded-full bg-[var(--chat-unread)] px-1.5 text-[10px] font-semibold text-white tabular dark:text-[#111b21]">{n.unread}</span>}
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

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


const sameDay = (a: string, b: string) => new Date(a).toDateString() === new Date(b).toDateString();
const isPlainMedia = (m: ChatMessage) => !!m.media && (m.media.kind === 'image' || m.media.kind === 'video') && m.type !== 'sticker' && (!m.body || m.body === `[${m.type}]`) && !m.reply_to;
/** Pinned chats first (latest pin on top), then by last message. */
const byPinThenTime = (a: Conv, b: Conv) => Number(!!b.pinned) - Number(!!a.pinned) || (b.last_message_at ?? '').localeCompare(a.last_message_at ?? '');
const merge = (...lists: Conv[][]) => {
    const seen = new Map<number, Conv>();
    lists.flat().forEach((c) => !seen.has(c.id) && seen.set(c.id, c));

    return [...seen.values()];
};

function Avatar({ name, phone, photo, className }: { name: string | null; phone: string; photo?: string | null; className?: string }) {
    const [broken, setBroken] = useState<string | null>(null);
    if (photo && broken !== photo) {
        return <img src={photo} alt="" loading="lazy" onError={() => setBroken(photo)} className={cn('shrink-0 rounded-full bg-[var(--chat-panel)] object-cover', className ?? 'size-11')} data-test="contact-photo" />;
    }

    return <span className={cn('flex shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--chat-accent)_22%,var(--chat-panel))] text-xs font-semibold text-[var(--chat-ink)]', className ?? 'size-11')}>{initials(name, phone)}</span>;
}

/** Bold = the saved name (else the number); "~ WhatsApp name" under it when it differs. */
const shownName = (c: Pick<Conv, 'name' | 'phone' | 'saved_name' | 'contact_id'>) => (c.saved_name !== undefined ? c.saved_name || formatPhone(c.phone) : c.name || formatPhone(c.phone));
const waAlias = (c: Pick<Conv, 'saved_name' | 'wa_name'>) => (c.wa_name && c.wa_name.trim() !== (c.saved_name ?? '').trim() ? c.wa_name : null);

function BusinessBadge() {
    const { t } = useTrans();

    return <span className="shrink-0 rounded border border-[var(--chat-accent)] px-1 text-[10px] leading-4 font-medium text-[var(--chat-accent)]" data-test="business-badge">{t('Business')}</span>;
}

function InboxPage(props: Props) {
    const { conversations, filters, counts, numbers, labels, members, quickReplies, templates, stages, canManage } = props;
    const { t, locale } = useTrans();
    const page = usePage();
    const workspace = page.props.workspace as CurrentWorkspace | undefined;
    const me = (page.props.auth as { user: { id: number } }).user;
    const clock = useClock(locale);
    const intl = locale === 'hi' ? 'hi-IN' : 'en-IN';
    const timeOf = useCallback((iso: string) => new Intl.DateTimeFormat(intl, { timeStyle: 'short' }).format(new Date(iso)), [intl]);
    const fullTime = useCallback((iso: string) => formatDateTime(iso), [intl]);

    const [list, setList] = useState<Conv[]>(() => merge(props.pinned ?? [], conversations.data).sort(byPinThenTime));
    const [tab, setTab] = useState<'chats' | 'views'>('chats');
    const [active, setActive] = useState<Active | null>(props.active);
    const [messages, setMessages] = useState<ChatMessage[]>(props.active?.messages ?? []);
    const [more, setMore] = useState(props.active?.more ?? false);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [text, setText] = useState('');
    const [mode, setMode] = useState<'reply' | 'note'>('reply');
    const [replyTo, setReplyTo] = useState<ChatMessage | null>(null);
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState<string[] | null>(null);
    const [composing, setComposing] = useState(false);
    const [composeError, setComposeError] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const [askSensitive, sensitiveDialog] = useSensitiveConfirm();
    // Contact / CRM panel: the agent's last choice; by default open only where the chat still has room beside it.
    const [profile, setProfileState] = useState(() => {
        if (typeof window === 'undefined') return true;
        const saved = localStorage.getItem('livechat.crm-panel');

        return saved !== null ? saved === '1' && window.matchMedia('(min-width: 1024px)').matches : window.matchMedia('(min-width: 1536px)').matches;
    });
    const setProfile = (v: boolean | ((p: boolean) => boolean)) =>
        setProfileState((p) => {
            const next = typeof v === 'function' ? v(p) : v;
            localStorage.setItem('livechat.crm-panel', next ? '1' : '0');

            return next;
        });
    const [selecting, setSelecting] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const [transferring, setTransferring] = useState(false);
    const [snoozing, setSnoozing] = useState(false);
    const [suggesting, setSuggesting] = useState(false);
    const [translations, setTranslations] = useState<Record<number, string>>({});
    const [finding, setFinding] = useState(false);
    const [findTerm, setFindTerm] = useState('');
    const [findIndex, setFindIndex] = useState(0);
    const [viewer, setViewer] = useState<number | null>(null);
    const [forwarding, setForwarding] = useState<ChatMessage | null>(null);
    const [forwardBusy, setForwardBusy] = useState(false);
    const [forwardError, setForwardError] = useState<string | null>(null);
    const [info, setInfo] = useState<ChatMessage | null>(null);
    const [locating, setLocating] = useState(false);
    const [carding, setCarding] = useState(false);
    const [atBottom, setAtBottom] = useState(true);
    const [newCount, setNewCount] = useState(0);
    const [unreadFrom, setUnreadFrom] = useState<{ id: number; n: number } | null>(null);
    const [flash, setFlash] = useState<number | null>(null);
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
    const topSentinel = useRef<HTMLDivElement>(null);
    const listSentinel = useRef<HTMLLIElement>(null);
    const searchBox = useRef<HTMLInputElement>(null);
    const findBox = useRef<HTMLInputElement>(null);
    const composer = useRef<HTMLTextAreaElement>(null);
    const appending = useRef(false);
    const prevHeight = useRef<number | null>(null);
    const lastId = useRef<number | null>(null);
    const fill = useFillHeight<HTMLDivElement>();
    const lastTyping = useRef(0);
    const idleTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const [presence, setPresence] = useState<Presence | null>(null);
    const activeId = active?.id;

    // Identity (photo, WhatsApp name, Business) for the chats on screen: looked up lazily by the server
    // (throttled, cached 7 days); asked once more a few seconds later when lookups were queued.
    const [ident, setIdent] = useState<Record<number, Identity>>({});
    const shownIds = list.slice(0, 40).map((c) => c.id).join(',');
    useEffect(() => {
        if (!shownIds) return;
        let stop = false;
        let timer: ReturnType<typeof setTimeout> | undefined;
        const ask = (again: boolean) =>
            postJson<{ chats: (Identity & { id: number })[]; queued: number }>('/live-chat/identity', { ids: shownIds.split(',').map(Number) }).then((r) => {
                if (stop || !r.ok) return;
                setIdent((m) => ({ ...m, ...Object.fromEntries(r.data.chats.map(({ id, ...x }) => [id, x])) }));
                if (again && r.data.queued > 0) timer = setTimeout(() => ask(false), 8000);
            });
        const first = setTimeout(() => ask(true), 400);

        return () => {
            stop = true;
            clearTimeout(first);
            if (timer) clearTimeout(timer);
        };
    }, [shownIds]);
    const withId = <T extends Conv>(c: T): T => ({ ...c, ...(ident[c.id] ?? {}) });
    const [enlarged, setEnlarged] = useState<string | null>(null);
    // The open chat with the latest identity (its own card, or a newer lookup from the list).
    const activeView: Active = active ? { ...active, ...Object.fromEntries(Object.entries(ident[active.id] ?? {}).filter(([, v]) => v !== null && v !== undefined)) } : ({} as Active);

    // The chat list: a new page of results replaces it, "load more" (scrolling down) appends.
    useEffect(() => {
        if (appending.current) {
            appending.current = false;
            setList((l) => merge(l, conversations.data).sort(byPinThenTime));
        } else {
            setList(merge(props.pinned ?? [], conversations.data).sort(byPinThenTime));
        }
    }, [conversations.data, props.pinned]);
    const loadMoreChats = useCallback(() => {
        if (!conversations.next_page_url || appending.current) return;
        appending.current = true;
        router.get(conversations.next_page_url, {}, { preserveState: true, preserveScroll: true, only: ['conversations'], onError: () => (appending.current = false) });
    }, [conversations.next_page_url]);
    useEffect(() => {
        const el = listSentinel.current;
        if (!el) return;
        const io = new IntersectionObserver((e) => e[0].isIntersecting && loadMoreChats(), { rootMargin: '200px' });
        io.observe(el);

        return () => io.disconnect();
    }, [loadMoreChats]);

    useEffect(() => {
        setActive(props.active);
        setMessages(props.active?.messages ?? []);
        setMore(props.active?.more ?? false);
        setReplyTo(null);
        setError(null);
        setPresence(null);
        setFinding(false);
        setFindTerm('');
        setNewCount(0);
        lastId.current = null;

        if (props.active) {
            // Clears unread, sends blue ticks (if on) and asks WhatsApp for their online / typing status.
            const id = props.active.id;
            const unread = props.active.unread;
            const incoming = props.active.messages.filter((m) => m.direction === 'in');
            const first = unread > 0 ? incoming[Math.max(0, incoming.length - unread)] : undefined;
            setUnreadFrom(first ? { id: first.id, n: unread } : null);
            postJson<{ presence: Presence | null }>(`/live-chat/${id}/read`).then((r) => r.ok && r.data.presence && setPresence(r.data.presence));
            if (unread > 0) setList((l) => l.map((c) => (c.id === id ? { ...c, unread: 0 } : c)));
        } else {
            setUnreadFrom(null);
        }
    }, [props.active]);
    useEcho<{ conversation_id: number } & Presence>(workspace?.live_channel ?? `workspace.${workspace?.id ?? 0}`, '.inbox.presence', (e) => e.conversation_id === activeId && setPresence(e), [workspace?.live_channel, activeId]);
    // "typing…" only lasts while WhatsApp keeps repeating it: drop it if nothing came for 25 s.
    useEffect(() => {
        if (!presence || !['composing', 'recording'].includes(presence.state)) return;
        const id = setTimeout(() => setPresence((p) => (p ? { ...p, state: 'available' } : p)), 25000);

        return () => clearTimeout(id);
    }, [presence]);

    // Scrolling: open at the unread divider (or the bottom); keep the place when older messages load above;
    // follow new messages only while at the bottom, otherwise count them on the "scroll down" button.
    useLayoutEffect(() => {
        const el = stream.current;
        if (!el) return;
        const last = messages.at(-1)?.id ?? null;
        if (prevHeight.current !== null) {
            el.scrollTop += el.scrollHeight - prevHeight.current;
            prevHeight.current = null;
        } else if (lastId.current === null) {
            const divider = unreadFrom && el.querySelector(`[data-unread-divider]`);
            divider ? divider.scrollIntoView({ block: 'start' }) : el.scrollTo({ top: el.scrollHeight });
        } else if (last !== lastId.current) {
            const mineNew = messages.at(-1)?.direction === 'out';
            if (atBottom || mineNew) {
                el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
            } else {
                setNewCount((n) => n + 1);
            }
        }
        lastId.current = last;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [messages, activeId]);
    const onScroll = () => {
        const el = stream.current;
        if (!el) return;
        const bottom = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
        setAtBottom(bottom);
        if (bottom) setNewCount(0);
    };
    const toBottom = () => {
        stream.current?.scrollTo({ top: stream.current.scrollHeight, behavior: 'smooth' });
        setNewCount(0);
    };

    const visit = (next: Record<string, string | number | null | undefined>, only?: string[]) => {
        const { numbers: _saved, ...rest } = filters; // the number filter is saved per user; sent only when it changes
        void _saved;
        const query = Object.fromEntries(Object.entries({ ...rest, c: activeId, ...next }).filter(([, v]) => v !== null && v !== undefined && v !== ''));
        router.get('/live-chat', query as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true, ...(only ? { only } : {}) });
    };

    useEffect(() => {
        if (q === (filters.q ?? '')) {
            return;
        }

        const id = setTimeout(() => visit({ q, c: null }, ['conversations', 'pinned', 'filters']), 300);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    useEcho<{ conversation: Conv; message: ChatMessage | null }>(
        workspace?.live_channel ?? `workspace.${workspace?.id ?? 0}`,
        '.inbox.updated',
        (e) => {
            const c = e.conversation;
            const mine = activeId === c.id;
            setList((l) => {
                const rest = l.filter((x) => x.id !== c.id);
                const fits = c.status === (filters.status === 'resolved' ? 'resolved' : 'open');

                return fits ? [{ ...c, unread: mine ? 0 : c.unread }, ...rest].sort(byPinThenTime) : rest;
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
    const close = () => visit({ c: null }, ['active']);
    const patch = (data: Record<string, unknown>) => activeId && router.patch(`/live-chat/${activeId}`, data as Record<string, string>, { preserveScroll: true, preserveState: true, only: ['active', 'conversations', 'pinned', 'counts'] });
    const patchChat = (id: number, data: Record<string, unknown>) => router.patch(`/live-chat/${id}`, data as Record<string, string>, { preserveScroll: true, preserveState: true, only: ['active', 'conversations', 'pinned', 'counts'] });

    // Ctrl/Cmd+K: search chats. Esc: close the in-chat search, the reply, then the chat.
    useEffect(() => {
        const key = (e: globalThis.KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                // On Live Chat, Ctrl/Cmd+K searches the chats (instead of the app-wide search).
                e.preventDefault();
                e.stopImmediatePropagation();
                if (active && window.matchMedia('(max-width: 767px)').matches) close();
                setTab('chats');
                setTimeout(() => searchBox.current?.focus(), 0);

                return;
            }
            if (e.key !== 'Escape' || e.defaultPrevented || document.querySelector('[role="dialog"],[role="menu"]')) return;
            if (finding) { setFinding(false); setFindTerm(''); }
            else if (replyTo) setReplyTo(null);
            else if (active) close();
        };
        window.addEventListener('keydown', key, true);

        return () => window.removeEventListener('keydown', key, true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [active, finding, replyTo]);

    const slash = text.startsWith('/') ? text.slice(1).toLowerCase() : null;
    const matches = slash !== null ? quickReplies.filter((r) => r.shortcut.includes(slash) || r.title.toLowerCase().includes(slash)).slice(0, 6) : [];

    const accept = (m: ChatMessage) => setMessages((ms) => (ms.some((x) => x.id === m.id) ? ms.map((x) => (x.id === m.id ? m : x)) : [...ms, m]));

    const send = async (template?: number, extra?: Record<string, unknown>) => {
        if (!active || sending) {
            return;
        }

        setError(null);

        if (mode === 'note' && !extra) {
            if (!text.trim()) {
                return;
            }

            router.post(`/live-chat/${active.id}/notes`, { body: text }, { preserveScroll: true, preserveState: true, only: ['active'], onSuccess: () => setText('') });

            return;
        }

        if (!template && !extra && !text.trim() && !media) {
            return;
        }

        setSending(true);
        const body = extra ? { ...extra, reply_to: replyTo?.id ?? null } : { text: template ? null : text, media_id: template ? null : media?.id, template_id: template ?? null, reply_to: replyTo?.id ?? null };
        let res = await postJson<{ message: ChatMessage; sensitive?: string; can_snooze?: boolean }>(`/live-chat/${active.id}/messages`, body);
        // Settings → Safety: payment / OTP details need a confirmation first (Owner/Admin may snooze it for 30 days).
        if (res.status === 422 && res.data.sensitive) {
            const answer = await askSensitive(!!res.data.can_snooze);
            if (!answer.ok) {
                setSending(false);

                return;
            }
            res = await postJson<{ message: ChatMessage; sensitive?: string; can_snooze?: boolean }>(`/live-chat/${active.id}/messages`, { ...body, confirm_sensitive: true, dont_ask_30d: answer.snooze });
        }
        setSending(false);

        if (!res.ok) {
            setError(firstError(res.data, t('Could not send the message.')));

            return;
        }

        accept(res.data.message);
        if (idleTimer.current) clearTimeout(idleTimer.current);
        lastTyping.current = 0;
        if (!extra) {
            setText('');
            setMedia(null);
        }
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
        accept(res.data.message);
        setReplyTo(null);

        return true;
    };

    // Voice notes: record, upload to the media library, send (as a real voice note when the browser made Ogg/Opus).
    const onRecorded = useCallback(
        async (file: File, voice: boolean) => {
            if (!activeId) return;
            setSending(true);
            setError(null);
            const fd = new FormData();
            fd.append('files[]', file);
            const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
            const up = await fetch('/media', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } });
            const json = await up.json().catch(() => ({}));
            if (!up.ok || !json.data?.[0]) {
                setSending(false);
                setError(Object.values((json.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? t('This browser records audio in a format that cannot be sent. Try Chrome or Firefox, or attach an audio file.'));

                return;
            }
            const res = await postJson<{ message: ChatMessage }>(`/live-chat/${activeId}/messages`, { media_id: json.data[0].id, voice, reply_to: replyTo?.id ?? null });
            setSending(false);
            res.ok ? (accept(res.data.message), setReplyTo(null)) : setError(firstError(res.data, t('Could not send the message.')));
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [activeId, replyTo],
    );
    const recorder = useVoiceRecorder(onRecorded);
    useEffect(() => {
        if (recorder.error) setError(recorder.error === 'denied' ? t('Allow the microphone to record a voice note.') : t('This browser cannot record audio.'));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [recorder.error]);
    useEffect(() => {
        if (recorder.recording && activeId) postJson(`/live-chat/${activeId}/typing`, { state: 'composing' });
    }, [recorder.recording, activeId]);

    const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (matches.length && (e.key === 'Tab' || e.key === 'Enter')) {
            e.preventDefault();
            setText(matches[0].body);

            if (matches[0].media) {
                setMedia(matches[0].media);
            }

            return;
        }

        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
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

    const loadOlder = useCallback(async () => {
        if (!activeId || !messages.length || loadingOlder) {
            return;
        }
        setLoadingOlder(true);
        const res = await fetch(`/live-chat/${activeId}/messages?before=${messages[0].id}`, { headers: { Accept: 'application/json' } }).then((r) => r.json()).catch(() => null);
        setLoadingOlder(false);
        if (!res) return;
        prevHeight.current = stream.current?.scrollHeight ?? null;
        setMessages((ms) => [...res.data.filter((m: ChatMessage) => !ms.some((x) => x.id === m.id)), ...ms]);
        setMore(res.more);
    }, [activeId, messages, loadingOlder]);
    // Infinite history: scrolling near the top loads the previous 50.
    useEffect(() => {
        const el = topSentinel.current;
        if (!el || !more) return;
        const io = new IntersectionObserver((e) => e[0].isIntersecting && lastId.current !== null && loadOlder(), { root: stream.current, rootMargin: '300px 0px 0px 0px' });
        io.observe(el);

        return () => io.disconnect();
    }, [more, loadOlder]);

    const byId = useMemo(() => new Map(messages.map((m) => [m.id, m])), [messages]);
    const gallery = useMemo(() => messages.filter((m) => m.media && (m.media.kind === 'image' || m.media.kind === 'video') && m.type !== 'sticker').map((m) => m.media!), [messages]);
    const openMedia = (m: MediaItem) => {
        const i = gallery.findIndex((g) => g.id === m.id);
        i >= 0 ? setViewer(i) : window.open(m.url, '_blank', 'noopener');
    };

    // Stream with notes; pictures sent together (same side, within a minute, no caption) become one grid.
    const stream_ = useMemo(() => {
        const notes = (active?.notes ?? []).map((n) => ({ kind: 'note' as const, at: n.created_at, n }));
        const msgs = messages.map((m) => ({ kind: 'msg' as const, at: m.created_at, m, grid: undefined as MediaItem[] | undefined, skip: false }));
        for (let i = 0; i < msgs.length; i++) {
            if (msgs[i].skip || !isPlainMedia(msgs[i].m)) continue;
            const run = [msgs[i]];
            for (let j = i + 1; j < msgs.length && isPlainMedia(msgs[j].m) && msgs[j].m.direction === msgs[i].m.direction && new Date(msgs[j].at).getTime() - new Date(run.at(-1)!.at).getTime() < 60_000; j++) run.push(msgs[j]);
            if (run.length > 1) {
                msgs[i].grid = run.map((r) => r.m.media!);
                run.slice(1).forEach((r) => (r.skip = true));
            }
        }

        return [...msgs.filter((x) => !x.skip), ...notes].sort((a, b) => a.at.localeCompare(b.at));
    }, [messages, active?.notes]);

    // Search in this chat (loaded messages; older ones load as you scroll up).
    const hits = useMemo(() => {
        const term = findTerm.trim().toLowerCase();
        if (term.length < 2) return [];

        return messages.filter((m) => (m.body ?? '').toLowerCase().includes(term) || (m.interactive?.body ?? '').toLowerCase().includes(term)).map((m) => m.id);
    }, [findTerm, messages]);
    const jumpTo = useCallback((id: number) => {
        const el = stream.current?.querySelector(`[data-message="${id}"]`);
        el?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        setFlash(id);
        setTimeout(() => setFlash((f) => (f === id ? null : f)), 1600);
    }, []);
    useEffect(() => {
        if (hits.length) jumpTo(hits[Math.min(findIndex, hits.length - 1)]);
    }, [hits, findIndex, jumpTo]);

    const onAction = async (action: BubbleAction, m: ChatMessage, emoji?: string) => {
        if (!active) return;
        setError(null);
        if (action === 'reply') {
            setReplyTo(m);
            composer.current?.focus();
        } else if (action === 'copy') {
            await navigator.clipboard?.writeText(m.body ?? m.interactive?.body ?? '');
        } else if (action === 'forward') {
            setForwardError(null);
            setForwarding(m);
        } else if (action === 'info') {
            setInfo(m);
        } else if (action === 'star') {
            const r = await postJson<{ message: ChatMessage }>(`/live-chat/${active.id}/messages/${m.id}/star`);
            r.ok && accept(r.data.message);
        } else if (action === 'react') {
            const r = await postJson<{ message: ChatMessage }>(`/live-chat/${active.id}/messages/${m.id}/react`, { emoji: emoji ?? '' });
            r.ok ? accept(r.data.message) : setError(firstError(r.data, t('Could not send the message.')));
        } else if (action === 'hide') {
            if (!confirm(t('Delete this message for your team? The customer still has it.'))) return;
            const r = await postJson(`/live-chat/${active.id}/messages/${m.id}/hide`);
            r.ok && setMessages((ms) => ms.filter((x) => x.id !== m.id));
        }
    };
    const forward = async (ids: number[]) => {
        if (!active || !forwarding) return;
        setForwardBusy(true);
        const r = await postJson<{ sent: number; errors: string[] }>(`/live-chat/${active.id}/messages/${forwarding.id}/forward`, { to: ids });
        setForwardBusy(false);
        if (r.ok && !r.data.errors.length) {
            setForwarding(null);
        } else {
            setForwardError(r.ok ? r.data.errors.join(' · ') : firstError(r.data, t('Could not send the message.')));
        }
    };

    const views = [
        { id: 'all', label: t('All'), count: 0 },
        { id: 'unread', label: t('Unread'), count: counts.unread },
        { id: 'mine', label: t('Assigned to me'), count: counts.mine },
        { id: 'unassigned', label: t('Unassigned'), count: counts.unassigned },
        { id: 'starred', label: t('Starred'), count: 0 },
        { id: 'overdue', label: t('Overdue'), count: props.overdue },
    ];
    const canReply = mode === 'note' || !active?.opted_out;
    const typingNow = presence && ['composing', 'recording'].includes(presence.state);

    return (
        <>
            <Head title={t('Live Chat')} />
            {sensitiveDialog}
            <div ref={fill.ref} style={fill.style} className={cn("relative flex h-[calc(100svh-4rem)] min-h-0 overflow-hidden border-t", !active && "max-md:pb-14")}>
                {/* Chat list */}
                <aside className={cn('flex w-full min-w-0 shrink-0 flex-col border-r bg-card md:w-[320px] xl:w-[340px] 2xl:w-[380px]', active && 'hidden md:flex')} aria-label={t('Conversations')} data-test="inbox-list">
                    {/* minmax(0,1fr): the header may never grow wider than the pane. */}
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-2 px-3 pt-3 pb-2" data-test="inbox-list-header">
                        <div className="flex items-center justify-between gap-2">
                            <h1 className="flex items-center gap-2 text-xl font-bold">{t('Chats')}</h1>
                            <div className="flex items-center">
                                <label className="mr-1 flex items-center gap-1.5 text-xs" title={props.crmSettings.round_robin.enabled ? t('Round robin only assigns chats to available agents') : undefined}>
                                    <Switch checked={props.me.available} onCheckedChange={(v) => router.patch('/live-chat/availability', { available: v }, { preserveScroll: true, preserveState: true, only: ['me'] })} aria-label={t('Available for new chats')} />
                                    <span className={cn('hidden sm:inline', props.me.available ? 'text-brand' : 'text-muted-foreground')}>{props.me.available ? t('Available') : t('Away')}</span>
                                </label>
                                <Button variant="ghost" size="icon" className={cn('size-8', selecting && 'bg-accent')} onClick={() => { setSelecting((v) => !v); setSelected([]); }} aria-label={selecting ? t('Done') : t('Select')} title={selecting ? t('Done') : t('Select')} data-test="inbox-select">
                                    <ListChecks className="size-4" />
                                </Button>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('More')}>
                                            <MoreVertical className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem asChild><Link href="/live-chat/stats"><BarChart3 className="mr-2 size-4" />{t('Team performance')}</Link></DropdownMenuItem>
                                        <DropdownMenuItem asChild><Link href="/settings/notifications"><Bell className="mr-2 size-4" />{t('Notification settings')}</Link></DropdownMenuItem>
                                        <DropdownMenuItem asChild><Link href="/settings/whatsapp"><Settings2 className="mr-2 size-4" />{t('Chat settings')}</Link></DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                        <ChatAlertsPrompt />
                        <div role="tablist" aria-label={t('Chat list')} className="grid grid-cols-2 rounded-lg bg-[var(--chat-panel)] p-0.5 text-sm">
                            {(['chats', 'views'] as const).map((k) => (
                                <button key={k} role="tab" type="button" aria-selected={tab === k} onClick={() => setTab(k)} className={cn('rounded-md py-1 font-medium', tab === k ? 'bg-card shadow-sm' : 'text-muted-foreground')} data-test={`tab-${k}`}>
                                    {k === 'chats' ? t('Chats') : t('Views')}
                                </button>
                            ))}
                        </div>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input ref={searchBox} type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search or start a new chat')} className="h-9 rounded-lg border-0 bg-[var(--chat-panel)] pl-9" aria-label={t('Search conversations')} aria-keyshortcuts="Control+K Meta+K" />
                            <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border bg-card px-1 text-[10px] text-muted-foreground sm:block">Ctrl K</kbd>
                        </div>
                        {tab === 'chats' ? (
                            <>
                                <div role="tablist" aria-label={t('Filters')} className="flex flex-wrap gap-1" data-test="inbox-chips">
                                    {views.map((v) => {
                                        const on = (filters.view ?? 'all') === v.id;

                                        return (
                                            <button
                                                key={v.id}
                                                type="button"
                                                role="tab"
                                                aria-selected={on}
                                                onClick={() => visit({ view: v.id === 'all' ? null : v.id, c: null }, ['conversations', 'pinned', 'filters', 'counts'])}
                                                className={cn('inline-flex h-7 shrink-0 items-center gap-1 rounded-full px-3 text-[13px]', on ? 'bg-[color-mix(in_oklab,var(--chat-accent)_18%,transparent)] font-medium text-[color-mix(in_oklab,var(--chat-accent)_70%,var(--foreground))]' : 'bg-[var(--chat-panel)] text-muted-foreground hover:text-foreground')}
                                            >
                                                {v.label}
                                                {v.count > 0 && <span className="tabular text-[11px]">{v.count}</span>}
                                            </button>
                                        );
                                    })}
                                </div>
                                <div className={cn('grid gap-1.5', numbers.length > 1 ? 'grid-cols-3' : 'grid-cols-2')} data-test="inbox-filters">
                                    <Select value={filters.status ?? 'open'} onValueChange={(v) => visit({ status: v === 'open' ? null : v, c: null }, ['conversations', 'pinned', 'filters'])}>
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
                                    <Select value={filters.assignee ?? 'all'} onValueChange={(v) => visit({ assignee: v === 'all' ? null : v, c: null }, ['conversations', 'pinned', 'filters'])}>
                                        <SelectTrigger className="h-8 w-full min-w-0 text-xs" aria-label={t('Assignee')}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('Anyone')}</SelectItem>
                                            <SelectItem value="none">{t('Unassigned')}</SelectItem>
                                            {members.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                    {numbers.length > 1 && <NumberFilter numbers={numbers} picked={filters.numbers ?? []} onChange={(ids) => visit({ numbers: ids.length ? ids.join(',') : 'all', c: null }, ['conversations', 'pinned', 'filters'])} />}
                                </div>
                            </>
                        ) : (
                            <div className="grid gap-2" data-test="inbox-views">
                                <SavedViews page="inbox" views={props.savedViews} filters={filters} onApply={(v) => router.get('/live-chat', v as Record<string, string>)} />
                                <div className="grid grid-cols-2 gap-1.5">
                                    {numbers.length > 1 && (
                                        <Select value={filters.number ?? 'all'} onValueChange={(v) => visit({ number: v === 'all' ? null : v, c: null }, ['conversations', 'pinned', 'filters'])}>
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
                                        <Select value={filters.label ?? 'all'} onValueChange={(v) => visit({ label: v === 'all' ? null : v, c: null }, ['conversations', 'pinned', 'filters'])}>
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
                        )}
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
                                <Button size="sm" variant="ghost" className="h-7 text-xs" onClick={() => bulkAct('star', null)} aria-label={t('Star')}><Star className="size-3" /></Button>
                            </div>
                        )}
                    </div>
                    <ul className="flex-1 overflow-y-auto" role="listbox" aria-label={t('Conversations')}>
                        {list.length === 0 && <li className="p-6 text-center text-sm text-muted-foreground">{t('No conversations here. New WhatsApp messages appear instantly.')}</li>}
                        {list.map(withId).map((c) => (
                            <li key={c.id} role="option" aria-selected={c.id === activeId} className="chat-list-item group/item relative">
                                {selecting && (
                                    <Checkbox className="absolute top-1/2 left-2 z-10 -translate-y-1/2 bg-background" checked={selected.includes(c.id)} onCheckedChange={(on) => setSelected((x) => (on ? [...x, c.id] : x.filter((y) => y !== c.id)))} aria-label={t('Select :name', { name: c.name || c.phone })} />
                                )}
                                <button type="button" onClick={() => (selecting ? setSelected((x) => (x.includes(c.id) ? x.filter((y) => y !== c.id) : [...x, c.id])) : open(c.id))} className={cn('flex w-full items-center gap-3 px-3 text-left transition-colors hover:bg-[var(--chat-panel)]', selecting && 'pl-9', c.id === activeId && 'bg-[var(--chat-panel)]', c.sla?.overdue && 'shadow-[inset_3px_0_0_var(--destructive)]')} data-test="chat-item">
                                    <Avatar name={c.saved_name ?? c.name} phone={c.phone} photo={c.photo} className="size-12" />
                                    <span className="min-w-0 flex-1 border-b py-3 group-last/item:border-b-0">
                                        <span className="flex items-baseline justify-between gap-2">
                                            <span className={cn('flex min-w-0 items-center gap-1 truncate text-[15.5px] text-[var(--chat-ink)]', c.unread > 0 ? 'font-semibold' : 'font-normal')}>
                                                <span className="truncate">{shownName(c)}</span>
                                                <SuspiciousFlag safety={c.safety} />
                                                {c.safety?.risk && <ShieldAlert className="size-3.5 shrink-0 text-red-600" aria-label={t('Risky message')} />}
                                                {c.business && <BusinessBadge />}
                                                <KnownBadge safety={c.safety} className="hidden sm:inline-flex" />
                                                {c.starred && <Star className="size-3 shrink-0 fill-[var(--tile-amber)] text-[var(--tile-amber)]" aria-label={t('Starred')} />}
                                            </span>
                                            <span className={cn('shrink-0 text-xs', c.unread > 0 ? 'font-medium text-[var(--chat-unread)]' : 'text-[var(--chat-meta)]')}>{c.last_message_at ? clock(c.last_message_at) : ''}</span>
                                        </span>
                                        {waAlias(c) && <span className="block truncate text-xs text-[var(--chat-meta)]" data-test="wa-name">~ {waAlias(c)}</span>}
                                        <span className="mt-0.5 flex items-center justify-between gap-2">
                                            <span className="flex min-w-0 items-center gap-1 text-sm text-[var(--chat-meta)]">
                                                {c.last_direction === 'out' && c.last_status && <span className="shrink-0"><Ticks status={c.last_status} /></span>}
                                                <span className="truncate">{c.preview}</span>
                                            </span>
                                            <span className="flex shrink-0 items-center gap-1 text-[var(--chat-meta)]">
                                                {c.muted && <BellOff className="size-3.5" aria-label={t('Muted')} />}
                                                {c.pinned && <Pin className="size-3.5 rotate-45" aria-label={t('Pinned')} />}
                                                {c.unread > 0 && <span className={cn('flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[11px] font-semibold text-white', c.muted ? 'bg-[var(--chat-meta)]' : 'bg-[var(--chat-unread)] dark:text-[#111b21]')} data-test="unread-badge">{c.unread}</span>}
                                            </span>
                                        </span>
                                        {(c.number_badge || c.labels.length > 0 || c.assigned_to || c.sla || c.status === 'snoozed') && (
                                            <span className="mt-1 flex min-w-0 items-center gap-1">
                                                <NumberBadge n={c.number_badge} />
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
                                {!selecting && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <button type="button" className="absolute top-9 right-3 rounded-full bg-card p-0.5 text-[var(--chat-meta)] opacity-0 shadow-sm group-hover/item:opacity-100 focus:opacity-100 data-[state=open]:opacity-100" aria-label={t('Chat options')} data-test="chat-item-menu">
                                                <ChevronDown className="size-4" />
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem onSelect={() => patchChat(c.id, { pinned: !c.pinned })}>{c.pinned ? <PinOff className="mr-2 size-4" /> : <Pin className="mr-2 size-4" />}{c.pinned ? t('Unpin chat') : t('Pin chat')}</DropdownMenuItem>
                                            {c.muted ? (
                                                <DropdownMenuItem onSelect={() => patchChat(c.id, { muted: null })}><Bell className="mr-2 size-4" />{t('Unmute notifications')}</DropdownMenuItem>
                                            ) : (
                                                <DropdownMenuSub>
                                                    <DropdownMenuSubTrigger><BellOff className="mr-2 size-4" />{t('Mute notifications')}</DropdownMenuSubTrigger>
                                                    <DropdownMenuSubContent>
                                                        <DropdownMenuItem onSelect={() => patchChat(c.id, { muted: '8h' })}>{t('8 hours')}</DropdownMenuItem>
                                                        <DropdownMenuItem onSelect={() => patchChat(c.id, { muted: '1w' })}>{t('1 week')}</DropdownMenuItem>
                                                        <DropdownMenuItem onSelect={() => patchChat(c.id, { muted: 'always' })}>{t('Always')}</DropdownMenuItem>
                                                    </DropdownMenuSubContent>
                                                </DropdownMenuSub>
                                            )}
                                            <DropdownMenuItem onSelect={() => patchChat(c.id, { starred: !c.starred })}><Star className="mr-2 size-4" />{c.starred ? t('Unstar') : t('Star')}</DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                            </li>
                        ))}
                        {conversations.next_page_url && (
                            <li ref={listSentinel} className="p-3 text-center">
                                <Button variant="ghost" size="sm" onClick={loadMoreChats}>
                                    {t('Load more')}
                                </Button>
                            </li>
                        )}
                    </ul>
                </aside>

                {/* Chat */}
                {active ? (
                    <section className="@container/chat relative flex min-w-0 flex-1 flex-col" aria-label={t('Chat')} data-test="chat-pane">
                        <header className="flex min-h-[60px] items-center gap-1.5 border-b bg-[var(--chat-panel)] px-2 py-1.5 sm:gap-2 sm:px-4">
                            <Button variant="ghost" size="icon" className="size-8 shrink-0 md:hidden" onClick={close} aria-label={t('Back')}>
                                <ArrowLeft className="size-4" />
                            </Button>
                            <button type="button" onClick={() => setProfile((p) => !p)} className="flex min-w-0 flex-1 items-center gap-2.5 text-left" aria-label={t('Contact details')} data-test="chat-header-contact">
                                <Avatar name={activeView.saved_name ?? active.name} phone={active.phone} photo={activeView.photo} className="size-10" />
                                <span className="min-w-0">
                                    <span className="flex items-center gap-1.5 truncate font-medium text-[var(--chat-ink)]">
                                        <span className="truncate">{shownName(activeView)}</span>
                                        {waAlias(activeView) && <span className="truncate text-xs font-normal text-[var(--chat-meta)]" data-test="wa-name">~ {waAlias(activeView)}</span>}
                                        {activeView.business && <BusinessBadge />}
                                        <KnownBadge safety={active.safety} />
                                        <SuspiciousFlag safety={active.safety} />
                                        {active.muted && <BellOff className="size-3.5 shrink-0 text-[var(--chat-meta)]" aria-label={t('Muted')} />}
                                    </span>
                                    {typingNow || presence ? (
                                        <PresenceLine presence={presence} />
                                    ) : (
                                        <span className="flex min-w-0 items-center gap-1.5 truncate text-xs text-[var(--chat-meta)]">
                                            <span className="truncate">{formatPhone(active.phone)}</span>
                                            {active.number_badge ? <NumberBadge n={active.number_badge} via={t('via')} /> : <span>{t('via :number', { number: active.number ?? '' })}</span>}
                                        </span>
                                    )}
                                    <NameMismatch safety={active.safety} />
                                    <span className="flex flex-wrap items-center gap-x-1.5 text-[11px] text-[var(--chat-meta)]">
                                        {active.number_status !== 'connected' && <span className="text-destructive-foreground">{t('number not connected')}</span>}
                                        {active.status !== 'open' && <span>{statusLabel[active.status]}{active.status === 'snoozed' && active.snoozed_until ? ` ${clock(active.snoozed_until)}` : ''}</span>}
                                        {active.csat && <span>{t('Rated :n/5', { n: active.csat })}</span>}
                                        <SlaBadge c={active} long />
                                    </span>
                                </span>
                            </button>
                            <Button variant="ghost" size="icon" className={cn('size-9 shrink-0', finding && 'bg-accent')} onClick={() => { setFinding((f) => !f); setFindTerm(''); setTimeout(() => findBox.current?.focus(), 0); }} aria-label={t('Search in chat')} title={t('Search in chat')} data-test="chat-search">
                                <Search className="size-5" />
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="sm" className="hidden shrink-0 @xl/chat:inline-flex" title={t('Assign')}>
                                        <UserRound className="size-4" />
                                        <span className="hidden max-w-24 truncate @3xl/chat:inline">{active.assigned_to ? (active.assigned_to.id === me.id ? t('You') : active.assigned_to.name) : t('Assign')}</span>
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
                                    <Button variant="ghost" size="icon" className="hidden size-9 shrink-0 @lg/chat:inline-flex" aria-label={t('Labels')}>
                                        <Tag className="size-4" />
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
                            {active.status !== 'resolved' ? (
                                <div className="flex shrink-0">
                                    <Button size="sm" variant="gradient" className="rounded-r-none px-2 sm:px-3" onClick={() => patch({ status: 'resolved' })} aria-label={t('Resolve')}>
                                        <CheckCircle2 className="size-3.5" />
                                        <span className="hidden @2xl/chat:inline">{t('Resolve')}</span>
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
                                <Button size="sm" variant="outline" className="shrink-0" onClick={() => patch({ status: 'open' })}>
                                    <RotateCcw className="size-3.5" />
                                    <span className="hidden @2xl/chat:inline">{t('Reopen')}</span>
                                </Button>
                            )}
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon" className="size-9 shrink-0" aria-label={t('Chat menu')} data-test="chat-menu">
                                        <MoreVertical className="size-5" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuItem onSelect={() => setProfile((p) => !p)}><Info className="mr-2 size-4" />{t('Contact info')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => patch({ assigned_to: me.id })}><UserRound className="mr-2 size-4" />{t('Assign to me')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => setTransferring(true)}><ArrowRightLeft className="mr-2 size-4" />{t('Transfer')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => patch({ starred: !active.starred })}><Star className={cn('mr-2 size-4', active.starred && 'fill-[var(--tile-amber)] text-[var(--tile-amber)]')} />{active.starred ? t('Unstar') : t('Star')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => patch({ pinned: !active.pinned })}>{active.pinned ? <PinOff className="mr-2 size-4" /> : <Pin className="mr-2 size-4" />}{active.pinned ? t('Unpin chat') : t('Pin chat')}</DropdownMenuItem>
                                    {active.muted ? (
                                        <DropdownMenuItem onSelect={() => patch({ muted: null })}><Bell className="mr-2 size-4" />{t('Unmute notifications')}</DropdownMenuItem>
                                    ) : (
                                        <DropdownMenuSub>
                                            <DropdownMenuSubTrigger><BellOff className="mr-2 size-4" />{t('Mute notifications')}</DropdownMenuSubTrigger>
                                            <DropdownMenuSubContent>
                                                <DropdownMenuItem onSelect={() => patch({ muted: '8h' })}>{t('8 hours')}</DropdownMenuItem>
                                                <DropdownMenuItem onSelect={() => patch({ muted: '1w' })}>{t('1 week')}</DropdownMenuItem>
                                                <DropdownMenuItem onSelect={() => patch({ muted: 'always' })}>{t('Always')}</DropdownMenuItem>
                                            </DropdownMenuSubContent>
                                        </DropdownMenuSub>
                                    )}
                                    {labels.length > 0 && (
                                        <DropdownMenuSub>
                                            <DropdownMenuSubTrigger><Tag className="mr-2 size-4" />{t('Labels')}</DropdownMenuSubTrigger>
                                            <DropdownMenuSubContent>
                                                {labels.map((l) => {
                                                    const on = active.labels.some((x) => x.id === l.id);

                                                    return (
                                                        <DropdownMenuCheckboxItem key={l.id} checked={on} onSelect={(e) => e.preventDefault()} onCheckedChange={() => patch({ labels: on ? active.labels.filter((x) => x.id !== l.id).map((x) => x.id) : [...active.labels.map((x) => x.id), l.id] })}>
                                                            <TagPill tag={l} />
                                                        </DropdownMenuCheckboxItem>
                                                    );
                                                })}
                                            </DropdownMenuSubContent>
                                        </DropdownMenuSub>
                                    )}
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Download transcript')}</DropdownMenuLabel>
                                    <DropdownMenuItem asChild><a href={`/live-chat/${active.id}/transcript?format=pdf`} data-test="transcript-menu"><Download className="mr-2 size-4" />PDF</a></DropdownMenuItem>
                                    <DropdownMenuItem asChild><a href={`/live-chat/${active.id}/transcript?format=txt`}><Download className="mr-2 size-4" />{t('Text (TXT)')}</a></DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button variant="ghost" size="icon" className={cn('hidden size-9 shrink-0 @md/chat:inline-flex', profile && 'bg-accent')} onClick={() => setProfile((p) => !p)} aria-label={t('Contact details')} aria-pressed={profile} data-test="chat-info">
                                <PanelRight className="size-5" />
                            </Button>
                        </header>

                        <RiskBanner safety={active.safety} />

                        {finding && (
                            <div className="flex items-center gap-2 border-b bg-card px-3 py-1.5" data-test="chat-search-bar">
                                <Search className="size-4 text-muted-foreground" />
                                <Input
                                    ref={findBox}
                                    value={findTerm}
                                    onChange={(e) => { setFindTerm(e.target.value); setFindIndex(0); }}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') setFindIndex((i) => (hits.length ? (i + 1) % hits.length : 0));
                                        if (e.key === 'Escape') { e.preventDefault(); setFinding(false); setFindTerm(''); }
                                    }}
                                    placeholder={t('Search messages')}
                                    className="h-8 flex-1 border-0 shadow-none focus-visible:ring-0"
                                    aria-label={t('Search messages')}
                                />
                                <span className="shrink-0 text-xs text-muted-foreground tabular">{findTerm.trim().length >= 2 ? (hits.length ? `${Math.min(findIndex, hits.length - 1) + 1}/${hits.length}` : t('No results')) : ''}</span>
                                <Button variant="ghost" size="icon" className="size-7" disabled={!hits.length} onClick={() => setFindIndex((i) => (i - 1 + hits.length) % hits.length)} aria-label={t('Previous')}><ChevronUp className="size-4" /></Button>
                                <Button variant="ghost" size="icon" className="size-7" disabled={!hits.length} onClick={() => setFindIndex((i) => (i + 1) % hits.length)} aria-label={t('Next')}><ChevronDown className="size-4" /></Button>
                                {more && <Button variant="ghost" size="sm" className="h-7 text-xs" onClick={loadOlder} disabled={loadingOlder}>{t('Search older')}</Button>}
                                <Button variant="ghost" size="icon" className="size-7" onClick={() => { setFinding(false); setFindTerm(''); }} aria-label={t('Close search')}><X className="size-4" /></Button>
                            </div>
                        )}

                        <div ref={stream} onScroll={onScroll} className="chat-wallpaper flex-1 overflow-x-hidden overflow-y-auto px-3 py-3 [overflow-wrap:anywhere] sm:px-[6%] lg:px-[8%]" aria-live="polite" data-test="chat-stream">
                            <div ref={topSentinel} />
                            {more && (
                                <div className="mb-2 text-center">
                                    <Button variant="outline" size="sm" className="rounded-full bg-card" onClick={loadOlder} disabled={loadingOlder}>
                                        {loadingOlder ? <Loader2 className="size-3.5 animate-spin" /> : null}
                                        {t('Load earlier messages')}
                                    </Button>
                                </div>
                            )}
                            <div className="mx-auto flex max-w-[920px] flex-col">
                                {stream_.length === 0 && <p className="mx-auto my-10 rounded-lg bg-[var(--chat-in)] px-4 py-2 text-center text-sm text-[var(--chat-meta)] shadow-sm">{t('No messages yet. Say hello!')}</p>}
                                {stream_.map((item, i) => {
                                    const prev = stream_[i - 1];
                                    const showDay = !prev || !sameDay(prev.at, item.at);
                                    const first = item.kind === 'msg' && (showDay || !prev || prev.kind !== 'msg' || prev.m.direction !== item.m.direction);

                                    return (
                                        <div key={item.kind + (item.kind === 'msg' ? item.m.id : item.n.id)} className={cn(item.kind === 'msg' && flash === item.m.id && 'rounded-lg bg-[color-mix(in_oklab,var(--chat-accent)_18%,transparent)] transition-colors')}>
                                            {showDay && (
                                                <div className="sticky top-1 z-10 my-2 text-center">
                                                    <span className="rounded-lg bg-[var(--chat-in)] px-3 py-1 text-[12.5px] text-[var(--chat-meta)] shadow-sm">{dayLabel(item.at, intl, t)}</span>
                                                </div>
                                            )}
                                            {item.kind === 'msg' && unreadFrom?.id === item.m.id && (
                                                <div className="my-2 bg-[color-mix(in_oklab,var(--chat-in)_70%,transparent)] py-1 text-center text-[12.5px] text-[var(--chat-meta)]" data-unread-divider data-test="unread-divider">
                                                    {t(':n unread messages', { n: unreadFrom.n })}
                                                </div>
                                            )}
                                            {item.kind === 'msg' ? (
                                                <>
                                                    <MessageBubble
                                                        m={item.m}
                                                        first={first}
                                                        grid={item.grid}
                                                        quoted={item.m.reply_to ? byId.get(item.m.reply_to) : null}
                                                        time={timeOf(item.m.created_at)}
                                                        highlight={finding ? findTerm.trim() : undefined}
                                                        onAction={onAction}
                                                        onOpenMedia={openMedia}
                                                        onQuote={jumpTo}
                                                    />
                                                    {item.m.direction === 'in' && item.m.body && props.aiReady && (
                                                        translations[item.m.id] ? (
                                                            <p className="mt-0.5 max-w-[78%] rounded-lg bg-[color-mix(in_oklab,var(--ai-from)_10%,var(--card))] px-2.5 py-1.5 text-xs"><Languages className="mr-1 inline size-3 text-ai" />{translations[item.m.id]}</p>
                                                        ) : (
                                                            <button type="button" className="w-fit px-1 text-[11px] text-[var(--chat-meta)] hover:text-ai" onClick={() => translate(item.m.id)}>{t('Translate')}</button>
                                                        )
                                                    )}
                                                </>
                                            ) : (
                                                <div className="my-2 ml-auto max-w-[min(78%,560px)] rounded-lg border border-[color-mix(in_oklab,var(--tile-amber)_45%,transparent)] bg-[var(--chat-note)] px-2.5 py-1.5 text-sm text-[var(--chat-ink)] shadow-sm" data-test="note-bubble">
                                                    <p className="mb-0.5 flex items-center gap-1 text-[11px] font-medium text-[color-mix(in_oklab,var(--tile-amber)_70%,var(--chat-ink))]">
                                                        <StickyNote className="size-3" />
                                                        {t('Internal note')} · {item.n.user}
                                                    </p>
                                                    <p className="whitespace-pre-wrap">{item.n.body}</p>
                                                    <p className="mt-0.5 text-right text-[11px] text-[var(--chat-meta)]">{timeOf(item.n.created_at)}</p>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                        {!atBottom && (
                            <button type="button" onClick={toBottom} className="absolute right-4 bottom-24 z-20 flex size-10 items-center justify-center rounded-full bg-card text-[var(--chat-meta)] shadow-md" aria-label={t('Scroll to the latest message')} data-test="scroll-bottom">
                                <ChevronsDown className="size-5" />
                                {newCount > 0 && <span className="absolute -top-1.5 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-[var(--chat-unread)] px-1 text-[11px] font-semibold text-white dark:text-[#111b21]">{newCount}</span>}
                            </button>
                        )}

                        <footer className="bg-[var(--chat-panel)] px-2 py-2 sm:px-4">
                            {active.opted_out && mode === 'reply' && <p className="mb-2 rounded-lg bg-destructive/10 px-3 py-2 text-xs text-destructive-foreground">{t('This contact opted out. Replies are blocked until they are opted back in.')}</p>}
                            {replyTo && (
                                <div className="mb-2 flex items-start gap-2 rounded-lg border-l-4 border-[var(--chat-accent)] bg-card px-3 py-2 text-xs">
                                    <span className="min-w-0 flex-1">
                                        <span className="font-medium text-[var(--chat-accent)]">{replyTo.direction === 'out' ? t('You') : active.name || t('Them')}</span>
                                        <span className="line-clamp-1 text-muted-foreground">{replyTo.interactive?.body ?? replyTo.body ?? `[${replyTo.type}]`}</span>
                                    </span>
                                    <button type="button" onClick={() => setReplyTo(null)} aria-label={t('Cancel reply')}>
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            )}
                            {media && (
                                <div className="mb-2 inline-flex items-center gap-2 rounded-lg border bg-card px-2 py-1 text-xs">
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
                            <div className="mb-1.5 flex items-center gap-1">
                                <div role="tablist" aria-label={t('Reply or internal note')} className="flex overflow-hidden rounded-full border bg-card text-[11px]">
                                    <button type="button" role="tab" aria-selected={mode === 'reply'} onClick={() => setMode('reply')} className={cn('px-2.5 py-0.5', mode === 'reply' && 'bg-[color-mix(in_oklab,var(--chat-accent)_18%,transparent)] font-medium')}>
                                        {t('Reply')}
                                    </button>
                                    <button type="button" role="tab" aria-selected={mode === 'note'} onClick={() => setMode('note')} className={cn('px-2.5 py-0.5', mode === 'note' && 'bg-[var(--chat-note)] font-medium')} data-test="note-toggle">
                                        {t('Internal note')}
                                    </button>
                                </div>
                                {mode === 'reply' && <AiAssistMenu text={text} onResult={setText} onError={setError} />}
                                {mode === 'reply' && active.number_badge && (
                                    <span className="ml-auto truncate text-[11px] text-[var(--chat-meta)]" data-test="composer-sending-from">
                                        {t('Sending from')} <NumberBadge n={active.number_badge} />
                                    </span>
                                )}
                                {mode === 'reply' && props.aiReady && (
                                    <Button type="button" variant="ghost" size="icon" className="size-7 text-ai" onClick={suggest} disabled={suggesting} aria-label={t('Suggest a reply (AI)')} title={t('Suggest a reply (AI)')}>
                                        {suggesting ? <Loader2 className="size-4 animate-spin" /> : <WandSparkles className="size-4" />}
                                    </Button>
                                )}
                            </div>
                            <div className="flex items-end gap-1">
                                {recorder.recording ? (
                                    <RecordingBar seconds={recorder.seconds} onCancel={recorder.cancel} onStop={recorder.stop} />
                                ) : (
                                    <>
                                        <EmojiPicker onPick={(e) => setText((x) => x + e)} />
                                        {mode === 'reply' && <StickerTray disabled={!canReply || sending} onSend={(st) => send(undefined, { sticker_id: st.id })} />}
                                        {mode === 'reply' && (
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button type="button" variant="ghost" size="icon" className="size-10 shrink-0 rounded-full" aria-label={t('Attach')} data-test="composer-attach">
                                                        <Plus className="size-6" />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="start" side="top" className="w-56">
                                                    <DropdownMenuItem onSelect={() => setPicking(['image', 'video'])}><ImageIcon className="mr-2 size-4 text-[#007bfc]" />{t('Photos & videos')}</DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => setPicking(['document'])}><FileText className="mr-2 size-4 text-[#7f66ff]" />{t('Document')}</DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => setPicking(['audio'])}><Headphones className="mr-2 size-4 text-[#fa6533]" />{t('Audio')}</DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => setCarding(true)}><Contact className="mr-2 size-4 text-[#009de2]" />{t('Contact')}</DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => setLocating(true)}><MapPin className="mr-2 size-4 text-[#00a884]" />{t('Location')}</DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => setComposing(true)} data-test="composer-interactive"><ListChecks className="mr-2 size-4 text-[#d3396d]" />{t('Interactive (buttons, list, link)')}</DropdownMenuItem>
                                                    <DropdownMenuSub>
                                                        <DropdownMenuSubTrigger><LayoutTemplate className="mr-2 size-4 text-[#ffbc38]" />{t('Template')}</DropdownMenuSubTrigger>
                                                        <DropdownMenuSubContent className="max-h-72 overflow-y-auto">
                                                            {templates.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{t('No templates yet.')}</p>}
                                                            {templates.map((tp) => (
                                                                <DropdownMenuItem key={tp.id} onSelect={() => confirm(t('Send ":name" now?', { name: tp.name })) && send(tp.id)}>
                                                                    {tp.name}
                                                                </DropdownMenuItem>
                                                            ))}
                                                        </DropdownMenuSubContent>
                                                    </DropdownMenuSub>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        )}
                                        <Textarea
                                            ref={composer}
                                            value={text}
                                            onChange={(e) => onType(e.target.value)}
                                            onKeyDown={onKey}
                                            rows={1}
                                            disabled={!canReply}
                                            placeholder={mode === 'note' ? t('Internal note — @name mentions a teammate') : t('Type a message — / for quick replies')}
                                            className={cn('field-sizing-content max-h-36 min-h-10 flex-1 resize-none rounded-lg border-0 px-3 py-2.5 text-[15px] shadow-none focus-visible:ring-0', mode === 'note' ? 'bg-[var(--chat-note)]' : 'bg-card')}
                                            aria-label={mode === 'note' ? t('Internal note') : t('Message')}
                                            data-test="composer-input"
                                        />
                                        {mode === 'reply' && !text.trim() && !media ? (
                                            <MicButton onClick={recorder.start} />
                                        ) : (
                                            <Button type="button" size="icon" className={cn('size-10 shrink-0 rounded-full', mode === 'note' ? 'bg-[var(--tile-amber)] text-black hover:bg-[var(--tile-amber)]/90' : 'bg-[var(--chat-accent)] text-white hover:bg-[var(--chat-accent)]/90')} onClick={() => send()} disabled={sending} aria-label={mode === 'note' ? t('Add note') : t('Send')} data-test="composer-send">
                                                {sending ? <Loader2 className="size-4 animate-spin" /> : mode === 'note' ? <StickyNote className="size-4" /> : <Send className="size-4" />}
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                            {error && <p className="mt-1.5 text-xs text-destructive-foreground" role="alert">{error}</p>}
                        </footer>
                    </section>
                ) : (
                    <section className="chat-wallpaper hidden flex-1 items-center justify-center md:flex">
                        <div className="rounded-2xl bg-card/90 p-6 shadow-sm">
                            <EmptyState illustration="chat" title={t('Pick a conversation')} description={t('Messages to all your numbers arrive here in real time.')} className="border-0 bg-transparent" />
                        </div>
                    </section>
                )}

                {/* Contact / CRM pane: beside the chat on wide screens, over it on small ones */}
                {active && profile && (
                    <aside className="absolute inset-y-0 right-0 z-30 flex w-full max-w-sm shrink-0 flex-col gap-4 overflow-y-auto border-l bg-card p-4 shadow-xl lg:static lg:z-auto lg:w-80 lg:shadow-none 2xl:w-96" aria-label={t('Contact details')} data-test="crm-panel">
                        <div className="flex items-center gap-2">
                            <Button variant="ghost" size="icon" className="size-8" onClick={() => setProfile(false)} aria-label={t('Close contact details')}>
                                <X className="size-4" />
                            </Button>
                            <span className="font-medium">{t('Contact info')}</span>
                        </div>
                        <div className="flex flex-col items-center gap-1 text-center">
                            <button type="button" onClick={() => activeView.photo && setEnlarged(activeView.photo)} className={cn(!activeView.photo && 'cursor-default')} aria-label={t('Enlarge photo')}>
                                <Avatar name={activeView.saved_name ?? active.name} phone={active.phone} photo={activeView.photo} className="size-28 text-2xl" />
                            </button>
                            <span className="flex items-center gap-1.5 text-lg font-medium">{shownName(activeView)}{activeView.business && <BusinessBadge />}</span>
                            {waAlias(activeView) && <span className="text-sm text-muted-foreground" data-test="wa-name">~ {waAlias(activeView)}</span>}
                            <span className="flex items-center gap-1.5 text-sm text-muted-foreground">{formatPhone(active.phone)}<NumberBadge n={active.number_badge} /></span>
                            {active.contact?.wa_about && <span className="mt-1 text-sm whitespace-pre-line text-[var(--chat-ink)]" data-test="wa-about">{active.contact.wa_about}</span>}
                            {active.contact?.first_messaged_at && <span className="text-xs text-muted-foreground">{t('First messaged you on :date', { date: new Intl.DateTimeFormat(intl, { dateStyle: 'medium' }).format(new Date(active.contact.first_messaged_at)) })}</span>}
                            <div className="mt-2 w-full text-left">
                                <IdentityHistory safety={active.safety} />
                            </div>
                        </div>
                        {active.contact?.wa_business_info && Object.keys(active.contact.wa_business_info).length > 0 && (
                            <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 rounded-lg border p-3 text-xs" data-test="business-details">
                                {(['category', 'description', 'website', 'email', 'address'] as const).map((k) => {
                                    const v = active.contact?.wa_business_info?.[k];
                                    if (!v) return null;
                                    const label = { category: t('Category'), description: t('About the business'), website: t('Website'), email: t('Email'), address: t('Address') }[k];

                                    return [
                                        <dt key={k + 'k'} className="text-muted-foreground">{label}</dt>,
                                        <dd key={k} className="break-words">{k === 'website' && /^https?:\/\//i.test(v) ? <a href={v} target="_blank" rel="noopener noreferrer nofollow" className="underline">{v}</a> : v}</dd>,
                                    ];
                                })}
                            </dl>
                        )}
                        {active.contact?.opted_out && <Badge variant="destructive" className="w-fit">{t('Opted out')}</Badge>}
                        {active.other_chats.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1 text-xs" data-test="also-chatting-on">
                                <span className="text-muted-foreground">{t('Also chatting on:')}</span>
                                {active.other_chats.map((o) => (
                                    <button key={o.id} type="button" onClick={() => open(o.id)} className="inline-flex items-center gap-1 hover:opacity-80" title={t('Open that chat')}>
                                        <NumberBadge n={o.number_badge} />
                                        {o.unread > 0 && <span className="tabular text-[10px] font-semibold text-[var(--chat-unread)]">{o.unread}</span>}
                                    </button>
                                ))}
                            </div>
                        )}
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
            <MediaPicker open={picking !== null} onOpenChange={(o) => !o && setPicking(null)} kinds={picking ?? ['image', 'video', 'audio', 'document']} onPick={setMedia} />
            <Lightbox items={gallery} index={viewer} onClose={() => setViewer(null)} onIndex={setViewer} />
            <Dialog open={enlarged !== null} onOpenChange={(o) => !o && setEnlarged(null)}>
                <DialogContent className="max-w-md p-2">
                    <DialogTitle className="sr-only">{t('Profile photo')}</DialogTitle>
                    {enlarged && <img src={enlarged} alt="" className="w-full rounded-md" />}
                </DialogContent>
            </Dialog>
            {forwarding && <ForwardDialog chats={list.filter((c) => c.id !== activeId)} busy={forwardBusy} error={forwardError} onClose={() => setForwarding(null)} onSubmit={forward} />}
            {info && <MessageInfoDialog m={info} onClose={() => setInfo(null)} format={fullTime} />}
            {locating && <LocationDialog onClose={() => setLocating(false)} onSubmit={(l) => { setLocating(false); send(undefined, { location: l }); }} />}
            {carding && <ContactCardDialog onClose={() => setCarding(false)} onSubmit={(c) => { setCarding(false); send(undefined, { contact_card: c }); }} />}
            {transferring && active && <TransferDialog members={members} current={active.assigned_to?.id ?? null} onClose={() => setTransferring(false)} onSubmit={(to, note) => { patch({ assigned_to: to, note }); setTransferring(false); }} />}
            {snoozing && active && <SnoozeDialog onClose={() => setSnoozing(false)} onSubmit={(at) => { patch({ status: 'snoozed', snoozed_until: at }); setSnoozing(false); }} />}
        </>
    );
}

/** "Today" / "Yesterday" / weekday this week / the date. */
function dayLabel(iso: string, intl: string, t: (k: string) => string): string {
    const d = new Date(iso);
    const today = new Date();
    const days = Math.round((new Date(today.toDateString()).getTime() - new Date(d.toDateString()).getTime()) / 86400000);
    if (days === 0) return t('Today');
    if (days === 1) return t('Yesterday');
    if (days < 7) return new Intl.DateTimeFormat(intl, { weekday: 'long' }).format(d);

    return new Intl.DateTimeFormat(intl, { dateStyle: 'medium' }).format(d);
}

InboxPage.layout = { breadcrumbs: [{ title: 'Live Chat', href: '/live-chat' }] };

export default withContactDrawer(InboxPage);
