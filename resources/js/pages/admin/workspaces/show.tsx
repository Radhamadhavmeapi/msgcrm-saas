import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Gauge, Pause, Play, PlusCircle, MinusCircle, ShieldCheck, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useConfirm } from '@/components/admin/confirm-dialog';
import { Card360, InvoicesList, NotesPanel, NumbersList, PaymentsList, STATUS_VARIANT, UsageBars } from '@/components/admin/panels-360';
import type { InvoiceRow, Note, NumberRow, PaymentRow, UsageRow } from '@/components/admin/panels-360';
import { AuditList } from '@/components/audit-list';
import type { AuditEntry } from '@/components/audit-list';
import { money } from '@/components/crm/types';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Ws = {
    id: number; name: string; status: string; timezone: string; plan_id: number | null; throttle_per_hour: number | null; sending_suspended_reason: string | null;
    owner: { id: number; name: string; email: string } | null; reseller: { id: number; name: string } | null; plan: { id: number; name: string; price: string; interval: string } | null;
    plan_expires_at: string | null; billing: string; grace_ends_at: string | null; sending_block: string | null; sending_suspended_at: string | null; created_at: string;
    addons: { extra_numbers?: number; extra_messages?: number; expires_at?: string };
    overrides: { features: Record<string, boolean>; limits: Record<string, number | null> };
};
type Props = {
    target: Ws; members: { id: number; name: string; email: string; role: string; suspended: boolean }[]; numbers: NumberRow[]; usage: UsageRow[];
    campaigns: { id: number; name: string; status: string; status_reason: string | null; created_at: string }[]; payments: PaymentRow[]; invoices: InvoiceRow[];
    wallet: { balance: number; ledger: { id: number; type: string; description: string | null; reference: string | null; amount: number; balance_after: number; by: string | null; created_at: string }[] };
    notes: Note[]; plans: { id: number; name: string }[]; featureList: string[]; planFeatures: string[] | null; limitList: string[]; planLimits: Record<string, number | null>; activity: AuditEntry[];
    sendingSafety: { workspace: Record<string, unknown>; risk: 'ok' | 'amber' | 'red'; numbers: { id: number; label: string; values: Record<string, unknown>; risk: 'ok' | 'amber' | 'red' }[]; history: AuditEntry[] };
};

const FEATURE_LABEL: Record<string, string> = { api: 'API', webhooks: 'Webhooks', chatbot: 'Chatbot', flow_builder: 'Flow builder', ai: 'AI', group_tools: 'Group tools', white_label: 'White label', crm_pipeline: 'CRM pipeline' };
const LIMIT_LABEL: Record<string, string> = { max_numbers: 'Numbers', max_messages_month: 'Messages / month', max_contacts: 'Contacts', max_storage_mb: 'Storage (MB)', max_agents: 'Team members', max_campaigns_month: 'Campaigns / month', max_flows: 'Flows', max_api_calls_month: 'API calls / month', max_ai_tokens_month: 'AI tokens / month' };

function Overrides({ ws, featureList, planFeatures, limitList, planLimits }: Pick<Props, 'featureList' | 'planFeatures' | 'limitList' | 'planLimits'> & { ws: Ws }) {
    const { t } = useTrans();
    const confirm = useConfirm();
    const [features, setFeatures] = useState<Record<string, boolean | null>>(Object.fromEntries(featureList.map((f) => [f, f in ws.overrides.features ? ws.overrides.features[f] : null])));
    const [limits, setLimits] = useState<Record<string, string>>(Object.fromEntries(limitList.map((k) => [k, k in ws.overrides.limits ? (ws.overrides.limits[k] === null ? 'unlimited' : String(ws.overrides.limits[k])) : ''])));
    const fromPlan = (f: string) => planFeatures === null || planFeatures.includes(f);
    const save = async () => {
        const r = await confirm({ title: t('Save overrides for :ws?', { ws: ws.name }), description: t('They apply to this workspace only and win over its plan until removed. Billing does not change.'), confirmLabel: t('Save overrides') });
        if (!r.ok) return;
        router.put(`/admin/workspaces/${ws.id}/overrides`, {
            features,
            limits: Object.fromEntries(Object.entries(limits).filter(([, v]) => v !== '' && v !== 'unlimited').map(([k, v]) => [k, Number(v)])),
            unlimited: Object.entries(limits).filter(([, v]) => v === 'unlimited').map(([k]) => k),
        } as never, { preserveScroll: true });
    };

    return (
        <Card360 title={t('Feature & limit overrides')} action={<Badge variant="admin">{t('this workspace only')}</Badge>}>
            <div className="grid gap-4 md:grid-cols-2" data-test="overrides">
                <div className="grid content-start gap-2">
                    <h3 className="text-xs font-medium text-muted-foreground uppercase">{t('Features')}</h3>
                    {featureList.map((f) => (
                        <div key={f} className="flex items-center gap-2 text-sm">
                            <span className="flex-1">{t(FEATURE_LABEL[f] ?? f)} <span className="text-xs text-muted-foreground">({fromPlan(f) ? t('plan: on') : t('plan: off')})</span></span>
                            <Select value={features[f] === null ? 'plan' : features[f] ? 'on' : 'off'} onValueChange={(v) => setFeatures({ ...features, [f]: v === 'plan' ? null : v === 'on' })}>
                                <SelectTrigger className="h-8 w-32" aria-label={t(FEATURE_LABEL[f] ?? f)}><SelectValue /></SelectTrigger>
                                <SelectContent><SelectItem value="plan">{t('As plan')}</SelectItem><SelectItem value="on">{t('Force on')}</SelectItem><SelectItem value="off">{t('Force off')}</SelectItem></SelectContent>
                            </Select>
                        </div>
                    ))}
                </div>
                <div className="grid content-start gap-2">
                    <h3 className="text-xs font-medium text-muted-foreground uppercase">{t('Limits')}</h3>
                    {limitList.map((k) => (
                        <div key={k} className="flex items-center gap-2 text-sm">
                            <span className="flex-1">{t(LIMIT_LABEL[k] ?? k)} <span className="text-xs text-muted-foreground">({t('plan: :v', { v: planLimits[k] ?? '∞' })})</span></span>
                            <Input value={limits[k] === 'unlimited' ? '' : limits[k]} placeholder={limits[k] === 'unlimited' ? '∞' : t('as plan')} onChange={(e) => setLimits({ ...limits, [k]: e.target.value.replace(/\D/g, '') })} className="h-8 w-28 text-right tabular" inputMode="numeric" aria-label={t(LIMIT_LABEL[k] ?? k)} />
                            <Button type="button" size="sm" variant={limits[k] === 'unlimited' ? 'default' : 'ghost'} className="h-8 px-2" onClick={() => setLimits({ ...limits, [k]: limits[k] === 'unlimited' ? '' : 'unlimited' })} aria-pressed={limits[k] === 'unlimited'} title={t('Unlimited')}>∞</Button>
                        </div>
                    ))}
                </div>
            </div>
            <Button className="w-fit" onClick={save} data-test="save-overrides"><ShieldCheck />{t('Save overrides')}</Button>
        </Card360>
    );
}

function WalletAdjust({ ws }: { ws: Ws }) {
    const { t } = useTrans();
    const [open, setOpen] = useState<'credit' | 'debit' | null>(null);
    const form = useForm({ type: 'credit', amount: '', reason: '' });

    return (
        <>
            <div className="flex gap-1.5">
                <Button size="sm" variant="outline" onClick={() => { form.setData('type', 'credit'); setOpen('credit'); }}><PlusCircle />{t('Credit')}</Button>
                <Button size="sm" variant="outline" onClick={() => { form.setData('type', 'debit'); setOpen('debit'); }}><MinusCircle />{t('Debit')}</Button>
            </div>
            <Dialog open={!!open} onOpenChange={(o) => !o && setOpen(null)}>
                <DialogContent className="rounded-2xl sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{open === 'debit' ? t('Debit the wallet') : t('Credit the wallet')}</DialogTitle>
                        <DialogDescription>{t('The customer sees this in their wallet history. The reason is kept in the audit log.')}</DialogDescription>
                    </DialogHeader>
                    <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/admin/workspaces/${ws.id}/wallet`, { preserveScroll: true, onSuccess: () => { form.reset(); setOpen(null); } }); }}>
                        <div className="grid gap-1.5"><Label htmlFor="w-amt">{t('Amount (₹)')}</Label><Input id="w-amt" type="number" min={1} step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} required /><InputError message={form.errors.amount} /></div>
                        <div className="grid gap-1.5"><Label htmlFor="w-reason">{t('Reason')}</Label><Textarea id="w-reason" rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} required /><InputError message={form.errors.reason} /></div>
                        <DialogFooter><Button type="submit" variant={open === 'debit' ? 'destructive' : 'default'} disabled={form.processing}>{open === 'debit' ? t('Debit') : t('Credit')}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

export default function AdminWorkspaceShow(p: Props) {
    const { t, locale } = useTrans();
    const confirm = useConfirm();
    const ws = p.target;
    const fmt = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '—');
    const act = async (opts: Parameters<typeof confirm>[0], url: string, data: (reason: string) => Record<string, unknown> = () => ({})) => {
        const r = await confirm(opts);
        if (r.ok) router.post(url, data(r.reason) as never, { preserveScroll: true });
    };
    const [throttling, setThrottling] = useState(false);
    const throttleForm = useForm({ per_hour: ws.throttle_per_hour ? String(ws.throttle_per_hour) : '', reason: '' });

    return (
        <>
            <Head title={ws.name} />
            <PageBody>
                <Link href="/admin/workspaces" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Workspaces')}</Link>
                <PageHeader
                    title={ws.name}
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            {ws.owner && <Link href={`/admin/users/${ws.owner.id}`} className="hover:underline">{ws.owner.name} · {ws.owner.email}</Link>}
                            <Badge variant={STATUS_VARIANT[ws.status] ?? 'muted'}>{t(ws.status)}</Badge>
                            <Badge variant={STATUS_VARIANT[ws.billing] ?? 'muted'}>{t('billing: :s', { s: t(ws.billing) })}</Badge>
                            {ws.sending_block === 'admin' && <Badge variant="danger">{t('sending suspended')}</Badge>}
                            {ws.throttle_per_hour && <Badge variant="warning">{t('throttled: :n/h', { n: ws.throttle_per_hour })}</Badge>}
                            {ws.reseller && <Link href={`/admin/resellers/${ws.reseller.id}`}><Badge variant="reseller">{ws.reseller.name}</Badge></Link>}
                        </span>
                    }
                />

                <div className="sticky top-14 z-10 -mx-1 flex flex-wrap gap-2 rounded-2xl border bg-background/85 p-2 shadow-soft backdrop-blur" data-test="quick-actions">
                    {ws.sending_block === 'admin' ? (
                        <Button size="sm" variant="outline" onClick={() => act({ title: t('Resume sending?'), description: t('Campaigns, Quick Send, automations and the API can send again right away.'), confirmLabel: t('Resume sending') }, `/admin/workspaces/${ws.id}/sending`, () => ({ action: 'resume' }))}><Play />{t('Resume sending')}</Button>
                    ) : (
                        <Button size="sm" variant="outline" className="text-destructive-foreground" data-test="suspend-sending" onClick={() => act({ title: t('Suspend sending only?'), description: t('No messages go out (campaigns pause, Quick Send, automations and the API are refused). Live Chat reading, contacts and settings keep working. Owners and admins get a notice.'), confirmLabel: t('Suspend sending'), destructive: true, reason: { label: t('Reason (shown to the customer)'), required: true } }, `/admin/workspaces/${ws.id}/sending`, (reason) => ({ action: 'suspend', reason }))}><Pause />{t('Suspend sending')}</Button>
                    )}
                    <Button size="sm" variant="outline" onClick={() => setThrottling(true)} data-test="throttle"><Gauge />{ws.throttle_per_hour ? t('Change throttle') : t('Throttle')}</Button>
                    {ws.status === 'suspended' ? (
                        <Button size="sm" variant="outline" onClick={() => act({ title: t('Reactivate :ws?', { ws: ws.name }), description: t('Members can sign in and use the workspace again.'), confirmLabel: t('Reactivate') }, `/admin/workspaces/${ws.id}/activate`)}><Play />{t('Reactivate')}</Button>
                    ) : (
                        <Button size="sm" variant="outline" className="text-destructive-foreground" onClick={() => act({ title: t('Suspend :ws fully?', { ws: ws.name }), description: t('Members are locked out of this workspace and nothing is sent. Data is kept. You can reactivate it at any time.'), confirmLabel: t('Suspend fully'), destructive: true, typeToConfirm: 'SUSPEND' }, `/admin/workspaces/${ws.id}/suspend`)}><Ban />{t('Suspend fully')}</Button>
                    )}
                </div>
                {ws.sending_block === 'admin' && ws.sending_suspended_reason && <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-3 text-sm">{t('Sending suspended :when: :reason', { when: relativeTime(ws.sending_suspended_at, locale) ?? '', reason: ws.sending_suspended_reason })}</p>}

                <Dialog open={throttling} onOpenChange={setThrottling}>
                    <DialogContent className="rounded-2xl sm:max-w-sm">
                        <DialogHeader>
                            <DialogTitle>{t('Throttle sending')}</DialogTitle>
                            <DialogDescription>{t('At most this many messages per hour leave the whole workspace. Campaigns wait instead of failing. Leave empty to remove the throttle.')}</DialogDescription>
                        </DialogHeader>
                        <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); throttleForm.transform((d) => ({ per_hour: d.per_hour === '' ? null : Number(d.per_hour), reason: d.reason })); throttleForm.post(`/admin/workspaces/${ws.id}/throttle`, { preserveScroll: true, onSuccess: () => setThrottling(false) }); }}>
                            <div className="grid gap-1.5"><Label htmlFor="th-n">{t('Messages per hour')}</Label><Input id="th-n" type="number" min={1} value={throttleForm.data.per_hour} onChange={(e) => throttleForm.setData('per_hour', e.target.value)} placeholder={t('No throttle')} /><InputError message={throttleForm.errors.per_hour} /></div>
                            <div className="grid gap-1.5"><Label htmlFor="th-r">{t('Reason (audit log)')}</Label><Input id="th-r" value={throttleForm.data.reason} onChange={(e) => throttleForm.setData('reason', e.target.value)} /></div>
                            <DialogFooter><Button type="submit" disabled={throttleForm.processing}>{t('Save')}</Button></DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Tabs defaultValue="overview" className="grid gap-4">
                    <TabsList className="w-full justify-start overflow-x-auto sm:w-fit">
                        <TabsTrigger value="overview">{t('Overview')}</TabsTrigger>
                        <TabsTrigger value="billing">{t('Billing')}</TabsTrigger>
                        <TabsTrigger value="overrides" data-test="tab-overrides">{t('Overrides')}</TabsTrigger>
                        <TabsTrigger value="notes">{t('Notes')} <span className="ml-1 text-xs text-muted-foreground">{p.notes.length}</span></TabsTrigger>
                        <TabsTrigger value="activity">{t('Activity')}</TabsTrigger>
                        <TabsTrigger value="safety">{t('Sending safety')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="overview" className="grid gap-4 lg:grid-cols-3">
                        <Card360 title={t('Usage vs plan')}><UsageBars usage={p.usage} /><p className="text-xs text-muted-foreground">{ws.plan?.name ?? t('No plan')} · {t('until :date', { date: fmt(ws.plan_expires_at) })}</p></Card360>
                        <Card360 title={t('Numbers')} className="lg:col-span-2"><NumbersList numbers={p.numbers} /></Card360>
                        <Card360 title={t('Members')}>
                            <ul className="divide-y text-sm">{p.members.map((m) => <li key={m.id} className="flex items-center gap-2 py-1.5"><Link href={`/admin/users/${m.id}`} className="min-w-0 flex-1 truncate hover:underline">{m.name} <span className="text-xs text-muted-foreground">{m.email}</span></Link><Badge variant="muted">{t(`role.${m.role}`)}</Badge>{m.suspended && <Badge variant="danger">{t('suspended')}</Badge>}</li>)}</ul>
                        </Card360>
                        <Card360 title={t('Recent campaigns')} className="lg:col-span-2">
                            {p.campaigns.length === 0 ? <p className="text-sm text-muted-foreground">{t('No campaigns yet.')}</p> : (
                                <ul className="divide-y text-sm">{p.campaigns.map((c) => <li key={c.id} className="flex items-center gap-2 py-1.5"><span className="min-w-0 flex-1 truncate">{c.name}</span>{c.status_reason && <span className="text-xs text-muted-foreground">{t(c.status_reason)}</span>}<Badge variant={STATUS_VARIANT[c.status] ?? 'muted'}>{t(c.status)}</Badge><span className="w-24 text-right text-xs text-muted-foreground">{relativeTime(c.created_at, locale)}</span></li>)}</ul>
                            )}
                        </Card360>
                    </TabsContent>
                    <TabsContent value="billing" className="grid gap-4 lg:grid-cols-3">
                        <Card360 title={t('Payments')} className="lg:col-span-2"><PaymentsList payments={p.payments} /></Card360>
                        <div className="grid content-start gap-4">
                            <Card360 title={t('Plan')}>
                                <dl className="grid gap-1 text-sm"><div className="flex justify-between"><dt className="text-muted-foreground">{t('Plan')}</dt><dd>{ws.plan?.name ?? '—'}</dd></div><div className="flex justify-between"><dt className="text-muted-foreground">{t('Expires')}</dt><dd>{fmt(ws.plan_expires_at)}</dd></div>
                                    {ws.addons.expires_at && <div className="flex justify-between"><dt className="text-muted-foreground">{t('Add-ons')}</dt><dd className="text-right">+{ws.addons.extra_numbers ?? 0} {t('numbers')} · +{ws.addons.extra_messages ?? 0} {t('messages')}<span className="block text-xs text-muted-foreground">{t('until :date', { date: fmt(ws.addons.expires_at) })}</span></dd></div>}
                                </dl>
                                <Link href={`/admin/subscriptions?search=${encodeURIComponent(ws.name)}`} className="text-xs text-brand hover:underline">{t('Change plan or extend in Subscriptions')}</Link>
                            </Card360>
                            <Card360 title={t('Wallet')} action={<WalletAdjust ws={ws} />}>
                                <div className="flex items-baseline gap-2"><Wallet className="size-4 text-muted-foreground" /><span className="text-2xl font-semibold tabular">{money(p.wallet.balance)}</span></div>
                                <ul className="divide-y text-xs" data-test="wallet-ledger">{p.wallet.ledger.map((l) => <li key={l.id} className="flex items-center gap-2 py-1.5"><span className={l.type === 'credit' ? 'text-success' : 'text-destructive-foreground'}>{l.type === 'credit' ? '+' : '−'}{money(l.amount)}</span><span className="min-w-0 flex-1 truncate text-muted-foreground" title={l.description ?? ''}>{l.description}{l.by && ` · ${l.by}`}</span><span className="tabular">{money(l.balance_after)}</span></li>)}</ul>
                            </Card360>
                            <Card360 title={t('Invoices')}><InvoicesList invoices={p.invoices} /></Card360>
                        </div>
                    </TabsContent>
                    <TabsContent value="overrides"><Overrides ws={ws} featureList={p.featureList} planFeatures={p.planFeatures} limitList={p.limitList} planLimits={p.planLimits} /></TabsContent>
                    <TabsContent value="notes"><NotesPanel notes={p.notes} url={`/admin/workspaces/${ws.id}/notes`} /></TabsContent>
                    <TabsContent value="activity"><Card360 title={t('Audit trail')}><AuditList entries={p.activity} showMeta /></Card360></TabsContent>
                    <TabsContent value="safety">
                        <Card360 title={t('Sending safety')}>
                            <div className="grid gap-3 text-sm">
                                {[{ label: t('Workspace'), values: p.sendingSafety.workspace, risk: p.sendingSafety.risk }, ...p.sendingSafety.numbers].map((row) => (
                                    <div key={row.label} className="flex flex-wrap items-center gap-2">
                                        <span className={`size-2 rounded-full ${row.risk === 'ok' ? 'bg-success' : row.risk === 'amber' ? 'bg-warning' : 'bg-destructive'}`} aria-hidden />
                                        <span className="font-medium">{row.label}</span>
                                        <span className="text-muted-foreground">{Object.keys(row.values).length ? Object.entries(row.values).map(([k, v]) => `${k}: ${String(v)}`).join(' · ') : t('Recommended values')}</span>
                                    </div>
                                ))}
                                <AuditList entries={p.sendingSafety.history} showMeta />
                            </div>
                        </Card360>
                    </TabsContent>
                </Tabs>
            </PageBody>
        </>
    );
}

AdminWorkspaceShow.layout = ({ target }: Props) => ({
    breadcrumbs: [{ title: 'Workspaces', href: '/admin/workspaces' }, { title: target.name, href: `/admin/workspaces/${target.id}`, raw: true }],
});
