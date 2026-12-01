import { Head, Link, router, useForm } from '@inertiajs/react';
import { Filter, List, Plus, Trash2, UsersRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { IconTile } from '@/components/ui/icon-tile';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';

type Segment = { id: number; name: string; type: 'static' | 'dynamic'; filters: Record<string, unknown>; count: number; updated_at: string };

function NewListDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
    const { t } = useTrans();
    const form = useForm({ name: '', type: 'static' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/contacts/segments', { preserveScroll: true, onSuccess: () => { form.reset(); onOpenChange(false); } });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('New list')}</DialogTitle>
                    <DialogDescription>{t('A list is a fixed group of contacts. Add people to it from the contacts table with bulk actions.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="list-name">{t('Name')}</Label>
                        <Input id="list-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required autoFocus />
                        <InputError message={form.errors.name} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Create list')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Segments({ segments, canManage }: { segments: Segment[]; canManage: boolean }) {
    const { t } = useTrans();
    const [creating, setCreating] = useState(false);
    const describe = (f: Record<string, unknown>) => {
        const parts = Object.entries(f).map(([k, v]) => `${k}: ${Array.isArray(v) ? v.join(', ') : String(v)}`);

        return parts.length ? parts.join(' · ') : t('All contacts');
    };

    return (
        <>
            <Head title={t('Segments')} />
            <PageBody>
                <PageHeader
                    icon={UsersRound}
                    tone="sky"
                    title={t('Segments')}
                    description={t('Audiences for campaigns: fixed lists, or dynamic segments that update themselves from filters.')}
                    actions={
                        canManage && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href="/contacts?filters=1">
                                        <Filter />
                                        {t('New dynamic segment')}
                                    </Link>
                                </Button>
                                <Button variant="gradient" onClick={() => setCreating(true)}>
                                    <Plus />
                                    {t('New list')}
                                </Button>
                            </>
                        )
                    }
                />
                <ContactsNav canManage={canManage} />
                {segments.length === 0 ? (
                    <EmptyState
                        icon={UsersRound}
                        title={t('No segments yet')}
                        description={t('Filter your contacts and choose "Save as segment", or create a list and add contacts to it.')}
                        action={canManage ? <Button variant="gradient" onClick={() => setCreating(true)}>{t('New list')}</Button> : undefined}
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {segments.map((s) => (
                            <li key={s.id} className="group relative flex flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift">
                                <div className="flex items-start gap-3">
                                    <IconTile icon={s.type === 'dynamic' ? Filter : List} tone={s.type === 'dynamic' ? 'violet' : 'sky'} />
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/contacts?segment=${s.id}`} className="font-semibold after:absolute after:inset-0">
                                            {s.name}
                                        </Link>
                                        <p className="mt-0.5">
                                            <Badge variant={s.type === 'dynamic' ? 'ai' : 'outline'}>{s.type === 'dynamic' ? t('Dynamic') : t('List')}</Badge>
                                        </p>
                                    </div>
                                    {canManage && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="relative z-10 size-8"
                                            aria-label={t('Delete :name', { name: s.name })}
                                            onClick={() => confirm(t('Delete the segment ":name"? Contacts are not deleted.', { name: s.name })) && router.delete(`/contacts/segments/${s.id}`, { preserveScroll: true })}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    )}
                                </div>
                                <p className="text-3xl font-semibold tabular">{s.count.toLocaleString()}</p>
                                <p className="line-clamp-2 text-xs text-muted-foreground">{s.type === 'dynamic' ? describe(s.filters) : t('Fixed list of contacts')}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
            <NewListDialog open={creating} onOpenChange={setCreating} />
        </>
    );
}

Segments.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Segments', href: '/contacts/segments' }] };
