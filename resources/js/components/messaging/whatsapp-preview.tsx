import { BarChart3, CheckCheck, ExternalLink, FileText, List, MapPin, Mic, Phone, Play, Reply, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes, interactiveFallback, waFormat } from '@/lib/template';
import type { InteractivePayload } from '@/lib/template';
import { cn } from '@/lib/utils';

export type PreviewMedia = { name: string; kind: string; url: string; thumb_url: string | null; size: number } | null;

export type PreviewContent = {
    type: string;
    text: string;
    media?: PreviewMedia;
    location?: { lat?: string | number; lng?: string | number; name?: string; address?: string };
    contact?: { name?: string; phone?: string };
    poll?: { question?: string; options?: string[]; selectable?: number };
    /** Interactive (beta) types: buttons, cta, list. */
    interactive?: InteractivePayload;
};

function Bubble({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={cn('relative ml-auto w-fit max-w-[88%] rounded-xl rounded-tr-sm bg-[#d9fdd3] p-1.5 text-[13.5px] leading-snug text-[#111b21] shadow-sm dark:bg-[#005c4b] dark:text-[#e9edef]', className)}>
            {children}
            <span className="float-right mt-1 ml-2 flex translate-y-1 items-center gap-0.5 text-[10px] text-[#667781] dark:text-[#8696a0]">
                12:30
                <CheckCheck className="size-3.5 text-[#53bdeb]" />
            </span>
        </div>
    );
}

/** WhatsApp-look phone preview of an outgoing message. */
export function WhatsAppPreview({ content, contactName = 'Asha Sharma' }: { content: PreviewContent; contactName?: string }) {
    const { t } = useTrans();
    const text = content.text ? <span className="px-1.5 break-words whitespace-pre-wrap" dangerouslySetInnerHTML={{ __html: waFormat(content.text) }} /> : null;
    const m = content.media;

    let body: ReactNode;

    switch (content.type) {
        case 'image':
        case 'video':
            body = (
                <Bubble>
                    <div className="relative mb-1 overflow-hidden rounded-lg bg-black/10">
                        {m?.thumb_url || (m && content.type === 'image') ? (
                            <img src={m.thumb_url ?? m.url} alt="" className="max-h-64 w-full object-cover" />
                        ) : (
                            <div className="flex h-40 w-56 items-center justify-center text-xs text-[#667781]">{m ? m.name : t('Choose a file')}</div>
                        )}
                        {content.type === 'video' && (
                            <span className="absolute inset-0 flex items-center justify-center">
                                <span className="flex size-12 items-center justify-center rounded-full bg-black/50 text-white">
                                    <Play className="size-6" />
                                </span>
                            </span>
                        )}
                    </div>
                    {text}
                </Bubble>
            );
            break;
        case 'audio':
            body = (
                <Bubble className="min-w-56">
                    <div className="flex items-center gap-2 px-1 py-1">
                        <span className="flex size-9 items-center justify-center rounded-full bg-[#00a884] text-white">
                            <Mic className="size-4" />
                        </span>
                        <div className="h-1 flex-1 rounded-full bg-[#667781]/40" />
                        <span className="text-[11px] text-[#667781]">{m ? formatBytes(m.size) : '0:00'}</span>
                    </div>
                </Bubble>
            );
            break;
        case 'document':
            body = (
                <Bubble className="min-w-56">
                    <div className="mb-1 flex items-center gap-2 rounded-lg bg-black/5 p-2 dark:bg-white/10">
                        <FileText className="size-8 shrink-0 text-[#e2574c]" />
                        <span className="min-w-0">
                            <span className="block truncate text-[13px] font-medium">{m?.name ?? t('Choose a file')}</span>
                            <span className="text-[11px] text-[#667781]">{m ? formatBytes(m.size) : ''}</span>
                        </span>
                    </div>
                    {text}
                </Bubble>
            );
            break;
        case 'location':
            body = (
                <Bubble>
                    <div className="mb-1 flex h-32 w-60 items-center justify-center rounded-lg bg-[repeating-linear-gradient(45deg,#cfe9d9,#cfe9d9_10px,#e5f4ea_10px,#e5f4ea_20px)] dark:opacity-80">
                        <MapPin className="size-8 text-[#e2574c]" />
                    </div>
                    <p className="px-1.5 font-medium">{content.location?.name || t('Location')}</p>
                    {content.location?.address && <p className="px-1.5 text-[12px] text-[#667781]">{content.location.address}</p>}
                </Bubble>
            );
            break;
        case 'contact':
            body = (
                <Bubble className="min-w-56">
                    <div className="flex items-center gap-2 px-1 py-1.5">
                        <span className="flex size-9 items-center justify-center rounded-full bg-[#dfe5e7] text-[#667781]">
                            <UserRound className="size-5" />
                        </span>
                        <span className="font-medium">{content.contact?.name || t('Contact name')}</span>
                    </div>
                    <div className="border-t border-black/10 pt-1 text-center text-[13px] text-[#008069] dark:border-white/10 dark:text-[#00a884]">{t('Message')}</div>
                </Bubble>
            );
            break;
        case 'poll':
            body = (
                <Bubble className="min-w-60">
                    <p className="px-1.5 pt-0.5 font-medium">{content.poll?.question || t('Your question')}</p>
                    <p className="flex items-center gap-1 px-1.5 text-[11px] text-[#667781]">
                        <BarChart3 className="size-3" />
                        {content.poll?.selectable === 1 ? t('Select one') : t('Select one or more')}
                    </p>
                    <ul className="mt-1.5 grid gap-1.5 px-1.5 pb-1">
                        {(content.poll?.options ?? []).filter(Boolean).map((o, i) => (
                            <li key={i} className="flex items-center gap-2">
                                <span className="size-4 rounded-full border-2 border-[#8696a0]" />
                                <span className="flex-1">{o}</span>
                            </li>
                        ))}
                    </ul>
                </Bubble>
            );
            break;
        case 'buttons':
        case 'cta':
        case 'list': {
            const p = content.interactive ?? {};
            const fallback = interactiveFallback(content.type, content.text, p, t('Reply with the number of your choice.'));
            const action = (icon: ReactNode, label: string, key: string | number) => (
                <div key={key} className="flex items-center justify-center gap-1.5 border-t border-black/10 py-2 text-[13px] font-medium text-[#008069] dark:border-white/10 dark:text-[#00a884]">
                    {icon}
                    {label}
                </div>
            );
            body = (
                <div className="grid gap-3">
                    {m && (
                        <Bubble className="min-w-56">
                            {m.kind === 'image' && (m.thumb_url || m.url) ? (
                                <img src={m.thumb_url ?? m.url} alt="" className="max-h-48 w-full rounded-lg object-cover" />
                            ) : (
                                <div className="flex items-center gap-2 rounded-lg bg-black/5 p-2 dark:bg-white/10">
                                    {m.kind === 'video' ? <Play className="size-8 shrink-0 text-[#667781]" /> : <FileText className="size-8 shrink-0 text-[#e2574c]" />}
                                    <span className="min-w-0">
                                        <span className="block truncate text-[13px] font-medium">{m.name}</span>
                                        <span className="text-[11px] text-[#667781]">{formatBytes(m.size)}</span>
                                    </span>
                                </div>
                            )}
                        </Bubble>
                    )}
                    <p className="text-center text-[10px] font-medium tracking-wide text-[#667781] uppercase dark:text-[#8696a0]">{t('Interactive (may not show on every device)')}</p>
                    <div className="ml-auto w-fit max-w-[88%] min-w-56 overflow-hidden rounded-xl rounded-tr-sm bg-[#d9fdd3] text-[13.5px] leading-snug text-[#111b21] shadow-sm dark:bg-[#005c4b] dark:text-[#e9edef]">
                        <div className="p-1.5">
                            {p.header && <p className="px-1.5 font-semibold">{p.header}</p>}
                            {text ?? <span className="px-1.5 text-[#667781]">{t('Your message appears here')}</span>}
                            {p.footer && <p className="px-1.5 pt-1 text-[11px] text-[#667781] dark:text-[#8696a0]">{p.footer}</p>}
                        </div>
                        {content.type === 'list'
                            ? action(<List className="size-4" />, p.button_text || t('Options'), 'list')
                            : (p.buttons ?? []).filter((b) => b.title).map((b, i) => action(content.type === 'buttons' ? <Reply className="size-4" /> : b.type === 'call' ? <Phone className="size-4" /> : <ExternalLink className="size-4" />, b.title, i))}
                    </div>
                    <p className="text-center text-[10px] font-medium tracking-wide text-[#667781] uppercase dark:text-[#8696a0]">{t('Text fallback (always sent)')}</p>
                    <Bubble>
                        <span className="px-1.5 break-words whitespace-pre-wrap" dangerouslySetInnerHTML={{ __html: waFormat(fallback) }} />
                    </Bubble>
                </div>
            );
            break;
        }
        default:
            body = <Bubble>{text ?? <span className="px-1.5 text-[#667781]">{t('Your message appears here')}</span>}</Bubble>;
    }

    return (
        <div className="mx-auto w-full max-w-[340px] overflow-hidden rounded-[2rem] border-[6px] border-zinc-900 bg-zinc-900 shadow-2xl dark:border-zinc-700" aria-label={t('WhatsApp preview')}>
            <div className="flex items-center gap-2 bg-[#008069] px-3 py-2.5 text-white dark:bg-[#202c33]">
                <span className="flex size-8 items-center justify-center rounded-full bg-white/25 text-xs font-semibold">{contactName.slice(0, 1)}</span>
                <span className="text-sm font-medium">{contactName}</span>
            </div>
            <div className="min-h-[380px] bg-[#efeae2] bg-[radial-gradient(#d6cfc4_1px,transparent_1px)] [background-size:14px_14px] p-3 dark:bg-[#0b141a] dark:bg-[radial-gradient(#1f2c33_1px,transparent_1px)]">{body}</div>
        </div>
    );
}
