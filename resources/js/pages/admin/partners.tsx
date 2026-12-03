import { Head, Link, router, useForm } from '@inertiajs/react';
import { Ban, Check, FileText, Handshake, Moon, ShieldOff, Trash2, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import { DetailDrawer } from '@/components/admin/detail-drawer';
import { KpiTile } from '@/components/admin/kpi-tile';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Tab = 'partners' | 'applications' | 'payouts' | 'tasks' | 'capacity';
type PartnerStatus = 'applied' | 'active' | 'warning' | 'domain_sleeping' | 'suspended' | 'legacy';
type Tone = 'success' | 'warning' | 'danger' | 'muted' | 'brand';
type PlanRef = { id: number; slug: string; name: string };
type Partner = { id: number; name: string; slug: string; status: string; partner_status: PartnerStatus; plan: PlanRef | null; owner: { name: string; email: string } | null; term_ends_at: string | null; included: [number, number]; live_paid: number; customers: number; unpaid: number; balance: number; conditions_waived: boolean; warning_reason: string | null; domain_sleeping: boolean };
type Charge = { id: number; kind: string; description: string; amount: string; discount_pct: number; status: 'pending' | 'paid' | 'waived' | 'cancelled'; due_at: string | null; paid_at: string | null; payment_id: number | null };
type LedgerEntry = { id: number; type: string; amount: string; balance_after: string; description: string | null; created_at: string | null };
type Invoice = { id: number; number: string; total: string; created_at: string | null };
type Detail = { id: number; name: string; referral_code: string | null; fallback_url: string | null; agreement: [string | null, string | null]; charges: Charge[]; ledger: LedgerEntry[]; invoices: Invoice[] };
type Application = { id: number; name: string; email: string; agency_name: string | null; business_name: string | null; website: string | null; city: string | null; clients_count: string | number | null; services: string[] | null; partner_plan: string | null; application_status: 'new' | 'approved' | 'rejected'; application_note: string | null; is_test: boolean; reseller_id: number | null; phone: string; created_at: string | null };
type Payout = { id: number; amount: string; method: 'upi' | 'bank'; status: 'requested' | 'paid' | 'rejected'; reference: string | null; note: string | null; details: string | null; partner: string | null; created_at: string | null };
type TaskStatus = 'new' | 'in_progress' | 'done' | 'cancelled';
type Task = { id: number; addon: string; status: TaskStatus; note: string | null; partner: string | null; paid: boolean; created_at: string | null };
type Props = {
    tab: Tab;
    filters: { plan: string | null; status: string | null };
    partners: Partner[];
    detail: Detail | null;
    plans: (PlanRef & { is_active: boolean })[];
    applications: Application[];
    payouts: Payout[];
    tasks: Task[];
    capacity: { live: number; max: number; pct: number; by_status: Record<string, number> };
    addonLabels: Record<string, string>;
};

const inr = (n: number | string) => `₹${Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
const date = (s: string | null) => (s ? new Date(s).toLocaleDateString('en-IN') : '—');
const PARTNER_STATUSES: PartnerStatus[] = ['applied', 'active', 'warning', 'domain_sleeping', 'suspended', 'legacy'];
const TASK_STATUSES: TaskStatus[] = ['new', 'in_progress', 'done', 'cancelled'];

function useLabels() {
    const { t } = useTrans();
    const partner: Record<PartnerStatus, [string, Tone]> = { applied: [t('Applied'), 'muted'], active: [t('Active'), 'success'], warning: [t('Warning'), 'warning'], domain_sleeping: [t('Domain sleeping'), 'danger'], suspended: [t('Suspended'), 'danger'], legacy: [t('Legacy'), 'muted'] };
    const task: Record<TaskStatus, string> = { new: t('New'), in_progress: t('In progress'), done: t('Done'), cancelled: t('Cancelled') };
    const generic: Record<string, [string, Tone]> = { new: [t('New'), 'warning'], approved: [t('Approved'), 'success'], rejected: [t('Rejected'), 'muted'], requested: [t('Requested'), 'warning'], paid: [t('Paid'), 'success'], pending: [t('Pending'), 'warning'], waived: [t('Waived'), 'muted'], cancelled: [t('Cancelled'), 'muted'] };

    return { partner, task, generic };
}

function Table({ head, children }: { head: string[]; children: ReactNode }) {
    return (
        <div className="overflow-x-auto rounded-2xl border bg-card">
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-left text-xs text-muted-foreground"><tr>{head.map((h, i) => <th key={i} className="px-3 py-2 font-medium">{h}</th>)}</tr></thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

/** A small dialog that asks for one line of text, then posts it. */
function TextPrompt({ open, title, description, label, field, url, destructive, confirmLabel, multiline, onClose }: { open: boolean; title: string; description?: string; label: string; field: string; url: string; destructive?: boolean; confirmLabel: string; multiline?: boolean; onClose: () => void }) {
    const { t } = useTrans();
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);
    const close = () => { setValue(''); setError(undefined); onClose(); };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(url, { [field]: value.trim() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: close, onError: (errs) => setError(errs[field]) });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="prompt-value">{label}</Label>
                        {multiline ? <Textarea id="prompt-value" rows={3} value={value} onChange={(e) => setValue(e.target.value)} required /> : <Input id="prompt-value" value={value} onChange={(e) => setValue(e.target.value)} required />}
                        <InputError message={error} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={close}>{t('Cancel')}</Button>
                        <Button type="submit" variant={destructive ? 'destructive' : 'gradient'} disabled={busy || !value.trim()}>{confirmLabel}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PlanSelect({ id, plans, value, onChange }: { id: string; plans: Props['plans']; value: string; onChange: (v: string) => void }) {
    const { t } = useTrans();

    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id}><SelectValue placeholder={t('Choose a plan')} /></SelectTrigger>
            <SelectContent>{plans.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}{p.is_active ? '' : ` (${t('off')})`}</SelectItem>)}</SelectContent>
        </Select>
    );
}

function AssignPlan({ partner, plans, onClose }: { partner: Partner; plans: Props['plans']; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ plan_id: partner.plan ? String(partner.plan.id) : '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Assign plan to :name', { name: partner.name })}</DialogTitle>
                    <DialogDescription>{t('The partner moves to this plan now. Any fee for it is charged to the partner.')}</DialogDescription>
                </DialogHeader>
                <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ plan_id: Number(d.plan_id) })); form.post(`/admin/partners/${partner.id}/plan`, { preserveScroll: true, onSuccess: onClose }); }}>
                    <div className="grid gap-1.5">
                        <Label htmlFor="assign-plan">{t('Plan')}</Label>
                        <PlanSelect id="assign-plan" plans={plans} value={form.data.plan_id} onChange={(v) => form.setData('plan_id', v)} />
                        <InputError message={form.errors.plan_id} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="gradient" disabled={form.processing || !form.data.plan_id}>{t('Assign plan')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Approve({ app, plans, onClose }: { app: Application; plans: Props['plans']; onClose: () => void }) {
    const { t } = useTrans();
    const requested = plans.find((p) => p.slug === app.partner_plan);
    const form = useForm({ plan_id: requested ? String(requested.id) : '', slug: '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Approve :name', { name: app.agency_name || app.business_name || app.name })}</DialogTitle>
                    <DialogDescription>{t('Creates the partner account and e-mails :email a link to set a password and accept the agreement.', { email: app.email })}</DialogDescription>
                </DialogHeader>
                <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ plan_id: Number(d.plan_id), slug: d.slug.trim() || null })); form.post(`/admin/partners/applications/${app.id}/approve`, { preserveScroll: true, onSuccess: onClose }); }}>
                    <div className="grid gap-1.5">
                        <Label htmlFor="approve-plan">{t('Plan')}</Label>
                        <PlanSelect id="approve-plan" plans={plans} value={form.data.plan_id} onChange={(v) => form.setData('plan_id', v)} />
                        {app.partner_plan && <p className="text-xs text-muted-foreground">{t('Requested: :plan', { plan: app.partner_plan })}</p>}
                        <InputError message={form.errors.plan_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="approve-slug">{t('Partner slug (optional)')}</Label>
                        <Input id="approve-slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value.toLowerCase())} pattern="[a-z0-9-]+" maxLength={40} className="font-mono" placeholder={t('Made from the agency name if empty')} />
                        <InputError message={form.errors.slug} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="gradient" disabled={form.processing || !form.data.plan_id}><Check />{t('Approve')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TaskRow({ task, label }: { task: Task; label: string }) {
    const { t } = useTrans();
    const { task: taskLabels } = useLabels();
    const form = useForm({ status: task.status, note: task.note ?? '' });

    return (
        <tr className="border-t align-top">
            <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{date(task.created_at)}</td>
            <td className="px-3 py-2 font-medium">{task.partner ?? '—'}</td>
            <td className="px-3 py-2">{label}</td>
            <td className="px-3 py-2">{task.paid ? <Badge variant="success">{t('Paid')}</Badge> : <Badge variant="warning">{t('Not paid')}</Badge>}</td>
            <td className="px-3 py-2" colSpan={2}>
                <form className="flex flex-wrap items-start gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/admin/partners/tasks/${task.id}`, { preserveScroll: true }); }}>
                    <Select value={form.data.status} onValueChange={(v) => form.setData('status', v as TaskStatus)}>
                        <SelectTrigger className="w-36" aria-label={t('Status')}><SelectValue /></SelectTrigger>
                        <SelectContent>{TASK_STATUSES.map((s) => <SelectItem key={s} value={s}>{taskLabels[s]}</SelectItem>)}</SelectContent>
                    </Select>
                    <Input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} maxLength={500} placeholder={t('Note (optional)')} aria-label={t('Note')} className="min-w-48 flex-1" />
                    <Button type="submit" size="sm" variant="outline" disabled={form.processing || !form.isDirty}>{t('Save')}</Button>
                    <InputError message={form.errors.status ?? form.errors.note} />
                </form>
            </td>
        </tr>
    );
}

function Capacity({ capacity }: { capacity: Props['capacity'] }) {
    const { t } = useTrans();
    const form = useForm({ max: String(capacity.max) });
    const tone = capacity.pct >= 100 ? 'bg-destructive' : capacity.pct >= 80 ? 'bg-warning' : 'bg-brand-gradient';
    const text = capacity.pct >= 100 ? 'text-destructive-foreground' : capacity.pct >= 80 ? 'text-warning' : 'text-success';

    return (
        <div className="grid gap-4">
            <div className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <p className="text-sm text-muted-foreground">{t('Live WhatsApp sessions')}</p>
                        <p className="text-4xl font-semibold tracking-tight tabular">{capacity.live.toLocaleString()} <span className="text-xl text-muted-foreground">/ {capacity.max.toLocaleString()}</span></p>
                    </div>
                    <p className={cn('text-2xl font-semibold tabular', text)}>{capacity.pct}%{capacity.pct >= 100 ? ` · ${t('Full')}` : capacity.pct >= 80 ? ` · ${t('Almost full')}` : ''}</p>
                </div>
                <div className="h-4 overflow-hidden rounded-full bg-muted" role="progressbar" aria-label={t('Live WhatsApp sessions')} aria-valuenow={capacity.live} aria-valuemin={0} aria-valuemax={capacity.max}>
                    <div className={cn('h-full rounded-full transition-[width] duration-700', tone)} style={{ width: `${Math.min(100, capacity.pct)}%` }} />
                </div>
                <p className="text-sm text-muted-foreground">{t('Each connected number is a live WhatsApp session on this server. New connections pause at the limit; existing ones are never dropped.')}</p>
            </div>
            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {Object.entries(capacity.by_status).map(([s, n]) => <KpiTile key={s} label={t(s.replaceAll('_', ' '))} value={n} />)}
            </div>
            <form className="flex flex-wrap items-end gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ max: Number(d.max) })); form.put('/admin/partners/capacity', { preserveScroll: true }); }}>
                <div className="grid gap-1.5">
                    <Label htmlFor="cap-max">{t('Limit (live sessions)')}</Label>
                    <Input id="cap-max" type="number" min={1} max={10000} value={form.data.max} onChange={(e) => form.setData('max', e.target.value)} required className="w-40" />
                    <InputError message={form.errors.max} />
                </div>
                <Button type="submit" variant="gradient" disabled={form.processing || !form.isDirty}>{t('Save limit')}</Button>
            </form>
        </div>
    );
}

function PartnerDetail({ d }: { d: Detail }) {
    const { t } = useTrans();
    const ask = useAsk();
    const { generic } = useLabels();
    const status = (s: string) => { const [l, tone] = generic[s] ?? [s, 'muted' as Tone]; return <Badge variant={tone}>{l}</Badge>; };
    const rows: [string, ReactNode][] = [
        [t('Referral code'), d.referral_code ? <code>{d.referral_code}</code> : '—'],
        [t('Fallback URL'), d.fallback_url ? <a href={d.fallback_url} target="_blank" rel="noreferrer" className="break-all text-brand hover:underline">{d.fallback_url}</a> : '—'],
        [t('Agreement'), d.agreement[1] ? t('Version :v accepted on :date', { v: d.agreement[0] ?? '—', date: date(d.agreement[1]) }) : t('Not accepted yet')],
    ];

    return (
        <>
            <dl className="grid gap-2 text-sm">
                {rows.map(([k, v]) => <div key={k} className="grid grid-cols-[9rem_1fr] gap-2"><dt className="text-muted-foreground">{k}</dt><dd>{v}</dd></div>)}
            </dl>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Charges')}</h3>
                {d.charges.length === 0 ? <p className="text-sm text-muted-foreground">{t('No charges yet.')}</p> : (
                    <Table head={[t('Charge'), t('Amount'), t('Status'), t('Due'), '']}>
                        {d.charges.map((c) => (
                            <tr key={c.id} className="border-t align-top">
                                <td className="px-3 py-2"><p>{c.description}</p><p className="text-xs text-muted-foreground">{c.kind.replaceAll('_', ' ')}{c.discount_pct ? ` · ${t(':n% off', { n: c.discount_pct })}` : ''}</p></td>
                                <td className="px-3 py-2 tabular-nums whitespace-nowrap">{inr(c.amount)}</td>
                                <td className="px-3 py-2">{status(c.status)}</td>
                                <td className="px-3 py-2 whitespace-nowrap text-xs text-muted-foreground">{c.status === 'paid' ? t('Paid :date', { date: date(c.paid_at) }) : date(c.due_at)}</td>
                                <td className="px-3 py-2 text-right">{c.status === 'pending' && <Button size="sm" variant="outline" onClick={() => ask(t('Waive :amount for ":desc"?', { amount: inr(c.amount), desc: c.description }), () => router.post(`/admin/partners/charges/${c.id}/waive`, {}, { preserveScroll: true }), { description: t('The partner no longer owes this. If nothing else is overdue, the customer panel stops being read-only.') })}>{t('Waive')}</Button>}</td>
                            </tr>
                        ))}
                    </Table>
                )}
            </section>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Commission ledger')}</h3>
                {d.ledger.length === 0 ? <p className="text-sm text-muted-foreground">{t('No entries yet.')}</p> : (
                    <Table head={[t('Date'), t('Entry'), t('Amount'), t('Balance')]}>
                        {d.ledger.map((l) => (
                            <tr key={l.id} className="border-t align-top">
                                <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{date(l.created_at)}</td>
                                <td className="px-3 py-2"><p>{l.description ?? '—'}</p><p className="text-xs text-muted-foreground">{l.type.replaceAll('_', ' ')}</p></td>
                                <td className={cn('px-3 py-2 tabular-nums whitespace-nowrap', Number(l.amount) < 0 && 'text-destructive-foreground')}>{inr(l.amount)}</td>
                                <td className="px-3 py-2 tabular-nums whitespace-nowrap">{inr(l.balance_after)}</td>
                            </tr>
                        ))}
                    </Table>
                )}
            </section>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Invoices')}</h3>
                {d.invoices.length === 0 ? <p className="text-sm text-muted-foreground">{t('No invoices yet.')}</p> : (
                    <ul className="grid gap-1 text-sm">
                        {d.invoices.map((i) => (
                            <li key={i.id} className="flex items-center justify-between gap-2 rounded-xl border px-3 py-2">
                                <a href={`/admin/invoices/${i.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 font-medium text-brand hover:underline"><FileText className="size-4" />{i.number}</a>
                                <span className="text-xs text-muted-foreground">{date(i.created_at)} · {inr(i.total)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}

export default function Partners(p: Props) {
    const { t } = useTrans();
    const ask = useAsk();
    const labels = useLabels();
    const [assigning, setAssigning] = useState<Partner | null>(null);
    const [approving, setApproving] = useState<Application | null>(null);
    const [prompt, setPrompt] = useState<{ title: string; description?: string; label: string; field: string; url: string; destructive?: boolean; confirmLabel: string; multiline?: boolean } | null>(null);
    const go = (next: Record<string, string | undefined>) => {
        const q = Object.fromEntries(Object.entries({ plan: p.filters.plan ?? undefined, status: p.filters.status ?? undefined, tab: p.tab, ...next }).filter(([, v]) => v !== undefined && v !== '' && v !== 'all')) as Record<string, string>;
        router.get('/admin/partners', q, { preserveState: true, preserveScroll: true, replace: true });
    };
    const badge = (s: string) => { const [l, tone] = labels.generic[s] ?? [s, 'muted' as Tone]; return <Badge variant={tone}>{l}</Badge>; };
    const newApps = p.applications.filter((a) => a.application_status === 'new').length;
    const requested = p.payouts.filter((x) => x.status === 'requested').length;
    const openTasks = p.tasks.filter((x) => x.status === 'new' || x.status === 'in_progress').length;
    const tabs: [Tab, string, number][] = [['partners', t('Partners'), 0], ['applications', t('Applications'), newApps], ['payouts', t('Payouts'), requested], ['tasks', t('Add-on tasks'), openTasks], ['capacity', t('Capacity'), 0]];

    return (
        <>
            <Head title={t('Partners')} />
            <PageBody>
                <PageHeader
                    icon={Handshake}
                    tone="violet"
                    title={t('Partners')}
                    description={t('Partner accounts, website applications, commission payouts, add-on work and server capacity.')}
                    stats={[{ label: t('Partners'), value: p.partners.length }, { label: t('New applications'), value: newApps }, { label: t('Payouts to send'), value: requested }]}
                    actions={<Button asChild variant="outline"><Link href="/admin/partner-plans">{t('Partner plans')}</Link></Button>}
                />

                <div className="flex flex-wrap gap-1" role="tablist">
                    {tabs.map(([k, label, n]) => (
                        <button key={k} type="button" role="tab" aria-selected={p.tab === k} onClick={() => go({ tab: k, partner: undefined })} className={cn('rounded-full px-4 py-1.5 text-sm', p.tab === k ? 'bg-accent font-medium' : 'text-muted-foreground hover:text-foreground')}>
                            {label}{n > 0 && <span className="ml-1.5 rounded-full bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] px-1.5 text-xs text-brand">{n}</span>}
                        </button>
                    ))}
                </div>

                {p.tab === 'partners' && (
                    <>
                        <div className="flex flex-col flex-wrap gap-2 sm:flex-row">
                            <Select value={p.filters.plan || 'all'} onValueChange={(v) => go({ plan: v })}>
                                <SelectTrigger className="w-full sm:w-48" aria-label={t('Plan')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All plans')}</SelectItem>
                                    {p.plans.map((x) => <SelectItem key={x.id} value={x.slug}>{x.name}</SelectItem>)}
                                    <SelectItem value="legacy">{t('Legacy (no plan)')}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Select value={p.filters.status || 'all'} onValueChange={(v) => go({ status: v })}>
                                <SelectTrigger className="w-full sm:w-48" aria-label={t('Status')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All statuses')}</SelectItem>
                                    {PARTNER_STATUSES.map((s) => <SelectItem key={s} value={s}>{labels.partner[s][0]}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                        {p.partners.length === 0 ? <EmptyState icon={Handshake} title={t('No partners')} description={t('Approved applications and resellers show up here.')} /> : (
                            <Table head={[t('Partner'), t('Plan'), t('Status'), t('Term ends'), t('Included used'), t('Live paid / customers'), t('Unpaid'), t('Balance'), t('Waive conditions'), '']}>
                                {p.partners.map((r) => {
                                    const [sl, st] = labels.partner[r.partner_status] ?? [r.partner_status, 'muted' as Tone];

                                    return (
                                        <tr key={r.id} className="cursor-pointer border-t align-top hover:bg-accent/40" onClick={() => go({ partner: String(r.id) })}>
                                            <td className="px-3 py-2"><p className="font-medium">{r.name}</p><p className="text-xs text-muted-foreground">{r.owner ? `${r.owner.name} · ${r.owner.email}` : '—'}</p></td>
                                            <td className="px-3 py-2">{r.plan?.name ?? <span className="text-muted-foreground">{t('Legacy')}</span>}</td>
                                            <td className="px-3 py-2"><div className="flex flex-wrap gap-1"><Badge variant={st} title={r.warning_reason ?? undefined}>{sl}</Badge>{r.domain_sleeping && r.partner_status !== 'domain_sleeping' && <Badge variant="danger"><Moon />{t('Sleeping')}</Badge>}{r.status !== 'active' && <Badge variant="muted">{r.status}</Badge>}</div>{r.warning_reason && <p className="mt-1 max-w-48 text-xs text-muted-foreground">{r.warning_reason}</p>}</td>
                                            <td className="px-3 py-2 whitespace-nowrap">{date(r.term_ends_at)}</td>
                                            <td className="px-3 py-2 tabular-nums">{r.included[1] ? `${r.included[0]} / ${r.included[1]}` : '—'}</td>
                                            <td className="px-3 py-2 tabular-nums">{r.live_paid} / {r.customers}</td>
                                            <td className={cn('px-3 py-2 tabular-nums whitespace-nowrap', r.unpaid > 0 && 'font-medium text-destructive-foreground')}>{r.unpaid > 0 ? inr(r.unpaid) : '—'}</td>
                                            <td className="px-3 py-2 tabular-nums whitespace-nowrap">{inr(r.balance)}</td>
                                            <td className="px-3 py-2" onClick={(e) => e.stopPropagation()}>
                                                <label className="inline-flex items-center gap-2 text-xs">
                                                    <Switch checked={r.conditions_waived} onCheckedChange={(v) => router.post(`/admin/partners/${r.id}/waive`, { waived: v }, { preserveScroll: true })} aria-label={t('Waive conditions')} />
                                                    {r.conditions_waived && <span className="inline-flex items-center gap-1 text-muted-foreground"><ShieldOff className="size-3.5" />{t('Waived')}</span>}
                                                </label>
                                            </td>
                                            <td className="px-3 py-2 text-right" onClick={(e) => e.stopPropagation()}><Button size="sm" variant="outline" onClick={() => setAssigning(r)}>{t('Assign plan')}</Button></td>
                                        </tr>
                                    );
                                })}
                            </Table>
                        )}
                    </>
                )}

                {p.tab === 'applications' && (p.applications.length === 0 ? <EmptyState icon={Handshake} title={t('No applications yet')} description={t('Applications from the partner form on the website show up here.')} /> : (
                    <Table head={[t('Received'), t('Applicant'), t('Business'), t('Clients'), t('Services'), t('Plan requested'), t('Status'), '']}>
                        {p.applications.map((a) => (
                            <tr key={a.id} className="border-t align-top">
                                <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{date(a.created_at)}</td>
                                <td className="px-3 py-2"><p className="font-medium">{a.name}{a.is_test && <Badge variant="warning" className="ml-1.5">{t('TEST')}</Badge>}</p><p className="text-xs text-muted-foreground">{a.email} · {a.phone}</p></td>
                                <td className="px-3 py-2"><p>{a.agency_name || a.business_name || '—'}</p><p className="text-xs text-muted-foreground">{[a.city, a.website].filter(Boolean).join(' · ')}</p></td>
                                <td className="px-3 py-2 tabular-nums">{a.clients_count ?? '—'}</td>
                                <td className="max-w-48 px-3 py-2 text-xs">{(a.services ?? []).join(', ') || '—'}</td>
                                <td className="px-3 py-2">{a.partner_plan ? (p.plans.find((x) => x.slug === a.partner_plan)?.name ?? a.partner_plan) : '—'}</td>
                                <td className="px-3 py-2">{badge(a.application_status)}{a.application_note && <p className="mt-1 max-w-48 text-xs text-muted-foreground">{a.application_note}</p>}</td>
                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                    <div className="inline-flex gap-1">
                                        {a.application_status === 'new' && <Button size="sm" variant="gradient" onClick={() => setApproving(a)}><Check />{t('Approve')}</Button>}
                                        {a.application_status === 'new' && <Button size="sm" variant="outline" onClick={() => setPrompt({ title: t('Reject application'), description: t('The reason is kept with the application.'), label: t('Reason'), field: 'reason', url: `/admin/partners/applications/${a.id}/reject`, destructive: true, confirmLabel: t('Reject'), multiline: true })}><X />{t('Reject')}</Button>}
                                        {a.application_status === 'approved' && a.reseller_id && <Button size="sm" variant="ghost" onClick={() => go({ tab: 'partners', partner: String(a.reseller_id) })}>{t('Open partner')}</Button>}
                                        {a.is_test && <Button size="icon" variant="ghost" aria-label={t('Delete')} onClick={() => ask(t('Delete this test application?'), () => router.delete(`/admin/partners/applications/${a.id}`, { preserveScroll: true }))}><Trash2 /></Button>}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </Table>
                ))}

                {p.tab === 'payouts' && (p.payouts.length === 0 ? <EmptyState icon={Handshake} title={t('No payout requests')} description={t('Partners request payouts of their referral commission from their dashboard.')} /> : (
                    <Table head={[t('Requested'), t('Partner'), t('Amount'), t('Method'), t('Pay to'), t('Status'), t('Reference'), '']}>
                        {p.payouts.map((x) => (
                            <tr key={x.id} className="border-t align-top">
                                <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{date(x.created_at)}</td>
                                <td className="px-3 py-2 font-medium">{x.partner ?? '—'}</td>
                                <td className="px-3 py-2 font-medium tabular-nums whitespace-nowrap">{inr(x.amount)}</td>
                                <td className="px-3 py-2">{x.method === 'upi' ? 'UPI' : t('Bank transfer')}</td>
                                <td className="max-w-64 px-3 py-2 font-mono text-xs break-words whitespace-pre-line">{x.details ?? '—'}</td>
                                <td className="px-3 py-2">{badge(x.status)}{x.note && <p className="mt-1 max-w-48 text-xs text-muted-foreground">{x.note}</p>}</td>
                                <td className="px-3 py-2 font-mono text-xs">{x.reference ?? '—'}</td>
                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                    {x.status === 'requested' && (
                                        <div className="inline-flex gap-1">
                                            <Button size="sm" variant="gradient" onClick={() => setPrompt({ title: t('Mark :amount as paid', { amount: inr(x.amount) }), description: t('Send the money first, then enter the UTR or transaction reference.'), label: t('Reference'), field: 'reference', url: `/admin/partners/payouts/${x.id}/paid`, confirmLabel: t('Mark paid') })}><Check />{t('Mark paid')}</Button>
                                            <Button size="sm" variant="outline" onClick={() => setPrompt({ title: t('Reject payout'), description: t('The amount goes back to the partner’s balance. They see this note.'), label: t('Note'), field: 'note', url: `/admin/partners/payouts/${x.id}/reject`, destructive: true, confirmLabel: t('Reject') })}><Ban />{t('Reject')}</Button>
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </Table>
                ))}

                {p.tab === 'tasks' && (p.tasks.length === 0 ? <EmptyState icon={Handshake} title={t('No add-on tasks')} description={t('One-time add-ons a partner buys (Android app, landing page, user guide) show up here to be done.')} /> : (
                    <Table head={[t('Ordered'), t('Partner'), t('Add-on'), t('Payment'), t('Status and note'), '']}>
                        {p.tasks.map((x) => <TaskRow key={x.id} task={x} label={p.addonLabels[x.addon] ?? x.addon} />)}
                    </Table>
                ))}

                {p.tab === 'capacity' && <Capacity capacity={p.capacity} />}
            </PageBody>

            <DetailDrawer open={!!p.detail} onClose={() => go({ partner: undefined })} title={p.detail?.name ?? ''} description={p.detail ? t('Partner #:id', { id: p.detail.id }) : undefined}>
                {p.detail && <PartnerDetail d={p.detail} />}
            </DetailDrawer>
            {assigning && <AssignPlan partner={assigning} plans={p.plans} onClose={() => setAssigning(null)} />}
            {approving && <Approve app={approving} plans={p.plans} onClose={() => setApproving(null)} />}
            <TextPrompt key={prompt?.url ?? 'none'} open={!!prompt} title={prompt?.title ?? ''} description={prompt?.description} label={prompt?.label ?? ''} field={prompt?.field ?? 'reason'} url={prompt?.url ?? ''} destructive={prompt?.destructive} confirmLabel={prompt?.confirmLabel ?? ''} multiline={prompt?.multiline} onClose={() => setPrompt(null)} />
        </>
    );
}

Partners.layout = { breadcrumbs: [{ title: 'Partners', href: '/admin/partners' }] };
