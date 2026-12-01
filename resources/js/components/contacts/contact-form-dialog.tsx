import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import { TagPill } from '@/components/contacts/tag-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { ContactLookups, ContactRow, FieldDef } from '@/types/contacts';

type Editable = Partial<ContactRow> & { custom_fields?: Record<string, unknown> };

export function FieldInput({ field, value, onChange, id }: { field: FieldDef; value: unknown; onChange: (v: unknown) => void; id: string }) {
    const { t } = useTrans();

    if (field.type === 'checkbox') {
        return (
            <label className="flex h-9 items-center gap-2 text-sm">
                <Checkbox id={id} checked={value === true} onCheckedChange={(v) => onChange(v === true)} />
                {t('Yes')}
            </label>
        );
    }

    if (field.type === 'dropdown') {
        return (
            <Select value={(value as string) || 'none'} onValueChange={(v) => onChange(v === 'none' ? null : v)}>
                <SelectTrigger id={id}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="none">—</SelectItem>
                    {(field.options ?? []).map((o) => (
                        <SelectItem key={o} value={o}>
                            {o}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    return <Input id={id} type={field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text'} value={(value as string | number | undefined) ?? ''} onChange={(e) => onChange(e.target.value)} />;
}

/** Add or edit a contact (all standard fields, tags and custom fields). */
export function ContactFormDialog({ open, onOpenChange, contact, lookups }: { open: boolean; onOpenChange: (o: boolean) => void; contact?: Editable | null; lookups: ContactLookups }) {
    const { t } = useTrans();
    const blank = () => ({
        phone: contact?.phone ? '+' + contact.phone : '',
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        company: contact?.company ?? '',
        lifecycle_stage_id: contact?.stage?.id ? String(contact.stage.id) : '',
        owner_id: contact?.owner?.id ? String(contact.owner.id) : '',
        tags: (contact?.tags ?? []).map((x) => x.id),
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        fields: (contact?.custom_fields ?? {}) as Record<string, any>,
    });
    const form = useForm(blank());

    useEffect(() => {
        if (open) {
            form.setData(blank());
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, contact?.id]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lifecycle_stage_id: d.lifecycle_stage_id || null, owner_id: d.owner_id || null, email: d.email || null }));
        const opts = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        contact?.id ? form.patch(`/contacts/${contact.id}`, opts) : form.post('/contacts', opts);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{contact?.id ? t('Edit contact') : t('Add contact')}</DialogTitle>
                    <DialogDescription>{t('Numbers are saved in international format. 10-digit numbers get +91.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="c-phone">{t('WhatsApp number')}</Label>
                            <Input id="c-phone" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="+91 98765 43210" required inputMode="tel" />
                            <InputError message={form.errors.phone} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="c-name">{t('Name')}</Label>
                            <Input id="c-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="c-email">{t('Email')}</Label>
                            <Input id="c-email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="c-company">{t('Company')}</Label>
                            <Input id="c-company" value={form.data.company} onChange={(e) => form.setData('company', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Stage')}</Label>
                            <Select value={form.data.lifecycle_stage_id || 'none'} onValueChange={(v) => form.setData('lifecycle_stage_id', v === 'none' ? '' : v)}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('No stage')}</SelectItem>
                                    {lookups.stages.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Owner')}</Label>
                            <Select value={form.data.owner_id || 'none'} onValueChange={(v) => form.setData('owner_id', v === 'none' ? '' : v)}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('Unassigned')}</SelectItem>
                                    {lookups.members.map((m) => (
                                        <SelectItem key={m.id} value={String(m.id)}>
                                            {m.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.owner_id} />
                        </div>
                    </div>
                    {lookups.tags.length > 0 && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">{t('Tags')}</legend>
                            <div className="flex flex-wrap gap-1.5">
                                {lookups.tags.map((tag) => {
                                    const on = form.data.tags.includes(tag.id);

                                    return (
                                        <button
                                            key={tag.id}
                                            type="button"
                                            aria-pressed={on}
                                            onClick={() => form.setData('tags', on ? form.data.tags.filter((x) => x !== tag.id) : [...form.data.tags, tag.id])}
                                            className={cn('rounded-full transition-opacity', !on && 'opacity-45 hover:opacity-80')}
                                        >
                                            <TagPill tag={tag} className="h-6 px-2.5 text-xs" />
                                        </button>
                                    );
                                })}
                            </div>
                        </fieldset>
                    )}
                    {lookups.fields.length > 0 && (
                        <div className="grid gap-4 border-t pt-4 sm:grid-cols-2">
                            {lookups.fields.map((f) => (
                                <div key={f.key} className="grid gap-2">
                                    <Label htmlFor={`cf-${f.key}`}>{f.label}</Label>
                                    <FieldInput id={`cf-${f.key}`} field={f} value={form.data.fields[f.key]} onChange={(v) => form.setData('fields', { ...form.data.fields, [f.key]: v })} />
                                </div>
                            ))}
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {contact?.id ? t('Save') : t('Add contact')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
