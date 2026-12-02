import { Head, router, useForm } from '@inertiajs/react';
import { Layers, Pencil, Plus, Star, Trash2 } from 'lucide-react';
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
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { useAsk } from '@/components/admin/confirm-dialog';
import { cn } from '@/lib/utils';

type Plan = {
    id: number;
    name: string;
    price: string;
    price_yearly: string | null;
    currency: string;
    interval: 'month' | 'year' | 'lifetime';
    max_numbers: number | null;
    max_messages_month: number | null;
    max_contacts: number | null;
    max_storage_mb: number | null;
    max_ai_tokens_month: number | null;
    max_agents: number | null;
    max_campaigns_month: number | null;
    max_flows: number | null;
    max_api_calls_month: number | null;
    features: string[];
    is_public: boolean;
    is_active: boolean;
    sort: number;
    workspaces: number;
    is_default: boolean;
};

const blank = { name: '', price: '0', price_yearly: '', interval: 'month', max_numbers: '', max_messages_month: '', max_contacts: '', max_storage_mb: '', max_ai_tokens_month: '', max_agents: '', max_campaigns_month: '', max_flows: '', max_api_calls_month: '', features: [] as string[], is_public: true, is_active: true, sort: '0' };

const featureLabels: Record<string, string> = { api: 'Developer API', webhooks: 'Webhooks', chatbot: 'Chatbot', flow_builder: 'Flow builder', ai: 'AI features', group_tools: 'Group tools', white_label: 'White-label', crm_pipeline: 'CRM pipeline' };

function PlanDialog({ plan, open, onOpenChange, featureList }: { plan: Plan | null; open: boolean; onOpenChange: (o: boolean) => void; featureList: string[] }) {
    const { t } = useTrans();
    const form = useForm<Record<string, any>>(plan ? { ...blank, ...Object.fromEntries(Object.entries(plan).map(([k, v]) => [k, v ?? ''])) } : blank);
    const num = (k: string, label: string) => (
        <div className="grid gap-2">
            <Label htmlFor={k}>{label}</Label>
            <Input id={k} type="number" min={0} value={form.data[k]} placeholder={t('Unlimited')} onChange={(e) => form.setData(k, e.target.value)} />
            <InputError message={form.errors[k]} />
        </div>
    );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
        const opts = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        plan ? form.patch(`/admin/plans/${plan.id}`, opts) : form.post('/admin/plans', opts);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{plan ? t('Edit plan') : t('New plan')}</DialogTitle>
                    <DialogDescription>{t('Empty limits mean unlimited.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-[1fr_8rem_9rem]">
                        <div className="grid gap-2">
                            <Label htmlFor="name">{t('Name')}</Label>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="price">{t('Price (₹)')}</Label>
                            <Input id="price" type="number" min={0} step="0.01" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />
                            <InputError message={form.errors.price} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Billing')}</Label>
                            <Select value={form.data.interval} onValueChange={(v) => form.setData('interval', v)}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="month">{t('Monthly')}</SelectItem>
                                    <SelectItem value="year">{t('Yearly')}</SelectItem>
                                    <SelectItem value="lifetime">{t('Lifetime')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="price_yearly">{t('Yearly price (₹, optional)')}</Label>
                        <Input id="price_yearly" type="number" min={0} step="0.01" value={form.data.price_yearly} placeholder={t('Not sold yearly')} onChange={(e) => form.setData('price_yearly', e.target.value)} />
                        <InputError message={form.errors.price_yearly} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {num('max_numbers', t('WhatsApp numbers'))}
                        {num('max_messages_month', t('Messages per month'))}
                        {num('max_contacts', t('Contacts'))}
                        {num('max_storage_mb', t('Media storage (MB)'))}
                        {num('max_ai_tokens_month', t('AI tokens per month'))}
                        {num('max_agents', t('Team members'))}
                        {num('max_campaigns_month', t('Campaigns per month'))}
                        {num('max_flows', t('Chatbot flows'))}
                        {num('max_api_calls_month', t('API calls per month'))}
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Features')}</Label>
                        <div className="grid grid-cols-2 gap-2 rounded-xl border p-3 text-sm">
                            {featureList.map((ft) => (
                                <label key={ft} className="flex items-center gap-2">
                                    <Checkbox
                                        checked={form.data.features.includes(ft)}
                                        onCheckedChange={(v) => form.setData('features', v ? [...form.data.features, ft] : form.data.features.filter((x: string) => x !== ft))}
                                    />
                                    {t(featureLabels[ft] ?? ft)}
                                </label>
                            ))}
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-5 text-sm">
                        <label className="flex items-center gap-2">
                            <Checkbox checked={form.data.is_public} onCheckedChange={(v) => form.setData('is_public', v === true)} />
                            {t('Shown to customers')}
                        </label>
                        <label className="flex items-center gap-2">
                            <Checkbox checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} />
                            {t('Active')}
                        </label>
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminPlans({ plans, fallback, featureList }: { plans: Plan[]; fallback: { max_numbers: number | null; max_messages_month: number | null }; featureList: string[] }) {
    const ask = useAsk();
    const { t, locale } = useTrans();
    const [editing, setEditing] = useState<Plan | null | 'new'>(null);
    const money = (p: Plan) => new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { style: 'currency', currency: p.currency, maximumFractionDigits: 0 }).format(Number(p.price));
    const lim = (v: number | null) => (v === null ? '∞' : v.toLocaleString());

    return (
        <>
            <Head title={t('Plans')} />
            <PageBody>
                <PageHeader icon={Layers} tone="sky"
                    title={t('Plans')}
                    description={t('Workspaces without a plan get :n numbers and :m messages a month (Settings -> WhatsApp).', { n: lim(fallback.max_numbers), m: lim(fallback.max_messages_month) })}
                    actions={
                        <Button variant="gradient" onClick={() => setEditing('new')}>
                            <Plus />
                            {t('New plan')}
                        </Button>
                    }
                />
                {plans.length === 0 ? (
                    <EmptyState illustration="billing" title={t('No plans yet')} description={t('Create plans to set limits per workspace.')} />
                ) : (
                    <Stagger className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {plans.map((p) => (
                            <StaggerItem key={p.id}>
                                <div className={cn('relative flex h-full flex-col gap-4 overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft hover-lift', p.is_default && 'border-gradient')}>
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <p className="text-lg font-semibold">{p.name}</p>
                                            <p className="text-2xl font-semibold tabular text-gradient">
                                                {money(p)}
                                                <span className="ml-1 text-sm font-normal text-muted-foreground">/{t(p.interval)}</span>
                                            </p>
                                        </div>
                                        <div className="flex flex-col items-end gap-1">
                                            {p.is_default && (
                                                <Badge variant="brand" className="gap-1">
                                                    <Star className="size-3" />
                                                    {t('Default')}
                                                </Badge>
                                            )}
                                            {!p.is_active && <Badge variant="muted">{t('Inactive')}</Badge>}
                                            {!p.is_public && <Badge variant="muted">{t('Hidden')}</Badge>}
                                        </div>
                                    </div>
                                    <dl className="grid grid-cols-2 gap-2 text-sm">
                                        {[
                                            [t('Numbers'), lim(p.max_numbers)],
                                            [t('Messages/month'), lim(p.max_messages_month)],
                                            [t('Contacts'), lim(p.max_contacts)],
                                            [t('Media storage (MB)'), lim(p.max_storage_mb)],
                                            [t('Team members'), lim(p.max_agents)],
                                        ].map(([k, v]) => (
                                            <div key={k} className="rounded-xl border bg-surface/50 px-3 py-2">
                                                <dt className="text-xs text-muted-foreground">{k}</dt>
                                                <dd className="font-medium tabular">{v}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                    {p.features.length > 0 && (
                                        <div className="flex flex-wrap gap-1">
                                            {p.features.map((ft) => (
                                                <Badge key={ft} variant={ft === 'ai' ? 'ai' : 'muted'}>
                                                    {t(featureLabels[ft] ?? ft)}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                    <div className="mt-auto flex items-center justify-between border-t pt-3 text-xs text-muted-foreground">
                                        <span>{t(':count workspaces', { count: p.workspaces })}</span>
                                        <div className="flex gap-1">
                                            <Button size="icon" variant="ghost" className="size-8" aria-label={t('Edit plan')} onClick={() => setEditing(p)}>
                                                <Pencil className="size-4" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8 text-destructive-foreground"
                                                aria-label={t('Delete plan')}
                                                onClick={() => ask(t('Delete :name?', { name: p.name }), () => router.delete(`/admin/plans/${p.id}`, { preserveScroll: true }))}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </StaggerItem>
                        ))}
                    </Stagger>
                )}
            </PageBody>
            {editing && <PlanDialog key={editing === 'new' ? 'new' : editing.id} plan={editing === 'new' ? null : editing} open onOpenChange={(o) => !o && setEditing(null)} featureList={featureList} />}
            <span className="sr-only">
                <Layers />
            </span>
        </>
    );
}

AdminPlans.layout = { breadcrumbs: [{ title: 'Plans', href: '/admin/plans' }] };
