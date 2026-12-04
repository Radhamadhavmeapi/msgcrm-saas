import { AlertTriangle, Check, CheckCheck, Clock, FileText, Reply } from 'lucide-react';
import type { MediaItem } from '@/components/messaging/media-picker';
import type { InteractiveData } from '@/components/inbox/interactive-card';
import { DeliveryNote, InteractiveCard, sentAsText } from '@/components/inbox/interactive-card';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes, waFormat } from '@/lib/template';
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
    status: string;
    source: string | null;
    wa_message_id: string | null;
    reply_to: number | null;
    sender: string | null;
    media: MediaItem | null;
    created_at: string;
};

export function Ticks({ status }: { status: string }) {
    if (status === 'failed') {
        return <AlertTriangle className="size-3.5 text-destructive-foreground" aria-label="failed" />;
    }

    if (status === 'read') {
        return <CheckCheck className="size-3.5 text-[#53bdeb]" aria-label="read" />;
    }

    if (status === 'delivered') {
        return <CheckCheck className="size-3.5" aria-label="delivered" />;
    }

    if (status === 'sent') {
        return <Check className="size-3.5" aria-label="sent" />;
    }

    return <Clock className="size-3" aria-label="pending" />;
}

function Media({ m }: { m: MediaItem }) {
    const { t } = useTrans();

    if (m.kind === 'image') {
        return (
            <a href={m.url} target="_blank" rel="noreferrer" className="mb-1 block overflow-hidden rounded-lg">
                <img src={m.thumb_url ?? m.url} alt={m.name} className="max-h-72 w-full object-cover" loading="lazy" />
            </a>
        );
    }

    if (m.kind === 'video') {
        return <video src={m.url} controls preload="metadata" className="mb-1 max-h-72 w-full rounded-lg" />;
    }

    if (m.kind === 'audio') {
        return <audio src={m.url} controls preload="none" className="mb-1 h-10 w-64 max-w-full" />;
    }

    return (
        <a href={`${m.url}?download=1`} className="mb-1 flex items-center gap-2 rounded-lg bg-black/5 p-2 hover:bg-black/10 dark:bg-white/10">
            <FileText className="size-7 shrink-0 text-[#e2574c]" />
            <span className="min-w-0">
                <span className="block truncate text-[13px] font-medium">{m.name}</span>
                <span className="text-[11px] opacity-70">
                    {formatBytes(m.size)} · {t('Download')}
                </span>
            </span>
        </a>
    );
}

export function MessageBubble({ m, quoted, onReply, time }: { m: ChatMessage; quoted?: ChatMessage | null; onReply: (m: ChatMessage) => void; time: string }) {
    const { t } = useTrans();
    const out = m.direction === 'out';
    // Our menu that went out as the text menu: show the text the customer saw (+ a note); otherwise draw the menu.
    const card = m.interactive && !sentAsText(m.interactive) ? m.interactive : null;
    const showBody = !card && m.body && !(m.media && m.body === `[${m.type}]`);
    const source: Record<string, string> = { campaign: t('Campaign'), quick_send: t('Quick send'), automation: t('Automation'), flow: t('Bot'), followup: t('Follow-up'), api: t('API'), notification: t('Notification'), billing: t('Billing'), test: t('Test') };
    const mediaType = ['image', 'video', 'audio', 'ptt', 'document', 'sticker'].includes(m.type);

    return (
        <div className={cn('group flex items-end gap-1', out ? 'justify-end' : 'justify-start')}>
            {out && (
                <button type="button" onClick={() => onReply(m)} className="mb-1 rounded-full p-1 text-muted-foreground opacity-0 group-hover:opacity-100 hover:bg-accent focus:opacity-100" aria-label={t('Reply')}>
                    <Reply className="size-4" />
                </button>
            )}
            <div
                className={cn(
                    'max-w-[78%] rounded-2xl px-2.5 pt-1.5 pb-1 text-[14px] leading-snug shadow-sm',
                    out ? 'rounded-br-md bg-[#d9fdd3] text-[#111b21] dark:bg-[#005c4b] dark:text-[#e9edef]' : 'rounded-bl-md bg-card text-card-foreground',
                )}
            >
                {quoted && (
                    <div className="mb-1 rounded-md border-l-4 border-[#06cf9c] bg-black/5 px-2 py-1 text-xs dark:bg-white/10">
                        <span className="font-medium text-[#06cf9c]">{quoted.direction === 'out' ? t('You') : t('Them')}</span>
                        <p className="line-clamp-2 opacity-80">{quoted.interactive?.body ?? quoted.body ?? quoted.label ?? `[${quoted.type}]`}</p>
                    </div>
                )}
                {m.media && <Media m={m.media} />}
                {!m.media && ['image', 'video', 'audio', 'ptt', 'document', 'sticker'].includes(m.type) && m.direction === 'in' && <p className="text-xs italic opacity-70">{t('Media is downloading…')}</p>}
                {card && <InteractiveCard i={card} />}
                {showBody && <p className="break-words whitespace-pre-wrap" dangerouslySetInnerHTML={{ __html: waFormat(m.body!) }} />}
                {m.interactive && <DeliveryNote i={m.interactive} />}
                {!m.body && !m.media && !mediaType && m.label && <p className="text-sm italic opacity-70">{m.label}</p>}
                <p className="mt-0.5 flex items-center justify-end gap-1 text-[10px] opacity-70">
                    {out && m.source && source[m.source] && <span>{source[m.source]} ·</span>}
                    {out && m.sender && <span>{m.sender} ·</span>}
                    <time dateTime={m.created_at}>{time}</time>
                    {out && <Ticks status={m.status} />}
                </p>
            </div>
            {!out && (
                <button type="button" onClick={() => onReply(m)} className="mb-1 rounded-full p-1 text-muted-foreground opacity-0 group-hover:opacity-100 hover:bg-accent focus:opacity-100" aria-label={t('Reply')}>
                    <Reply className="size-4" />
                </button>
            )}
        </div>
    );
}
