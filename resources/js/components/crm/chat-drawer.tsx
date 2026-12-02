import { Link, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { ExternalLink, Loader2, Send } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import type { ChatMessage } from '@/components/inbox/message-bubble';
import { MessageBubble } from '@/components/inbox/message-bubble';
import { Button } from '@/components/ui/button';
import { Drawer, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { formatPhone } from '@/lib/phone';

type Thread = { conversation: { id: number; name: string | null; phone: string; number: string | null; number_status: string | null }; messages: ChatMessage[]; opted_out: boolean };

/** Live WhatsApp chat with a contact in a side drawer (pipeline board, deal page). Replies go through Live Chat. */
export function ChatDrawer({ contactId, title, onClose }: { contactId: number | null; title?: string; onClose: () => void }) {
    const { t, locale } = useTrans();
    const workspace = usePage<{ workspace?: { id: number } }>().props.workspace;
    const [thread, setThread] = useState<Thread | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setThread(null);
        setError(null);
        if (!contactId) return;
        fetch(`/live-chat/contact/${contactId}`, { headers: { Accept: 'application/json' } })
            .then(async (r) => (r.ok ? setThread(await r.json()) : setError((await r.json().catch(() => null))?.message ?? t('Could not open the chat.'))))
            .catch(() => setError(t('Could not open the chat.')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [contactId]);

    useEffect(() => end.current?.scrollIntoView({ block: 'end' }), [thread?.messages.length]);

    useEcho<{ conversation: { id: number }; message: ChatMessage | null }>(
        `workspace.${workspace?.id ?? 0}`,
        '.inbox.updated',
        (e) => {
            if (!e.message || e.conversation.id !== thread?.conversation.id) return;
            setThread((th) => (th ? { ...th, messages: th.messages.some((m) => m.id === e.message!.id) ? th.messages.map((m) => (m.id === e.message!.id ? e.message! : m)) : [...th.messages, e.message!] } : th));
        },
        [workspace?.id, thread?.conversation.id],
    );

    const send = async (e: FormEvent) => {
        e.preventDefault();
        if (!thread || !text.trim()) return;
        setSending(true);
        const res = await postJson<{ message: ChatMessage }>(`/live-chat/${thread.conversation.id}/messages`, { text });
        setSending(false);
        if (res.ok) {
            setText('');
            setThread((th) => (th && !th.messages.some((m) => m.id === res.data.message.id) ? { ...th, messages: [...th.messages, res.data.message] } : th));
        } else {
            setError(res.data.errors?.text?.[0] ?? res.data.message ?? t('Not sent.'));
        }
    };
    const clock = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));

    return (
        <Drawer open={contactId !== null} onOpenChange={(o) => !o && onClose()}>
            <DrawerContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <DrawerHeader className="border-b">
                    <DrawerTitle className="truncate">{title || (thread ? thread.conversation.name || formatPhone(thread.conversation.phone) : t('WhatsApp chat'))}</DrawerTitle>
                    <DrawerDescription className="flex items-center justify-between gap-2">
                        <span className="truncate">{thread ? `${formatPhone(thread.conversation.phone)} · ${thread.conversation.number ?? ''}` : ''}</span>
                        {thread && (
                            <Link href={`/live-chat?c=${thread.conversation.id}`} className="inline-flex shrink-0 items-center gap-1 text-xs text-brand">
                                {t('Open in Live Chat')}
                                <ExternalLink className="size-3" />
                            </Link>
                        )}
                    </DrawerDescription>
                </DrawerHeader>
                <div className="flex-1 space-y-2 overflow-y-auto bg-[#efeae2] p-3 dark:bg-[#0b141a]">
                    {!thread && !error && <Loader2 className="mx-auto mt-10 size-5 animate-spin text-muted-foreground" />}
                    {thread?.messages.length === 0 && <p className="mt-10 text-center text-sm text-muted-foreground">{t('No messages yet. Say hello!')}</p>}
                    {thread?.messages.map((m) => <MessageBubble key={m.id} m={m} onReply={() => undefined} time={clock(m.created_at)} />)}
                    <div ref={end} />
                </div>
                {error && <p className="border-t bg-destructive/10 px-4 py-2 text-sm">{error}</p>}
                <form onSubmit={send} className="flex items-end gap-2 border-t p-3">
                    <Textarea
                        rows={2}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && !e.shiftKey && (e.preventDefault(), void send(e))}
                        placeholder={thread?.opted_out ? t('This contact opted out.') : t('Type a message')}
                        disabled={!thread || thread.opted_out || thread.conversation.number_status !== 'connected'}
                        aria-label={t('Message')}
                        className="min-h-0 resize-none"
                    />
                    <Button type="submit" size="icon" variant="gradient" disabled={sending || !text.trim() || !thread} aria-label={t('Send')}>
                        {sending ? <Loader2 className="animate-spin" /> : <Send />}
                    </Button>
                </form>
                {thread && thread.conversation.number_status !== 'connected' && <p className="px-3 pb-3 text-xs text-muted-foreground">{t('This number is not connected. Reconnect it to reply.')}</p>}
            </DrawerContent>
        </Drawer>
    );
}
