import { router, usePage } from '@inertiajs/react';
import {
    Building2,
    Check,
    CreditCard,
    FileText,
    LifeBuoy,
    FolderPlus,
    Languages,
    LogOut,
    Megaphone,
    Moon,
    QrCode,
    Search,
    ShieldCheck,
    Store,
    Sun,
    Upload,
    UserCog,
    UserPlus,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { PANEL_META, usePanels } from '@/components/panel-switcher';
import { Button } from '@/components/ui/button';
import {
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
    CommandShortcut,
} from '@/components/ui/command';
import { useAppearance } from '@/hooks/use-appearance';
import { useTrans } from '@/hooks/use-trans';
import { visibleAdminGroups } from '@/lib/admin-navigation';
import { mainNavItems } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';

const SEARCH_ICONS: Record<string, typeof Search> = { user: UserCog, workspace: Building2, number: QrCode, payment: CreditCard, invoice: FileText, reseller: Store, ticket: LifeBuoy };
const SEARCH_LABELS: Record<string, string> = { user: 'User', workspace: 'Workspace', number: 'Number', payment: 'Payment', invoice: 'Invoice', reseller: 'Reseller', ticket: 'Ticket' };

export function CommandMenu() {
    const [open, setOpen] = useState(false);
    const { workspaces, workspace, locales, locale, access } = usePage().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const { t } = useTrans();
    const { panels, current } = usePanels();
    const inAdmin = current === 'admin' && !!access?.admin;
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<{ type: string; id: number; title: string; subtitle: string | null; href: string; download?: boolean }[]>([]);

    // Admin: live search across users, workspaces, numbers, payments, invoices, resellers, tickets.
    useEffect(() => {
        if (!inAdmin || query.trim().length < 2) {
            setFound([]);

            return;
        }
        const ctl = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/admin/search?q=${encodeURIComponent(query.trim())}`, { headers: { Accept: 'application/json' }, signal: ctl.signal })
                .then(async (r) => (r.ok ? setFound(((await r.json()) as { results: typeof found }).results) : setFound([])))
                .catch(() => undefined);
        }, 180);

        return () => {
            clearTimeout(timer);
            ctl.abort();
        };
    }, [query, inAdmin]);

    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key.toLowerCase() === 'k' && (e.metaKey || e.ctrlKey)) {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, []);

    const run = (fn: () => void) => {
        setOpen(false);
        fn();
    };

    const isMac =
        typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.userAgent);

    return (
        <>
            <Button
                variant="outline"
                onClick={() => setOpen(true)}
                className="h-9 w-9 justify-start gap-2 rounded-full px-0 text-muted-foreground sm:w-56 sm:px-3 md:w-72"
                aria-label={t('Search')}
                data-test="command-menu-trigger"
            >
                <Search className="mx-auto size-4 sm:mx-0" />
                <span className="hidden flex-1 text-left text-sm font-normal sm:inline">
                    {t('Search...')}
                </span>
                <kbd className="pointer-events-none hidden h-5 items-center gap-0.5 rounded border bg-muted px-1.5 font-mono text-[10px] font-medium sm:inline-flex">
                    {isMac ? '⌘' : 'Ctrl'} K
                </kbd>
            </Button>

            <CommandDialog
                open={open}
                onOpenChange={setOpen}
                title={t('Search')}
                description={t('Search pages and actions')}
            >
                <CommandInput placeholder={inAdmin ? t('Search users, workspaces, numbers, payments, invoices…') : t('Type a command or search...')} value={query} onValueChange={setQuery} />
                <CommandList>
                    <CommandEmpty>{t('No results found.')}</CommandEmpty>
                    {inAdmin && found.length > 0 && (
                        <CommandGroup heading={t('Results')} data-test="admin-search-results">
                            {found.map((r) => {
                                const Icon = SEARCH_ICONS[r.type] ?? Search;

                                return (
                                    <CommandItem key={`${r.type}-${r.id}`} value={`${query} ${r.type} ${r.title} ${r.subtitle ?? ''} ${r.id}`} onSelect={() => run(() => (r.download ? window.location.assign(r.href) : router.visit(r.href)))}>
                                        <Icon />
                                        <span className="min-w-0 flex-1 truncate">{r.title}{r.subtitle && <span className="ml-2 text-xs text-muted-foreground">{r.subtitle}</span>}</span>
                                        <CommandShortcut>{t(SEARCH_LABELS[r.type] ?? r.type)}</CommandShortcut>
                                    </CommandItem>
                                );
                            })}
                        </CommandGroup>
                    )}
                    {inAdmin && (
                        <CommandGroup heading={t('Admin')}>
                            {visibleAdminGroups(access as unknown as { superAdmin: boolean; adminModules: Record<string, string> }).flatMap((g) => g.items).map((item) => (
                                <CommandItem key={item.href as string} value={`admin ${item.title} ${t(item.title)}`} onSelect={() => run(() => router.visit(item.href as string))}>
                                    {item.icon && <item.icon />}
                                    {t(item.title)}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    )}
                    {workspace && (
                        <CommandGroup heading={t('Actions')}>
                            {[
                                { label: 'Connect number', href: '/numbers?connect=1', icon: QrCode, keywords: 'whatsapp qr pairing' },
                                { label: 'New campaign', href: '/campaigns', icon: Megaphone, keywords: 'broadcast send' },
                                { label: 'Import contacts', href: '/contacts', icon: Upload, keywords: 'csv excel upload' },
                                ...(workspace.can.manage_members
                                    ? [{ label: 'Invite member', href: '/settings/members?invite=1', icon: UserPlus, keywords: 'team agent' }]
                                    : []),
                                { label: 'Create workspace', href: '/workspaces/create', icon: FolderPlus, keywords: 'new' },
                            ].map((a) => (
                                <CommandItem key={a.label} value={`${a.label} ${t(a.label)} ${a.keywords}`} onSelect={() => run(() => router.visit(a.href))}>
                                    <a.icon />
                                    {t(a.label)}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    )}
                    <CommandGroup heading={t('Go to')}>
                        {mainNavItems.map((item) => (
                            <CommandItem
                                key={item.title}
                                value={`${item.title} ${t(item.title)}`}
                                onSelect={() => run(() => router.visit(toUrl(item.href)))}
                            >
                                {item.icon && <item.icon />}
                                {t(item.title)}
                            </CommandItem>
                        ))}
                        <CommandItem
                            value={`profile ${t('Profile')}`}
                            onSelect={() => run(() => router.visit('/settings/profile'))}
                        >
                            <UserCog />
                            {t('Profile')}
                        </CommandItem>
                        {panels.length === 0 && access?.reseller && (
                            <CommandItem value={`reseller ${t('Reseller panel')}`} onSelect={() => run(() => router.visit('/reseller'))}>
                                <Store />
                                {t('Reseller panel')}
                            </CommandItem>
                        )}
                        {panels.length === 0 && access?.admin && (
                            <CommandItem value={`admin ${t('Admin panel')}`} onSelect={() => run(() => router.visit('/admin'))}>
                                <ShieldCheck />
                                {t('Admin panel')}
                            </CommandItem>
                        )}
                    </CommandGroup>

                    {panels.length > 0 && (
                        <>
                            <CommandSeparator />
                            <CommandGroup heading={t('Switch panel')}>
                                {panels.map((p) => {
                                    const M = PANEL_META[p.key];

                                    return (
                                        <CommandItem key={p.key} value={`panel ${p.key} ${t(p.label)}`} onSelect={() => run(() => router.visit(p.href))} data-test={`cmdk-panel-${p.key}`}>
                                            <M.icon />
                                            {t(p.label)}
                                            {p.key === current && <Check className="ml-auto" />}
                                        </CommandItem>
                                    );
                                })}
                            </CommandGroup>
                        </>
                    )}

                    {(workspaces?.length ?? 0) > 1 && (
                        <>
                            <CommandSeparator />
                            <CommandGroup heading={t('Switch workspace')}>
                                {workspaces
                                    .filter((ws) => ws.id !== workspace?.id)
                                    .map((ws) => (
                                        <CommandItem
                                            key={ws.id}
                                            value={`workspace ${ws.name}`}
                                            onSelect={() =>
                                                run(() =>
                                                    router.post(`/workspaces/${ws.id}/switch`),
                                                )
                                            }
                                        >
                                            <Building2 />
                                            {ws.name}
                                        </CommandItem>
                                    ))}
                            </CommandGroup>
                        </>
                    )}

                    <CommandSeparator />
                    <CommandGroup heading={t('Preferences')}>
                        <CommandItem
                            value={`theme dark light ${t('Toggle dark mode')}`}
                            onSelect={() =>
                                run(() =>
                                    updateAppearance(
                                        resolvedAppearance === 'dark' ? 'light' : 'dark',
                                    ),
                                )
                            }
                        >
                            {resolvedAppearance === 'dark' ? <Sun /> : <Moon />}
                            {t('Toggle dark mode')}
                        </CommandItem>
                        {Object.entries(locales ?? {})
                            .filter(([code]) => code !== locale)
                            .map(([code, label]) => (
                                <CommandItem
                                    key={code}
                                    value={`language ${label} ${code}`}
                                    onSelect={() =>
                                        run(() =>
                                            router.post('/locale', { locale: code }, { preserveScroll: true }),
                                        )
                                    }
                                >
                                    <Languages />
                                    {t('Switch language to :language', { language: label })}
                                </CommandItem>
                            ))}
                        <CommandItem
                            value={`logout sign out ${t('Log out')}`}
                            onSelect={() => run(() => router.post('/logout'))}
                        >
                            <LogOut />
                            {t('Log out')}
                        </CommandItem>
                    </CommandGroup>
                </CommandList>
                <div className="flex items-center justify-end gap-1 border-t px-3 py-2 text-xs text-muted-foreground">
                    <CommandShortcut>↵</CommandShortcut> {t('to select')}
                </div>
            </CommandDialog>
        </>
    );
}
