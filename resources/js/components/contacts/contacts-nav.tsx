import { Link, usePage } from '@inertiajs/react';
import { Building2, Copy, KanbanSquare, List, Settings2, Upload, UsersRound } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';

/** Sub-navigation shared by every Contacts page. */
export function ContactsNav({ canManage }: { canManage: boolean }) {
    const { t } = useTrans();
    const path = usePage().url.split('?')[0];
    const items = [
        { href: '/contacts', label: t('All contacts'), icon: List, exact: true },
        { href: '/contacts/pipeline', label: t('Contact stages'), icon: KanbanSquare },
        { href: '/companies', label: t('Companies'), icon: Building2 },
        { href: '/contacts/segments', label: t('Segments'), icon: UsersRound },
        ...(canManage
            ? [
                  { href: '/contacts/import', label: t('Import'), icon: Upload },
                  { href: '/contacts/duplicates', label: t('Duplicates'), icon: Copy },
              ]
            : []),
        { href: '/contacts/settings', label: t('Fields & tags'), icon: Settings2 },
    ];

    return (
        <nav aria-label={t('Contacts')} className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1">
            {items.map((i) => {
                const active = i.exact ? path === i.href : path.startsWith(i.href);

                return (
                    <Link
                        key={i.href}
                        href={i.href}
                        aria-current={active ? 'page' : undefined}
                        className="nav-item nav-tab inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm text-muted-foreground"
                    >
                        <i.icon className="size-4" />
                        {i.label}
                    </Link>
                );
            })}
        </nav>
    );
}
