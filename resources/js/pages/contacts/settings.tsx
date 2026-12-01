import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil, Plus, Settings2, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { FieldDef } from '@/types/contacts';

type Props = {
    tab: 'fields' | 'tags' | 'stages';
    fields: FieldDef[];
    tags: { id: number; name: string; color: string; contacts_count: number }[];
    stages: { id: number; name: string; color: string; contacts: number }[];
    types: string[];
    canManage: boolean;
};

const PALETTE = ['#10b981', '#0ea5e9', '#6366f1', '#8b5cf6', '#ec4899', '#f43f5e', '#f59e0b', '#84cc16', '#14b8a6', '#64748b'];

function ColorPicker({ value, onChange, label }: { value: string; onChange: (c: string) => void; label: string }) {
    return (
        <div role="radiogroup" aria-label={label} className="flex flex-wrap gap-1.5">
            {PALETTE.map((c) => (
                <button key={c} type="button" role="radio" aria-checked={value === c} aria-label={c} onClick={() => onChange(c)} className={cn('size-6 rounded-full ring-offset-2 ring-offset-background', value === c && 'ring-2 ring-foreground/60')} style={{ background: c }} />
            ))}
        </div>
    );
}

function FieldsTab({ fields, types, canManage }: Pick<Props, 'fields' | 'types' | 'canManage'>) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<FieldDef | null>(null);
    const form = useForm({ label: '', type: 'text', options: '' });
    const typeLabel: Record<string, string> = { text: t('Text'), number: t('Number'), date: t('Date'), dropdown: t('Dropdown'), checkbox: t('Checkbox') };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, options: d.type === 'dropdown' ? d.options.split('\n').map((x) => x.trim()).filter(Boolean) : null }) as unknown as typeof d);
        const done = { preserveScroll: true, onSuccess: () => { form.reset(); setEditing(null); } };
        editing ? form.patch(`/contacts/fields/${editing.id}`, done) : form.post('/contacts/fields', done);
    };

    return (
        <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
            <div className="grid content-start gap-2">
                {fields.length === 0 ? (
                    <EmptyState icon={Settings2} title={t('No custom fields yet')} description={t('Add fields such as City, Birthday or Customer type. They appear on every contact and can be imported and filtered.')} />
                ) : (
                    fields.map((f) => (
                        <div key={f.id} className="flex items-center gap-3 rounded-xl border bg-card/80 px-4 py-3">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">{f.label}</p>
                                <p className="truncate text-xs text-muted-foreground">
                                    <code>{f.key}</code>
                                    {f.options && ` · ${f.options.join(', ')}`}
                                </p>
                            </div>
                            <Badge variant="outline">{typeLabel[f.type]}</Badge>
                            {canManage && (
                                <>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Edit :name', { name: f.label })} onClick={() => { setEditing(f); form.setData({ label: f.label, type: f.type, options: (f.options ?? []).join('\n') }); }}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Delete :name', { name: f.label })} onClick={() => confirm(t('Delete the field ":name"?', { name: f.label })) && router.delete(`/contacts/fields/${f.id}`, { preserveScroll: true })}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </>
                            )}
                        </div>
                    ))
                )}
            </div>
            {canManage && (
                <form onSubmit={submit} className="grid h-fit gap-4 rounded-2xl border bg-card/80 p-5 shadow-soft">
                    <h2 className="font-medium">{editing ? t('Edit field') : t('Add field')}</h2>
                    <div className="grid gap-2">
                        <Label htmlFor="f-label">{t('Label')}</Label>
                        <Input id="f-label" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} required />
                        <InputError message={form.errors.label} />
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Type')}</Label>
                        <Select value={form.data.type} onValueChange={(v) => form.setData('type', v)} disabled={!!editing}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {types.map((ty) => (
                                    <SelectItem key={ty} value={ty}>
                                        {typeLabel[ty]}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    {form.data.type === 'dropdown' && (
                        <div className="grid gap-2">
                            <Label htmlFor="f-options">{t('Options (one per line)')}</Label>
                            <textarea id="f-options" rows={4} value={form.data.options} onChange={(e) => form.setData('options', e.target.value)} className="rounded-md border bg-transparent px-3 py-2 text-sm" />
                            <InputError message={form.errors.options} />
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        {editing && (
                            <Button type="button" variant="ghost" onClick={() => { setEditing(null); form.reset(); }}>
                                {t('Cancel')}
                            </Button>
                        )}
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {editing ? t('Save') : t('Add field')}
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

function TagsTab({ tags, canManage }: Pick<Props, 'tags' | 'canManage'>) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<number | null>(null);
    const form = useForm({ name: '', color: PALETTE[2] });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: () => { form.reset(); setEditing(null); } };
        editing ? form.patch(`/contacts/tags/${editing}`, done) : form.post('/contacts/tags', done);
    };

    return (
        <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
            <div className="grid content-start gap-2">
                {tags.length === 0 ? (
                    <EmptyState icon={Settings2} title={t('No tags yet')} description={t('Tags group contacts, e.g. VIP, Wholesale or Diwali 2026.')} />
                ) : (
                    tags.map((tag) => (
                        <div key={tag.id} className="flex items-center gap-3 rounded-xl border bg-card/80 px-4 py-3">
                            <TagPill tag={tag} className="h-6 px-2.5 text-xs" />
                            <Link href={`/contacts?tags[]=${tag.id}`} className="flex-1 text-sm text-muted-foreground hover:text-foreground">
                                {t(':count contacts', { count: tag.contacts_count })}
                            </Link>
                            {canManage && (
                                <>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Edit :name', { name: tag.name })} onClick={() => { setEditing(tag.id); form.setData({ name: tag.name, color: tag.color }); }}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Delete :name', { name: tag.name })} onClick={() => confirm(t('Delete the tag ":name"? It is removed from all contacts.', { name: tag.name })) && router.delete(`/contacts/tags/${tag.id}`, { preserveScroll: true })}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </>
                            )}
                        </div>
                    ))
                )}
            </div>
            {canManage && (
                <form onSubmit={submit} className="grid h-fit gap-4 rounded-2xl border bg-card/80 p-5 shadow-soft">
                    <h2 className="font-medium">{editing ? t('Edit tag') : t('Add tag')}</h2>
                    <div className="grid gap-2">
                        <Label htmlFor="t-name">{t('Name')}</Label>
                        <Input id="t-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required maxLength={50} />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Colour')}</Label>
                        <ColorPicker value={form.data.color} onChange={(c) => form.setData('color', c)} label={t('Colour')} />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                        <TagPill tag={{ name: form.data.name || t('Preview'), color: form.data.color }} className="h-6 px-2.5 text-xs" />
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {editing ? t('Save') : t('Add tag')}
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

function StagesTab({ stages, canManage }: Pick<Props, 'stages' | 'canManage'>) {
    const { t } = useTrans();
    const form = useForm({ stages: stages.map((s) => ({ id: s.id as number | null, name: s.name, color: s.color })) });
    const set = (rows: typeof form.data.stages) => form.setData('stages', rows);
    const move = (i: number, d: number) => {
        const rows = [...form.data.stages];
        [rows[i], rows[i + d]] = [rows[i + d], rows[i]];
        set(rows);
    };

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/contacts/stages', { preserveScroll: true });
            }}
            className="grid max-w-2xl gap-3"
        >
            <p className="text-sm text-muted-foreground">{t('Stages are the columns of your pipeline. Contacts in a removed stage move to "No stage".')}</p>
            {form.data.stages.map((s, i) => (
                <div key={s.id ?? `new-${i}`} className="flex flex-wrap items-center gap-2 rounded-xl border bg-card/80 p-3">
                    <span className="size-3 rounded-full" style={{ background: s.color }} />
                    <Input value={s.name} onChange={(e) => set(form.data.stages.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} className="h-9 w-48 flex-1" aria-label={t('Stage name')} disabled={!canManage} required />
                    {canManage && (
                        <>
                            <ColorPicker value={s.color} onChange={(c) => set(form.data.stages.map((x, j) => (j === i ? { ...x, color: c } : x)))} label={t('Colour')} />
                            <div className="flex">
                                <Button type="button" variant="ghost" size="icon" className="size-8" disabled={i === 0} onClick={() => move(i, -1)} aria-label={t('Move up')}>
                                    <ArrowUp className="size-4" />
                                </Button>
                                <Button type="button" variant="ghost" size="icon" className="size-8" disabled={i === form.data.stages.length - 1} onClick={() => move(i, 1)} aria-label={t('Move down')}>
                                    <ArrowDown className="size-4" />
                                </Button>
                                <Button type="button" variant="ghost" size="icon" className="size-8" disabled={form.data.stages.length === 1} onClick={() => set(form.data.stages.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        </>
                    )}
                </div>
            ))}
            <InputError message={form.errors.stages} />
            {canManage && (
                <div className="flex justify-between gap-2">
                    <Button type="button" variant="outline" disabled={form.data.stages.length >= 12} onClick={() => set([...form.data.stages, { id: null, name: '', color: PALETTE[form.data.stages.length % PALETTE.length] }])}>
                        <Plus />
                        {t('Add stage')}
                    </Button>
                    <Button type="submit" variant="gradient" disabled={form.processing || !form.isDirty}>
                        {t('Save stages')}
                    </Button>
                </div>
            )}
        </form>
    );
}

export default function ContactSettings(props: Props) {
    const { t } = useTrans();
    const tabs = [
        { id: 'fields', label: t('Custom fields') },
        { id: 'tags', label: t('Tags') },
        { id: 'stages', label: t('Lifecycle stages') },
    ];

    return (
        <>
            <Head title={t('Fields & tags')} />
            <PageBody>
                <PageHeader icon={Settings2} tone="sky" title={t('Fields & tags')} description={t('Shape your contact data: custom fields, coloured tags and pipeline stages.')} />
                <ContactsNav canManage={props.canManage} />
                <div role="tablist" aria-label={t('Fields & tags')} className="flex gap-1 border-b">
                    {tabs.map((tab) => (
                        <Link
                            key={tab.id}
                            href={`/contacts/settings/${tab.id}`}
                            role="tab"
                            aria-selected={props.tab === tab.id}
                            preserveScroll
                            className={cn('-mb-px border-b-2 px-3 py-2 text-sm', props.tab === tab.id ? 'border-[var(--primary)] font-medium text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground')}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </div>
                {props.tab === 'fields' && <FieldsTab fields={props.fields} types={props.types} canManage={props.canManage} />}
                {props.tab === 'tags' && <TagsTab tags={props.tags} canManage={props.canManage} />}
                {props.tab === 'stages' && <StagesTab key={props.stages.map((s) => s.id).join()} stages={props.stages} canManage={props.canManage} />}
            </PageBody>
        </>
    );
}

ContactSettings.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Fields & tags', href: '/contacts/settings' }] };
