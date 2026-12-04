import { Head, router, useForm } from '@inertiajs/react';
import { Plus, TicketPercent, Trash2 } from 'lucide-react';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { useAsk } from '@/components/admin/confirm-dialog';
import { useTrans } from '@/hooks/use-trans';

type Coupon = { id: number; code: string; type: 'percent' | 'fixed'; value: string; plan_ids: number[] | null; max_uses: number | null; used: number; valid_until: string | null; is_active: boolean; once_per_workspace: boolean; new_customers_only: boolean };

function CouponDialog({ row, plans, onClose }: { row: Coupon | null; plans: { id: number; name: string }[]; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ code: row?.code ?? '', type: row?.type ?? 'percent', value: row?.value ?? '10', plan_ids: row?.plan_ids ?? ([] as number[]), max_uses: row?.max_uses ? String(row.max_uses) : '', valid_until: row?.valid_until?.slice(0, 10) ?? '', is_active: row?.is_active ?? true, once_per_workspace: row?.once_per_workspace ?? false, new_customers_only: row?.new_customers_only ?? false });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{row ? t('Edit coupon') : t('New coupon')}</DialogTitle>
                    <DialogDescription>{t('Discounts apply before GST. Wallet top-ups never take coupons.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, max_uses: d.max_uses || null, valid_until: d.valid_until || null }) as typeof d);
                        const o = { preserveScroll: true, onSuccess: onClose };
                        row ? form.put(`/admin/coupons/${row.id}`, o) : form.post('/admin/coupons', o);
                    }}
                >
                    <div className="grid grid-cols-[1fr_8rem_6rem] gap-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="c-code">{t('Code')}</Label>
                            <Input id="c-code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} required />
                        </div>
                        <div className="grid gap-1.5">
                            <Label>{t('Type')}</Label>
                            <Select value={form.data.type} onValueChange={(v) => form.setData('type', v as 'percent' | 'fixed')}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="percent">{t('Percent')}</SelectItem>
                                    <SelectItem value="fixed">{t('Fixed ₹')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="c-val">{t('Value')}</Label>
                            <Input id="c-val" type="number" min={0.01} step="0.01" value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} />
                        </div>
                    </div>
                    <InputError message={form.errors.code ?? form.errors.value} />
                    <div className="grid grid-cols-2 gap-2">
                        <Input type="number" min={1} value={form.data.max_uses} onChange={(e) => form.setData('max_uses', e.target.value)} placeholder={t('Max uses (empty = unlimited)')} aria-label={t('Max uses')} />
                        <Input type="date" value={form.data.valid_until} onChange={(e) => form.setData('valid_until', e.target.value)} aria-label={t('Valid until')} />
                    </div>
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1 text-sm">{t('Only for these plans (none = all plans)')}</legend>
                        {plans.map((pl) => (
                            <label key={pl.id} className="flex items-center gap-2 text-sm">
                                <Checkbox checked={form.data.plan_ids.includes(pl.id)} onCheckedChange={(v) => form.setData('plan_ids', v ? [...form.data.plan_ids, pl.id] : form.data.plan_ids.filter((x) => x !== pl.id))} />
                                {pl.name}
                            </label>
                        ))}
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.once_per_workspace} onCheckedChange={(v) => form.setData('once_per_workspace', v === true)} data-test="coupon-once" />
                        {t('One use per workspace')}
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.new_customers_only} onCheckedChange={(v) => form.setData('new_customers_only', v === true)} data-test="coupon-new-only" />
                        {t('New customers only (never paid before)')}
                    </label>
                    <label className="flex items-center justify-between text-sm">
                        {t('Active')}
                        <Switch checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v)} />
                    </label>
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

export default function Coupons({ coupons, plans }: { coupons: Coupon[]; plans: { id: number; name: string }[] }) {
    const ask = useAsk();
    const { t } = useTrans();
    const [open, setOpen] = useState<Coupon | null | false>(false);

    return (
        <>
            <Head title={t('Coupons')} />
            <PageBody>
                <PageHeader
                    icon={TicketPercent}
                    tone="violet"
                    title={t('Coupons')}
                    description={t('Discount codes customers enter at checkout.')}
                    actions={
                        <Button variant="gradient" onClick={() => setOpen(null)}>
                            <Plus />
                            {t('New coupon')}
                        </Button>
                    }
                />
                {coupons.length === 0 ? (
                    <EmptyState icon={TicketPercent} title={t('No coupons yet')} description={t('Create a code like DIWALI20 for a festive offer.')} />
                ) : (
                    <div className="grid gap-2">
                        {coupons.map((c) => (
                            <div key={c.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                <code className="rounded-lg bg-muted px-2 py-1 font-semibold">{c.code}</code>
                                <span className="text-sm">{c.type === 'percent' ? `${Number(c.value)}%` : `₹${Number(c.value)}`}</span>
                                <span className="min-w-0 flex-1 text-xs text-muted-foreground">
                                    {t('used :n:max', { n: c.used, max: c.max_uses ? ` / ${c.max_uses}` : '' })}
                                    {c.valid_until && ` · ${t('until :d', { d: new Date(c.valid_until).toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', dateStyle: 'medium', timeStyle: 'short' }) })}`}
                                    {c.plan_ids?.length ? ` · ${plans.filter((p) => c.plan_ids?.includes(p.id)).map((p) => p.name).join(', ')}` : ''}
                                    {c.once_per_workspace && ` · ${t('once per workspace')}`}
                                    {c.new_customers_only && ` · ${t('new customers only')}`}
                                </span>
                                {!c.is_active && <Badge variant="muted">{t('Off')}</Badge>}
                                <Button size="sm" variant="outline" onClick={() => setOpen(c)}>
                                    {t('Edit')}
                                </Button>
                                <Button size="icon" variant="ghost" className="size-8" onClick={() => ask(t('Delete coupon :code?', { code: c.code }), () => router.delete(`/admin/coupons/${c.id}`, { preserveScroll: true }))} aria-label={t('Delete')}>
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </PageBody>
            {open !== false && <CouponDialog row={open} plans={plans} onClose={() => setOpen(false)} />}
        </>
    );
}

Coupons.layout = { breadcrumbs: [{ title: 'Coupons', href: '/admin/coupons' }] };
