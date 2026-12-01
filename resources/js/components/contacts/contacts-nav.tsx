import { Link, usePage } from '@inertiajs/react';
import { Copy, KanbanSquare, List, Settings2, Upload, UsersRound } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Sub-navigation shared by every Contacts page. */
export function ContactsNav({ canManage }: { canManage: boolean }) {
    const { t } = useTrans();
    const path = usePage().url.split('?')[0];
    const items = [
        { href: '/contacts', label: t('All contacts'), icon: List, exact: true },
        { href: '/contacts/pipeline', label: t('Pipeline'), icon: KanbanSquare },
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
                        className={cn(
                            'inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm transition-colors',
                            active ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        <i.icon className="size-4" />
                        {i.label}
                    </Link>
                );
            })}
        </nav>
    );
}
