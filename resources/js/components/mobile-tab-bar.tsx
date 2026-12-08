import { Link, usePage } from '@inertiajs/react';
import { Megaphone, Menu, MessageCircle, Smartphone, Users } from 'lucide-react';
import { useSidebar } from '@/components/ui/sidebar';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Phone-only bottom tab bar (< md): Chats, Contacts, Campaigns, Numbers, More (opens the full menu).
 * Tabs the member's role cannot open are left out. Hidden while a chat is open full-screen.
 */
export function MobileTabBar() {
    const { t } = useTrans();
    const { url, props } = usePage<{ access?: { modules: Record<string, string | null> | null }; workspace?: unknown }>();
    const { setOpenMobile } = useSidebar();
    const modules = props.access?.modules;
    if (!props.workspace) return null;
    const path = url.split('?')[0];
    const chatOpen = path.startsWith('/live-chat') && /[?&]c=\d+/.test(url);
    if (chatOpen) return null;

    const tabs = [
        { href: '/live-chat', label: t('Chats'), icon: MessageCircle, module: 'inbox' },
        { href: '/contacts', label: t('Contacts'), icon: Users, module: 'contacts' },
        { href: '/campaigns', label: t('Campaigns'), icon: Megaphone, module: 'campaigns' },
        { href: '/numbers', label: t('Numbers'), icon: Smartphone, module: 'numbers' },
    ].filter((tab) => !modules || modules[tab.module]);

    return (
        <nav
            className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
            aria-label={t('Main')}
            data-test="mobile-tab-bar"
        >
            <ul className="flex">
                {tabs.map((tab) => {
                    const active = path === tab.href || path.startsWith(tab.href + '/');
                    return (
                        <li key={tab.href} className="flex-1">
                            <Link
                                href={tab.href}
                                className={cn('flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium', active ? 'text-brand' : 'text-muted-foreground')}
                                aria-current={active ? 'page' : undefined}
                            >
                                <tab.icon className="size-5" />
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
                <li className="flex-1">
                    <button type="button" onClick={() => setOpenMobile(true)} className="flex min-h-14 w-full flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-muted-foreground" data-test="mobile-more">
                        <Menu className="size-5" />
                        {t('More')}
                    </button>
                </li>
            </ul>
        </nav>
    );
}
