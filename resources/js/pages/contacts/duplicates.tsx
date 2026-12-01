import { Head, router } from '@inertiajs/react';
import { Copy, Merge } from 'lucide-react';
import { useState } from 'react';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { ContactRow } from '@/types/contacts';

type Group = { key: string; by: 'email' | 'name'; value: string; contacts: ContactRow[] };

function GroupCard({ group }: { group: Group }) {
    const { t } = useTrans();
    const [primary, setPrimary] = useState(group.contacts[0].id);

    return (
        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <header className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm">
                    <Badge variant="outline">{group.by === 'email' ? t('Same email') : t('Same name')}</Badge> <span className="font-medium">{group.value}</span>
                </p>
                <Button
                    size="sm"
                    variant="gradient"
                    onClick={() => confirm(t('Merge :count contacts into the selected one? This cannot be undone.', { count: group.contacts.length })) && router.post('/contacts/merge', { primary, ids: group.contacts.map((c) => c.id) })}
                >
                    <Merge className="size-3.5" />
                    {t('Merge')}
                </Button>
            </header>
            <div role="radiogroup" aria-label={t('Keep which contact?')} className="grid gap-2 sm:grid-cols-2">
                {group.contacts.map((c) => (
                    <label key={c.id} className={cn('flex cursor-pointer gap-3 rounded-xl border p-3 text-sm', primary === c.id && 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}>
                        <input type="radio" name={group.key} checked={primary === c.id} onChange={() => setPrimary(c.id)} className="mt-1 accent-[var(--primary)]" />
                        <span className="grid min-w-0 gap-0.5">
                            <span className="font-medium">{c.name || t('Unnamed')}</span>
                            <span className="text-muted-foreground tabular">{formatPhone(c.phone)}</span>
                            {c.email && <span className="truncate text-xs text-muted-foreground">{c.email}</span>}
                            <span className="flex flex-wrap gap-1">
                                {c.tags.map((tag) => (
                                    <TagPill key={tag.id} tag={tag} />
                                ))}
                                {c.opted_out && <Badge variant="destructive">{t('Opted out')}</Badge>}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <p className="text-xs text-muted-foreground">{t('The selected contact is kept. Empty details, tags, notes, tasks and messages from the others move to it; an opt-out is always kept.')}</p>
        </section>
    );
}

export default function Duplicates({ groups }: { groups: Group[] }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Duplicates')} />
            <PageBody>
                <PageHeader icon={Copy} tone="sky" title={t('Duplicates')} description={t('Contacts that share an email address or a name. Phone numbers are always unique.')} />
                <ContactsNav canManage />
                {groups.length === 0 ? <EmptyState icon={Copy} title={t('No duplicates found')} description={t('Nice and tidy.')} /> : groups.map((g) => <GroupCard key={g.key} group={g} />)}
            </PageBody>
        </>
    );
}

Duplicates.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Duplicates', href: '/contacts/duplicates' }] };
