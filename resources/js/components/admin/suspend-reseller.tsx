import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Suspend a reseller and choose what happens to their customers. */
export function SuspendResellerDialog({ reseller, customers, onClose }: { reseller: { id: number; name: string }; customers: number; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ customers_keep_working: true, reason: '' });
    const options = [
        { keep: true, title: t('Customers keep working'), body: t('Only the reseller loses their panel. Their domain, customers and sending carry on as normal.') },
        { keep: false, title: t('Pause their customers too'), body: t(':n customer workspaces stop sending and the reseller domain shows "unavailable". Everything is restored when you reactivate.', { n: customers }) },
    ];

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-lg" data-test="suspend-reseller">
                <DialogHeader>
                    <DialogTitle>{t('Suspend :name?', { name: reseller.name })}</DialogTitle>
                    <DialogDescription>{t('The reseller cannot open their panel until you reactivate them. This is recorded in the audit log.')}</DialogDescription>
                </DialogHeader>
                <form className="grid gap-4" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/admin/resellers/${reseller.id}/suspend`, { preserveScroll: true, onSuccess: onClose }); }}>
                    <fieldset className="grid gap-2" role="radiogroup" aria-label={t('Their customers')}>
                        {options.map((o) => (
                            <button key={String(o.keep)} type="button" role="radio" aria-checked={form.data.customers_keep_working === o.keep} onClick={() => form.setData('customers_keep_working', o.keep)}
                                className={cn('grid gap-0.5 rounded-xl border p-3 text-left text-sm', form.data.customers_keep_working === o.keep ? 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]' : 'hover:bg-accent')}>
                                <span className="font-medium">{o.title}</span>
                                <span className="text-xs text-muted-foreground">{o.body}</span>
                            </button>
                        ))}
                    </fieldset>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rs-reason">{t('Reason')}</Label>
                        <Textarea id="rs-reason" rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} data-test="suspend-reason" />
                        <InputError message={form.errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="destructive" disabled={form.processing || form.data.reason.trim().length < 3} data-test="suspend-confirm">{t('Suspend reseller')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
