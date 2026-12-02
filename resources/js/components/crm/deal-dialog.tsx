import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ContactSearch } from '@/components/contacts/contact-search';
import type { Picked } from '@/components/contacts/contact-search';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { DealCard, Member, StageRef, TagRef } from './types';
import { SOURCE_LABELS } from './types';

type Props = {
    open: boolean;
    onClose: () => void;
    stages: StageRef[];
    members: Member[];
    tags: TagRef[];
    sources: string[];
    currency: string;
    deal?: DealCard | null;
    defaultStageId?: number;
    contact?: Picked | null;
};

/** Create or edit a deal. */
export function DealDialog({ open, onClose, stages, members, tags, sources, currency, deal, defaultStageId, contact }: Props) {
    const { t } = useTrans();
    const form = useForm({
        title: deal?.title ?? '',
        stage_id: deal?.stage_id ?? defaultStageId ?? stages.find((s) => s.type === 'open')?.id ?? stages[0]?.id,
        contact: (deal?.contact ? { id: deal.contact.id, name: deal.contact.name, phone: deal.contact.phone } : contact ?? null) as Picked | null,
        value: deal ? String(deal.value) : '',
        expected_close_on: deal?.expected_close_on ?? '',
        owner_id: deal?.owner?.id ? String(deal.owner.id) : '',
        source: deal?.source ?? '',
        tags: deal?.tags.map((x) => x.id) ?? ([] as number[]),
    });
    const d = form.data;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({
            title: x.title, stage_id: x.stage_id, contact_id: x.contact?.id ?? null, value: x.value === '' ? 0 : Number(x.value),
            expected_close_on: x.expected_close_on || null, owner_id: x.owner_id ? Number(x.owner_id) : null, source: x.source || null, tags: x.tags,
        }) as unknown as typeof x);
        const opts = { preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } };
        deal ? form.patch(`/deals/${deal.id}`, opts) : form.post('/deals', opts);
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{deal ? t('Edit deal') : t('New deal')}</DialogTitle>
                    <DialogDescription>{t('A deal is one sale or opportunity. A contact can have several.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="deal-title">{t('Title')}</Label>
                        <Input id="deal-title" value={d.title} onChange={(e) => form.setData('title', e.target.value)} placeholder={t('e.g. 50 Diwali hampers for Acme')} required autoFocus />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Contact')}</Label>
                        {d.contact ? (
                            <div className="flex items-center gap-2">
                                <Badge variant="secondary" className="max-w-full truncate">
                                    {d.contact.name || formatPhone(d.contact.phone)} · {formatPhone(d.contact.phone)}
                                </Badge>
                                <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('contact', null)}>
                                    {t('Change')}
                                </Button>
                            </div>
                        ) : (
                            <ContactSearch picked={[]} onPick={(c) => form.setData((x) => ({ ...x, contact: c, title: x.title || (c.name ? t('Deal with :name', { name: c.name }) : '') }))} />
                        )}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="deal-value">{t('Value (:currency)', { currency })}</Label>
                            <Input id="deal-value" type="number" min="0" step="0.01" inputMode="decimal" value={d.value} onChange={(e) => form.setData('value', e.target.value)} />
                            <InputError message={form.errors.value} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="deal-close">{t('Expected close')}</Label>
                            <Input id="deal-close" type="date" value={d.expected_close_on} onChange={(e) => form.setData('expected_close_on', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Stage')}</Label>
                            <Select value={String(d.stage_id)} onValueChange={(v) => form.setData('stage_id', Number(v))}>
                                <SelectTrigger aria-label={t('Stage')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {stages.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name} · {s.probability}%
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Owner')}</Label>
                            <Select value={d.owner_id || 'me'} onValueChange={(v) => form.setData('owner_id', v === 'me' ? '' : v)}>
                                <SelectTrigger aria-label={t('Owner')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="me">{t('Me')}</SelectItem>
                                    {members.map((m) => (
                                        <SelectItem key={m.id} value={String(m.id)}>
                                            {m.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Source')}</Label>
                            <Select value={d.source || 'none'} onValueChange={(v) => form.setData('source', v === 'none' ? '' : v)}>
                                <SelectTrigger aria-label={t('Source')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('From the contact')}</SelectItem>
                                    {sources.map((s) => (
                                        <SelectItem key={s} value={s}>
                                            {t(SOURCE_LABELS[s] ?? s)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    {tags.length > 0 && (
                        <div className="grid gap-2">
                            <Label>{t('Tags')}</Label>
                            <div className="flex flex-wrap gap-1.5">
                                {tags.map((tg) => {
                                    const on = d.tags.includes(tg.id);

                                    return (
                                        <button key={tg.id} type="button" aria-pressed={on} onClick={() => form.setData('tags', on ? d.tags.filter((x) => x !== tg.id) : [...d.tags, tg.id])} className="rounded-full border px-2.5 py-0.5 text-xs" style={on ? { background: `color-mix(in oklab, ${tg.color} 22%, transparent)`, borderColor: tg.color } : undefined}>
                                            {tg.name}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {deal ? t('Save deal') : t('Create deal')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
