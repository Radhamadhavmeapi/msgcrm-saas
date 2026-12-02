import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, Link2, Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { money } from '@/components/crm/types';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Company = { id: number; name: string; domain: string | null; phone: string | null; email: string | null; gstin: string | null; address: string | null; notes: string | null; contacts: number; open_deals: number; open_value: number };

function Editor({ company, onClose }: { company: Company | null; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ name: company?.name ?? '', domain: company?.domain ?? '', phone: company?.phone ?? '', email: company?.email ?? '', gstin: company?.gstin ?? '', address: company?.address ?? '', notes: company?.notes ?? '' });
    const submit = (e: FormEvent) => (e.preventDefault(), company ? form.put(`/companies/${company.id}`, { preserveScroll: true, onSuccess: onClose }) : form.post('/companies', { preserveScroll: true, onSuccess: onClose }));
    const field = (k: keyof typeof form.data, label: string, type = 'text') => (
        <div className="grid gap-1.5">
            <Label htmlFor={`co-${k}`}>{label}</Label>
            <Input id={`co-${k}`} type={type} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} required={k === 'name'} />
            <InputError message={form.errors[k]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader><DialogTitle>{company ? t('Edit company') : t('New company')}</DialogTitle></DialogHeader>
                <form onSubmit={submit} className="grid gap-3">
                    {field('name', t('Name'))}
                    <div className="grid gap-3 sm:grid-cols-2">
                        {field('phone', t('Phone'), 'tel')}
                        {field('email', t('Email'), 'email')}
                        {field('domain', t('Website'))}
                        {field('gstin', 'GSTIN')}
                    </div>
                    {field('address', t('Address'))}
                    <div className="grid gap-1.5">
                        <Label htmlFor="co-notes">{t('Notes')}</Label>
                        <Textarea id="co-notes" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </div>
                    <DialogFooter><Button type="submit" variant="gradient" disabled={form.processing}>{t('Save')}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Companies({ companies, filters, unlinked }: { companies: Paginated<Company>; filters: { q?: string }; unlinked: number }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<Company | 'new' | null>(null);

    return (
        <>
            <Head title={t('Companies')} />
            <PageBody>
                <PageHeader icon={Building2} tone="indigo" title={t('Companies')} description={t('Group contacts and deals under the businesses they work for.')} actions={<Button variant="gradient" onClick={() => setEditing('new')}><Plus />{t('New company')}</Button>} />
                <ContactsNav canManage />
                <div className="flex flex-wrap items-center gap-2">
                    <SearchInput value={filters.q ?? ''} onSearch={(q: string) => router.get('/companies', q ? { q } : {}, { preserveState: true, replace: true })} placeholder={t('Search companies')} />
                    {unlinked > 0 && (
                        <Button variant="outline" size="sm" onClick={() => router.post('/companies/link', {}, { preserveScroll: true })}>
                            <Link2 className="size-3.5" />
                            {t('Create from contacts\' company field (:n)', { n: unlinked })}
                        </Button>
                    )}
                </div>
                {companies.data.length === 0 ? (
                    <EmptyState icon={Building2} title={t('No companies yet')} description={t('Add one, or create them from the company names your contacts already have.')} />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                        <table className="w-full min-w-[44rem] text-sm">
                            <thead className="text-xs text-muted-foreground">
                                <tr className="border-b">
                                    <th className="px-3 py-2 text-left font-medium">{t('Company')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Phone / email')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{t('Contacts')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{t('Open deals')}</th>
                                    <th className="w-20" />
                                </tr>
                            </thead>
                            <tbody>
                                {companies.data.map((c) => (
                                    <tr key={c.id} className="border-t">
                                        <td className="max-w-64 px-3 py-2">
                                            <p className="truncate font-medium">{c.name}</p>
                                            <p className="truncate text-xs text-muted-foreground">{[c.domain, c.gstin && `GSTIN ${c.gstin}`].filter(Boolean).join(' · ')}</p>
                                        </td>
                                        <td className="max-w-56 truncate px-3 py-2 text-muted-foreground">{[c.phone, c.email].filter(Boolean).join(' · ') || '—'}</td>
                                        <td className="px-3 py-2 text-right tabular"><Link href={`/contacts?company_id=${c.id}`} className="hover:underline">{c.contacts}</Link></td>
                                        <td className="px-3 py-2 text-right tabular">{c.open_deals} · {money(c.open_value, 'INR', true)}</td>
                                        <td className="px-3 py-2 text-right">
                                            <Button size="icon" variant="ghost" className="size-7" onClick={() => setEditing(c)} aria-label={t('Edit :name', { name: c.name })}><Pencil className="size-3.5" /></Button>
                                            <Button size="icon" variant="ghost" className="size-7" onClick={() => confirm(t('Delete ":name"? Its contacts are kept.', { name: c.name })) && router.delete(`/companies/${c.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: c.name })}><Trash2 className="size-3.5" /></Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={companies} />
            </PageBody>
            {editing && <Editor company={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </>
    );
}

Companies.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Companies', href: '/companies' }] };
