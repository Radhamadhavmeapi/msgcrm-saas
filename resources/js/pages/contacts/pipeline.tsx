import { Head, Link, router } from '@inertiajs/react';
import { KanbanSquare, Plus } from 'lucide-react';
import { useState } from 'react';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { neighboursIn, useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { initials, TagPill } from '@/components/contacts/tag-pill';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Kanban } from '@/components/ui/kanban';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { ContactLookups, ContactRow } from '@/types/contacts';

type Column = { id: string; title: string; tone: string; total: number; items: ContactRow[] };

type Props = ContactLookups & { columns: Column[] };

function ContactsPipeline(props: Props) {
    const { t, locale } = useTrans();
    const drawer = useContactDrawer();
    const [columns, setColumns] = useState(props.columns);
    const [adding, setAdding] = useState(false);
    const [seen, setSeen] = useState(props.columns);

    if (seen !== props.columns) {
        setSeen(props.columns);
        setColumns(props.columns);
    }

    const move = (id: number, to: string) => {
        // Optimistic: move the card now, persist in the background.
        setColumns((cols) => {
            const card = cols.flatMap((c) => c.items).find((c) => c.id === id);

            if (!card) {
                return cols;
            }

            return cols.map((c) =>
                c.id === to
                    ? { ...c, total: c.total + 1, items: [card, ...c.items.filter((x) => x.id !== id)] }
                    : c.items.some((x) => x.id === id)
                      ? { ...c, total: c.total - 1, items: c.items.filter((x) => x.id !== id) }
                      : c,
            );
        });
        router.post(`/contacts/${id}/stage`, { stage: to }, { preserveScroll: true, preserveState: true });
    };

    return (
        <>
            <Head title={t('Contact stages')} />
            <PageBody className="max-w-none">
                <PageHeader
                    icon={KanbanSquare}
                    tone="sky"
                    title={t('Contact stages')}
                    description={t('Where each person is in their journey (Lead → Prospect → Customer).')}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/contacts/settings/stages">{t('Edit stages')}</Link>
                            </Button>
                            <Button variant="gradient" onClick={() => setAdding(true)}>
                                <Plus />
                                {t('Add contact')}
                            </Button>
                        </>
                    }
                />
                <ContactsNav canManage={props.canManage} />
                <p className="-mt-2 text-xs text-muted-foreground">{t('Click a card to open the contact on the side. Drag cards between stages; with the keyboard, focus a card and press the column number.')}</p>
                <Kanban
                    label={t('Contact stages')}
                    columns={columns.map((c) => ({ id: c.id, title: `${c.title} · ${c.total}`, tone: c.tone, items: c.items }))}
                    onMove={move}
                    renderCard={(c) => (
                        <a {...drawer.link(c.id)} className="grid gap-2" draggable={false} data-test="stage-card" data-contact={c.id}>
                            <span className="flex items-center gap-2">
                                <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--tile-sky)_18%,transparent)] text-[11px] font-semibold">{initials(c.name, c.phone)}</span>
                                <span className="grid min-w-0">
                                    <span className="truncate text-sm font-medium">{c.name || t('Unnamed')}</span>
                                    <span className="truncate text-xs text-muted-foreground tabular">{formatPhone(c.phone)}</span>
                                </span>
                            </span>
                            {c.tags.length > 0 && (
                                <span className="flex flex-wrap gap-1">
                                    {c.tags.slice(0, 3).map((tag) => (
                                        <TagPill key={tag.id} tag={tag} />
                                    ))}
                                </span>
                            )}
                            <span className="flex justify-between text-[11px] text-muted-foreground">
                                <span>{c.owner?.name ?? t('Unassigned')}</span>
                                <span>{relativeTime(c.last_message_at, locale) ?? ''}</span>
                            </span>
                        </a>
                    )}
                />
                {columns.some((c) => c.total > c.items.length) && <p className="text-xs text-muted-foreground">{t('Each column shows its 50 most recently updated contacts. Use the list view to see everyone.')}</p>}
            </PageBody>
            <ContactFormDialog open={adding} onOpenChange={setAdding} lookups={props} />
        </>
    );
}

ContactsPipeline.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: 'Contact stages', href: '/contacts/pipeline' }] };

export default withContactDrawer(ContactsPipeline, (props, target) => neighboursIn(props.columns.map((c) => c.items.map((x) => ({ kind: 'contact' as const, id: x.id }))), target));
