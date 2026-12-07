import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Copy, CreditCard, FileImage, Plus, Receipt, Settings2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import { useAsk } from '@/components/admin/confirm-dialog';
import type { Paginated } from '@/types';
import { formatDateTime } from '@/lib/time';

type Row = { id: number; workspace: string; label: string; total: string; method: string; status: string; reference: string | null; notes: string | null; reject_reason: string | null; created_at: string; has_proof: boolean; invoice: { id: number; number: string } | null };
type Settings = {
    razorpay: { enabled: boolean; key_id: string; has_secret: boolean; has_webhook_secret: boolean };
    upi: { enabled: boolean; vpa: string; payee: string };
    bank: { enabled: boolean; account_name?: string; account_number?: string; ifsc?: string; bank_name?: string; branch?: string };
    manual: { enabled: boolean; instructions: string };
};
type Props = {
    payments: Paginated<Row>;
    filters: { status: string };
    counts: Record<string, number>;
    settings: Settings;
    invoiceProfile: Record<string, string>;
    webhookUrl: string;
    collecting: boolean;
    plans: { id: number; name: string }[];
    workspaces: { id: number; name: string }[];
};
const inr = (n: number | string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(n));

function SettingsDialog({ p, onClose }: { p: Props; onClose: () => void }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const s = p.settings;
    const form = useForm({
        razorpay: { enabled: s.razorpay.enabled, key_id: s.razorpay.key_id, key_secret: '', webhook_secret: '' },
        upi: { ...s.upi },
        bank: { enabled: s.bank.enabled, account_name: s.bank.account_name ?? '', account_number: s.bank.account_number ?? '', ifsc: s.bank.ifsc ?? '', bank_name: s.bank.bank_name ?? '', branch: s.bank.branch ?? '' },
        manual: { ...s.manual },
        invoice: { company_name: p.invoiceProfile.company_name ?? '', gstin: p.invoiceProfile.gstin ?? '', state_code: p.invoiceProfile.state_code ?? '', address: p.invoiceProfile.address ?? '', invoice_prefix: p.invoiceProfile.invoice_prefix ?? '' },
    });
    const d = form.data;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const set = <K extends keyof typeof d>(k: K, patch: Partial<(typeof d)[K]>) => form.setData(k, { ...d[k], ...patch } as any);
    const err = (k: string) => (form.errors as Record<string, string>)[k];

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Your payment methods')}</DialogTitle>
                    <DialogDescription>{t('Turn on at least one to collect your customers\' payments yourself. Otherwise the platform collects them. Secrets are stored encrypted.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.put('/reseller/payments/settings', { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <section className="grid gap-2 rounded-xl border p-3">
                        <label className="flex items-center justify-between font-medium">
                            UPI <Switch checked={d.upi.enabled} onCheckedChange={(v) => set('upi', { enabled: v })} />
                        </label>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Input value={d.upi.vpa} onChange={(e) => set('upi', { vpa: e.target.value })} placeholder="business@okhdfcbank" aria-label={t('UPI ID')} />
                            <Input value={d.upi.payee} onChange={(e) => set('upi', { payee: e.target.value })} placeholder={t('Payee name')} aria-label={t('Payee name')} />
                        </div>
                        <InputError message={err('upi.vpa')} />
                    </section>
                    <section className="grid gap-2 rounded-xl border p-3">
                        <label className="flex items-center justify-between font-medium">
                            {t('Bank transfer')} <Switch checked={d.bank.enabled} onCheckedChange={(v) => set('bank', { enabled: v })} />
                        </label>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Input value={d.bank.account_name} onChange={(e) => set('bank', { account_name: e.target.value })} placeholder={t('Account name')} aria-label={t('Account name')} />
                            <Input value={d.bank.account_number} onChange={(e) => set('bank', { account_number: e.target.value })} placeholder={t('Account number')} aria-label={t('Account number')} />
                            <Input value={d.bank.ifsc} onChange={(e) => set('bank', { ifsc: e.target.value.toUpperCase() })} placeholder="IFSC" aria-label="IFSC" />
                            <Input value={d.bank.bank_name} onChange={(e) => set('bank', { bank_name: e.target.value })} placeholder={t('Bank name')} aria-label={t('Bank name')} />
                        </div>
                        <InputError message={err('bank.ifsc') ?? err('bank.account_number')} />
                    </section>
                    <section className="grid gap-2 rounded-xl border p-3">
                        <label className="flex items-center justify-between font-medium">
                            Razorpay <Switch checked={d.razorpay.enabled} onCheckedChange={(v) => set('razorpay', { enabled: v })} />
                        </label>
                        <div className="grid gap-2 sm:grid-cols-3">
                            <Input value={d.razorpay.key_id} onChange={(e) => set('razorpay', { key_id: e.target.value })} placeholder="rzp_live_…" aria-label={t('Key ID')} />
                            <Input type="password" autoComplete="new-password" value={d.razorpay.key_secret} onChange={(e) => set('razorpay', { key_secret: e.target.value })} placeholder={s.razorpay.has_secret ? t('Saved (leave empty to keep)') : t('Key secret')} aria-label={t('Key secret')} />
                            <Input type="password" autoComplete="new-password" value={d.razorpay.webhook_secret} onChange={(e) => set('razorpay', { webhook_secret: e.target.value })} placeholder={s.razorpay.has_webhook_secret ? t('Saved (leave empty to keep)') : t('Webhook secret')} aria-label={t('Webhook secret')} />
                        </div>
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            {t('Razorpay webhook URL (events: payment.captured, payment.failed):')} <code className="truncate">{p.webhookUrl}</code>
                            <Button type="button" size="icon" variant="ghost" className="size-6" onClick={() => copy(p.webhookUrl)} aria-label={t('Copy')}>
                                <Copy className="size-3" />
                            </Button>
                        </p>
                    </section>
                    <section className="grid gap-2 rounded-xl border p-3">
                        <p className="font-medium">{t('Invoice details')}</p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Input value={d.invoice.company_name} onChange={(e) => set('invoice', { company_name: e.target.value })} placeholder={t('Company name on invoices')} aria-label={t('Company name on invoices')} />
                            <Input value={d.invoice.gstin} onChange={(e) => set('invoice', { gstin: e.target.value.toUpperCase() })} placeholder="GSTIN" aria-label="GSTIN" />
                            <Input value={d.invoice.state_code} onChange={(e) => set('invoice', { state_code: e.target.value })} placeholder={t('State code, e.g. 27')} aria-label={t('State code')} />
                            <Input value={d.invoice.invoice_prefix} onChange={(e) => set('invoice', { invoice_prefix: e.target.value })} placeholder={t('Invoice prefix, e.g. ACME-')} aria-label={t('Invoice number prefix')} />
                        </div>
                        <Textarea rows={2} value={d.invoice.address} onChange={(e) => set('invoice', { address: e.target.value })} placeholder={t('Registered address')} aria-label={t('Registered address')} />
                        <InputError message={err('invoice.gstin') ?? err('invoice.state_code')} />
                    </section>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ManualDialog({ p, onClose }: { p: Props; onClose: () => void }) {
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
                        form.post('/reseller/payments/manual', { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <Select value={form.data.workspace_id} onValueChange={(v) => form.setData('workspace_id', v)}>
                        <SelectTrigger aria-label={t('Customer')}>
                            <SelectValue placeholder={t('Customer')} />
                        </SelectTrigger>
                        <SelectContent>
                            {p.workspaces.map((w) => (
                                <SelectItem key={w.id} value={String(w.id)}>
                                    {w.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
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
                    ) : (
                        <Input type="number" min={1} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} placeholder={t('Amount (₹)')} aria-label={t('Amount')} />
                    )}
                    <InputError message={form.errors.plan_id} />
                    <div className="grid gap-1.5">
                        <Label htmlFor="rm-ref">{t('Reference (receipt / cheque no.)')}</Label>
                        <Input id="rm-ref" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} required />
                    </div>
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

export default function ResellerPayments(p: Props) {
    const ask = useAsk();
    const { t } = useTrans();
    const [settings, setSettings] = useState(false);
    const [manual, setManual] = useState(false);
    const [rejecting, setRejecting] = useState<Row | null>(null);
    const [reason, setReason] = useState('');
    const tone: Record<string, 'success' | 'warning' | 'destructive' | 'muted'> = { approved: 'success', review: 'warning', rejected: 'destructive' };

    return (
        <>
            <Head title={t('Payments')} />
            <PageBody>
                <PageHeader
                    icon={CreditCard}
                    tone="teal"
                    title={t('Payments')}
                    description={p.collecting ? t('You collect your customers\' payments. Review UPI and bank transfers here.') : t('The platform collects your customers\' payments. Add your own methods to collect them yourself.')}
                    actions={
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => setSettings(true)}>
                                <Settings2 />
                                {t('Payment methods')}
                            </Button>
                            <Button variant="gradient" onClick={() => setManual(true)}>
                                <Plus />
                                {t('Manual payment')}
                            </Button>
                        </div>
                    }
                />
                <nav className="flex flex-wrap gap-1" aria-label={t('Status')}>
                    {[
                        ['review', t('To review')],
                        ['approved', t('Approved')],
                        ['rejected', t('Rejected')],
                        ['all', t('All')],
                    ].map(([k, label]) => (
                        <Link key={k} href={`/reseller/payments?status=${k}`} preserveScroll className={cn('rounded-xl px-3 py-1.5 text-sm', p.filters.status === k ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}>
                            {label}
                            {k !== 'all' && p.counts[k] ? ` (${p.counts[k]})` : ''}
                        </Link>
                    ))}
                </nav>
                {p.payments.data.length === 0 ? (
                    <EmptyState icon={Receipt} title={t('Nothing here')} description={t('Payments your customers make with your methods show up here.')} />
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
                                        {x.reference && ` · ${t('Ref')} ${x.reference}`}
                                    </p>
                                    {x.reject_reason && <p className="text-xs text-destructive-foreground">{x.reject_reason}</p>}
                                </div>
                                <span className="font-semibold tabular">{inr(x.total)}</span>
                                <Badge variant={tone[x.status] ?? 'muted'}>{x.status}</Badge>
                                {x.has_proof && (
                                    <Button asChild size="sm" variant="ghost">
                                        <a href={`/reseller/payments/${x.id}/proof`} target="_blank" rel="noreferrer">
                                            <FileImage className="size-3.5" />
                                            {t('Proof')}
                                        </a>
                                    </Button>
                                )}
                                {x.invoice && (
                                    <Button asChild size="sm" variant="ghost">
                                        <a href={`/reseller/invoices/${x.invoice.id}`} target="_blank" rel="noreferrer">
                                            {t('Invoice')}
                                        </a>
                                    </Button>
                                )}
                                {(x.status === 'review' || x.status === 'pending') && (
                                    <>
                                        <Button size="sm" variant="gradient" onClick={() => ask(t('Approve :amount from :ws? The purchase is applied right away.', { amount: inr(x.total), ws: x.workspace }), () => router.post(`/reseller/payments/${x.id}/approve`, {}, { preserveScroll: true }))}>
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
            {settings && <SettingsDialog p={p} onClose={() => setSettings(false)} />}
            {manual && <ManualDialog p={p} onClose={() => setManual(false)} />}
            <Dialog open={!!rejecting} onOpenChange={(o) => !o && setRejecting(null)}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Reject payment')}</DialogTitle>
                        <DialogDescription>{t('The customer sees this reason and can submit again.')}</DialogDescription>
                    </DialogHeader>
                    <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('e.g. UTR not found in our bank statement')} aria-label={t('Reason')} />
                    <DialogFooter>
                        <Button variant="destructive" disabled={!reason.trim()} onClick={() => rejecting && router.post(`/reseller/payments/${rejecting.id}/reject`, { reason }, { preserveScroll: true, onSuccess: () => { setRejecting(null); setReason(''); } })}>
                            {t('Reject')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

ResellerPayments.layout = { breadcrumbs: [{ title: 'Payments', href: '/reseller/payments' }] };
