import { FlaskConical, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { InteractiveData } from '@/components/inbox/interactive-card';
import { InteractiveCard } from '@/components/inbox/interactive-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type InteractivePayload = {
    kind: 'buttons' | 'list' | 'cta';
    body: string;
    header?: string;
    footer?: string;
    button_text?: string;
    buttons?: { title: string; type?: 'url' | 'copy'; url?: string; code?: string }[];
    sections?: { title?: string; rows: { title: string; description?: string }[] }[];
};

/** "Experimental on QR-connected numbers": WhatsApp may refuse native buttons; then the numbered text menu goes. */
export function ExperimentalBadge() {
    const { t } = useTrans();

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Badge variant="outline" className="gap-1 text-[10px]" data-test="interactive-experimental">
                    <FlaskConical className="size-3" />
                    {t('Experimental on QR-connected numbers')}
                </Badge>
            </TooltipTrigger>
            <TooltipContent className="max-w-xs">
                {t('Buttons and lists are an official-API feature. On QR-connected numbers WhatsApp may not show them; with the Auto setting the customer then gets a numbered text menu and can reply with a number.')}
            </TooltipContent>
        </Tooltip>
    );
}

/** Composer → Interactive: reply buttons (≤ 3), a list (≤ 10 rows) or CTA (link + copy code), with a live preview. */
export function InteractiveComposer({ open, onOpenChange, onSend, error }: { open: boolean; onOpenChange: (o: boolean) => void; onSend: (p: InteractivePayload) => Promise<boolean>; error?: string | null }) {
    const { t } = useTrans();
    const [kind, setKind] = useState<InteractivePayload['kind']>('buttons');
    const [body, setBody] = useState('');
    const [header, setHeader] = useState('');
    const [footer, setFooter] = useState('');
    const [buttons, setButtons] = useState<string[]>(['', '']);
    const [listButton, setListButton] = useState('');
    const [section, setSection] = useState('');
    const [rows, setRows] = useState<{ title: string; description: string }[]>([{ title: '', description: '' }, { title: '', description: '' }]);
    const [url, setUrl] = useState({ title: '', url: '' });
    const [copy, setCopy] = useState({ title: '', code: '' });
    const [sending, setSending] = useState(false);

    const payload = (): InteractivePayload => {
        const base = { kind, body: body.trim(), header: header.trim() || undefined, footer: footer.trim() || undefined };
        if (kind === 'buttons') return { ...base, buttons: buttons.map((b) => b.trim()).filter(Boolean).map((title) => ({ title })) };
        if (kind === 'list') return { ...base, button_text: listButton.trim() || t('Options'), sections: [{ title: section.trim() || undefined, rows: rows.filter((r) => r.title.trim()).map((r) => ({ title: r.title.trim(), description: r.description.trim() || undefined })) }] };

        return { ...base, buttons: [...(url.title.trim() && url.url.trim() ? [{ type: 'url' as const, title: url.title.trim(), url: url.url.trim() }] : []), ...(copy.title.trim() && copy.code.trim() ? [{ type: 'copy' as const, title: copy.title.trim(), code: copy.code.trim() }] : [])] };
    };
    const p = payload();
    const ready = p.body !== '' && (kind === 'list' ? (p.sections?.[0].rows.length ?? 0) > 0 : (p.buttons?.length ?? 0) > 0);
    const preview: InteractiveData = { ...p, buttons: p.buttons, sections: p.sections } as InteractiveData;

    const submit = async () => {
        setSending(true);
        const ok = await onSend(p);
        setSending(false);
        if (ok) {
            setBody('');
            setButtons(['', '']);
            setRows([{ title: '', description: '' }, { title: '', description: '' }]);
            onOpenChange(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto rounded-2xl sm:max-w-2xl" data-test="interactive-composer">
                <DialogHeader>
                    <DialogTitle className="flex flex-wrap items-center gap-2">
                        {t('Interactive message')} <ExperimentalBadge />
                    </DialogTitle>
                    <DialogDescription>{t('Buttons, a list or links the customer can tap.')}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 md:grid-cols-[1fr_15rem]">
                    <div className="grid content-start gap-3">
                        <div role="tablist" className="flex overflow-hidden rounded-lg border text-xs">
                            {(['buttons', 'list', 'cta'] as const).map((k) => (
                                <button key={k} type="button" role="tab" aria-selected={kind === k} onClick={() => setKind(k)} className="nav-item flex-1 px-2 py-1.5">
                                    {{ buttons: t('Buttons'), list: t('List'), cta: t('Link & code') }[k]}
                                </button>
                            ))}
                        </div>
                        <Input value={header} onChange={(e) => setHeader(e.target.value)} maxLength={60} placeholder={t('Header (optional)')} aria-label={t('Header')} />
                        <Textarea value={body} onChange={(e) => setBody(e.target.value)} maxLength={1024} rows={3} placeholder={t('Message')} aria-label={t('Message')} />
                        <Input value={footer} onChange={(e) => setFooter(e.target.value)} maxLength={60} placeholder={t('Footer (optional)')} aria-label={t('Footer')} />
                        {kind === 'buttons' && (
                            <div className="grid gap-1.5">
                                <Label>{t('Reply buttons (up to 3)')}</Label>
                                {buttons.map((b, n) => (
                                    <div key={n} className="flex gap-1.5">
                                        <Input value={b} maxLength={25} onChange={(e) => setButtons((x) => x.map((y, i) => (i === n ? e.target.value : y)))} placeholder={t('Button :n', { n: n + 1 })} aria-label={t('Button :n', { n: n + 1 })} />
                                        <Button type="button" variant="ghost" size="icon" onClick={() => setButtons((x) => x.filter((_, i) => i !== n))} disabled={buttons.length <= 1} aria-label={t('Remove')}>
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                ))}
                                {buttons.length < 3 && (
                                    <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => setButtons((x) => [...x, ''])}>
                                        <Plus className="size-3.5" /> {t('Add button')}
                                    </Button>
                                )}
                            </div>
                        )}
                        {kind === 'list' && (
                            <div className="grid gap-1.5">
                                <div className="grid grid-cols-2 gap-1.5">
                                    <Input value={listButton} maxLength={20} onChange={(e) => setListButton(e.target.value)} placeholder={t('Button label, e.g. View plans')} aria-label={t('Button label')} />
                                    <Input value={section} maxLength={24} onChange={(e) => setSection(e.target.value)} placeholder={t('Section title (optional)')} aria-label={t('Section title')} />
                                </div>
                                <Label>{t('Rows (up to 10)')}</Label>
                                {rows.map((r, n) => (
                                    <div key={n} className="flex gap-1.5">
                                        <Input value={r.title} maxLength={24} onChange={(e) => setRows((x) => x.map((y, i) => (i === n ? { ...y, title: e.target.value } : y)))} placeholder={t('Row :n', { n: n + 1 })} aria-label={t('Row :n', { n: n + 1 })} />
                                        <Input value={r.description} maxLength={72} onChange={(e) => setRows((x) => x.map((y, i) => (i === n ? { ...y, description: e.target.value } : y)))} placeholder={t('Description (optional)')} aria-label={t('Description')} />
                                        <Button type="button" variant="ghost" size="icon" onClick={() => setRows((x) => x.filter((_, i) => i !== n))} disabled={rows.length <= 1} aria-label={t('Remove')}>
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                ))}
                                {rows.length < 10 && (
                                    <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => setRows((x) => [...x, { title: '', description: '' }])}>
                                        <Plus className="size-3.5" /> {t('Add row')}
                                    </Button>
                                )}
                            </div>
                        )}
                        {kind === 'cta' && (
                            <div className="grid gap-1.5">
                                <Label>{t('Link button')}</Label>
                                <div className="grid grid-cols-2 gap-1.5">
                                    <Input value={url.title} maxLength={25} onChange={(e) => setUrl((x) => ({ ...x, title: e.target.value }))} placeholder={t('Label, e.g. Pay now')} aria-label={t('Link label')} />
                                    <Input value={url.url} onChange={(e) => setUrl((x) => ({ ...x, url: e.target.value }))} placeholder="https://" inputMode="url" aria-label={t('Link')} />
                                </div>
                                <Label>{t('Copy-code button')}</Label>
                                <div className="grid grid-cols-2 gap-1.5">
                                    <Input value={copy.title} maxLength={25} onChange={(e) => setCopy((x) => ({ ...x, title: e.target.value }))} placeholder={t('Label, e.g. Copy coupon')} aria-label={t('Copy label')} />
                                    <Input value={copy.code} maxLength={60} onChange={(e) => setCopy((x) => ({ ...x, code: e.target.value }))} placeholder={t('Code, e.g. SAVE20')} aria-label={t('Code')} />
                                </div>
                            </div>
                        )}
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label>{t('Preview')}</Label>
                        <div className={cn('rounded-2xl bg-[#efeae2] p-3 dark:bg-[#0b141a]')}>
                            <div className="rounded-2xl rounded-tr-md bg-[#d9fdd3] px-2.5 pt-1.5 pb-1 text-[14px] text-[#111b21] shadow-sm dark:bg-[#005c4b] dark:text-[#e9edef]">
                                {p.body ? <InteractiveCard i={preview} /> : <p className="text-xs opacity-60">{t('Write the message to see it here.')}</p>}
                            </div>
                        </div>
                        <p className="text-[11px] text-muted-foreground">{t('If WhatsApp does not show the buttons, the customer gets the same options as a numbered text menu.')}</p>
                    </div>
                </div>
                {error && <p className="text-xs text-destructive-foreground">{error}</p>}
                <DialogFooter>
                    <Button variant="gradient" onClick={submit} disabled={!ready || sending} data-test="interactive-send">
                        {sending && <Spinner />}
                        {t('Send')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
