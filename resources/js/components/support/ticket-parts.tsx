import { router, useForm } from '@inertiajs/react';
import { Lock, MessageSquareQuote, Paperclip, Send, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef } from 'react';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type Ticket = {
    id: number; ref: string; subject: string; category: string; priority: string; status: string; overdue: boolean; platform: boolean; escalated: boolean;
    user: { id: number; name: string; email: string } | null; workspace: { id: number; name: string } | null; reseller: { id: number; name: string } | null; assignee: { id: number; name: string } | null;
    sla_due_at: string | null; first_response_at: string | null; created_at: string; updated_at: string; last_customer_reply_at: string | null; last_staff_reply_at: string | null;
};
export type TicketMessage = { id: number; side: 'customer' | 'staff' | 'system'; internal: boolean; body: string; author: string | null; attachments: { name: string; size: number | null; url: string }[]; created_at: string };
export type Canned = { id: number; title: string; body: string };

export const PRIORITY_VARIANT: Record<string, 'muted' | 'brand' | 'warning' | 'danger'> = { low: 'muted', normal: 'brand', high: 'warning', urgent: 'danger' };
export const STATUS_LABEL: Record<string, string> = { open: 'Open', replied: 'Replied', pending: 'Waiting on customer', resolved: 'Resolved', closed: 'Closed' };
export const STATUS_VARIANT: Record<string, 'warning' | 'brand' | 'success' | 'muted'> = { open: 'warning', replied: 'brand', pending: 'brand', resolved: 'success', closed: 'muted' };

/** SLA chip: time left for the next staff reply, or overdue. */
export function SlaChip({ t: ticket }: { t: Ticket }) {
    const { t, locale } = useTrans();
    if (ticket.status !== 'open' || !ticket.sla_due_at) return null;

    return <Badge variant={ticket.overdue ? 'danger' : 'muted'} title={t('Reply due')}>{ticket.overdue ? t('SLA missed :when', { when: relativeTime(ticket.sla_due_at, locale) ?? '' }) : t('reply due :when', { when: relativeTime(ticket.sla_due_at, locale) ?? '' })}</Badge>;
}

export function Thread({ messages, staffView }: { messages: TicketMessage[]; staffView: boolean }) {
    const { t, locale } = useTrans();

    return (
        <ol className="grid gap-3" data-test="ticket-thread">
            {messages.map((m) =>
                m.side === 'system' ? (
                    <li key={m.id} className={cn('text-center text-xs text-muted-foreground', m.internal && 'italic')}>{m.body.split('\n')[0]} · {relativeTime(m.created_at, locale)}</li>
                ) : (
                    <li key={m.id} className={cn('grid max-w-[min(42rem,92%)] gap-1.5 rounded-2xl border p-3 text-sm', (m.side === 'staff') === staffView ? 'ml-auto' : '', m.internal ? 'border-dashed border-[color-mix(in_oklab,var(--warning)_55%,transparent)] bg-[color-mix(in_oklab,var(--warning)_8%,transparent)]' : m.side === 'staff' ? 'bg-[color-mix(in_oklab,var(--primary)_7%,transparent)]' : 'bg-card/80')}>
                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                            <span className="font-medium text-foreground">{m.author ?? (m.side === 'staff' ? t('Support') : t('Customer'))}</span>
                            {m.internal && <span className="inline-flex items-center gap-1"><Lock className="size-3" />{t('internal note')}</span>}
                            <span className="ml-auto">{relativeTime(m.created_at, locale)}</span>
                        </div>
                        <p className="whitespace-pre-wrap">{m.body}</p>
                        {m.attachments.length > 0 && (
                            <div className="flex flex-wrap gap-1.5">{m.attachments.map((a) => <a key={a.url} href={a.url} className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs hover:bg-accent"><Paperclip className="size-3" />{a.name}</a>)}</div>
                        )}
                    </li>
                ),
            )}
        </ol>
    );
}

/** Reply box: text, attachments; staff also get internal note, status after reply, canned replies. */
export function ReplyBox({ url, staff = false, canned = [], statuses = [], disabled, cannedUrl }: { url: string; staff?: boolean; canned?: Canned[]; statuses?: string[]; disabled?: string | null; cannedUrl?: string }) {
    const { t } = useTrans();
    const fileRef = useRef<HTMLInputElement>(null);
    const form = useForm<{ body: string; internal: boolean; status: string; files: File[] }>({ body: '', internal: false, status: 'replied', files: [] });
    const err = form.errors as Record<string, string | undefined>;
    if (disabled) return <p className="rounded-xl border bg-muted/50 p-3 text-sm text-muted-foreground">{disabled}</p>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => (staff ? { ...d, status: d.internal ? null : d.status } : { body: d.body, files: d.files }) as never);
        form.post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className={cn('grid gap-2 rounded-2xl border p-3', form.data.internal ? 'border-dashed border-[color-mix(in_oklab,var(--warning)_55%,transparent)] bg-[color-mix(in_oklab,var(--warning)_6%,transparent)]' : 'bg-card/80')} data-test="reply-box">
            <Textarea rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder={form.data.internal ? t('Internal note (the customer never sees this)') : t('Write a reply…')} aria-label={t('Reply')} data-test="reply-body"
                onKeyDown={(e) => { if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) submit(e as unknown as FormEvent); }} />
            <InputError message={err.body ?? Object.entries(err).find(([k]) => k.startsWith('files'))?.[1]} />
            {form.data.files.length > 0 && <div className="flex flex-wrap gap-1.5">{form.data.files.map((f, i) => <span key={i} className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs">{f.name}<button type="button" aria-label={t('Remove')} onClick={() => form.setData('files', form.data.files.filter((_, j) => j !== i))}><X className="size-3" /></button></span>)}</div>}
            <div className="flex flex-wrap items-center gap-2">
                <input ref={fileRef} type="file" multiple hidden accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.zip" onChange={(e) => form.setData('files', [...form.data.files, ...Array.from(e.target.files ?? [])].slice(0, 5))} />
                <Button type="button" size="sm" variant="ghost" onClick={() => fileRef.current?.click()}><Paperclip className="size-3.5" />{t('Attach')}</Button>
                {staff && (
                    <>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild><Button type="button" size="sm" variant="ghost"><MessageSquareQuote className="size-3.5" />{t('Canned replies')}</Button></DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-64">
                                <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Insert a saved reply')}</DropdownMenuLabel>
                                {canned.length === 0 && <p className="px-2 py-1 text-xs text-muted-foreground">{t('None yet.')}</p>}
                                {canned.map((c) => <DropdownMenuItem key={c.id} onSelect={() => form.setData('body', form.data.body ? `${form.data.body}\n\n${c.body}` : c.body)}>{c.title}</DropdownMenuItem>)}
                                {cannedUrl && form.data.body.trim() && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem onSelect={() => { const title = window.prompt(t('Name this reply')); if (title) router.post(cannedUrl, { title, body: form.data.body }, { preserveScroll: true, preserveState: true }); }}>{t('Save current text as a canned reply')}</DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <label className="flex items-center gap-1.5 text-xs"><Checkbox checked={form.data.internal} onCheckedChange={(v) => form.setData('internal', !!v)} data-test="internal-toggle" /><Lock className="size-3" />{t('Internal note')}</label>
                    </>
                )}
                <span className="ml-auto flex items-center gap-2">
                    {staff && !form.data.internal && (
                        <Select value={form.data.status} onValueChange={(v) => form.setData('status', v)}>
                            <SelectTrigger className="h-8 w-48 text-xs" aria-label={t('Status after reply')}><SelectValue /></SelectTrigger>
                            <SelectContent>{statuses.map((s) => <SelectItem key={s} value={s}>{t('Then: :s', { s: t(STATUS_LABEL[s] ?? s) })}</SelectItem>)}</SelectContent>
                        </Select>
                    )}
                    <Button type="submit" size="sm" disabled={!form.data.body.trim() || form.processing} data-test="reply-send"><Send className="size-3.5" />{form.data.internal ? t('Add note') : t('Send')}</Button>
                </span>
            </div>
        </form>
    );
}
