import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, BadgePercent, Copy, CreditCard, Download, FileText, Gift, Handshake, Landmark, Moon, Package, QrCode, Receipt, RefreshCw, Users, Wallet } from 'lucide-react';
import QRCode from 'qrcode';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Meter } from '@/components/ui/meter';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type Tier = 'starter' | 'premium';
type Interval = 'year' | 'month';
type PlanType = 'referral' | 'reseller' | 'whitelabel';
type Prices = { starter_year: number | null; premium_year: number | null; starter_month: number | null; premium_month: number | null };
type CurrentPlan = { id: number; slug: string; name: string; type: PlanType; term_months: number | null; included_accounts: number; conditions_summary: string | null; priority_support: boolean; android_app_included: boolean; fee: number; prices: Prices };
type PlanOption = { id: number; slug: string; name: string; type: PlanType; fee: number; currency: string; gst_rate: number; term_months: number | null; included_accounts: number; wholesale: Prices; priority_support: boolean; android_app_included: boolean; conditions_summary: string | null };
type Partner = {
    is_partner: boolean;
    status: string | null;
    plan: CurrentPlan | null;
    pending_plan: { slug: string; name: string } | null;
    started_at: string | null;
    term_ends_at: string | null;
    activated_at: string | null;
    included: { total: number; used: number };
    wholesale_interval: Interval | null;
    warning_reason: string | null;
    domain_sleeping: boolean;
    fallback_url: string | null;
    conditions_waived: boolean;
    agreement: { version: string | null; accepted_at: string | null; url: string | null };
};
type Volume = { live_paid: number; discount_pct: number; next: { min: number; pct: number; missing: number } | null; tiers: { min: number; pct: number }[] };
type Conditions = { window_days: number; min_paid: number; paid_so_far: number; days_left: number | null } | null;
type Customer = { id: number; name: string; partner_tier: Tier | null; partner_interval: Interval | null; partner_auto_renew: boolean; paid_until: string | null; trial_ends_at: string | null; read_only: boolean; live: boolean };
type Renewal = { id: number; name: string; paid_until: string; auto_renew: boolean };
type Charge = { id: number; kind: string; description: string; tier: Tier | null; addon: string | null; status: string; discount_pct: number; used_included: boolean; payment_id: number | null; amount: number; list_amount: number; due_at: string | null; paid_at: string | null; overdue: boolean };
type PaymentRow = { id: number; total: string | number; method: string; status: string; reference: string | null; reject_reason: string | null; created_at: string };
type InvoiceRow = { id: number; number: string; total: string | number; created_at: string };
type LedgerRow = { id: number; type: string; amount: string | number; balance_after: string | number; description: string | null; created_at: string };
type PayoutRow = { id: number; amount: string | number; method: string; status: string; reference: string | null; note: string | null; created_at: string };
type Referral = {
    code: string | null;
    link: string | null;
    signup_link: string | null;
    customers: { name: string; referred_at: string | null }[];
    rate: number;
    months: number;
    balance: number;
    available: number;
    payout_min: number;
    ledger: LedgerRow[];
    payouts: PayoutRow[];
};
type Addon = { key: string; label: string; price: number; per_customer: boolean; one_time: boolean; available: boolean; included: boolean };
/** Optional: the platform's enabled payment methods (PaymentConfig::public()). When absent all three methods are offered. */
type Methods = { razorpay: { key_id: string } | null; upi: { vpa: string; payee: string } | null; bank: { account_name?: string; account_number?: string; ifsc?: string; bank_name?: string; branch?: string } | null; manual: { instructions: string | null } | null };
type Props = {
    partner: Partner;
    volume: Volume;
    conditions: Conditions;
    customers: Customer[];
    renewals: Renewal[];
    charges: Charge[];
    payments: PaymentRow[];
    invoices: InvoiceRow[];
    referral: Referral;
    addons: Addon[];
    plans: PlanOption[];
    upgrade_credit: number;
    trials: { active: number; max: number; days: number };
    methods?: Methods;
};
type PayMethod = 'razorpay' | 'upi' | 'bank';
type CheckoutResponse = { payment_id: number; order_id?: string; amount?: number; key_id?: string; name?: string; description?: string; prefill?: Record<string, string>; upi_url?: string | null; total?: number };
type RazorpayCtor = new (o: Record<string, unknown>) => { open: () => void };

const inr = (n: number | string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: Number(n) % 1 ? 2 : 0 }).format(Number(n));
const razorpayCtor = (): RazorpayCtor | undefined => (window as unknown as { Razorpay?: RazorpayCtor }).Razorpay;
const opts = { preserveScroll: true } as const;

function loadRazorpay(): Promise<boolean> {
    if (razorpayCtor()) return Promise.resolve(true);
    return new Promise((resolve) => {
        const s = document.createElement('script');
        s.src = 'https://checkout.razorpay.com/v1/checkout.js';
        s.onload = () => resolve(true);
        s.onerror = () => resolve(false);
        document.body.appendChild(s);
    });
}

function useDate() {
    const { locale } = useTrans();
    return (s: string | null) => (s ? new Date(s).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
}

function Clauses({ whitelabel }: { whitelabel: boolean }) {
    const { t } = useTrans();
    return (
        <ul className="grid list-disc gap-1.5 pl-5 text-sm text-muted-foreground">
            <li>{t('We link numbers by QR, like WhatsApp Web. This is not the official WhatsApp Business API, and WhatsApp may restrict numbers that are misused. Neither we nor you can lift a restriction, and we are not liable for restricted numbers.')}</li>
            <li>{t('Bulk unsolicited messaging is not allowed; accounts used for spam are suspended.')}</li>
            <li>{whitelabel ? t('On white-label plans you handle first-line customer support and escalate to us.') : t('Reseller-plan tickets come to us.')}</li>
        </ul>
    );
}

function StatusBadge({ status }: { status: string }) {
    const { t } = useTrans();
    const map: Record<string, { label: string; variant: 'success' | 'warning' | 'danger' | 'muted' }> = {
        active: { label: t('Active'), variant: 'success' },
        warning: { label: t('Warning'), variant: 'warning' },
        domain_sleeping: { label: t('Domain sleeping'), variant: 'danger' },
        applied: { label: t('Waiting for payment'), variant: 'muted' },
        pending: { label: t('Pending'), variant: 'warning' },
        paid: { label: t('Paid'), variant: 'success' },
        approved: { label: t('Approved'), variant: 'success' },
        review: { label: t('In review'), variant: 'warning' },
        requested: { label: t('Requested'), variant: 'warning' },
        rejected: { label: t('Rejected'), variant: 'danger' },
        failed: { label: t('Failed'), variant: 'muted' },
        waived: { label: t('Waived'), variant: 'muted' },
        cancelled: { label: t('Cancelled'), variant: 'muted' },
    };
    const m = map[status] ?? { label: status, variant: 'muted' as const };
    return <Badge variant={m.variant}>{m.label}</Badge>;
}

function ProofForm({ payment, method, onDone }: { payment: number; method: 'upi' | 'bank'; onDone: () => void }) {
    const { t } = useTrans();
    const form = useForm<{ reference: string; proof: File | null }>({ reference: '', proof: null });

    return (
        <form
            className="grid gap-3"
            onSubmit={(e: FormEvent) => {
                e.preventDefault();
                form.post(`/billing/payments/${payment}/proof`, { forceFormData: true, preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="ref">{method === 'upi' ? t('UTR / UPI reference number') : t('Bank reference number')}</Label>
                <Input id="ref" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value.trim())} placeholder={method === 'upi' ? '412345678901' : 'NEFT/IMPS ref'} required />
                <InputError message={form.errors.reference} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="proof">{method === 'upi' ? t('Payment screenshot (optional)') : t('Transfer receipt')}</Label>
                <Input id="proof" type="file" accept="image/*,application/pdf" onChange={(e) => form.setData('proof', e.target.files?.[0] ?? null)} required={method === 'bank'} />
                <InputError message={form.errors.proof} />
            </div>
            <Button type="submit" variant="gradient" disabled={form.processing}>
                {form.processing && <Spinner />}
                {t('Submit for confirmation')}
            </Button>
        </form>
    );
}

function PayDialog({ charges, methods, onClose }: { charges: Charge[]; methods?: Methods; onClose: () => void }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [started, setStarted] = useState<{ id: number; method: 'upi' | 'bank'; upi?: string; qr?: string; total?: number } | null>(null);
    const subtotal = charges.reduce((s, c) => s + c.amount, 0);
    const offered: PayMethod[] = methods ? (['razorpay', 'upi', 'bank'] as const).filter((m) => methods[m] !== null) : ['razorpay', 'upi', 'bank'];
    const vpa = started?.upi ? new URLSearchParams(started.upi.split('?')[1] ?? '').get('pa') : null;

    const pay = async (method: PayMethod) => {
        setBusy(true);
        setError(null);
        const r = await postJson<CheckoutResponse>('/billing/checkout', { purpose: 'partner', charge_ids: charges.map((c) => c.id), method });
        setBusy(false);
        if (!r.ok) {
            setError(firstError(r.data, t('Something went wrong.')));
            return;
        }
        if (method === 'razorpay') {
            const Rz = (await loadRazorpay()) ? razorpayCtor() : undefined;
            if (!Rz) {
                setError(t('Could not load Razorpay. Check your connection or pay by UPI.'));
                return;
            }
            new Rz({
                key: r.data.key_id,
                order_id: r.data.order_id,
                amount: r.data.amount,
                currency: 'INR',
                name: r.data.name,
                description: r.data.description,
                prefill: r.data.prefill,
                handler: async (resp: Record<string, string>) => {
                    const v = await postJson(`/billing/payments/${r.data.payment_id}/razorpay`, resp);
                    if (v.ok) toast.success(t('Payment successful. Thank you!'));
                    else toast.error(firstError(v.data, t('Something went wrong.')));
                    onClose();
                    router.reload();
                },
            }).open();
            return;
        }
        const qr = r.data.upi_url ? await QRCode.toDataURL(r.data.upi_url, { margin: 1, width: 220 }) : undefined;
        setStarted({ id: r.data.payment_id, method, upi: r.data.upi_url ?? undefined, qr, total: r.data.total });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Pay partner charges')}</DialogTitle>
                    <DialogDescription>{started ? (started.method === 'upi' ? t('Scan with any UPI app, pay, then enter the UTR.') : t('Transfer the amount, then upload the receipt.')) : t('Review and choose how to pay.')}</DialogDescription>
                </DialogHeader>
                <dl className="grid gap-1.5 rounded-xl border bg-surface/40 p-3 text-sm">
                    {charges.map((c) => (
                        <div key={c.id} className="flex justify-between gap-3">
                            <dt className="min-w-0 truncate">{c.description}</dt>
                            <dd className="tabular">{inr(c.amount)}</dd>
                        </div>
                    ))}
                    <div className="flex justify-between border-t pt-1.5 font-semibold">
                        <dt>{t('Subtotal')}</dt>
                        <dd className="tabular">{inr(subtotal)}</dd>
                    </div>
                    <p className="text-xs text-muted-foreground">{started?.total ? t('Total with GST: :amount', { amount: inr(started.total) }) : t('18% GST is added at checkout.')}</p>
                </dl>
                {error && <p className="rounded-lg bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
                {!started && (
                    <div className="grid gap-2">
                        {offered.includes('razorpay') && (
                            <Button variant="gradient" disabled={busy} onClick={() => pay('razorpay')}>
                                {busy ? <Spinner /> : <CreditCard />}
                                {t('Pay online (card, UPI, netbanking)')}
                            </Button>
                        )}
                        {offered.includes('upi') && (
                            <Button variant="outline" disabled={busy} onClick={() => pay('upi')}>
                                <QrCode />
                                {t('Pay by UPI QR')}
                            </Button>
                        )}
                        {offered.includes('bank') && (
                            <Button variant="outline" disabled={busy} onClick={() => pay('bank')}>
                                <Landmark />
                                {t('Bank transfer')}
                            </Button>
                        )}
                        {offered.length === 0 && <p className="text-sm text-muted-foreground">{methods?.manual?.instructions || t('Online payment is not set up yet. Contact support to pay.')}</p>}
                    </div>
                )}
                {started?.method === 'upi' && (
                    <div className="grid justify-items-center gap-2 text-center">
                        {started.qr && <img src={started.qr} alt={t('UPI QR code')} className="size-52 rounded-xl bg-white p-2" />}
                        {vpa && (
                            <p className="text-sm">
                                <code>{vpa}</code>
                            </p>
                        )}
                        {started.upi && (
                            <a href={started.upi} className="text-sm text-brand underline sm:hidden">
                                {t('Open UPI app')}
                            </a>
                        )}
                    </div>
                )}
                {started?.method === 'bank' &&
                    (methods?.bank ? (
                        <dl className="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-1 rounded-xl border p-3 text-sm">
                            {[
                                [t('Account name'), methods.bank.account_name ?? ''],
                                [t('Account number'), methods.bank.account_number ?? ''],
                                ['IFSC', methods.bank.ifsc ?? ''],
                                [t('Bank'), `${methods.bank.bank_name ?? ''} ${methods.bank.branch ?? ''}`],
                            ].map(([k, v]) => (
                                <div key={k} className="contents">
                                    <dt className="text-muted-foreground">{k}</dt>
                                    <dd className="font-mono">{v}</dd>
                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => copy(v)} aria-label={t('Copy')}>
                                        <Copy className="size-3.5" />
                                    </Button>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Transfer to the bank account we shared with you, then upload the receipt.')}</p>
                    ))}
                {started && (
                    <ProofForm
                        payment={started.id}
                        method={started.method}
                        onDone={() => {
                            onClose();
                            router.reload();
                        }}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function PlanDialog({ p, onClose }: { p: Props; onClose: () => void }) {
    const { t } = useTrans();
    const current = p.partner.plan;
    const [busy, setBusy] = useState<number | null>(null);
    const price = (v: number | null, per: string) => (v === null ? '—' : `${inr(v)} / ${per}`);

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{t('Change plan')}</DialogTitle>
                    <DialogDescription>{t('A plan with a higher fee starts now, with credit for your unused time. A lower plan starts when your current term ends.')}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 sm:grid-cols-2">
                    {p.plans.map((plan) => {
                        const isCurrent = plan.id === current?.id;
                        const upgrade = !!current && plan.fee > current.fee;
                        const credit = upgrade ? Math.min(p.upgrade_credit, plan.fee) : 0;
                        return (
                            <div key={plan.id} className={cn('flex flex-col gap-2 rounded-2xl border p-4', isCurrent && 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)]')}>
                                <div className="flex items-center justify-between gap-2">
                                    <span className="font-semibold">{plan.name}</span>
                                    {isCurrent ? <Badge variant="brand">{t('Current')}</Badge> : p.partner.pending_plan?.slug === plan.slug && <Badge variant="muted">{t('Scheduled')}</Badge>}
                                </div>
                                <p>
                                    <span className="text-xl font-bold tabular">{plan.fee > 0 ? inr(plan.fee) : t('Free')}</span>
                                    {plan.term_months && <span className="text-sm text-muted-foreground"> · {t(':n months', { n: plan.term_months })}</span>}
                                </p>
                                {credit > 0 && <p className="text-xs text-brand">{t('Credit for unused time: :credit. You pay :amount.', { credit: inr(credit), amount: inr(Math.max(0, plan.fee - credit)) })}</p>}
                                <ul className="grid gap-0.5 text-sm">
                                    {plan.included_accounts > 0 && <li>{t(':n Starter accounts included', { n: plan.included_accounts })}</li>}
                                    {plan.type !== 'referral' && (
                                        <li>
                                            {t('Starter')}: {price(plan.wholesale.starter_year, t('year'))}
                                            {plan.wholesale.starter_month !== null && ` · ${price(plan.wholesale.starter_month, t('month'))}`}
                                        </li>
                                    )}
                                    {plan.type !== 'referral' && (
                                        <li>
                                            {t('Premium')}: {price(plan.wholesale.premium_year, t('year'))}
                                            {plan.wholesale.premium_month !== null && ` · ${price(plan.wholesale.premium_month, t('month'))}`}
                                        </li>
                                    )}
                                    {plan.priority_support && <li>{t('Priority support')}</li>}
                                    {plan.android_app_included && <li>{t('Branded Android app included')}</li>}
                                </ul>
                                {plan.conditions_summary && <p className="text-xs text-muted-foreground">{plan.conditions_summary}</p>}
                                {!isCurrent && (
                                    <Button className="mt-auto" size="sm" variant={upgrade ? 'gradient' : 'outline'} disabled={busy !== null} onClick={() => router.post('/reseller/programme/plan', { plan_id: plan.id }, { ...opts, onStart: () => setBusy(plan.id), onFinish: () => setBusy(null), onSuccess: onClose })}>
                                        {busy === plan.id && <Spinner />}
                                        {upgrade ? t('Upgrade now') : t('Switch at term end')}
                                    </Button>
                                )}
                            </div>
                        );
                    })}
                </div>
            </DialogContent>
        </Dialog>
    );
}

function ReferralCard({ r }: { r: Referral }) {
    const { t } = useTrans();
    const date = useDate();
    const [copied, copy] = useClipboard();
    const form = useForm<{ method: 'upi' | 'bank'; details: string }>({ method: 'upi', details: '' });
    const canPayout = r.available >= r.payout_min;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Gift className="size-4" />
                    {t('Referrals')}
                </CardTitle>
                <CardDescription>{t('Earn :rate% of what your referred customers pay for :months months.', { rate: r.rate, months: r.months })}</CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                {[
                    [t('Referral link'), r.link],
                    [t('Sign-up link'), r.signup_link],
                ].map(([label, url]) =>
                    url ? (
                        <div key={label} className="grid gap-1.5">
                            <Label>{label}</Label>
                            <div className="flex gap-2">
                                <Input readOnly value={url} onFocus={(e) => e.target.select()} />
                                <Button type="button" variant="outline" onClick={() => copy(url).then((ok) => ok && toast.success(t('Copied')))} aria-label={t('Copy')}>
                                    <Copy />
                                    {copied === url ? t('Copied') : t('Copy')}
                                </Button>
                            </div>
                        </div>
                    ) : null,
                )}
                <div className="grid grid-cols-2 gap-3 text-sm">
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">{t('Balance')}</p>
                        <p className="text-xl font-semibold tabular">{inr(r.balance)}</p>
                    </div>
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">{t('Available to withdraw')}</p>
                        <p className="text-xl font-semibold tabular">{inr(r.available)}</p>
                    </div>
                </div>
                <form
                    className="grid gap-2 rounded-xl border p-3"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post('/reseller/programme/payouts', { ...opts, onSuccess: () => form.reset() });
                    }}
                >
                    <p className="text-sm font-medium">{t('Request a payout')}</p>
                    {!canPayout && <p className="text-xs text-muted-foreground">{t('You can request a payout once :min is available.', { min: inr(r.payout_min) })}</p>}
                    <Select value={form.data.method} onValueChange={(v) => form.setData('method', v === 'bank' ? 'bank' : 'upi')} disabled={!canPayout}>
                        <SelectTrigger className="w-full" aria-label={t('Payout method')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="upi">UPI</SelectItem>
                            <SelectItem value="bank">{t('Bank transfer')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <Textarea rows={2} value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} placeholder={form.data.method === 'upi' ? t('Your UPI ID and name') : t('Account name, account number, IFSC, bank')} aria-label={t('Payout details')} disabled={!canPayout} />
                    <InputError message={form.errors.details ?? form.errors.method} />
                    <Button type="submit" variant="outline" className="justify-self-start" disabled={!canPayout || form.processing}>
                        {form.processing && <Spinner />}
                        {t('Request :amount', { amount: inr(r.available) })}
                    </Button>
                </form>
                {r.customers.length > 0 && (
                    <div className="grid gap-1">
                        <p className="text-sm font-medium">{t('Referred customers (:n)', { n: r.customers.length })}</p>
                        <ul className="grid max-h-48 gap-1 overflow-y-auto text-sm">
                            {r.customers.map((c, i) => (
                                <li key={i} className="flex justify-between gap-2">
                                    <span className="truncate">{c.name}</span>
                                    <span className="text-xs text-muted-foreground">{date(c.referred_at)}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {r.ledger.length > 0 && (
                    <div className="grid gap-1">
                        <p className="text-sm font-medium">{t('Commission history')}</p>
                        <div className="max-h-64 overflow-y-auto rounded-xl border">
                            <table className="w-full text-xs">
                                <tbody>
                                    {r.ledger.map((x) => (
                                        <tr key={x.id} className="border-t first:border-t-0">
                                            <td className="px-2 py-1.5 whitespace-nowrap">{date(x.created_at)}</td>
                                            <td className="px-2 py-1.5">{x.description ?? x.type}</td>
                                            <td className={cn('px-2 py-1.5 text-right tabular', Number(x.amount) >= 0 ? 'text-brand' : '')}>{inr(x.amount)}</td>
                                            <td className="px-2 py-1.5 text-right text-muted-foreground tabular">{inr(x.balance_after)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
                {r.payouts.length > 0 && (
                    <div className="grid gap-1">
                        <p className="text-sm font-medium">{t('Payouts')}</p>
                        <ul className="grid gap-1 text-sm">
                            {r.payouts.map((x) => (
                                <li key={x.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        {date(x.created_at)} · <span className="uppercase">{x.method}</span> · <span className="tabular">{inr(x.amount)}</span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        {(x.reference || x.note) && <span className="text-xs text-muted-foreground">{x.reference ?? x.note}</span>}
                                        <StatusBadge status={x.status} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function AddonRow({ a, customers }: { a: Addon; customers: Customer[] }) {
    const { t } = useTrans();
    const [ws, setWs] = useState('');
    const [busy, setBusy] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm">
            <div className="min-w-0 flex-1">
                <p className="font-medium">{a.label}</p>
                <p className="text-xs text-muted-foreground">
                    {a.included ? <Badge variant="brand">{t('Included')}</Badge> : <span className="tabular">{inr(a.price)}</span>}
                    {!a.included && (a.per_customer ? ` · ${t('per customer per year, prorated')}` : a.one_time ? ` · ${t('one-time')}` : '')}
                </p>
            </div>
            {a.per_customer && (
                <Select value={ws} onValueChange={setWs}>
                    <SelectTrigger className="w-48" aria-label={t('Customer')}>
                        <SelectValue placeholder={t('Choose customer')} />
                    </SelectTrigger>
                    <SelectContent>
                        {customers.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                {c.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
            <Button size="sm" variant="outline" disabled={busy || (a.per_customer && !ws)} onClick={() => router.post('/reseller/programme/addons', { addon: a.key, workspace_id: a.per_customer ? Number(ws) : null }, { ...opts, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                {busy && <Spinner />}
                {a.included ? t('Request') : t('Buy')}
            </Button>
        </div>
    );
}

export default function PartnerProgramme(p: Props) {
    const { t } = useTrans();
    const date = useDate();
    const { partner, volume, conditions, referral } = p;
    const plan = partner.plan;
    const [planOpen, setPlanOpen] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const [paying, setPaying] = useState<Charge[] | null>(null);
    const [proofFor, setProofFor] = useState<PaymentRow | null>(null);
    const payable = useMemo(() => p.charges.filter((c) => c.status === 'pending' && c.amount > 0), [p.charges]);
    const selectedCharges = payable.filter((c) => selected.includes(c.id));
    const includedLeft = Math.max(0, partner.included.total - partner.included.used);
    const hasCustomers = plan?.type !== 'referral';
    const whitelabel = plan?.type === 'whitelabel';
    const toggle = (id: number, on: boolean) => setSelected((s) => (on ? [...new Set([...s, id])] : s.filter((x) => x !== id)));

    if (!partner.is_partner) {
        return (
            <>
                <Head title={t('Partner programme')} />
                <PageBody>
                    <PageHeader icon={Handshake} tone="amber" title={t('Partner programme')} description={t('Plans, wholesale prices, referrals and payouts for partners.')} />
                    <Card>
                        <CardContent className="grid gap-2">
                            <p className="font-medium">{t('Your account is on the legacy reseller setup.')}</p>
                            <p className="text-sm text-muted-foreground">{t('Contact us to join a partner plan. Everything you have today keeps working.')}</p>
                        </CardContent>
                    </Card>
                    {referral.code && <ReferralCard r={referral} />}
                </PageBody>
            </>
        );
    }

    return (
        <>
            <Head title={t('Partner programme')} />
            <PageBody>
                <PageHeader
                    icon={Handshake}
                    tone="amber"
                    title={t('Partner programme')}
                    description={t('All prices are before 18% GST.')}
                    actions={
                        hasCustomers && (
                            <Button asChild>
                                <Link href="/reseller/customers/create">{t('Add customer')}</Link>
                            </Button>
                        )
                    }
                    stats={[
                        { label: t('Plan'), value: plan?.name ?? '—' },
                        { label: t('Live paid customers'), value: volume.live_paid },
                        { label: t('Volume discount'), value: `${volume.discount_pct}%` },
                        { label: t('Referral balance'), value: inr(referral.balance) },
                    ]}
                />

                {partner.agreement.accepted_at === null && (
                    <p className="flex flex-wrap items-center gap-2 rounded-xl bg-[color-mix(in_oklab,var(--warning)_15%,transparent)] px-4 py-3 text-sm">
                        <AlertTriangle className="size-4" />
                        {t('Please read and accept the partner agreement.')}
                        <Link href="/reseller/agreement" className="font-medium underline">
                            {t('Open agreement')}
                        </Link>
                    </p>
                )}
                {partner.domain_sleeping && (
                    <p className="flex flex-wrap items-center gap-2 rounded-xl bg-destructive/15 px-4 py-3 text-sm">
                        <Moon className="size-4" />
                        {partner.activated_at
                            ? t('Your domain is sleeping because you have no live paid customer. It wakes up as soon as a customer is paid. Meanwhile your customers can sign in at:')
                            : t('Your brand and domain go live with your first paid customer. Until then your customers can sign in at:')}
                        {partner.fallback_url && (
                            <a href={partner.fallback_url} target="_blank" rel="noreferrer" className="font-medium underline">
                                {partner.fallback_url}
                            </a>
                        )}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    {/* a) Plan */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                <Package className="size-4" />
                                {plan?.name ?? t('No plan')}
                                {partner.status && <StatusBadge status={partner.status} />}
                                {plan?.priority_support && <Badge variant="brand">{t('Priority support')}</Badge>}
                            </CardTitle>
                            <CardDescription>{plan?.conditions_summary}</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm">
                            <dl className="grid grid-cols-2 gap-2">
                                <div>
                                    <dt className="text-xs text-muted-foreground">{t('Plan fee')}</dt>
                                    <dd className="font-medium tabular">{plan && plan.fee > 0 ? inr(plan.fee) : t('Free')}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-muted-foreground">{t('Term ends')}</dt>
                                    <dd className="font-medium">{date(partner.term_ends_at)}</dd>
                                </div>
                            </dl>
                            {partner.included.total > 0 && <Meter label={t('Included accounts used (:n left)', { n: includedLeft })} used={partner.included.used} limit={partner.included.total} />}
                            {partner.warning_reason && (
                                <p className="flex items-start gap-2 rounded-lg bg-[color-mix(in_oklab,var(--warning)_15%,transparent)] px-3 py-2">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                    {partner.warning_reason}
                                </p>
                            )}
                            {partner.status === 'applied' && <p className="text-muted-foreground">{t('Pay the plan fee below to start your plan.')}</p>}
                            {partner.pending_plan && <p className="text-muted-foreground">{t('Changes to :plan when your current term ends.', { plan: partner.pending_plan.name })}</p>}
                            <Button variant="outline" className="justify-self-start" onClick={() => setPlanOpen(true)}>
                                <RefreshCw />
                                {t('Change plan')}
                            </Button>
                        </CardContent>
                    </Card>

                    {/* b) Volume */}
                    {hasCustomers && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BadgePercent className="size-4" />
                                    {t('Volume discount')}
                                </CardTitle>
                                <CardDescription>{t('The more live paid customers you have, the lower your wholesale price.')}</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3 text-sm">
                                <p>
                                    <span className="text-2xl font-bold tabular">{volume.discount_pct}%</span> <span className="text-muted-foreground">{t('off with :n live paid customers', { n: volume.live_paid })}</span>
                                </p>
                                {volume.next ? <p className="text-brand">{t(':n more for :pct% off', { n: volume.next.missing, pct: volume.next.pct })}</p> : volume.tiers.length > 0 && <p className="text-brand">{t('You have the highest discount.')}</p>}
                                {volume.tiers.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5">
                                        {volume.tiers.map((x) => (
                                            <Badge key={x.min} variant={volume.live_paid >= x.min ? 'brand' : 'muted'}>
                                                {t(':min+ customers: :pct%', { min: x.min, pct: x.pct })}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                                {plan && plan.prices.starter_month !== null && (
                                    <div className="grid gap-1.5 border-t pt-3">
                                        <p className="text-xs text-muted-foreground">{t('How new customers are billed')}</p>
                                        <div role="radiogroup" aria-label={t('Wholesale billing')} className="inline-flex w-fit rounded-xl border p-1">
                                            {(['year', 'month'] as const).map((iv) => {
                                                const on = (partner.wholesale_interval ?? 'year') === iv;
                                                return (
                                                    <button key={iv} role="radio" aria-checked={on} type="button" onClick={() => !on && router.post('/reseller/programme/interval', { interval: iv }, opts)} className={cn('rounded-lg px-3 py-1', on && 'bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] font-medium text-brand')}>
                                                        {iv === 'year' ? t('Yearly') : t('Monthly')}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {t('Starter')}: {inr(plan.prices.starter_year ?? 0)} / {t('year')} · {inr(plan.prices.starter_month ?? 0)} / {t('month')} — {t('Premium')}: {inr(plan.prices.premium_year ?? 0)} / {t('year')} · {inr(plan.prices.premium_month ?? 0)} / {t('month')}
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* c) Conditions */}
                {conditions && (
                    <Card>
                        <CardContent className="grid gap-2 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">{t('Get :min paid customers within :days days of going live', { min: conditions.min_paid, days: conditions.window_days })}</p>
                                {partner.conditions_waived ? <Badge variant="muted">{t('Waived')}</Badge> : conditions.paid_so_far >= conditions.min_paid ? <Badge variant="success">{t('Done')}</Badge> : conditions.days_left !== null && <Badge variant={conditions.days_left <= 14 ? 'warning' : 'muted'}>{t(':n days left', { n: conditions.days_left })}</Badge>}
                            </div>
                            <Meter label={t('Paid customers so far')} used={conditions.paid_so_far} limit={conditions.min_paid} />
                            {conditions.days_left === null && <p className="text-xs text-muted-foreground">{t('The clock starts with your first paid customer.')}</p>}
                        </CardContent>
                    </Card>
                )}

                {/* d) Customers */}
                {hasCustomers && (
                    <section className="grid gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="size-4" />
                                {t('Customer accounts')}
                            </h2>
                            <div className="flex items-center gap-3 text-sm text-muted-foreground">
                                {t('Trials: :a of :m (:d days each)', { a: p.trials.active, m: p.trials.max, d: p.trials.days })}
                                <Button size="sm" variant="outline" asChild>
                                    <Link href="/reseller/customers/create">{t('Add customer')}</Link>
                                </Button>
                            </div>
                        </div>
                        {p.customers.length === 0 ? (
                            <EmptyState icon={Users} title={t('No customers yet')} description={t('Add your first customer to go live.')} />
                        ) : (
                            <div className="overflow-x-auto rounded-2xl border bg-card/80">
                                <table className="w-full text-sm">
                                    <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 text-left font-medium">{t('Customer')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Tier')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Paid until')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Status')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Auto-renew')}</th>
                                            <th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.customers.map((c) => (
                                            <tr key={c.id} className="border-t">
                                                <td className="px-3 py-2 font-medium">{c.name}</td>
                                                <td className="px-3 py-2">
                                                    <Select value={c.partner_tier ?? 'starter'} onValueChange={(v) => router.post(`/reseller/programme/customers/${c.id}/tier`, { tier: v }, opts)}>
                                                        <SelectTrigger size="sm" className="w-32" aria-label={t('Tier')}>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="starter">{t('Starter')}</SelectItem>
                                                            <SelectItem value="premium">{t('Premium')}</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap">
                                                    {c.paid_until ? date(c.paid_until) : c.trial_ends_at ? <span className="text-muted-foreground">{t('Trial ends :date', { date: date(c.trial_ends_at) })}</span> : '—'}
                                                    {c.partner_interval === 'month' && <span className="text-xs text-muted-foreground"> · {t('monthly')}</span>}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex flex-wrap gap-1">
                                                        {c.live ? <Badge variant="success">{t('Live')}</Badge> : !c.paid_until && c.trial_ends_at ? <Badge variant="muted">{t('Trial')}</Badge> : <Badge variant="warning">{t('Not paid')}</Badge>}
                                                        {c.read_only && <Badge variant="danger">{t('Read-only')}</Badge>}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Switch checked={c.partner_auto_renew} onCheckedChange={(v) => router.post(`/reseller/programme/customers/${c.id}/renew`, { auto_renew: v }, opts)} aria-label={t('Auto-renew')} />
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {!c.paid_until && (
                                                        <Button size="sm" variant="outline" onClick={() => router.post(`/reseller/programme/customers/${c.id}/charge`, { tier: c.partner_tier ?? 'starter' }, opts)}>
                                                            {t('Charge now')}
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                )}

                {/* e) Renewals */}
                {hasCustomers && p.renewals.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Renewals in the next 30 days')}</CardTitle>
                            <CardDescription>{t('Accounts with auto-renew on are charged on their renewal date.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="grid gap-1.5 text-sm">
                                {p.renewals.map((r) => (
                                    <li key={r.id} className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium">{r.name}</span>
                                        <span className="flex items-center gap-2">
                                            {date(r.paid_until)}
                                            <Badge variant={r.auto_renew ? 'brand' : 'muted'}>{r.auto_renew ? t('Auto-renew') : t('Will not renew')}</Badge>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                {/* f) Charges */}
                <section className="grid gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <Receipt className="size-4" />
                            {t('Charges')}
                        </h2>
                        {payable.length > 0 && (
                            <Button variant="gradient" disabled={selectedCharges.length === 0} onClick={() => setPaying(selectedCharges)}>
                                <Wallet />
                                {selectedCharges.length > 0 ? t('Pay selected (:amount)', { amount: inr(selectedCharges.reduce((s, c) => s + c.amount, 0)) }) : t('Pay selected')}
                            </Button>
                        )}
                    </div>
                    {p.charges.length === 0 ? (
                        <EmptyState icon={Receipt} title={t('No charges yet')} description={t('Plan fees, customer accounts and add-ons appear here.')} />
                    ) : (
                        <div className="overflow-x-auto rounded-2xl border bg-card/80">
                            <table className="w-full text-sm">
                                <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="w-8 px-3 py-2">
                                            {payable.length > 0 && <Checkbox checked={selectedCharges.length === payable.length} onCheckedChange={(v) => setSelected(v === true ? payable.map((c) => c.id) : [])} aria-label={t('Select all unpaid')} />}
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">{t('Description')}</th>
                                        <th className="px-3 py-2 text-right font-medium">{t('Amount')}</th>
                                        <th className="px-3 py-2 text-left font-medium">{t('Status')}</th>
                                        <th className="px-3 py-2 text-left font-medium">{t('Due')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.charges.map((c) => {
                                        const canPay = c.status === 'pending' && c.amount > 0;
                                        return (
                                            <tr key={c.id} className="border-t">
                                                <td className="px-3 py-2">{canPay && <Checkbox checked={selected.includes(c.id)} onCheckedChange={(v) => toggle(c.id, v === true)} aria-label={t('Select')} />}</td>
                                                <td className="px-3 py-2">{c.description}</td>
                                                <td className="px-3 py-2 text-right whitespace-nowrap tabular">
                                                    {c.used_included && c.amount <= 0 ? (
                                                        <Badge variant="brand">{t('Included')}</Badge>
                                                    ) : (
                                                        <>
                                                            {c.discount_pct > 0 && c.list_amount > c.amount && <span className="mr-1.5 text-xs text-muted-foreground line-through">{inr(c.list_amount)}</span>}
                                                            {inr(c.amount)}
                                                            {c.discount_pct > 0 && <span className="ml-1.5 text-xs text-brand">−{c.discount_pct}%</span>}
                                                            {c.used_included && <Badge variant="brand" className="ml-1.5">{t('Included')}</Badge>}
                                                        </>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex flex-wrap gap-1">
                                                        <StatusBadge status={c.status} />
                                                        {c.overdue && <Badge variant="danger">{t('Overdue')}</Badge>}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap">{c.status === 'paid' ? date(c.paid_at) : date(c.due_at)}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {p.charges.some((c) => c.overdue) && <p className="text-xs text-muted-foreground">{t('A customer whose charge is overdue becomes read-only until it is paid. No data is deleted.')}</p>}
                </section>

                {/* g) Payments & invoices */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CreditCard className="size-4" />
                                {t('Payments')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {p.payments.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No payments yet')}</p>
                            ) : (
                                <ul className="grid gap-2 text-sm">
                                    {p.payments.map((x) => (
                                        <li key={x.id} className="flex flex-wrap items-center justify-between gap-2">
                                            <span>
                                                {date(x.created_at)} · <span className="uppercase">{x.method}</span> · <span className="tabular">{inr(x.total)}</span>
                                                {x.reject_reason && <span className="block text-xs text-muted-foreground">{x.reject_reason}</span>}
                                            </span>
                                            <span className="flex items-center gap-2">
                                                {(x.status === 'pending' || x.status === 'rejected') && (x.method === 'upi' || x.method === 'bank') && (
                                                    <Button size="sm" variant="ghost" onClick={() => setProofFor(x)}>
                                                        {x.status === 'rejected' ? t('Resubmit') : x.method === 'upi' ? t('Add UTR') : t('Add receipt')}
                                                    </Button>
                                                )}
                                                <StatusBadge status={x.status} />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileText className="size-4" />
                                {t('Invoices')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {p.invoices.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('Invoices appear here after each approved payment.')}</p>
                            ) : (
                                <ul className="grid gap-1.5 text-sm">
                                    {p.invoices.map((x) => (
                                        <li key={x.id} className="flex items-center justify-between gap-2">
                                            <span>
                                                {x.number} · {date(x.created_at)} · <span className="tabular">{inr(x.total)}</span>
                                            </span>
                                            <Button asChild size="sm" variant="ghost">
                                                <a href={`/billing/invoices/${x.id}`} target="_blank" rel="noreferrer">
                                                    <Download className="size-3.5" />
                                                    {t('Invoice')}
                                                </a>
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    {/* h) Referrals */}
                    <ReferralCard r={referral} />

                    <div className="grid content-start gap-4">
                        {/* i) Add-ons */}
                        {p.addons.some((a) => a.available) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2">
                                        <Package className="size-4" />
                                        {t('Add-ons')}
                                    </CardTitle>
                                    <CardDescription>{t('Bought add-ons are added to your charges.')}</CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-2">
                                    {p.addons
                                        .filter((a) => a.available)
                                        .map((a) => (
                                            <AddonRow key={a.key} a={a} customers={p.customers} />
                                        ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* j) Agreement */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileText className="size-4" />
                                    {t('Partner agreement')}
                                </CardTitle>
                                <CardDescription>
                                    {partner.agreement.accepted_at ? t('Version :v accepted on :date.', { v: partner.agreement.version ?? '—', date: date(partner.agreement.accepted_at) }) : t('Not accepted yet.')}{' '}
                                    {partner.agreement.url && (
                                        <a href={partner.agreement.url} target="_blank" rel="noreferrer" className="underline">
                                            {t('Read the full agreement')}
                                        </a>
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Clauses whitelabel={whitelabel} />
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </PageBody>

            {planOpen && <PlanDialog p={p} onClose={() => setPlanOpen(false)} />}
            {paying && (
                <PayDialog
                    key={paying.map((c) => c.id).join(',')}
                    charges={paying}
                    methods={p.methods}
                    onClose={() => {
                        setPaying(null);
                        setSelected([]);
                    }}
                />
            )}
            {proofFor && (
                <Dialog open onOpenChange={(o) => !o && setProofFor(null)}>
                    <DialogContent className="rounded-2xl sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>{proofFor.method === 'upi' ? t('Add the UTR for this payment') : t('Add the bank receipt for this payment')}</DialogTitle>
                            <DialogDescription>{t('Use this only for money you already sent; do not pay again.')}</DialogDescription>
                        </DialogHeader>
                        <ProofForm payment={proofFor.id} method={proofFor.method === 'bank' ? 'bank' : 'upi'} onDone={() => setProofFor(null)} />
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

PartnerProgramme.layout = { breadcrumbs: [{ title: 'Partner programme', href: '/reseller/programme' }] };
