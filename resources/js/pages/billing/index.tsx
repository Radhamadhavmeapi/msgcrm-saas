import { Head, router, useForm } from '@inertiajs/react';
import { Check, CreditCard, Download, Landmark, Plus, QrCode, Receipt, Wallet as WalletIcon } from 'lucide-react';
import QRCode from 'qrcode';
import type { FormEvent } from 'react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Meter } from '@/components/ui/meter';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { daysLeftText, expiryTone } from '@/lib/expiry';
import { cn } from '@/lib/utils';

type Plan = { id: number; name: string; price: string; price_yearly: string | null; max_numbers: number | null; max_messages_month: number | null; max_contacts: number | null; max_storage_mb: number | null; max_agents: number | null; max_flows: number | null; features: string[] | null };
type Payment = { id: number; purpose: string; total: string; method: string; status: string; reference: string | null; reject_reason: string | null; created_at: string; label: string; invoice_id: number | null };
type Change = { mode: 'upgrade' | 'to_yearly' | 'downgrade'; from_plan: string; from_interval: string; to_plan: string; to_interval: string; days_left: number; days_in_cycle: number; credit: number; cost: number; pay: number; expires_at: string; next_renewal: { date: string; amount: number } };
type Quote = { change?: Change | null; lines: { label: string; amount: number }[]; subtotal: number; discount: number; coupon_error: string | null; cgst: number; sgst: number; igst: number; tax: number; total: number; gst_rate: number };
type Purchase = { purpose: 'plan' | 'addon' | 'wallet'; plan_id?: number; interval?: 'month' | 'year'; addons?: { extra_numbers?: number; extra_messages?: number }; amount?: number; title: string; coupon?: string };
type Props = {
    subscription: { scheduled_plan: { plan_id: number; name: string; interval: string; at: string | null } | null; plan_id: number | null; plan: { id: number; name: string } | null; expires_at: string | null; days_left: number | null; state: 'active' | 'grace' | 'paused'; grace_ends_at: string | null; addons: { extra_numbers?: number; extra_messages?: number; expires_at?: string } | null; profile: Record<string, string> };
    limits: { name: string; max_numbers: number | null; max_messages_month: number | null; max_contacts: number | null };
    usage: { numbers: number; messages: number; contacts: number };
    plans: Plan[];
    wallet: { balance: number; transactions: { id: number; type: string; amount: string; balance_after: string; description: string; created_at: string }[] };
    payments: Payment[];
    methods: { razorpay: { key_id: string } | null; upi: { vpa: string; payee: string } | null; bank: { account_name: string; account_number: string; ifsc: string; bank_name: string; branch: string } | null; manual: { instructions: string | null } | null };
    addonPrices: { number: number; messages: number };
    walletMin: number;
    gstRate: number;
    /** From a follow-up link: /billing?plan=…&coupon=… opens checkout for that plan with the code filled in. */
    prefill?: { plan: number | null; coupon: string | null };
};

declare global {
    interface Window {
        Razorpay?: new (o: Record<string, unknown>) => { open: () => void; on: (e: string, cb: (r: unknown) => void) => void };
    }
}

const inr = (n: number | string, locale: string) => new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: Number(n) % 1 ? 2 : 0 }).format(Number(n));

function loadRazorpay(): Promise<boolean> {
    if (window.Razorpay) return Promise.resolve(true);
    return new Promise((resolve) => {
        const s = document.createElement('script');
        s.src = 'https://checkout.razorpay.com/v1/checkout.js';
        s.onload = () => resolve(true);
        s.onerror = () => resolve(false);
        document.body.appendChild(s);
    });
}

function ProofForm({ payment, method, onDone }: { payment: number; method: 'upi' | 'bank'; onDone: () => void }) {
    const { t } = useTrans();
    const form = useForm<{ reference: string; proof: File | null; notes: string }>({ reference: '', proof: null, notes: '' });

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
            <Textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} placeholder={t('Note for our team (optional)')} aria-label={t('Note')} />
            <Button type="submit" variant="gradient" disabled={form.processing}>
                {form.processing && <Spinner />}
                {t('Submit for confirmation')}
            </Button>
        </form>
    );
}

/** Before paying for a plan change: what changes, the credit, what to pay today and the next renewal. */
function PlanChange({ change, quote, p, toPlanId }: { change: Change; quote: Quote; p: Props; toPlanId?: number }) {
    const { t, locale } = useTrans();
    const to = p.plans.find((x) => x.id === toPlanId);
    const lim = (n: number | null | undefined) => (n === null || n === undefined ? t('Unlimited') : n.toLocaleString());
    const per = (i: string) => (i === 'year' ? t('yearly') : t('monthly'));
    const date = (s: string) => new Date(s).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' });
    const rows: [string, number | null | undefined, number | null | undefined][] = [
        [t('WhatsApp numbers'), p.limits.max_numbers, to?.max_numbers],
        [t('Messages this month'), p.limits.max_messages_month, to?.max_messages_month],
        [t('Contacts'), p.limits.max_contacts, to?.max_contacts],
    ];

    return (
        <div className="grid gap-2 rounded-xl border bg-surface/40 p-3 text-sm" data-test="plan-change">
            <table className="w-full text-xs">
                <thead>
                    <tr className="text-muted-foreground">
                        <th className="text-left font-normal" />
                        <th className="text-right font-normal">{change.from_plan} ({per(change.from_interval)})</th>
                        <th className="text-right font-medium text-foreground">{change.to_plan} ({per(change.to_interval)})</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map(([label, a, b]) => (
                        <tr key={label}>
                            <td>{label}</td>
                            <td className="text-right tabular">{lim(a)}</td>
                            <td className="text-right font-medium tabular">{lim(b)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <dl className="grid gap-1 border-t pt-2">
                <div className="flex justify-between gap-3">
                    <dt>{t('Credit for unused days (:n of :d)', { n: change.days_left, d: change.days_in_cycle })}</dt>
                    <dd className="tabular">−{inr(change.credit, locale)}</dd>
                </div>
                <div className="flex justify-between gap-3 font-semibold">
                    <dt>{t('Pay today')}</dt>
                    <dd className="tabular">{t(':base + GST = :total', { base: inr(quote.subtotal - quote.discount, locale), total: inr(quote.total, locale) })}</dd>
                </div>
                <div className="flex justify-between gap-3 text-muted-foreground">
                    <dt>{change.mode === 'to_yearly' ? t('Your yearly plan starts today. Next renewal') : t('Expiry date stays the same. Next renewal')}</dt>
                    <dd className="tabular">{t(':date · :amount + GST', { date: date(change.next_renewal.date), amount: inr(change.next_renewal.amount, locale) })}</dd>
                </div>
            </dl>
        </div>
    );
}

function Checkout({ purchase, p, onClose }: { purchase: Purchase; p: Props; onClose: () => void }) {
    const { t, locale } = useTrans();
    const [, copy] = useClipboard();
    const [coupon, setCoupon] = useState(purchase.coupon ?? '');
    const [quote, setQuote] = useState<Quote | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [downgrade, setDowngrade] = useState(false);
    const [busy, setBusy] = useState(false);
    const [started, setStarted] = useState<{ id: number; method: 'upi' | 'bank'; upi?: string; qr?: string } | null>(null);
    const body = useMemo(() => ({ purpose: purchase.purpose, plan_id: purchase.plan_id, interval: purchase.interval, addons: purchase.addons, amount: purchase.amount, coupon: coupon || null }), [purchase, coupon]);

    useEffect(() => {
        const h = setTimeout(async () => {
            const r = await postJson<Quote>('/billing/quote', body);
            const reason = (r.data as { reason?: string }).reason;
            setDowngrade(!r.ok && reason === 'downgrade');
            if (r.ok) {
                setQuote(r.data);
                setError(null);
            } else setError(r.data.message ?? t('Something went wrong.'));
        }, 250);
        return () => clearTimeout(h);
    }, [body, t]);

    const pay = async (method: 'razorpay' | 'upi' | 'bank' | 'wallet') => {
        setBusy(true);
        const r = await postJson<{ payment_id: number; order_id?: string; amount?: number; key_id?: string; name?: string; description?: string; prefill?: Record<string, string>; upi_url?: string | null; status?: string }>('/billing/checkout', { ...body, method });
        setBusy(false);
        if (!r.ok) {
            toast.error(r.data.message ?? t('Something went wrong.'));
            return;
        }
        if (method === 'wallet') {
            toast.success(t('Paid from wallet. Thank you!'));
            onClose();
            router.reload();
            return;
        }
        if (method === 'razorpay') {
            if (!(await loadRazorpay()) || !window.Razorpay) {
                toast.error(t('Could not load Razorpay. Check your connection or pay by UPI.'));
                return;
            }
            const rz = new window.Razorpay({
                key: r.data.key_id,
                order_id: r.data.order_id,
                amount: r.data.amount,
                currency: 'INR',
                name: r.data.name,
                description: r.data.description,
                prefill: r.data.prefill,
                handler: async (resp: Record<string, string>) => {
                    const v = await postJson(`/billing/payments/${r.data.payment_id}/razorpay`, resp);
                    v.ok ? toast.success(t('Payment successful. Thank you!')) : toast.error(v.data.message ?? t('Something went wrong.'));
                    onClose();
                    router.reload();
                },
            });
            rz.open();
            return;
        }
        const qr = r.data.upi_url ? await QRCode.toDataURL(r.data.upi_url, { margin: 1, width: 220 }) : undefined;
        setStarted({ id: r.data.payment_id, method, upi: r.data.upi_url ?? undefined, qr });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{purchase.title}</DialogTitle>
                    <DialogDescription>{started ? (started.method === 'upi' ? t('Scan with any UPI app, pay, then enter the UTR.') : t('Transfer the amount, then upload the receipt.')) : t('Review and choose how to pay.')}</DialogDescription>
                </DialogHeader>
                {!quote && !error && <Spinner className="mx-auto" />}
                {error && <p className={cn('rounded-lg px-3 py-2 text-sm', downgrade ? 'bg-surface' : 'bg-destructive/10')}>{error}</p>}
                {downgrade && purchase.plan_id && (
                    <Button
                        variant="outline"
                        onClick={() => router.post('/billing/downgrade', { plan_id: purchase.plan_id, interval: purchase.interval ?? 'month' }, { preserveScroll: true, onSuccess: onClose })}
                    >
                        {t('Switch at renewal')}
                    </Button>
                )}
                {quote?.change && <PlanChange change={quote.change} quote={quote} p={p} toPlanId={purchase.plan_id} />}
                {quote && (
                    <dl className="grid gap-1.5 rounded-xl border bg-surface/40 p-3 text-sm">
                        {quote.lines.map((l) => (
                            <div key={l.label} className="flex justify-between gap-3">
                                <dt>{l.label}</dt>
                                <dd className="tabular">{inr(l.amount, locale)}</dd>
                            </div>
                        ))}
                        {quote.discount > 0 && (
                            <div className="flex justify-between text-brand">
                                <dt>{t('Coupon discount')}</dt>
                                <dd className="tabular">−{inr(quote.discount, locale)}</dd>
                            </div>
                        )}
                        {quote.tax > 0 && (
                            <div className="flex justify-between text-muted-foreground">
                                <dt>{quote.igst > 0 ? t('IGST :r%', { r: quote.gst_rate }) : t('CGST + SGST :r%', { r: quote.gst_rate })}</dt>
                                <dd className="tabular">{inr(quote.tax, locale)}</dd>
                            </div>
                        )}
                        <div className="flex justify-between border-t pt-1.5 text-base font-semibold">
                            <dt>{t('Total')}</dt>
                            <dd className="tabular">{inr(quote.total, locale)}</dd>
                        </div>
                    </dl>
                )}
                {!started && purchase.purpose !== 'wallet' && (
                    <div className="grid gap-1">
                        <Input value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} placeholder={t('Coupon code')} aria-label={t('Coupon code')} />
                        {coupon && quote?.coupon_error && <p className="text-xs text-destructive-foreground">{t('This coupon cannot be used here.')}</p>}
                    </div>
                )}
                {!started && quote && (
                    <div className="grid gap-2">
                        {p.methods.razorpay && (
                            <Button variant="gradient" disabled={busy} onClick={() => pay('razorpay')}>
                                <CreditCard />
                                {t('Pay :amount online (card, UPI, netbanking)', { amount: inr(quote.total, locale) })}
                            </Button>
                        )}
                        {purchase.purpose !== 'wallet' && p.wallet.balance >= quote.total && quote.total > 0 && (
                            <Button variant="outline" disabled={busy} onClick={() => pay('wallet')}>
                                <WalletIcon />
                                {t('Pay from wallet (balance :b)', { b: inr(p.wallet.balance, locale) })}
                            </Button>
                        )}
                        {p.methods.upi && (
                            <Button variant="outline" disabled={busy} onClick={() => pay('upi')}>
                                <QrCode />
                                {t('Pay by UPI QR')}
                            </Button>
                        )}
                        {p.methods.bank && (
                            <Button variant="outline" disabled={busy} onClick={() => pay('bank')}>
                                <Landmark />
                                {t('Bank transfer')}
                            </Button>
                        )}
                        {!p.methods.razorpay && !p.methods.upi && !p.methods.bank && <p className="text-sm text-muted-foreground">{p.methods.manual?.instructions || t('Online payment is not set up yet. Contact support to pay.')}</p>}
                    </div>
                )}
                {started?.method === 'upi' && p.methods.upi && (
                    <div className="grid justify-items-center gap-2 text-center">
                        {started.qr && <img src={started.qr} alt={t('UPI QR code')} className="size-52 rounded-xl bg-white p-2" />}
                        <p className="text-sm">
                            {p.methods.upi.payee} · <code>{p.methods.upi.vpa}</code>
                        </p>
                        {started.upi && (
                            <a href={started.upi} className="text-sm text-brand underline sm:hidden">
                                {t('Open UPI app')}
                            </a>
                        )}
                    </div>
                )}
                {started?.method === 'bank' && p.methods.bank && (
                    <dl className="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-1 rounded-xl border p-3 text-sm">
                        {[
                            [t('Account name'), p.methods.bank.account_name],
                            [t('Account number'), p.methods.bank.account_number],
                            ['IFSC', p.methods.bank.ifsc],
                            [t('Bank'), `${p.methods.bank.bank_name ?? ''} ${p.methods.bank.branch ?? ''}`],
                        ].map(([k, v]) => (
                            <div key={k} className="contents">
                                <dt className="text-muted-foreground">{k}</dt>
                                <dd className="font-mono">{v}</dd>
                                <Button size="icon" variant="ghost" className="size-7" onClick={() => copy(String(v))} aria-label={t('Copy')}>
                                    <Receipt className="size-3.5" />
                                </Button>
                            </div>
                        ))}
                    </dl>
                )}
                {started && <ProofForm payment={started.id} method={started.method} onDone={onClose} />}
            </DialogContent>
        </Dialog>
    );
}

function Profile({ profile }: { profile: Record<string, string> }) {
    const { t } = useTrans();
    const form = useForm({ legal_name: profile.legal_name ?? '', gstin: profile.gstin ?? '', state_code: profile.state_code ?? '', address: profile.address ?? '', email: profile.email ?? '', phone: profile.phone ?? '' });

    return (
        <form
            className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft"
            onSubmit={(e: FormEvent) => {
                e.preventDefault();
                form.put('/billing/profile', { preserveScroll: true });
            }}
        >
            <h2 className="font-semibold">{t('Billing details (for GST invoices)')}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                <Input value={form.data.legal_name} onChange={(e) => form.setData('legal_name', e.target.value)} placeholder={t('Business / legal name')} aria-label={t('Business / legal name')} />
                <div>
                    <Input value={form.data.gstin} onChange={(e) => form.setData('gstin', e.target.value.toUpperCase())} placeholder={t('GSTIN (optional)')} aria-label="GSTIN" />
                    <InputError message={form.errors.gstin} />
                </div>
                <Input value={form.data.state_code} onChange={(e) => form.setData('state_code', e.target.value)} placeholder={t('State code, e.g. 27')} aria-label={t('State code')} />
                <Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} placeholder={t('Billing email')} aria-label={t('Billing email')} />
                <Input value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder={t('WhatsApp for renewal reminders')} aria-label={t('WhatsApp for renewal reminders')} />
            </div>
            <Textarea rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} placeholder={t('Address')} aria-label={t('Address')} />
            <Button type="submit" variant="outline" className="justify-self-start" disabled={form.processing}>
                {t('Save details')}
            </Button>
        </form>
    );
}

export default function Billing(p: Props) {
    const { t, locale } = useTrans();
    const [yearly, setYearly] = useState(false);
    const prefillCoupon = p.prefill?.coupon ?? undefined;
    const [buy, setBuy] = useState<Purchase | null>(() => {
        const plan = p.prefill?.plan ? p.plans.find((x) => x.id === p.prefill?.plan) : undefined;
        if (!plan || Number(plan.price) <= 0) return null;
        return { purpose: 'plan', plan_id: plan.id, interval: 'month', title: plan.id === p.subscription.plan_id ? t('Renew :plan', { plan: plan.name }) : t('Switch to :plan', { plan: plan.name }), coupon: prefillCoupon };
    });
    const [proofFor, setProofFor] = useState<Payment | null>(null); // add the UTR / receipt later, or resubmit a rejected payment
    const [topup, setTopup] = useState(String(Math.max(p.walletMin, 500)));
    const [extraNumbers, setExtraNumbers] = useState(1);
    const [extraMessages, setExtraMessages] = useState(5000);
    const anyYearly = p.plans.some((x) => x.price_yearly !== null);
    const date = (s: string | null) => (s ? new Date(s).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
    const lim = (n: number | null) => (n === null ? t('Unlimited') : n.toLocaleString());
    const statusTone: Record<string, 'success' | 'warning' | 'destructive' | 'muted'> = { approved: 'success', review: 'warning', pending: 'muted', rejected: 'destructive', failed: 'muted' };

    return (
        <>
            <Head title={t('Billing')} />
            <PageBody>
                <PageHeader
                    icon={CreditCard}
                    tone="teal"
                    title={t('Billing')}
                    description={t('Your plan, usage, wallet and invoices.')}
                    stats={[
                        { label: t('Plan'), value: p.subscription.plan?.name ?? p.limits.name },
                        { label: t('Renews / expires'), value: p.subscription.expires_at ? (<span>{date(p.subscription.expires_at)} · <span className={expiryTone(p.subscription.days_left)}>{daysLeftText(t, p.subscription.days_left)}</span></span>) : '—' },
                        { label: t('Wallet'), value: inr(p.wallet.balance, locale) },
                    ]}
                />
                {p.subscription.state !== 'active' && (
                    <p className={cn('rounded-xl px-4 py-3 text-sm', p.subscription.state === 'paused' ? 'bg-destructive/15' : 'bg-[color-mix(in_oklab,var(--warning)_15%,transparent)]')}>
                        {p.subscription.state === 'paused' ? t('Your plan expired and sending is paused. Your data is safe — renew below to continue.') : t('Your plan expired. Sending continues until :date; renew to avoid a pause.', { date: date(p.subscription.grace_ends_at) })}
                    </p>
                )}

                {p.subscription.scheduled_plan && (
                    <p className="rounded-xl bg-surface px-4 py-3 text-sm" data-test="scheduled-plan">
                        {t(':plan starts at your next renewal (:date). You keep your current plan until then.', { plan: p.subscription.scheduled_plan.name, date: date(p.subscription.scheduled_plan.at) })}
                    </p>
                )}
                <section className="grid gap-4 rounded-2xl border bg-card/80 p-5 shadow-soft sm:grid-cols-3">
                    <Meter label={t('Messages this month')} used={p.usage.messages} limit={p.limits.max_messages_month} unlimitedLabel={t('Unlimited')} />
                    <Meter label={t('WhatsApp numbers')} used={p.usage.numbers} limit={p.limits.max_numbers} unlimitedLabel={t('Unlimited')} />
                    <Meter label={t('Contacts')} used={p.usage.contacts} limit={p.limits.max_contacts} unlimitedLabel={t('Unlimited')} />
                </section>

                <section className="grid gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">{t('Plans')}</h2>
                        {anyYearly && (
                            <div role="radiogroup" aria-label={t('Billing period')} className="inline-flex rounded-xl border p-1 text-sm">
                                {[false, true].map((y) => (
                                    <button key={String(y)} role="radio" aria-checked={yearly === y} type="button" onClick={() => setYearly(y)} className={cn('rounded-lg px-3 py-1', yearly === y && 'bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] font-medium text-brand')}>
                                        {y ? t('Yearly') : t('Monthly')}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                    {p.plans.length === 0 ? (
                        <EmptyState icon={CreditCard} title={t('No plans to buy yet')} description={t('Contact support to change your plan.')} />
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            {p.plans.map((plan) => {
                                const y = yearly && plan.price_yearly !== null;
                                const price = y ? Number(plan.price_yearly) : Number(plan.price);
                                const current = plan.id === p.subscription.plan_id;

                                return (
                                    <div key={plan.id} className={cn('flex flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft', current && 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)]')}>
                                        <div className="flex items-center justify-between">
                                            <span className="font-semibold">{plan.name}</span>
                                            {current && <Badge variant="brand">{t('Current')}</Badge>}
                                        </div>
                                        <p>
                                            <span className="text-2xl font-bold tabular">{inr(price, locale)}</span>
                                            <span className="text-sm text-muted-foreground"> / {y ? t('year') : t('month')}</span>
                                        </p>
                                        {y && Number(plan.price) > 0 && <p className="text-xs text-brand">{t('Save :pct%', { pct: Math.max(0, Math.round((1 - Number(plan.price_yearly) / (Number(plan.price) * 12)) * 100)) })}</p>}
                                        <ul className="grid gap-1 text-sm">
                                            {[
                                                t(':n WhatsApp numbers', { n: lim(plan.max_numbers) }),
                                                t(':n messages / month', { n: lim(plan.max_messages_month) }),
                                                t(':n contacts', { n: lim(plan.max_contacts) }),
                                                t(':n team members', { n: lim(plan.max_agents) }),
                                            ].map((x) => (
                                                <li key={x} className="flex items-center gap-2">
                                                    <Check className="size-3.5 text-brand" />
                                                    {x}
                                                </li>
                                            ))}
                                        </ul>
                                        <Button className="mt-auto" variant={current ? 'outline' : 'gradient'} disabled={price <= 0 && !current} onClick={() => setBuy({ purpose: 'plan', plan_id: plan.id, interval: y ? 'year' : 'month', title: current ? t('Renew :plan', { plan: plan.name }) : t('Switch to :plan', { plan: plan.name }), coupon: prefillCoupon })}>
                                            {current ? t('Renew') : t('Choose')}
                                        </Button>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <WalletIcon className="size-4" />
                            {t('Wallet')} · {inr(p.wallet.balance, locale)}
                        </h2>
                        <p className="text-sm text-muted-foreground">{t('Top up once, then renew or buy add-ons in one click.')}</p>
                        <div className="flex gap-2">
                            <Input type="number" min={p.walletMin} value={topup} onChange={(e) => setTopup(e.target.value)} aria-label={t('Top-up amount')} className="w-36" />
                            <Button variant="outline" onClick={() => setBuy({ purpose: 'wallet', amount: Number(topup), title: t('Wallet top-up') })} disabled={Number(topup) < p.walletMin}>
                                <Plus />
                                {t('Top up')}
                            </Button>
                        </div>
                        {p.wallet.transactions.length > 0 && (
                            <ul className="grid gap-1 border-t pt-2 text-xs">
                                {p.wallet.transactions.slice(0, 6).map((x) => (
                                    <li key={x.id} className="flex justify-between gap-2">
                                        <span className="truncate">{x.description}</span>
                                        <span className={cn('tabular', x.type === 'credit' ? 'text-brand' : '')}>
                                            {x.type === 'credit' ? '+' : '−'}
                                            {inr(x.amount, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="font-semibold">{t('Add-ons')}</h2>
                        {p.addonPrices.number <= 0 && p.addonPrices.messages <= 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No add-ons are on sale right now.')}</p>
                        ) : (
                            <>
                                {p.subscription.addons?.expires_at && new Date(p.subscription.addons.expires_at) > new Date() && (
                                    <p className="text-xs text-muted-foreground">{t('Active: +:n numbers, +:m messages until :d', { n: p.subscription.addons.extra_numbers ?? 0, m: (p.subscription.addons.extra_messages ?? 0).toLocaleString(), d: date(p.subscription.addons.expires_at) })}</p>
                                )}
                                {p.addonPrices.number > 0 && (
                                    <div className="flex flex-wrap items-center gap-2 text-sm">
                                        <Input type="number" min={1} max={50} value={extraNumbers} onChange={(e) => setExtraNumbers(Number(e.target.value))} className="w-20" aria-label={t('Extra numbers')} />
                                        {t('extra numbers × :p', { p: inr(p.addonPrices.number, locale) })}
                                        <Button size="sm" variant="outline" className="ml-auto" onClick={() => setBuy({ purpose: 'addon', addons: { extra_numbers: extraNumbers }, title: t('Extra WhatsApp numbers') })}>
                                            {t('Buy')}
                                        </Button>
                                    </div>
                                )}
                                {p.addonPrices.messages > 0 && (
                                    <div className="flex flex-wrap items-center gap-2 text-sm">
                                        <Input type="number" min={1000} step={1000} value={extraMessages} onChange={(e) => setExtraMessages(Number(e.target.value))} className="w-28" aria-label={t('Extra messages')} />
                                        {t('messages / month (:p per 1,000)', { p: inr(p.addonPrices.messages, locale) })}
                                        <Button size="sm" variant="outline" className="ml-auto" onClick={() => setBuy({ purpose: 'addon', addons: { extra_messages: extraMessages }, title: t('Extra messages') })}>
                                            {t('Buy')}
                                        </Button>
                                    </div>
                                )}
                            </>
                        )}
                    </section>
                </div>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{t('Payments & invoices')}</h2>
                    {p.payments.length === 0 ? (
                        <EmptyState icon={Receipt} title={t('No payments yet')} description={t('Invoices appear here after each approved payment.')} />
                    ) : (
                        <div className="overflow-x-auto rounded-2xl border bg-card/80">
                            <table className="w-full text-sm">
                                <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 text-left font-medium">{t('Date')}</th>
                                        <th className="px-3 py-2 text-left font-medium">{t('For')}</th>
                                        <th className="px-3 py-2 text-left font-medium">{t('Method')}</th>
                                        <th className="px-3 py-2 text-right font-medium">{t('Amount')}</th>
                                        <th className="px-3 py-2 text-left font-medium">{t('Status')}</th>
                                        <th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.payments.map((x) => (
                                        <tr key={x.id} className="border-t">
                                            <td className="px-3 py-2 whitespace-nowrap">{date(x.created_at)}</td>
                                            <td className="px-3 py-2">{x.label}</td>
                                            <td className="px-3 py-2 uppercase">{x.method}</td>
                                            <td className="px-3 py-2 text-right tabular">{inr(x.total, locale)}</td>
                                            <td className="px-3 py-2">
                                                <Badge variant={statusTone[x.status] ?? 'muted'}>{t(x.status === 'review' ? 'In review' : x.status.charAt(0).toUpperCase() + x.status.slice(1))}</Badge>
                                                {x.reject_reason && <p className="mt-1 text-xs text-muted-foreground">{x.reject_reason}</p>}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {x.invoice_id && (
                                                    <Button asChild size="sm" variant="ghost">
                                                        <a href={`/billing/invoices/${x.invoice_id}`} target="_blank" rel="noreferrer">
                                                            <Download className="size-3.5" />
                                                            {t('Invoice')}
                                                        </a>
                                                    </Button>
                                                )}
                                                {(x.status === 'pending' || x.status === 'rejected') && (x.method === 'upi' || x.method === 'bank') && (
                                                    <Button size="sm" variant={x.status === 'rejected' ? 'outline' : 'ghost'} onClick={() => setProofFor(x)} data-test={`proof-${x.id}`}>
                                                        <Receipt className="size-3.5" />
                                                        {x.status === 'rejected' ? t('Resubmit') : x.method === 'upi' ? t('Add UTR') : t('Add receipt')}
                                                    </Button>
                                                )}
                                                {x.status === 'pending' && (
                                                    <Button size="sm" variant="ghost" onClick={() => router.post(`/billing/payments/${x.id}/cancel`, {}, { preserveScroll: true })}>
                                                        {t('Cancel')}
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

                <Profile profile={p.subscription.profile} />
            </PageBody>
            {buy && <Checkout key={JSON.stringify(buy)} purchase={buy} p={p} onClose={() => setBuy(null)} />}
            {proofFor && (
                <Dialog open onOpenChange={(o) => !o && setProofFor(null)}>
                    <DialogContent className="rounded-2xl sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>{proofFor.status === 'rejected' ? t('Resubmit your payment details') : proofFor.method === 'upi' ? t('Add the UTR for this payment') : t('Add the bank receipt for this payment')}</DialogTitle>
                            <DialogDescription>
                                {t(':label · :amount. Use this only for money you already sent; do not pay again.', { label: proofFor.label, amount: inr(proofFor.total, locale) })}
                                {proofFor.reject_reason && <span className="mt-1 block text-destructive-foreground">{t('Rejected because: :reason', { reason: proofFor.reject_reason })}</span>}
                            </DialogDescription>
                        </DialogHeader>
                        <ProofForm payment={proofFor.id} method={proofFor.method as 'upi' | 'bank'} onDone={() => setProofFor(null)} />
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

Billing.layout = { breadcrumbs: [{ title: 'Billing', href: '/billing' }] };
