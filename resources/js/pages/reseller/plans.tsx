import { Head, router, useForm } from '@inertiajs/react';
import { Layers, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAsk } from '@/components/admin/confirm-dialog';
import { useTrans } from '@/hooks/use-trans';

type Plan = { id: number; name: string; price: string; price_yearly: string | null; max_numbers: number | null; max_messages_month: number | null; max_contacts: number | null; max_storage_mb: number | null; max_agents: number | null; max_flows: number | null; max_campaigns_month: number | null; max_api_calls_month: number | null; max_ai_tokens_month: number | null; features: string[] | null; is_public: boolean; is_active: boolean; sort: number; customers: number };
type Props = { plans: Plan[]; caps: { max_numbers: number | null; monthly_message_pool: number | null }; features: string[] };

const LIMITS: [keyof Plan, string][] = [
    ['max_numbers', 'WhatsApp numbers'],
    ['max_messages_month', 'Messages per month'],
    ['max_contacts', 'Contacts'],
    ['max_agents', 'Team members'],
    ['max_storage_mb', 'Storage (MB)'],
    ['max_flows', 'Chatbot flows'],
    ['max_campaigns_month', 'Campaigns per month'],
    ['max_api_calls_month', 'API calls per month'],
];

function PlanDialog({ plan, p, onClose }: { plan: Plan | null; p: Props; onClose: () => void }) {
    const { t } = useTrans();
    const init: Record<string, string | boolean | string[]> = { name: plan?.name ?? '', price: plan?.price ?? '0', price_yearly: plan?.price_yearly ?? '', features: plan?.features ?? [], is_public: plan?.is_public ?? true, is_active: plan?.is_active ?? true };
    LIMITS.forEach(([k]) => (init[k] = plan?.[k] != null ? String(plan[k]) : ''));
    const form = useForm<Record<string, any>>(init);

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{plan ? t('Edit plan') : t('New plan')}</DialogTitle>
                    <DialogDescription>
                        {t('Empty limits mean unlimited.')} {p.caps.max_numbers !== null && t('Your account caps: :n numbers per plan, :m messages per month.', { n: p.caps.max_numbers, m: p.caps.monthly_message_pool?.toLocaleString() ?? '∞' })}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
                        const o = { preserveScroll: true, onSuccess: onClose };
                        plan ? form.put(`/reseller/plans/${plan.id}`, o) : form.post('/reseller/plans', o);
                    }}
                >
                    <div className="grid grid-cols-[1fr_7rem_8rem] gap-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="pl-name">{t('Name')}</Label>
                            <Input id="pl-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pl-price">{t('₹ / month')}</Label>
                            <Input id="pl-price" type="number" min={0} value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pl-year">{t('₹ / year')}</Label>
                            <Input id="pl-year" type="number" min={0} value={form.data.price_yearly} placeholder={t('optional')} onChange={(e) => form.setData('price_yearly', e.target.value)} />
                        </div>
                    </div>
                    <InputError message={form.errors.name ?? form.errors.price} />
                    <div className="grid gap-2 sm:grid-cols-2">
                        {LIMITS.map(([k, label]) => (
                            <div key={k} className="grid gap-1">
                                <Label htmlFor={`pl-${k}`} className="text-xs">
                                    {t(label)}
                                </Label>
                                <Input id={`pl-${k}`} type="number" min={0} value={form.data[k]} placeholder={t('Unlimited')} onChange={(e) => form.setData(k, e.target.value)} />
                                <InputError message={form.errors[k]} />
                            </div>
                        ))}
                    </div>
                    <fieldset className="grid grid-cols-2 gap-1.5">
                        <legend className="mb-1 text-sm">{t('Features')}</legend>
                        {p.features.map((f) => (
                            <label key={f} className="flex items-center gap-2 text-sm">
                                <Checkbox checked={form.data.features.includes(f)} onCheckedChange={(v) => form.setData('features', v ? [...form.data.features, f] : form.data.features.filter((x: string) => x !== f))} />
                                {t(f.replace('_', ' '))}
                            </label>
                        ))}
                    </fieldset>
                    <div className="flex gap-6 text-sm">
                        <label className="flex items-center gap-2">
                            <Switch checked={form.data.is_public} onCheckedChange={(v) => form.setData('is_public', v)} />
                            {t('Customers can buy it')}
                        </label>
                        <label className="flex items-center gap-2">
                            <Switch checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v)} />
                            {t('Active')}
                        </label>
                    </div>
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

export default function ResellerPlans(p: Props) {
    const ask = useAsk();
    const { t } = useTrans();
    const [open, setOpen] = useState<Plan | null | false>(false);
    const lim = (n: number | null) => (n === null ? t('Unlimited') : n.toLocaleString());

    return (
        <>
            <Head title={t('Plans')} />
            <PageBody>
                <PageHeader
                    icon={Layers}
                    tone="violet"
                    title={t('Plans')}
                    description={t('Your own plans and prices. Customers see these on their Billing page.')}
                    actions={
                        <Button variant="gradient" onClick={() => setOpen(null)}>
                            <Plus />
                            {t('New plan')}
                        </Button>
                    }
                />
                {p.plans.length === 0 ? (
                    <EmptyState icon={Layers} title={t('No plans yet')} description={t('Until you add plans, your customers see the platform plans.')} />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {p.plans.map((pl) => (
                            <div key={pl.id} className="grid gap-2 rounded-2xl border bg-card/80 p-5 shadow-soft">
                                <div className="flex items-center gap-2">
                                    <span className="flex-1 font-semibold">{pl.name}</span>
                                    {!pl.is_active && <Badge variant="muted">{t('Off')}</Badge>}
                                    {pl.is_active && !pl.is_public && <Badge variant="outline">{t('Hidden')}</Badge>}
                                </div>
                                <p className="text-2xl font-bold tabular">
                                    ₹{Number(pl.price).toLocaleString('en-IN')}
                                    <span className="text-sm font-normal text-muted-foreground"> / {t('month')}</span>
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {t(':n numbers · :m messages / month', { n: lim(pl.max_numbers), m: lim(pl.max_messages_month) })} · {t(':c customers', { c: pl.customers })}
                                </p>
                                <div className="flex gap-2">
                                    <Button size="sm" variant="outline" onClick={() => setOpen(pl)}>
                                        {t('Edit')}
                                    </Button>
                                    <Button size="icon" variant="ghost" className="size-8" disabled={pl.customers > 0} onClick={() => ask(t('Delete plan :name?', { name: pl.name }), () => router.delete(`/reseller/plans/${pl.id}`, { preserveScroll: true }))} aria-label={t('Delete')}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </PageBody>
            {open !== false && <PlanDialog plan={open} p={p} onClose={() => setOpen(false)} />}
        </>
    );
}

ResellerPlans.layout = { breadcrumbs: [{ title: 'Plans', href: '/reseller/plans' }] };
