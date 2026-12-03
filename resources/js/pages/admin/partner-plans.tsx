import { Head, Link, router, useForm } from '@inertiajs/react';
import { Handshake, Pencil, Plus, Save, Trash2 } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type PlanType = 'referral' | 'reseller' | 'whitelabel';
type Conditions = { first_window_days?: number | null; first_window_min_paid?: number | null; min_live_paid?: number | null; sleep_after_days?: number | null; activation_on_first_paid?: boolean | null };
type Plan = { id: number; slug: string; name: string; type: PlanType; fee: string; term_months: number | null; included_accounts: number; wholesale_starter_year: string | null; wholesale_premium_year: string | null; wholesale_starter_month: string | null; wholesale_premium_month: string | null; conditions: Conditions | null; conditions_summary: string | null; priority_support: boolean; android_app_included: boolean; is_active: boolean; sort: number; partners: number };
type SettingValue = string | number | boolean | null;
type Props = {
    plans: Plan[];
    settings: Record<string, SettingValue>;
    platformPlans: { id: number; name: string; price: string }[];
};

const TYPES: PlanType[] = ['referral', 'reseller', 'whitelabel'];
const inr = (n: number | string | null) => (n === null || n === '' ? '—' : `₹${Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`);
const str = (v: SettingValue | undefined) => (v === null || v === undefined ? '' : String(v));
const num = (v: string) => (v.trim() === '' ? null : Number(v));

function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Editor({ plan, onClose }: { plan: Plan | null; onClose: () => void }) {
    const { t } = useTrans();
    const c = plan?.conditions ?? {};
    const form = useForm({
        slug: plan?.slug ?? '',
        name: plan?.name ?? '',
        type: plan?.type ?? ('whitelabel' as PlanType),
        fee: plan?.fee ?? '0',
        term_months: plan?.term_months != null ? String(plan.term_months) : '',
        included_accounts: String(plan?.included_accounts ?? 0),
        wholesale_starter_year: plan?.wholesale_starter_year ?? '',
        wholesale_premium_year: plan?.wholesale_premium_year ?? '',
        wholesale_starter_month: plan?.wholesale_starter_month ?? '',
        wholesale_premium_month: plan?.wholesale_premium_month ?? '',
        conditions: {
            first_window_days: c.first_window_days != null ? String(c.first_window_days) : '',
            first_window_min_paid: c.first_window_min_paid != null ? String(c.first_window_min_paid) : '',
            min_live_paid: c.min_live_paid != null ? String(c.min_live_paid) : '',
            sleep_after_days: c.sleep_after_days != null ? String(c.sleep_after_days) : '',
            activation_on_first_paid: !!c.activation_on_first_paid,
        },
        conditions_summary: plan?.conditions_summary ?? '',
        priority_support: plan?.priority_support ?? false,
        android_app_included: plan?.android_app_included ?? false,
        is_active: plan?.is_active ?? true,
        sort: String(plan?.sort ?? 0),
    });
    const err = form.errors as Record<string, string | undefined>;
    const setCond = (k: keyof typeof form.data.conditions, v: string | boolean) => form.setData((d) => ({ ...d, conditions: { ...d.conditions, [k]: v } }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            fee: Number(d.fee || 0),
            term_months: num(d.term_months),
            included_accounts: Number(d.included_accounts || 0),
            wholesale_starter_year: num(d.wholesale_starter_year),
            wholesale_premium_year: num(d.wholesale_premium_year),
            wholesale_starter_month: num(d.wholesale_starter_month),
            wholesale_premium_month: num(d.wholesale_premium_month),
            conditions: {
                first_window_days: num(d.conditions.first_window_days),
                first_window_min_paid: num(d.conditions.first_window_min_paid),
                min_live_paid: num(d.conditions.min_live_paid),
                sleep_after_days: num(d.conditions.sleep_after_days),
                activation_on_first_paid: d.conditions.activation_on_first_paid,
            },
            conditions_summary: d.conditions_summary.trim() || null,
            sort: num(d.sort),
        }));
        const opts = { preserveScroll: true, onSuccess: onClose };
        plan ? form.put(`/admin/partner-plans/${plan.id}`, opts) : form.post('/admin/partner-plans', opts);
    };
    const money = (k: 'fee' | 'wholesale_starter_year' | 'wholesale_premium_year' | 'wholesale_starter_month' | 'wholesale_premium_month', label: string, hint?: string) => (
        <Field id={`pp-${k}`} label={label} hint={hint} error={err[k]}>
            <Input id={`pp-${k}`} type="number" min={0} step="0.01" value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} required={k === 'fee'} />
        </Field>
    );
    const cond = (k: 'first_window_days' | 'first_window_min_paid' | 'min_live_paid' | 'sleep_after_days', label: string, hint: string) => (
        <Field id={`pp-c-${k}`} label={label} hint={hint} error={err[`conditions.${k}`]}>
            <Input id={`pp-c-${k}`} type="number" min={0} value={form.data.conditions[k]} onChange={(e) => setCond(k, e.target.value)} />
        </Field>
    );
    const toggle = (k: 'priority_support' | 'android_app_included' | 'is_active', label: string) => (
        <label className="flex items-center justify-between gap-3 rounded-xl border p-3 text-sm">
            {label}
            <Switch checked={form.data[k]} onCheckedChange={(v) => form.setData(k, v)} />
        </label>
    );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{plan ? t('Edit partner plan') : t('New partner plan')}</DialogTitle>
                    <DialogDescription>{t('All money in INR before 18% GST.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field id="pp-name" label={t('Name')} error={err.name}>
                            <Input id="pp-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required maxLength={80} />
                        </Field>
                        <Field id="pp-slug" label={t('Slug')} hint={t('Lowercase letters, numbers and dashes.')} error={err.slug}>
                            <Input id="pp-slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value.toLowerCase())} required maxLength={40} pattern="[a-z0-9-]+" className="font-mono" />
                        </Field>
                        <Field id="pp-type" label={t('Type')} error={err.type}>
                            <Select value={form.data.type} onValueChange={(v) => form.setData('type', v as PlanType)}>
                                <SelectTrigger id="pp-type"><SelectValue /></SelectTrigger>
                                <SelectContent>{TYPES.map((x) => <SelectItem key={x} value={x}>{typeLabel(t, x)}</SelectItem>)}</SelectContent>
                            </Select>
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {money('fee', t('Fee (₹)'))}
                        <Field id="pp-term" label={t('Term (months)')} hint={t('Empty = no fixed term.')} error={err.term_months}>
                            <Input id="pp-term" type="number" min={1} max={120} value={form.data.term_months} onChange={(e) => form.setData('term_months', e.target.value)} />
                        </Field>
                        <Field id="pp-included" label={t('Included Starter accounts')} error={err.included_accounts}>
                            <Input id="pp-included" type="number" min={0} value={form.data.included_accounts} onChange={(e) => form.setData('included_accounts', e.target.value)} required />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-4">
                        {money('wholesale_starter_year', t('Wholesale Starter / year'))}
                        {money('wholesale_premium_year', t('Wholesale Premium / year'))}
                        {money('wholesale_starter_month', t('Wholesale Starter / month'))}
                        {money('wholesale_premium_month', t('Wholesale Premium / month'))}
                    </div>
                    <p className="-mt-2 text-xs text-muted-foreground">{t('Empty = not offered. Monthly prices are for the Reseller plan only.')}</p>

                    <fieldset className="grid gap-3 rounded-xl border p-3">
                        <legend className="px-1 text-sm font-medium">{t('Conditions')}</legend>
                        <p className="text-xs text-muted-foreground">{t('Checked every day. Leave empty or 0 for no rule.')}</p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {cond('first_window_days', t('First window (days)'), t('Days from the start to reach the first target.'))}
                            {cond('first_window_min_paid', t('Paid customers needed in the first window'), t('Minimum paid customers by the end of the first window.'))}
                            {cond('min_live_paid', t('Minimum live paid customers'), t('After the first window, at least this many must stay paid.'))}
                            {cond('sleep_after_days', t('Domain sleeps after (days)'), t('Days with no live paid customer before the domain sleeps.'))}
                        </div>
                        <label className="flex items-center justify-between gap-3 rounded-xl border p-3 text-sm">
                            {t('Goes live with the first paid customer')}
                            <Switch checked={form.data.conditions.activation_on_first_paid} onCheckedChange={(v) => setCond('activation_on_first_paid', v)} />
                        </label>
                        <Field id="pp-summary" label={t('Conditions summary (shown on the website)')} error={err.conditions_summary}>
                            <Textarea id="pp-summary" rows={3} maxLength={500} value={form.data.conditions_summary} onChange={(e) => form.setData('conditions_summary', e.target.value)} />
                        </Field>
                    </fieldset>

                    <div className="grid gap-2 sm:grid-cols-3">
                        {toggle('priority_support', t('Priority support'))}
                        {toggle('android_app_included', t('Android app included'))}
                        {toggle('is_active', t('Active'))}
                    </div>
                    <Field id="pp-sort" label={t('Sort order')} error={err.sort}>
                        <Input id="pp-sort" type="number" min={0} max={1000} value={form.data.sort} onChange={(e) => form.setData('sort', e.target.value)} className="sm:w-32" />
                    </Field>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="gradient" disabled={form.processing}>{form.processing && <Spinner />}{t('Save')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function typeLabel(t: (s: string) => string, type: PlanType) {
    return { referral: t('Referral'), reseller: t('Reseller'), whitelabel: t('White-label') }[type];
}

function conditionsText(t: (s: string, r?: Record<string, string | number>) => string, c: Conditions | null) {
    if (!c) return '';
    return [
        c.activation_on_first_paid && t('live on first paid'),
        c.first_window_min_paid && t(':n paid in :d days', { n: c.first_window_min_paid, d: c.first_window_days ?? '—' }),
        c.min_live_paid && t('min :n live paid', { n: c.min_live_paid }),
        c.sleep_after_days && t('sleeps after :d days', { d: c.sleep_after_days }),
    ].filter(Boolean).join(' · ');
}

function SettingsCard({ settings, platformPlans }: Pick<Props, 'settings' | 'platformPlans'>) {
    const { t } = useTrans();
    const s = (k: string) => str(settings[`partners.${k}`]);
    const form = useForm({
        volume_tiers: s('volume_tiers'), referral_rate: s('referral_rate'), referral_months: s('referral_months'), payout_min: s('payout_min'),
        unpaid_grace_days: s('unpaid_grace_days'), max_trials: s('max_trials'), trial_days: s('trial_days'), agreement_version: s('agreement_version'),
        agreement_url: s('agreement_url'), starter_plan_id: s('starter_plan_id') || 'auto', premium_plan_id: s('premium_plan_id') || 'auto',
        addon_extra_number: s('addon_extra_number'), addon_extra_agent: s('addon_extra_agent'), addon_android_setup: s('addon_android_setup'),
        addon_android_year: s('addon_android_year'), addon_landing_page: s('addon_landing_page'), addon_user_guide: s('addon_user_guide'), addon_landing_guide: s('addon_landing_guide'),
    });
    type Key = keyof typeof form.data;
    const err = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => {
            const ints: Key[] = ['referral_rate', 'referral_months', 'payout_min', 'unpaid_grace_days', 'max_trials', 'trial_days', 'addon_extra_number', 'addon_extra_agent', 'addon_android_setup', 'addon_android_year', 'addon_landing_page', 'addon_user_guide', 'addon_landing_guide'];
            const out: Record<string, string | number | null> = { volume_tiers: d.volume_tiers, agreement_version: d.agreement_version, agreement_url: d.agreement_url, starter_plan_id: d.starter_plan_id === 'auto' ? null : Number(d.starter_plan_id), premium_plan_id: d.premium_plan_id === 'auto' ? null : Number(d.premium_plan_id) };
            ints.forEach((k) => (out[k] = num(d[k])));

            return { partners: out };
        });
        form.put('/admin/partner-plans/settings', { preserveScroll: true });
    };
    const field = (k: Key, label: string, hint?: string, type = 'number') => (
        <Field id={`ps-${k}`} label={label} hint={hint} error={err[`partners.${k}`]}>
            <Input id={`ps-${k}`} type={type} min={type === 'number' ? 0 : undefined} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
        </Field>
    );
    const planSelect = (k: 'starter_plan_id' | 'premium_plan_id', label: string, auto: string) => (
        <Field id={`ps-${k}`} label={label} error={err[`partners.${k}`]}>
            <Select value={form.data[k]} onValueChange={(v) => form.setData(k, v)}>
                <SelectTrigger id={`ps-${k}`}><SelectValue /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="auto">{auto}</SelectItem>
                    {platformPlans.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name} ({inr(p.price)})</SelectItem>)}
                </SelectContent>
            </Select>
        </Field>
    );

    return (
        <form onSubmit={submit} className="grid gap-5 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <div>
                <h2 className="font-semibold">{t('Programme settings')}</h2>
                <p className="text-sm text-muted-foreground">{t('Rules that apply to every partner, whatever their plan.')}</p>
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {field('volume_tiers', t('Volume discount tiers'), t('Live paid customers : % off wholesale, e.g. 50:10, 100:20'), 'text')}
                {field('referral_rate', t('Referral commission (%)'))}
                {field('referral_months', t('Referral commission months'), t('Counted from the referred customer’s first payment.'))}
                {field('payout_min', t('Minimum payout (₹)'))}
                {field('unpaid_grace_days', t('Unpaid grace (days)'), t('Then the customer’s panel turns read-only.'))}
                {field('max_trials', t('Max customer trials at once'))}
                {field('trial_days', t('Customer trial length (days)'))}
                {field('agreement_version', t('Partner agreement version'), t('Change it to ask every partner to accept again.'), 'text')}
                {field('agreement_url', t('Partner agreement URL'), undefined, 'url')}
                {planSelect('starter_plan_id', t('Platform plan for Starter customers'), t('Auto (name starts with Starter)'))}
                {planSelect('premium_plan_id', t('Platform plan for Premium customers'), t('Auto (name starts with Premium)'))}
            </div>
            <div className="grid gap-3">
                <h3 className="text-sm font-medium">{t('Add-on prices (₹)')}</h3>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {field('addon_extra_number', t('Extra WhatsApp number / year'))}
                    {field('addon_extra_agent', t('Extra agent / year'))}
                    {field('addon_android_setup', t('Android app setup'))}
                    {field('addon_android_year', t('Android app / year after the first'))}
                    {field('addon_landing_page', t('Branded landing page'))}
                    {field('addon_user_guide', t('Branded user guide'))}
                    {field('addon_landing_guide', t('Landing page + user guide'))}
                </div>
            </div>
            <div className="flex justify-end">
                <Button type="submit" variant="gradient" disabled={form.processing}>{form.processing ? <Spinner /> : <Save />}{t('Save settings')}</Button>
            </div>
        </form>
    );
}

export default function PartnerPlans({ plans, settings, platformPlans }: Props) {
    const { t } = useTrans();
    const ask = useAsk();
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);

    return (
        <>
            <Head title={t('Partner plans')} />
            <PageBody>
                <PageHeader
                    icon={Handshake}
                    tone="violet"
                    title={t('Partner plans')}
                    description={t('Prices, terms, included accounts and conditions for each partner plan.')}
                    actions={
                        <div className="flex gap-2">
                            <Button asChild variant="outline"><Link href="/admin/partners">{t('Partners')}</Link></Button>
                            <Button variant="gradient" onClick={() => setEditing('new')}><Plus />{t('New plan')}</Button>
                        </div>
                    }
                />
                <p className="rounded-xl border border-amber-500/40 bg-amber-500/5 p-3 text-sm">{t('All money in INR before 18% GST.')}</p>

                {plans.length === 0 ? (
                    <EmptyState icon={Handshake} title={t('No partner plans')} description={t('Add a plan to start the partner programme.')} />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>{[t('Plan'), t('Type'), t('Fee'), t('Term'), t('Included'), t('Wholesale / year'), t('Monthly'), t('Conditions'), t('Status'), t('Partners'), ''].map((h, i) => <th key={i} className="px-3 py-2 font-medium">{h}</th>)}</tr>
                            </thead>
                            <tbody>
                                {plans.map((p) => (
                                    <tr key={p.id} className="border-t align-top">
                                        <td className="px-3 py-2"><p className="font-medium">{p.name}</p><p className="font-mono text-xs text-muted-foreground">{p.slug}</p></td>
                                        <td className="px-3 py-2">{typeLabel(t, p.type)}</td>
                                        <td className="px-3 py-2 tabular-nums whitespace-nowrap">{Number(p.fee) > 0 ? inr(p.fee) : t('Free')}</td>
                                        <td className="px-3 py-2 whitespace-nowrap">{p.term_months ? t(':n months', { n: p.term_months }) : '—'}</td>
                                        <td className="px-3 py-2 tabular-nums">{p.included_accounts || '—'}</td>
                                        <td className="px-3 py-2 text-xs whitespace-nowrap">{p.wholesale_starter_year || p.wholesale_premium_year ? <>{t('Starter')} {inr(p.wholesale_starter_year)}<br />{t('Premium')} {inr(p.wholesale_premium_year)}</> : '—'}</td>
                                        <td className="px-3 py-2 text-xs whitespace-nowrap">{p.wholesale_starter_month || p.wholesale_premium_month ? <>{t('Starter')} {inr(p.wholesale_starter_month)}<br />{t('Premium')} {inr(p.wholesale_premium_month)}</> : '—'}</td>
                                        <td className="max-w-72 px-3 py-2 text-xs"><p>{conditionsText(t, p.conditions) || t('No conditions')}</p>{p.conditions_summary && <p className="mt-1 text-muted-foreground">{p.conditions_summary}</p>}<p className="mt-1 flex flex-wrap gap-1">{p.priority_support && <Badge variant="brand">{t('Priority support')}</Badge>}{p.android_app_included && <Badge variant="brand">{t('Android app')}</Badge>}</p></td>
                                        <td className="px-3 py-2">{p.is_active ? <Badge variant="success">{t('Active')}</Badge> : <Badge variant="muted">{t('Off')}</Badge>}</td>
                                        <td className="px-3 py-2 tabular-nums">{p.partners > 0 ? <Link href={`/admin/partners?plan=${p.slug}`} className="text-brand hover:underline">{p.partners}</Link> : 0}</td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            <Button size="icon" variant="ghost" aria-label={t('Edit')} onClick={() => setEditing(p)}><Pencil /></Button>
                                            <Button size="icon" variant="ghost" aria-label={t('Delete')} onClick={() => ask(t('Delete the plan ":name"?', { name: p.name }), () => router.delete(`/admin/partner-plans/${p.id}`, { preserveScroll: true }), { description: t('If any partner is on this plan, it is switched off instead of deleted.') })}><Trash2 /></Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <SettingsCard settings={settings} platformPlans={platformPlans} />
            </PageBody>
            {editing && <Editor plan={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </>
    );
}

PartnerPlans.layout = { breadcrumbs: [{ title: 'Partner plans', href: '/admin/partner-plans' }] };
