import { Copy, ExternalLink, List, Phone, Reply } from 'lucide-react';
import { useState } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTrans } from '@/hooks/use-trans';
import { waFormat } from '@/lib/template';
import { cn } from '@/lib/utils';

/** Structure of a buttons / list / CTA message or of a menu reply (Message.interactive). */
export type InteractiveData = {
    kind: 'buttons' | 'cta' | 'list' | 'reply';
    header?: string;
    body?: string;
    footer?: string;
    button_text?: string;
    buttons?: { id?: string; title: string; type?: 'url' | 'call' | 'copy'; url?: string; phone?: string; code?: string }[];
    sections?: { title?: string; rows: { id?: string; title: string; description?: string }[] }[];
    choice?: { title?: string; id?: string };
    /** How we sent it: native, fallback (WhatsApp refused native: the text menu went), text (text-menu setting). */
    delivery?: 'native' | 'fallback' | 'text' | 'failed';
};

/** True when the customer saw the numbered text menu, not native buttons. */
export function sentAsText(i: InteractiveData | null | undefined): boolean {
    return !!i && (i.delivery === 'fallback' || i.delivery === 'text');
}

/** Small "Sent as text menu" note for our interactive messages that went out as the numbered text. */
export function DeliveryNote({ i }: { i: InteractiveData }) {
    const { t } = useTrans();
    if (!sentAsText(i)) return null;

    return (
        <p className="mt-1 text-[10px] italic opacity-70" data-test="interactive-delivery">
            {i.delivery === 'text' ? t('Sent as a text menu (setting)') : t('Sent as a text menu: WhatsApp refused the buttons')}
        </p>
    );
}

/**
 * A WhatsApp-style menu message: header, body, footer, then the buttons as rows under a divider (reply / link / call /
 * copy code), or a "View options" row that opens the list's sections. Read-only: agents see what the customer saw.
 */
export function InteractiveCard({ i, compact = false }: { i: InteractiveData; compact?: boolean }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);

    if (i.kind === 'reply') {
        return (
            <p className="flex items-center gap-1.5 break-words" data-test="interactive-reply">
                <Reply className="size-3.5 shrink-0 opacity-60" />
                <span className="font-medium">{i.choice?.title ?? i.choice?.id ?? '—'}</span>
                {i.choice?.id && i.choice.title && i.choice.id.toLowerCase() !== i.choice.title.toLowerCase() && <span className="text-[11px] opacity-60">({i.choice.id})</span>}
            </p>
        );
    }

    const icon = (type?: string) => (type === 'url' ? ExternalLink : type === 'call' ? Phone : type === 'copy' ? Copy : Reply);
    const rows = i.kind === 'list' ? (i.sections ?? []).reduce((n, s) => n + s.rows.length, 0) : 0;

    return (
        <div className={cn('grid', compact ? 'gap-0.5 text-xs' : 'gap-1')} data-test={`interactive-${i.kind}`}>
            {i.header && <p className="font-semibold">{i.header}</p>}
            {i.body && <p className="break-words whitespace-pre-wrap" dangerouslySetInnerHTML={{ __html: waFormat(i.body) }} />}
            {i.footer && <p className="text-[12px] opacity-60">{i.footer}</p>}
            <div className="-mx-2.5 mt-1 grid divide-y divide-black/10 border-t border-black/10 dark:divide-white/10 dark:border-white/10">
                {i.kind === 'list' ? (
                    <button type="button" onClick={() => setOpen(true)} className="flex items-center justify-center gap-1.5 py-1.5 text-[13px] font-medium text-[#027eb5] hover:bg-black/5 dark:text-[#53bdeb] dark:hover:bg-white/5">
                        <List className="size-3.5" />
                        {i.button_text || t('View options')}
                    </button>
                ) : (
                    (i.buttons ?? []).map((b, n) => {
                        const Icon = icon(b.type);

                        return (
                            <span key={n} className="flex items-center justify-center gap-1.5 py-1.5 text-[13px] font-medium text-[#027eb5] dark:text-[#53bdeb]" title={b.url ?? b.code ?? (b.phone ? `+${b.phone.replace(/^\+/, '')}` : undefined)}>
                                <Icon className="size-3.5" />
                                {b.title}
                            </span>
                        );
                    })
                )}
            </div>
            {i.kind === 'list' && (
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogContent className="max-h-[80svh] overflow-y-auto rounded-2xl sm:max-w-sm">
                        <DialogHeader>
                            <DialogTitle>{i.button_text || t('View options')}</DialogTitle>
                            <DialogDescription>{t(':n options', { n: rows })}</DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3">
                            {(i.sections ?? []).map((s, k) => (
                                <div key={k} className="grid gap-1">
                                    {s.title && <p className="text-xs font-semibold text-[#008069] uppercase dark:text-[#00a884]">{s.title}</p>}
                                    {s.rows.map((r, j) => (
                                        <div key={j} className="flex items-start justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-accent">
                                            <span className="min-w-0">
                                                <span className="block text-sm">{r.title}</span>
                                                {r.description && <span className="block text-xs text-muted-foreground">{r.description}</span>}
                                            </span>
                                            <span className="mt-1 size-4 shrink-0 rounded-full border-2 border-muted-foreground/40" aria-hidden />
                                        </div>
                                    ))}
                                </div>
                            ))}
                        </div>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}
