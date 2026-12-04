import { AlertTriangle, Bot, Check, CheckCheck, ChevronDown, Clock, Copy, Forward, Info, Reply, SmilePlus, Star, Trash2 } from 'lucide-react';
import type { ContactMeta, LocationMeta } from '@/components/inbox/chat-media';
import { ContactCard, DocumentCard, LinkPreview, LocationCard, MediaGrid, MediaThumb, VoiceNote } from '@/components/inbox/chat-media';
import type { InteractiveData } from '@/components/inbox/interactive-card';
import { DeliveryNote, InteractiveCard, sentAsText } from '@/components/inbox/interactive-card';
import type { MediaItem } from '@/components/messaging/media-picker';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';
import { waFormat } from '@/lib/template';
import { cn } from '@/lib/utils';

export type ChatMessage = {
    id: number;
    direction: 'in' | 'out';
    type: string;
    body: string | null;
    /** Readable stand-in when there is no text (e.g. "List menu (content not saved)"). */
    label?: string | null;
    /** Buttons / list / CTA or a menu reply: drawn like WhatsApp. */
    interactive?: InteractiveData | null;
    /** Location pin or contact card. */
    meta?: (LocationMeta & ContactMeta) | null;
    reactions?: { me?: string; them?: string } | null;
    starred?: boolean;
    sent_at?: string | null;
    delivered_at?: string | null;
    read_at?: string | null;
    status: string;
    source: string | null;
    wa_message_id: string | null;
    reply_to: number | null;
    sender: string | null;
    media: MediaItem | null;
    created_at: string;
};

export type BubbleAction = 'reply' | 'react' | 'forward' | 'copy' | 'star' | 'hide' | 'info';

export const QUICK_REACTIONS = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

export function Ticks({ status }: { status: string }) {
    if (status === 'failed') {
        return <AlertTriangle className="size-3.5 text-destructive-foreground" aria-label="failed" />;
    }

    if (status === 'read') {
        return <CheckCheck className="size-4 text-[#53bdeb]" aria-label="read" />;
    }

    if (status === 'delivered') {
        return <CheckCheck className="size-4" aria-label="delivered" />;
    }

    if (status === 'sent') {
        return <Check className="size-4" aria-label="sent" />;
    }

    return <Clock className="size-3" aria-label="pending" />;
}

/** waFormat HTML with the search term marked (text outside tags only). */
function marked(html: string, term?: string): string {
    if (!term || term.length < 2) return html;
    const re = new RegExp(`(${term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');

    return html.replace(/(^|>)([^<]+)/g, (_, a: string, txt: string) => a + txt.replace(re, '<mark class="rounded bg-yellow-300/80 px-0.5 text-inherit">$1</mark>'));
}

type Props = {
    m: ChatMessage;
    quoted?: ChatMessage | null;
    time: string;
    /** First message of a run from the same side: gets the tail. */
    first?: boolean;
    /** Pictures sent together with this one (drawn as a grid). */
    grid?: MediaItem[];
    highlight?: string;
    onAction: (action: BubbleAction, m: ChatMessage, emoji?: string) => void;
    onOpenMedia: (media: MediaItem) => void;
    onQuote?: (id: number) => void;
};

export function MessageBubble({ m, quoted, time, first = true, grid, highlight, onAction, onOpenMedia, onQuote }: Props) {
    const { t } = useTrans();
    const out = m.direction === 'out';
    // Our menu that went out as the text menu: show the text the customer saw (+ a note); otherwise draw the menu.
    const card = m.interactive && !sentAsText(m.interactive) ? m.interactive : null;
    const mediaTypes = ['image', 'video', 'audio', 'ptt', 'document', 'sticker'];
    const isMediaType = mediaTypes.includes(m.type);
    const placeholder = m.body === `[${m.type}]` || (m.body?.startsWith('📍') && m.meta?.lat !== undefined) || (m.body?.startsWith('👤') && m.meta?.name !== undefined && m.meta?.lat === undefined);
    const showBody = !card && !!m.body && !placeholder && !(m.media && m.body === `[${m.type}]`);
    const source: Record<string, string> = { campaign: t('Campaign'), quick_send: t('Quick send'), automation: t('Automation'), flow: t('Bot'), followup: t('Follow-up'), api: t('API'), notification: t('Notification'), billing: t('Billing'), test: t('Test') };
    // Team-only label on bot / automatic / agent messages (the customer never sees it).
    const agentLabel = out ? (m.source && source[m.source] ? source[m.source] : m.sender) : null;
    const sticker = m.type === 'sticker' && m.media;
    const reactions = [m.reactions?.them, m.reactions?.me].filter(Boolean) as string[];
    const location = m.meta && typeof m.meta.lat === 'number' ? (m.meta as LocationMeta) : null;
    const contact = !location && m.meta && (m.meta.name || m.meta.phone) ? (m.meta as ContactMeta) : null;

    const meta = (
        <span className={cn('flex items-center justify-end gap-1 text-[11px] leading-none whitespace-nowrap text-[var(--chat-meta)]', sticker && 'rounded-full bg-black/40 px-1.5 py-1 text-white')}>
            {m.starred && <Star className="size-3 fill-current" aria-label={t('Starred')} />}
            <time dateTime={m.created_at}>{time}</time>
            {out && <Ticks status={m.status} />}
        </span>
    );

    const menu = (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={cn('absolute top-0.5 right-0.5 z-10 rounded-full p-0.5 text-[var(--chat-meta)] opacity-0 group-hover:opacity-100 focus:opacity-100 data-[state=open]:opacity-100', sticker ? 'bg-black/30 text-white' : out ? 'bg-[var(--chat-out)]' : 'bg-[var(--chat-in)]')}
                    aria-label={t('Message actions')}
                    data-test="bubble-menu"
                >
                    <ChevronDown className="size-4" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align={out ? 'end' : 'start'} className="w-48">
                <div className="flex justify-between px-1 py-1" role="group" aria-label={t('React')}>
                    {QUICK_REACTIONS.map((e) => (
                        <DropdownMenuItem key={e} className={cn('justify-center px-1 text-lg', m.reactions?.me === e && 'bg-accent')} onSelect={() => onAction('react', m, m.reactions?.me === e ? '' : e)} aria-label={t('React with :emoji', { emoji: e })}>
                            {e}
                        </DropdownMenuItem>
                    ))}
                </div>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => onAction('reply', m)}><Reply className="mr-2 size-4" />{t('Reply')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onAction('forward', m)}><Forward className="mr-2 size-4" />{t('Forward')}</DropdownMenuItem>
                {(m.body || m.interactive?.body) && <DropdownMenuItem onSelect={() => onAction('copy', m)}><Copy className="mr-2 size-4" />{t('Copy')}</DropdownMenuItem>}
                <DropdownMenuItem onSelect={() => onAction('star', m)}><Star className="mr-2 size-4" />{m.starred ? t('Unstar') : t('Star')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onAction('info', m)}><Info className="mr-2 size-4" />{t('Message info')}</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => onAction('hide', m)} className="text-destructive-foreground"><Trash2 className="mr-2 size-4" />{t('Delete for me')}</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );

    return (
        <div className={cn('chat-row group flex items-center gap-1', out ? 'flex-row-reverse' : 'flex-row', first ? 'mt-2' : 'mt-0.5', reactions.length && 'mb-3')} data-message={m.id}>
            <div
                className={cn(
                    'relative max-w-[min(78%,560px)] text-[14.2px] leading-[19px] text-[var(--chat-ink)]',
                    !sticker && 'rounded-lg px-2 pt-1.5 pb-1 shadow-[0_1px_0.5px_rgba(11,20,26,.13)]',
                    !sticker && (out ? 'bg-[var(--chat-out)]' : 'bg-[var(--chat-in)]'),
                    !sticker && first && (out ? 'rounded-tr-none' : 'rounded-tl-none'),
                )}
                data-test={sticker ? 'sticker' : out ? 'bubble-out' : 'bubble-in'}
            >
                {/* Tail on the first bubble of a run */}
                {first && !sticker && (
                    <svg viewBox="0 0 8 13" width="8" height="13" className={cn('absolute top-0', out ? '-right-2 text-[var(--chat-out)]' : '-left-2 -scale-x-100 text-[var(--chat-in)]')} aria-hidden>
                        <path fill="currentColor" d="M0 0h8L1.5 8.9C.9 9.7 0 9.3 0 8.3z" />
                    </svg>
                )}
                {menu}
                {agentLabel && !sticker && (
                    <span className="mb-0.5 flex w-fit items-center gap-1 rounded bg-black/[.06] px-1.5 py-px text-[10.5px] font-medium text-[var(--chat-meta)] dark:bg-white/10" title={t('Only your team sees this label')} data-test="agent-label">
                        {m.source === 'flow' || m.source === 'automation' ? <Bot className="size-3" /> : null}
                        {agentLabel}
                    </span>
                )}
                {quoted && (
                    <button type="button" onClick={() => onQuote?.(quoted.id)} className="mb-1 block w-full rounded-md border-l-4 border-[var(--chat-accent)] bg-black/5 px-2 py-1 text-left text-xs dark:bg-white/10">
                        <span className="font-medium text-[var(--chat-accent)]">{quoted.direction === 'out' ? t('You') : t('Them')}</span>
                        <span className="line-clamp-2 opacity-80">{quoted.interactive?.body ?? quoted.body ?? quoted.label ?? `[${quoted.type}]`}</span>
                    </button>
                )}
                {sticker ? (
                    <button type="button" onClick={() => onOpenMedia(m.media!)} className="block" aria-label={t('Sticker')}>
                        <img src={m.media!.url} alt={t('Sticker')} loading="lazy" decoding="async" className="size-40 object-contain" />
                    </button>
                ) : grid && grid.length > 1 ? (
                    <MediaGrid items={grid} onOpen={onOpenMedia} />
                ) : m.media ? (
                    m.media.kind === 'image' || m.media.kind === 'video' ? (
                        <MediaThumb m={m.media} onOpen={() => onOpenMedia(m.media!)} className="mb-1 w-72 max-w-full" />
                    ) : m.media.kind === 'audio' ? (
                        <VoiceNote media={m.media} out={out} />
                    ) : (
                        <DocumentCard m={m.media} />
                    )
                ) : null}
                {!m.media && isMediaType && m.direction === 'in' && <p className="text-xs italic opacity-70">{t('Media is downloading…')}</p>}
                {location && <LocationCard l={location} />}
                {contact && <ContactCard c={contact} />}
                {card && <InteractiveCard i={card} />}
                {showBody && !m.media && <LinkPreview text={m.body!} />}
                {showBody && (
                    <span className="block break-words whitespace-pre-wrap">
                        <span dangerouslySetInnerHTML={{ __html: marked(waFormat(m.body!), highlight) }} />
                        {/* Room for the time so it never sits on top of the last line */}
                        <span className="inline-block w-[4.5rem]" aria-hidden />
                    </span>
                )}
                {m.interactive && <DeliveryNote i={m.interactive} />}
                {!m.body && !m.media && !isMediaType && !location && !contact && m.label && <p className="text-sm italic opacity-70">{m.label}</p>}
                <span className={cn(sticker ? 'absolute right-1 bottom-1' : showBody ? '-mt-3.5 flex justify-end' : 'mt-0.5 flex justify-end')}>{meta}</span>
                {reactions.length > 0 && (
                    <span className={cn('absolute -bottom-3.5 flex items-center gap-0.5 rounded-full border border-black/5 bg-[var(--chat-in)] px-1.5 py-px text-sm shadow-sm dark:border-white/10', out ? 'right-2' : 'left-2')} data-test="reactions" title={[m.reactions?.them && t('Them: :e', { e: m.reactions.them }), m.reactions?.me && t('You: :e', { e: m.reactions.me })].filter(Boolean).join(' · ')}>
                        {reactions.join('')}
                    </span>
                )}
            </div>
            <span className="flex shrink-0 gap-0.5 opacity-0 group-hover:opacity-100 focus-within:opacity-100">
                <button type="button" onClick={() => onAction('reply', m)} className="rounded-full p-1 text-muted-foreground hover:bg-black/10 dark:hover:bg-white/10" aria-label={t('Reply')}>
                    <Reply className="size-4" />
                </button>
                <button type="button" onClick={() => onAction('react', m, m.reactions?.me === '👍' ? '' : '👍')} className="rounded-full p-1 text-muted-foreground hover:bg-black/10 dark:hover:bg-white/10" aria-label={t('React')}>
                    <SmilePlus className="size-4" />
                </button>
            </span>
        </div>
    );
}
