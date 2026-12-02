import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Globe, Lock, Pencil, Play, Store, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useConfirm } from '@/components/admin/confirm-dialog';
import { Card360, NotesPanel, PaymentsList, STATUS_VARIANT, UsageBars } from '@/components/admin/panels-360';
import type { Note, PaymentRow, UsageRow } from '@/components/admin/panels-360';
import { SuspendResellerDialog } from '@/components/admin/suspend-reseller';
import { AuditList } from '@/components/audit-list';
import type { AuditEntry } from '@/components/audit-list';
import { money } from '@/components/crm/types';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    reseller: { id: number; name: string; slug: string; status: string; max_workspaces: number | null; max_numbers: number | null; monthly_message_pool: number | null; credits: string; commission_rate: number; customers_keep_working: boolean; owner: { name: string; email: string } | null; customers: number; created_at: string };
    stats: UsageRow[];
    customers: { id: number; name: string; owner: string | null; plan: string | null; expires_at: string | null; billing: string; sending: string | null; status: string; numbers: number }[];
    plans: { id: number; name: string; interval: string; is_active: boolean; price: number; customers: number }[];
    payments: PaymentRow[];
    revenue: { month: number; total: number; collected_by_reseller: number };
    domains: { id: number; domain: string; ssl_status: string | null; last_error: string | null; verified: boolean; verified_at: string | null; last_checked_at: string | null }[];
    branding: { app_name: string; logo_url: string | null; primary_color: string | null; support_email: string | null; footer_text: string | null };
    ledger: { id: number; type: string; description: string | null; payment_id: number | null; amount: number; balance_after: number; by: string | null; created_at: string }[];
    balance: number; notes: Note[]; activity: AuditEntry[];
};

function Ledger({ id, balance, rows }: { id: number; balance: number; rows: Props['ledger'] }) {
    const { t, locale } = useTrans();
    const superAdmin = usePage<{ access: { superAdmin: boolean } }>().props.access.superAdmin;
    const confirm = useConfirm();
    const form = useForm({ type: 'payout', amount: '', description: '' });
    const submit = async (e: FormEvent) => {
        e.preventDefault();
        const r = await confirm({ title: t('Record :type of ₹:amount?', { type: t(form.data.type), amount: form.data.amount }), description: t('Ledger entries cannot be edited; add a correcting entry if needed.'), confirmLabel: t('Record') });
        if (r.ok) form.post(`/admin/resellers/${id}/ledger`, { preserveScroll: true, onSuccess: () => form.reset('amount', 'description') });
    };

    return (
        <Card360 title={t('Commission & credit ledger')} action={<span className="text-lg font-semibold tabular">{money(balance)}</span>}>
            {superAdmin ? (
                <form className="grid gap-2 sm:grid-cols-[8rem_8rem_1fr_auto]" onSubmit={submit}>
                    <Select value={form.data.type} onValueChange={(v) => form.setData('type', v)}><SelectTrigger aria-label={t('Type')}><SelectValue /></SelectTrigger><SelectContent><SelectItem value="payout">{t('Payout')}</SelectItem><SelectItem value="credit">{t('Credit')}</SelectItem><SelectItem value="debit">{t('Debit')}</SelectItem></SelectContent></Select>
                    <Input type="number" min={0.01} step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} placeholder={t('Amount')} aria-label={t('Amount')} />
                    <Input value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} placeholder={t('Description, e.g. NEFT ref 123')} aria-label={t('Description')} />
                    <Button type="submit" disabled={form.processing || !form.data.amount || !form.data.description.trim()}>{t('Record')}</Button>
                    <InputError message={form.errors.amount ?? form.errors.description} />
                </form>
            ) : <p className="flex items-center gap-1.5 text-xs text-muted-foreground"><Lock className="size-3.5" />{t('Only super admins record payouts and credits.')}</p>}
            {rows.length === 0 ? <p className="text-sm text-muted-foreground">{t('No entries yet. Commission is added automatically when a customer\'s payment is approved.')}</p> : (
                <ul className="divide-y text-sm" data-test="reseller-ledger">
                    {rows.map((e) => (
                        <li key={e.id} className="flex items-center gap-3 py-1.5">
                            <Badge variant={e.amount >= 0 ? 'success' : 'warning'}>{t(e.type)}</Badge>
                            <span className="min-w-0 flex-1 truncate">{e.description}{e.by && <span className="text-xs text-muted-foreground"> · {e.by}</span>}</span>
                            <span className={`tabular ${e.amount >= 0 ? 'text-success' : 'text-destructive-foreground'}`}>{e.amount >= 0 ? '+' : '−'}{money(Math.abs(e.amount))}</span>
                            <span className="w-24 text-right tabular text-muted-foreground">{money(e.balance_after)}</span>
                            <span className="hidden w-20 text-right text-xs text-muted-foreground sm:inline">{relativeTime(e.created_at, locale)}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Card360>
    );
}

export default function AdminResellerShow(p: Props) {
    const { t, locale } = useTrans();
    const confirm = useConfirm();
    const [suspending, setSuspending] = useState(false);
    const r = p.reseller;
    const date = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '—');
    const b = p.branding;

    return (
        <>
            <Head title={r.name} />
            <PageBody>
                <Link href="/admin/resellers" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Resellers')}</Link>
                <PageHeader icon={Store} tone="amber" title={r.name}
                    description={<span className="flex flex-wrap items-center gap-2"><span className="font-mono">{r.slug}</span>{r.owner && <span>{r.owner.name} · {r.owner.email}</span>}<Badge variant={STATUS_VARIANT[r.status] ?? 'muted'}>{t(r.status)}</Badge>{r.status === 'suspended' && <Badge variant="muted">{r.customers_keep_working ? t('customers keep working') : t('customers paused')}</Badge>}<Badge variant="reseller">{t(':r% commission', { r: r.commission_rate })}</Badge></span>}
                    stats={[{ label: t('Customers'), value: r.customers }, { label: t('Revenue this month'), value: money(p.revenue.month) }, { label: t('Revenue (all time)'), value: money(p.revenue.total) }, { label: t('Commission balance'), value: money(p.balance) }]}
                    actions={
                        <>
                            <Button variant="outline" asChild><Link href={`/admin/resellers/${r.id}/edit`}><Pencil />{t('Edit limits')}</Link></Button>
                            {r.status === 'active'
                                ? <Button variant="outline" className="text-destructive-foreground" onClick={() => setSuspending(true)} data-test="open-suspend">{t('Suspend')}</Button>
                                : <Button variant="gradient" onClick={async () => (await confirm({ title: t('Reactivate :name?', { name: r.name }), description: t('The reseller gets their panel back; customers paused by the suspension can send again.'), confirmLabel: t('Reactivate') })).ok && router.post(`/admin/resellers/${r.id}/activate`, {}, { preserveScroll: true })}><Play />{t('Reactivate')}</Button>}
                        </>
                    }
                />
                <Tabs defaultValue="overview" className="grid gap-4">
                    <TabsList className="w-full justify-start overflow-x-auto sm:w-fit">
                        <TabsTrigger value="overview">{t('Overview')}</TabsTrigger>
                        <TabsTrigger value="customers">{t('Customers')} <span className="ml-1 text-xs text-muted-foreground">{p.customers.length}</span></TabsTrigger>
                        <TabsTrigger value="billing">{t('Plans & payments')}</TabsTrigger>
                        <TabsTrigger value="ledger">{t('Commission')}</TabsTrigger>
                        <TabsTrigger value="notes">{t('Notes')}</TabsTrigger>
                        <TabsTrigger value="activity">{t('Activity')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="overview" className="grid gap-4 lg:grid-cols-3">
                        <Card360 title={t('Usage vs limits')}><UsageBars usage={p.stats} /></Card360>
                        <Card360 title={t('Domains')}>
                            {p.domains.length === 0 ? <p className="text-sm text-muted-foreground">{t('No custom domains. Customers use :slug subdomain.', { slug: r.slug })}</p> : (
                                <ul className="grid gap-2 text-sm" data-test="reseller-domains">
                                    {p.domains.map((d) => (
                                        <li key={d.id} className="grid gap-1 rounded-xl border p-3">
                                            <span className="flex items-center gap-2 font-medium"><Globe className="size-4 text-muted-foreground" />{d.domain}</span>
                                            <span className="flex flex-wrap gap-1.5"><Badge variant={d.verified ? 'success' : 'warning'}>{d.verified ? t('DNS verified') : t('DNS not verified')}</Badge><Badge variant={d.ssl_status === 'active' || d.ssl_status === 'issued' ? 'success' : d.ssl_status === 'failed' ? 'danger' : 'muted'}>{t('SSL: :s', { s: d.ssl_status ?? t('pending') })}</Badge></span>
                                            {d.last_error && <span className="text-xs text-destructive-foreground">{d.last_error}</span>}
                                            <span className="text-xs text-muted-foreground">{t('checked :when', { when: d.last_checked_at ? (relativeTime(d.last_checked_at, locale) ?? '') : '—' })}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card360>
                        <Card360 title={t('Branding preview')}>
                            <div className="grid gap-3 rounded-xl border p-4" style={{ ['--preview' as string]: b.primary_color ?? 'var(--primary)' }} data-test="branding-preview">
                                <div className="flex items-center gap-2">
                                    {b.logo_url ? <img src={b.logo_url} alt="" className="size-8 rounded-lg object-contain" /> : <span className="flex size-8 items-center justify-center rounded-lg text-sm font-semibold text-white" style={{ background: 'var(--preview)' }}>{b.app_name.slice(0, 1)}</span>}
                                    <span className="font-semibold">{b.app_name}</span>
                                </div>
                                <span className="h-9 rounded-[10px] px-3 py-2 text-center text-sm font-medium text-white" style={{ background: 'var(--preview)' }}>{t('Log in')}</span>
                                <span className="text-xs text-muted-foreground">{b.support_email ?? t('No support email')}{b.footer_text && ` · ${b.footer_text}`}</span>
                            </div>
                        </Card360>
                    </TabsContent>
                    <TabsContent value="customers">
                        <Card360 title={t('Customer workspaces')}>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[40rem] text-sm">
                                    <thead className="text-xs text-muted-foreground"><tr className="border-b"><th className="py-1.5 text-left font-medium">{t('Workspace')}</th><th className="py-1.5 text-left font-medium">{t('Plan')}</th><th className="py-1.5 text-left font-medium">{t('Expires')}</th><th className="py-1.5 text-right font-medium">{t('Numbers')}</th><th className="py-1.5 text-right font-medium">{t('State')}</th></tr></thead>
                                    <tbody>
                                        {p.customers.map((c) => (
                                            <tr key={c.id} className="border-b last:border-0">
                                                <td className="py-1.5"><Link href={`/admin/workspaces/${c.id}`} className="font-medium hover:underline">{c.name}</Link><span className="block text-xs text-muted-foreground">{c.owner}</span></td>
                                                <td className="py-1.5">{c.plan ?? '—'}</td><td className="py-1.5 text-xs">{date(c.expires_at)}</td><td className="py-1.5 text-right tabular">{c.numbers}</td>
                                                <td className="py-1.5 text-right">{c.sending === 'admin' ? <Badge variant="danger">{t('paused')}</Badge> : <Badge variant={STATUS_VARIANT[c.billing] ?? 'muted'}>{t(c.billing)}</Badge>}</td>
                                            </tr>
                                        ))}
                                        {p.customers.length === 0 && <tr><td colSpan={5} className="py-4 text-center text-muted-foreground">{t('No customers yet.')}</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </Card360>
                    </TabsContent>
                    <TabsContent value="billing" className="grid gap-4 lg:grid-cols-3">
                        <Card360 title={t('Their plans')}>
                            <ul className="divide-y text-sm">{p.plans.map((pl) => <li key={pl.id} className="flex items-center gap-2 py-1.5"><span className="flex-1">{pl.name}{!pl.is_active && <Badge variant="muted" className="ml-1">{t('off')}</Badge>}</span><span className="tabular">{money(pl.price)}/{pl.interval === 'year' ? t('yr') : t('mo')}</span><span className="w-20 text-right text-xs text-muted-foreground">{t(':n customers', { n: pl.customers })}</span></li>)}</ul>
                            {p.plans.length === 0 && <p className="text-sm text-muted-foreground">{t('Uses platform plans.')}</p>}
                        </Card360>
                        <Card360 title={t('Payments from their customers')} className="lg:col-span-2" action={<span className="text-xs text-muted-foreground">{t(':amount collected by the reseller', { amount: money(p.revenue.collected_by_reseller) })}</span>}>
                            <PaymentsList payments={p.payments} />
                        </Card360>
                    </TabsContent>
                    <TabsContent value="ledger"><Ledger id={r.id} balance={p.balance} rows={p.ledger} /></TabsContent>
                    <TabsContent value="notes"><NotesPanel notes={p.notes} url={`/admin/resellers/${r.id}/notes`} /></TabsContent>
                    <TabsContent value="activity"><Card360 title={t('Audit trail')}><AuditList entries={p.activity} showMeta /></Card360></TabsContent>
                </Tabs>
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground"><Wallet className="size-3.5" />{t('Credits: ₹:c · member since :d', { c: r.credits, d: date(r.created_at) })}</p>
            </PageBody>
            {suspending && <SuspendResellerDialog reseller={r} customers={r.customers} onClose={() => setSuspending(false)} />}
        </>
    );
}

AdminResellerShow.layout = ({ reseller }: Props) => ({
    breadcrumbs: [{ title: 'Resellers', href: '/admin/resellers' }, { title: reseller.name, href: `/admin/resellers/${reseller.id}`, raw: true }],
});
