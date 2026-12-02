import { Link, router, useForm } from '@inertiajs/react';
import { Download, Pin, Plus, StickyNote, Trash2, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { useConfirm } from '@/components/admin/confirm-dialog';
import { money } from '@/components/crm/types';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

export type Note = { id: number; body: string; pinned: boolean; author: string | null; created_at: string };
export type PaymentRow = { id: number; workspace_id: number; purpose: string; method: string; status: string; reference: string | null; reject_reason: string | null; total: number; label: string; created_at: string };
export type InvoiceRow = { id: number; workspace_id: number; number: string; total: number; issued_at: string | null };
export type NumberRow = { id: number; workspace_id: number; name: string | null; phone: string | null; status: string; health_score: number | null; last_error: string | null; daily_cap: number | null; hourly_cap: number | null; last_seen_at: string | null };
export type UsageRow = { key: string; used: number; limit: number | null };

export function Card360({ title, action, children, className }: { title: string; action?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={cn('grid min-w-0 content-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft', className)}>
            <div className="flex items-center justify-between gap-2"><h2 className="text-sm font-semibold">{title}</h2>{action}</div>
            {children}
        </section>
    );
}

export const STATUS_VARIANT: Record<string, 'success' | 'warning' | 'danger' | 'muted' | 'brand'> = {
    approved: 'success', paid: 'success', connected: 'success', active: 'success', review: 'warning', pending: 'warning', connecting: 'warning', qr: 'warning', pairing: 'warning', grace: 'warning',
    rejected: 'danger', failed: 'danger', disconnected: 'danger', logged_out: 'danger', suspended: 'danger', paused: 'danger', expired: 'danger', trial: 'brand',
};

export function NotesPanel({ notes, url }: { notes: Note[]; url: string }) {
    const { t, locale } = useTrans();
    const confirm = useConfirm();
    const form = useForm({ body: '', pinned: false });

    return (
        <Card360 title={t('Internal notes')} action={<StickyNote className="size-4 text-muted-foreground" />}>
            <form className="grid gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(url, { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                <Textarea rows={2} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Only platform staff see this.')} aria-label={t('New note')} data-test="note-body" />
                <div className="flex items-center justify-between">
                    <label className="flex items-center gap-2 text-xs"><Checkbox checked={form.data.pinned} onCheckedChange={(v) => form.setData('pinned', !!v)} />{t('Pin to top')}</label>
                    <Button size="sm" disabled={!form.data.body.trim() || form.processing}><Plus />{t('Add note')}</Button>
                </div>
            </form>
            {notes.length === 0 ? <p className="text-xs text-muted-foreground">{t('No notes yet.')}</p> : (
                <ul className="grid gap-2">
                    {notes.map((n) => (
                        <li key={n.id} className={cn('group rounded-xl border p-3 text-sm', n.pinned && 'border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_8%,transparent)]')}>
                            <p className="whitespace-pre-wrap">{n.body}</p>
                            <div className="mt-1 flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                {n.pinned && <Pin className="size-3" />}{n.author ?? t('System')} · {relativeTime(n.created_at, locale)}
                                <button type="button" className="ml-auto opacity-0 group-hover:opacity-100 focus:opacity-100 hover:text-destructive-foreground" aria-label={t('Delete note')}
                                    onClick={async () => (await confirm({ title: t('Delete this note?'), description: t('The note is removed for everyone. The deletion is recorded in the audit log.'), destructive: true, confirmLabel: t('Delete') })).ok && router.delete(`${url}/${n.id}`, { preserveScroll: true })}>
                                    <Trash2 className="size-3.5" />
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card360>
    );
}

export function TagEditor({ tags, options, url }: { tags: string[]; options: string[]; url: string }) {
    const { t } = useTrans();
    const [custom, setCustom] = useState('');
    const save = (next: string[]) => router.put(url, { tags: next }, { preserveScroll: true });

    return (
        <div className="flex flex-wrap items-center gap-1.5" data-test="tag-editor">
            {tags.map((tg) => (
                <Badge key={tg} variant={/risk|not contact/i.test(tg) ? 'danger' : tg === 'VIP' ? 'warning' : 'brand'} className="gap-1">
                    {t(tg)}
                    <button type="button" aria-label={t('Remove tag :tag', { tag: tg })} onClick={() => save(tags.filter((x) => x !== tg))}><X className="size-3" /></button>
                </Badge>
            ))}
            <DropdownMenu>
                <DropdownMenuTrigger asChild><Button size="sm" variant="ghost" className="h-6 px-2 text-xs"><Plus className="size-3" />{t('Tag')}</Button></DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-56">
                    {options.filter((o) => !tags.includes(o)).map((o) => <DropdownMenuItem key={o} onSelect={() => save([...tags, o])}>{t(o)}</DropdownMenuItem>)}
                    <form className="flex gap-1 p-1" onSubmit={(e: FormEvent) => { e.preventDefault(); if (custom.trim()) save([...tags, custom.trim()]); setCustom(''); }}>
                        <Input value={custom} onChange={(e) => setCustom(e.target.value)} placeholder={t('Custom tag')} className="h-7 text-xs" onKeyDown={(e) => e.stopPropagation()} />
                    </form>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

const USAGE_LABEL: Record<string, string> = { customers: 'Customer workspaces', messages: 'Messages this month', numbers: 'Numbers', contacts: 'Contacts', members: 'Team members', campaigns: 'Campaigns this month', api_calls: 'API calls this month' };

export function UsageBars({ usage }: { usage: UsageRow[] }) {
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');

    return (
        <ul className="grid gap-3" data-test="usage-bars">
            {usage.map((u) => {
                const pct = u.limit ? Math.min(100, Math.round((u.used / u.limit) * 100)) : null;

                return (
                    <li key={u.key} className="grid gap-1 text-sm">
                        <div className="flex justify-between gap-2"><span>{t(USAGE_LABEL[u.key] ?? u.key)}</span><span className="tabular text-muted-foreground"><span className="text-foreground">{nf.format(u.used)}</span> / {u.limit === null ? '∞' : nf.format(u.limit)}{pct !== null && ` · ${pct}%`}</span></div>
                        <div className="h-1.5 rounded-full bg-muted"><div className={cn('h-full rounded-full', pct === null ? 'bg-[var(--series-1)]/40' : pct >= 100 ? 'bg-destructive' : pct >= 80 ? 'bg-warning' : 'bg-[var(--series-1)]')} style={{ width: `${pct ?? 8}%` }} /></div>
                    </li>
                );
            })}
        </ul>
    );
}

export function PaymentsList({ payments, workspaceName }: { payments: PaymentRow[]; workspaceName?: (id: number) => string | undefined }) {
    const { t, locale } = useTrans();
    if (payments.length === 0) return <p className="text-sm text-muted-foreground">{t('No payments yet.')}</p>;

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[34rem] text-sm" data-test="payments-list">
                <thead className="text-xs text-muted-foreground"><tr className="border-b"><th className="py-1.5 text-left font-medium">#</th><th className="py-1.5 text-left font-medium">{t('For')}</th><th className="py-1.5 text-left font-medium">{t('Method')}</th><th className="py-1.5 text-left font-medium">{t('Status')}</th><th className="py-1.5 text-right font-medium">{t('Amount')}</th><th className="py-1.5 text-right font-medium">{t('Date')}</th></tr></thead>
                <tbody>
                    {payments.map((p) => (
                        <tr key={p.id} className="border-b last:border-0">
                            <td className="py-1.5"><Link href={`/admin/payments?search=${p.id}&open=${p.id}`} className="text-brand hover:underline">#{p.id}</Link></td>
                            <td className="py-1.5">{p.label}{workspaceName?.(p.workspace_id) && <span className="block text-xs text-muted-foreground">{workspaceName(p.workspace_id)}</span>}</td>
                            <td className="py-1.5 text-xs uppercase">{p.method}</td>
                            <td className="py-1.5"><Badge variant={STATUS_VARIANT[p.status] ?? 'muted'}>{t(p.status)}</Badge></td>
                            <td className="py-1.5 text-right tabular">{money(p.total)}</td>
                            <td className="py-1.5 text-right text-xs text-muted-foreground">{relativeTime(p.created_at, locale)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function InvoicesList({ invoices }: { invoices: InvoiceRow[] }) {
    const { t, locale } = useTrans();
    if (invoices.length === 0) return <p className="text-sm text-muted-foreground">{t('No invoices yet.')}</p>;

    return (
        <ul className="divide-y text-sm">
            {invoices.map((i) => (
                <li key={i.id} className="flex items-center gap-2 py-1.5">
                    <span className="flex-1 font-mono text-xs">{i.number}</span>
                    <span className="tabular">{money(i.total)}</span>
                    <span className="w-24 text-right text-xs text-muted-foreground">{i.issued_at ? relativeTime(i.issued_at, locale) : '—'}</span>
                    <a href={`/admin/invoices/${i.id}`} className="text-muted-foreground hover:text-foreground" aria-label={t('Download PDF')}><Download className="size-4" /></a>
                </li>
            ))}
        </ul>
    );
}

export function NumbersList({ numbers }: { numbers: NumberRow[] }) {
    const { t, locale } = useTrans();
    if (numbers.length === 0) return <p className="text-sm text-muted-foreground">{t('No numbers.')}</p>;

    return (
        <ul className="divide-y text-sm" data-test="numbers-list">
            {numbers.map((n) => (
                <li key={n.id} className="flex flex-wrap items-center gap-2 py-2">
                    <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium">{n.name || (n.phone ? formatPhone(n.phone) : '#' + n.id)}</span>
                        <span className="text-xs text-muted-foreground">{n.phone ? formatPhone(n.phone) : '—'} · {t('seen :when', { when: n.last_seen_at ? (relativeTime(n.last_seen_at, locale) ?? '') : '—' })}</span>
                        {n.last_error && n.status !== 'connected' && <span className="block truncate text-xs text-destructive-foreground">{n.last_error}</span>}
                    </span>
                    {n.health_score !== null && <HealthPill score={n.health_score} />}
                    <Badge variant={STATUS_VARIANT[n.status] ?? 'muted'}>{t(n.status)}</Badge>
                </li>
            ))}
        </ul>
    );
}

export function HealthPill({ score }: { score: number }) {
    const { t } = useTrans();
    const level = score >= 80 ? 'good' : score >= 60 ? 'fair' : 'at risk';

    return <Badge variant={score >= 80 ? 'success' : score >= 60 ? 'warning' : 'danger'} title={t('Health score')}>{score} · {t(level)}</Badge>;
}
