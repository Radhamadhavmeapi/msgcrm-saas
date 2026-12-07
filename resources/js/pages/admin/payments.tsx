import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, CreditCard, FileImage, KeyRound, Landmark, Plus, Receipt, Undo2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PaymentReview } from '@/components/admin/payment-review';
import type { ReviewRow } from '@/components/admin/payment-review';
import { StickyFilters } from '@/components/admin/sticky-filters';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import { useAsk } from '@/components/admin/confirm-dialog';
import type { Paginated } from '@/types';
import { formatDateTime } from '@/lib/time';

const meta = {
    razorpay: { label: 'Razorpay', icon: CreditCard },
    upi: { label: 'UPI (direct)', icon: KeyRound },
    bank: { label: 'Bank transfer', icon: Landmark },
    manual: { label: 'Manual payments', icon: Receipt },
} as const;

type Row = { id: number; workspace_id: number; workspace: string; purpose: string; label: string; subtotal: string; discount: string; tax: string; total: string; method: string; status: string; reference: string | null; notes: string | null; reject_reason: string | null; created_at: string; has_proof: boolean; invoice: { id: number; number: string } | null };
type Props = {
    payments: Paginated<Row>;
    counts: Record<string, number>;
    revenue: { month: number };
    filters: { status: string; search: string };
    methods: { key: keyof typeof meta; enabled: boolean; configured: boolean }[];
    plans: { id: number; name: string; price: string; price_yearly: string | null }[];
    workspaces: { id: number; name: string }[];
};

const inr = (n: number | string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(n));

function Manual({ p, onClose }: { p: Props; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ workspace_id: '', purpose: 'plan', plan_id: '', interval: 'month', amount: '', reference: '', notes: '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Record a manual payment')}</DialogTitle>
                    <DialogDescription>{t('Cash, cheque or any payment received outside the app. It is applied immediately and invoiced.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post('/admin/payments/manual', { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <Select value={form.data.workspace_id} onValueChange={(v) => form.setData('workspace_id', v)}>
                        <SelectTrigger aria-label={t('Workspace')}>
                            <SelectValue placeholder={t('Workspace')} />
                        </SelectTrigger>
                        <SelectContent>
                            {p.workspaces.map((w) => (
                                <SelectItem key={w.id} value={String(w.id)}>
                                    {w.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.workspace_id} />
                    <Select value={form.data.purpose} onValueChange={(v) => form.setData('purpose', v)}>
                        <SelectTrigger aria-label={t('For')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="plan">{t('Plan')}</SelectItem>
                            <SelectItem value="wallet">{t('Wallet top-up')}</SelectItem>
                        </SelectContent>
                    </Select>
                    {form.data.purpose === 'plan' ? (
                        <div className="grid grid-cols-2 gap-2">
                            <Select value={form.data.plan_id} onValueChange={(v) => form.setData('plan_id', v)}>
                                <SelectTrigger aria-label={t('Plan')}>
                                    <SelectValue placeholder={t('Plan')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {p.plans.map((x) => (
                                        <SelectItem key={x.id} value={String(x.id)}>
                                            {x.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select value={form.data.interval} onValueChange={(v) => form.setData('interval', v)}>
                                <SelectTrigger aria-label={t('Billing period')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="month">{t('Monthly')}</SelectItem>
                                    <SelectItem value="year">{t('Yearly')}</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.plan_id} />
                        </div>
                    ) : (
                        <Input type="number" min={1} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} placeholder={t('Amount (₹)')} aria-label={t('Amount')} />
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="m-ref">{t('Reference (receipt / cheque no.)')}</Label>
                        <Input id="m-ref" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} required />
                        <InputError message={form.errors.reference} />
                    </div>
                    <Input value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} placeholder={t('Notes (optional)')} aria-label={t('Notes')} />
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !form.data.workspace_id}>
                            {t('Record and apply')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminPayments(p: Props) {
    const ask = useAsk();
    const { t } = useTrans();
    const [manual, setManual] = useState(false);
    const [rejecting, setRejecting] = useState<Row | null>(null);
    const [reason, setReason] = useState('');
    const [refunding, setRefunding] = useState<Row | null>(null);
    const [refundReason, setRefundReason] = useState('');
    const tabs = [
        ['review', t('To review')],
        ['pending', t('Started')],
        ['approved', t('Approved')],
        ['rejected', t('Rejected')],
        ['all', t('All')],
    ];
    const tone: Record<string, 'success' | 'warning' | 'destructive' | 'muted'> = { approved: 'success', review: 'warning', rejected: 'destructive' };

    return (
        <>
            <Head title={t('Payments')} />
            <PageBody>
                <StickyFilters />
                <PageHeader
                    icon={CreditCard}
                    tone="teal"
                    title={t('Payments')}
                    description={t('Review UPI and bank-transfer payments, record offline ones, and see what came in.')}
                    stats={[
                        { label: t('To review'), value: p.counts.review ?? 0 },
                        { label: t('Revenue this month'), value: inr(p.revenue.month) },
                    ]}
                    actions={
                        <div className="flex gap-2">
                            <Button asChild variant="outline">
                                <Link href="/admin/settings/payments">{t('Payment settings')}</Link>
                            </Button>
                            <Button variant="gradient" onClick={() => setManual(true)}>
                                <Plus />
                                {t('Manual payment')}
                            </Button>
                        </div>
                    }
                />
                <div className="flex flex-wrap gap-2">
                    {p.methods.map((m) => {
                        const M = meta[m.key];
                        return (
                            <span key={m.key} className="inline-flex items-center gap-2 rounded-xl border bg-card/80 px-3 py-1.5 text-sm">
                                <M.icon className="size-4 text-brand" />
                                {t(M.label)}
                                <Badge variant={m.enabled ? (m.configured ? 'success' : 'warning') : 'muted'}>{m.enabled ? (m.configured ? t('Enabled') : t('Needs details')) : t('Off')}</Badge>
                            </span>
                        );
                    })}
                </div>
                <nav className="flex flex-wrap gap-1" aria-label={t('Status')}>
                    {tabs.map(([k, label]) => (
                        <Link key={k} href={`/admin/payments?status=${k}`} preserveScroll className={cn('rounded-xl px-3 py-1.5 text-sm', p.filters.status === k ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}>
                            {label}
                            {k !== 'all' && p.counts[k] ? ` (${p.counts[k]})` : ''}
                        </Link>
                    ))}
                </nav>
                {p.filters.status === 'review' && p.payments.data.length > 0 ? (
                    <PaymentReview rows={p.payments.data as unknown as ReviewRow[]} initial={Number(new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '').get('open')) || null} />
                ) : p.payments.data.length === 0 ? (
                    <EmptyState icon={Receipt} title={p.filters.status === 'review' ? t('Nothing to review') : t('No payments')} description={t('UPI and bank-transfer payments wait here until you approve them. Razorpay payments are approved automatically.')} />
                ) : (
                    <div className="grid gap-2">
                        {p.payments.data.map((x) => (
                            <div key={x.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {x.workspace} · {x.label}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        #{x.id} · {formatDateTime(x.created_at)} · <span className="uppercase">{x.method}</span>
                                        {x.reference && (
                                            <>
                                                {' '}
                                                · {t('Ref')} <code>{x.reference}</code>
                                            </>
                                        )}
                                        {x.invoice && ` · ${x.invoice.number}`}
                                    </p>
                                    {x.notes && <p className="text-xs">{x.notes}</p>}
                                    {x.reject_reason && <p className="text-xs text-destructive-foreground">{x.reject_reason}</p>}
                                </div>
                                <span className="text-lg font-semibold tabular">{inr(x.total)}</span>
                                <Badge variant={tone[x.status] ?? 'muted'}>{x.status}</Badge>
                                {x.has_proof && (
                                    <Button asChild size="sm" variant="ghost">
                                        <a href={`/admin/payments/${x.id}/proof`} target="_blank" rel="noreferrer">
                                            <FileImage className="size-3.5" />
                                            {t('Proof')}
                                        </a>
                                    </Button>
                                )}
                                {x.invoice && (
                                    <Button asChild size="sm" variant="ghost">
                                        <a href={`/admin/invoices/${x.invoice.id}`} target="_blank" rel="noreferrer">
                                            {t('Invoice')}
                                        </a>
                                    </Button>
                                )}
                                {x.status === 'approved' && (
                                    <Button size="sm" variant="ghost" onClick={() => setRefunding(x)}>
                                        <Undo2 className="size-3.5" />
                                        {t('Mark refunded')}
                                    </Button>
                                )}
                                {(x.status === 'review' || x.status === 'pending') && (
                                    <>
                                        <Button size="sm" variant="gradient" onClick={() => ask(t('Approve :amount from :ws? The purchase is applied right away.', { amount: inr(x.total), ws: x.workspace }), () => router.post(`/admin/payments/${x.id}/approve`, {}, { preserveScroll: true }))}>
                                            <Check className="size-3.5" />
                                            {t('Approve')}
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => setRejecting(x)}>
                                            <X className="size-3.5" />
                                            {t('Reject')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        ))}
                        <Pagination page={p.payments} />
                    </div>
                )}
            </PageBody>
            {manual && <Manual p={p} onClose={() => setManual(false)} />}
            <Dialog open={!!rejecting} onOpenChange={(o) => !o && setRejecting(null)}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Reject payment')}</DialogTitle>
                        <DialogDescription>{t('The customer sees this reason and can submit again.')}</DialogDescription>
                    </DialogHeader>
                    <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('e.g. UTR not found in our bank statement')} aria-label={t('Reason')} />
                    <DialogFooter>
                        <Button
                            variant="destructive"
                            disabled={!reason.trim()}
                            onClick={() =>
                                rejecting &&
                                router.post(`/admin/payments/${rejecting.id}/reject`, { reason }, { preserveScroll: true, onSuccess: () => { setRejecting(null); setReason(''); } })
                            }
                        >
                            {t('Reject')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={!!refunding} onOpenChange={(o) => !o && setRefunding(null)}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Mark payment as refunded')}</DialogTitle>
                        <DialogDescription>{t('Use after refunding outside the app. Reverses referral commission; the plan is not changed.')}</DialogDescription>
                    </DialogHeader>
                    {refunding && (
                        <p className="text-sm">
                            {refunding.workspace} · {refunding.label} · <span className="font-medium">{inr(refunding.total)}</span>
                        </p>
                    )}
                    <Input value={refundReason} onChange={(e) => setRefundReason(e.target.value)} maxLength={500} placeholder={t('e.g. Refunded by bank transfer on request')} aria-label={t('Reason')} />
                    <DialogFooter>
                        <Button
                            variant="destructive"
                            disabled={!refundReason.trim()}
                            onClick={() =>
                                refunding &&
                                router.post(`/admin/payments/${refunding.id}/refund`, { reason: refundReason }, { preserveScroll: true, onSuccess: () => { setRefunding(null); setRefundReason(''); } })
                            }
                        >
                            {t('Mark refunded')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminPayments.layout = { breadcrumbs: [{ title: 'Payments', href: '/admin/payments' }] };
