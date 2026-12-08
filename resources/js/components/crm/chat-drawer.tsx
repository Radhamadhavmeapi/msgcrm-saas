import { Link, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { AlarmClock, CheckCheck, ExternalLink, LayoutTemplate, Loader2, Paperclip, RotateCcw, Send, UserRound, X } from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import type { ChatMessage } from '@/components/inbox/message-bubble';
import { MessageBubble } from '@/components/inbox/message-bubble';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { Button } from '@/components/ui/button';
import { Drawer, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson, xsrfToken } from '@/lib/http';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Conv = {
    id: number;
    name: string | null;
    phone: string;
    number: string | null;
    number_status: string | null;
    status?: 'open' | 'pending' | 'snoozed' | 'resolved';
    snoozed_until?: string | null;
    assigned_to?: { id: number; name: string } | null;
};
type QuickReply = { id: number; shortcut: string; title: string; body: string; media: MediaItem | null };
type Thread = {
    conversation: Conv;
    messages: ChatMessage[];
    opted_out: boolean;
    quick_replies?: QuickReply[];
    templates?: { id: number; name: string; type: string }[];
    members?: { id: number; name: string }[];
};

/**
 * The WhatsApp chat with a contact: messages (live), and a reply box with quick replies ("/"), templates and
 * attachments. Sending goes through Live Chat's own endpoint (POST /live-chat/{conversation}/messages), so it uses the
 * contact's existing conversation and its connected number, exactly as in Live Chat. With `manage`, the header also
 * assigns the chat and closes / snoozes / reopens it. Opening it does not mark the chat read (only replying does), so
 * the unread dot on cards keeps its meaning. Used by the deal drawer's Chat tab and by ChatDrawer.
 */
export function ChatThread({ contactId, manage = true, className }: { contactId: number; manage?: boolean; className?: string }) {
    const { t, locale } = useTrans();
    const page = usePage<{ workspace?: { id: number }; auth?: { user?: { id: number } } }>().props;
    const me = page.auth?.user?.id;
    const [thread, setThread] = useState<Thread | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [text, setText] = useState('');
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const [sending, setSending] = useState(false);
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setThread(null);
        setError(null);
        fetch(`/live-chat/contact/${contactId}?composer=1`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(async (r) => (r.ok ? setThread((await r.json()) as Thread) : setError((await r.json().catch(() => null))?.message ?? t('Could not open the chat.'))))
            .catch(() => setError(t('Could not open the chat.')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [contactId]);

    // Block body: in current Chromium scrollIntoView() returns a Promise, which React would take as a cleanup function.
    useEffect(() => {
        end.current?.scrollIntoView({ block: 'nearest' });
    }, [thread?.messages.length]);

    useEcho<{ conversation: { id: number }; message: ChatMessage | null }>(
        page.workspace?.live_channel ?? `workspace.${page.workspace?.id ?? 0}`,
        '.inbox.updated',
        (e) => {
            if (!e.message || e.conversation.id !== thread?.conversation.id) return;
            setThread((th) => (th ? { ...th, messages: th.messages.some((m) => m.id === e.message!.id) ? th.messages.map((m) => (m.id === e.message!.id ? e.message! : m)) : [...th.messages, e.message!] } : th));
        },
        [page.workspace?.id, thread?.conversation.id],
    );

    const replies = thread?.quick_replies ?? [];
    const slash = text.startsWith('/') ? text.slice(1).toLowerCase() : null;
    const matches = slash !== null ? replies.filter((r) => r.shortcut.toLowerCase().includes(slash) || r.title.toLowerCase().includes(slash)).slice(0, 6) : [];
    const conv = thread?.conversation;
    const canSend = !!thread && !thread.opted_out && conv?.number_status === 'connected';

    const send = async (template?: number) => {
        if (!thread || sending || (!template && !text.trim() && !media)) return;
        setSending(true);
        setError(null);
        const res = await postJson<{ message: ChatMessage }>(`/live-chat/${thread.conversation.id}/messages`, { text: template ? null : text, media_id: template ? null : (media?.id ?? null), template_id: template ?? null });
        setSending(false);
        if (!res.ok) {
            setError(firstError(res.data, t('Not sent.')));
            return;
        }
        setText('');
        setMedia(null);
        setThread((th) => (th && !th.messages.some((m) => m.id === res.data.message.id) ? { ...th, messages: [...th.messages, res.data.message] } : th));
    };

    const update = async (data: Record<string, unknown>) => {
        if (!conv) return;
        const r = await fetch(`/live-chat/${conv.id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify(data),
        });
        const body = await r.json().catch(() => ({}));
        if (!r.ok) {
            setError(firstError(body, t('Could not update the chat.')));
            return;
        }
        setThread((th) => (th ? { ...th, conversation: { ...th.conversation, ...body.conversation } } : th));
    };

    const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (matches.length && (e.key === 'Tab' || e.key === 'Enter')) {
            e.preventDefault();
            setText(matches[0].body);
            matches[0].media && setMedia(matches[0].media);
            return;
        }
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            void send();
        }
    };
    const clock = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
    const at = (hours: number) => new Date(Date.now() + hours * 3600_000).toISOString();
    const tomorrow9 = () => {
        const d = new Date();
        d.setDate(d.getDate() + 1);
        d.setHours(9, 0, 0, 0);
        return d.toISOString();
    };

    return (
        <div className={cn('flex min-h-0 min-w-0 flex-col', className)} data-test="chat-thread">
            {manage && conv && (
                <div className="flex min-w-0 flex-wrap items-center gap-1.5 border-b px-3 py-2 text-xs">
                    <span className="min-w-0 flex-1 truncate text-muted-foreground">
                        {formatPhone(conv.phone)} · {conv.number ?? t('No number')}
                        {conv.status && conv.status !== 'open' && <> · {conv.status === 'snoozed' && conv.snoozed_until ? t('Snoozed until :at', { at: clock(conv.snoozed_until) }) : conv.status === 'resolved' ? t('Closed') : t('Pending')}</>}
                    </span>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button size="sm" variant="ghost" className="h-7 gap-1 px-2 text-xs" data-test="chat-assign">
                                <UserRound className="size-3.5" />
                                <span className="max-w-24 truncate">{conv.assigned_to ? (conv.assigned_to.id === me ? t('You') : conv.assigned_to.name) : t('Assign')}</span>
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            {me && <DropdownMenuItem onSelect={() => update({ assigned_to: me })}>{t('Assign to me')}</DropdownMenuItem>}
                            <DropdownMenuSeparator />
                            {(thread?.members ?? []).map((m) => (
                                <DropdownMenuItem key={m.id} onSelect={() => update({ assigned_to: m.id })}>
                                    {m.name}
                                </DropdownMenuItem>
                            ))}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem onSelect={() => update({ assigned_to: null })}>{t('Unassign')}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {conv.status === 'resolved' || conv.status === 'snoozed' ? (
                        <Button size="sm" variant="ghost" className="h-7 gap-1 px-2 text-xs" onClick={() => update({ status: 'open' })}>
                            <RotateCcw className="size-3.5" />
                            {t('Reopen')}
                        </Button>
                    ) : (
                        <>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button size="sm" variant="ghost" className="h-7 gap-1 px-2 text-xs" data-test="chat-snooze">
                                        <AlarmClock className="size-3.5" />
                                        {t('Snooze')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem onSelect={() => update({ status: 'snoozed', snoozed_until: at(1) })}>{t('1 hour')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => update({ status: 'snoozed', snoozed_until: at(4) })}>{t('4 hours')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => update({ status: 'snoozed', snoozed_until: tomorrow9() })}>{t('Tomorrow 9 am')}</DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => update({ status: 'snoozed', snoozed_until: at(24 * 7) })}>{t('1 week')}</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button size="sm" variant="ghost" className="h-7 gap-1 px-2 text-xs" onClick={() => update({ status: 'resolved' })} data-test="chat-close">
                                <CheckCheck className="size-3.5" />
                                {t('Close')}
                            </Button>
                        </>
                    )}
                    <Link href={`/live-chat?c=${conv.id}`} className="inline-flex shrink-0 items-center gap-1 text-brand" aria-label={t('Open in Live Chat')} title={t('Open in Live Chat')}>
                        <ExternalLink className="size-3.5" />
                    </Link>
                </div>
            )}
            <div className="chat-wallpaper min-h-48 flex-1 overflow-x-hidden overflow-y-auto p-3 [overflow-wrap:anywhere]" data-test="chat-messages">
                {!thread && !error && <Loader2 className="mx-auto mt-10 size-5 animate-spin text-muted-foreground" />}
                {thread?.messages.length === 0 && <p className="mt-10 text-center text-sm text-muted-foreground">{t('No messages yet. Say hello!')}</p>}
                {thread?.messages.map((m, i, all) => (
                    <MessageBubble
                        key={m.id}
                        m={m}
                        first={i === 0 || all[i - 1].direction !== m.direction}
                        onAction={(a, msg) => a === 'copy' && navigator.clipboard?.writeText(msg.body ?? '')}
                        onOpenMedia={(media) => window.open(media.url, '_blank', 'noopener')}
                        time={clock(m.created_at)}
                    />
                ))}
                <div ref={end} />
            </div>
            {error && <p className="border-t bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
            <div className="border-t p-2">
                {media && (
                    <div className="mb-2 inline-flex max-w-full items-center gap-2 rounded-lg border px-2 py-1 text-xs">
                        <Paperclip className="size-3 shrink-0" />
                        <span className="truncate">{media.name}</span>
                        <button type="button" onClick={() => setMedia(null)} aria-label={t('Remove attachment')}>
                            <X className="size-3" />
                        </button>
                    </div>
                )}
                {matches.length > 0 && (
                    <ul className="mb-2 overflow-hidden rounded-xl border bg-popover text-sm shadow-lg" role="listbox" aria-label={t('Quick replies')}>
                        {matches.map((r, i) => (
                            <li key={r.id}>
                                <button type="button" className={cn('flex w-full min-w-0 gap-2 px-3 py-2 text-left hover:bg-accent', i === 0 && 'bg-accent/60')} onClick={() => (setText(r.body), r.media && setMedia(r.media))}>
                                    <code className="shrink-0 text-xs text-brand">/{r.shortcut}</code>
                                    <span className="truncate text-muted-foreground">{r.body}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <form
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        void send();
                    }}
                    className="flex items-end gap-1.5"
                    data-test="chat-reply-box"
                >
                    <div className="flex shrink-0">
                        <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => setPicking(true)} disabled={!canSend} aria-label={t('Attach')}>
                            <Paperclip className="size-4" />
                        </Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button type="button" variant="ghost" size="icon" className="size-8" disabled={!canSend} aria-label={t('Send a template')}>
                                    <LayoutTemplate className="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="max-h-72 overflow-y-auto">
                                <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Send a template')}</DropdownMenuLabel>
                                {(thread?.templates ?? []).length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{t('No templates yet.')}</p>}
                                {(thread?.templates ?? []).map((tp) => (
                                    <DropdownMenuItem key={tp.id} onSelect={() => confirm(t('Send ":name" now?', { name: tp.name })) && send(tp.id)}>
                                        {tp.name}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                    <Textarea
                        rows={2}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        onKeyDown={onKey}
                        placeholder={thread?.opted_out ? t('This contact opted out.') : t('Type a message — / for quick replies')}
                        disabled={!canSend}
                        aria-label={t('Message')}
                        className="max-h-40 min-h-0 min-w-0 flex-1 resize-none"
                    />
                    <Button type="submit" size="icon" variant="gradient" disabled={sending || (!text.trim() && !media) || !canSend} aria-label={t('Send')} data-test="chat-send">
                        {sending ? <Loader2 className="animate-spin" /> : <Send />}
                    </Button>
                </form>
                {thread && conv?.number_status !== 'connected' && <p className="px-1 pt-1.5 text-xs text-muted-foreground">{t('This number is not connected. Reconnect it to reply.')}</p>}
            </div>
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image', 'video', 'audio', 'document']} onPick={(m) => (setMedia(m), setPicking(false))} />
        </div>
    );
}

/** Live WhatsApp chat with a contact in a side drawer (pipeline board, deal page, contact view). Replies go through Live Chat. */
export function ChatDrawer({ contactId, title, onClose }: { contactId: number | null; title?: string; onClose: () => void }) {
    const { t } = useTrans();

    return (
        <Drawer open={contactId !== null} onOpenChange={(o) => !o && onClose()}>
            <DrawerContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <DrawerHeader className="border-b">
                    <DrawerTitle className="truncate">{title || t('WhatsApp chat')}</DrawerTitle>
                    <DrawerDescription className="sr-only">{t('WhatsApp chat')}</DrawerDescription>
                </DrawerHeader>
                {contactId !== null && <ChatThread contactId={contactId} className="flex-1" />}
            </DrawerContent>
        </Drawer>
    );
}
