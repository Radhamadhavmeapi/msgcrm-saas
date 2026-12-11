import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { CommandMenu } from '@/components/command-menu';
import { LanguageSwitcher } from '@/components/language-switcher';
import { NotificationsMenu } from '@/components/notifications-menu';
import { ThemeToggle } from '@/components/theme-toggle';
import { PanelSwitcher } from '@/components/panel-switcher';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserNav } from '@/components/user-nav';
import { WhatsNewButton } from '@/components/whats-new-button';
import { useTrans } from '@/hooks/use-trans';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';
import type { Crumbs } from '@/types/navigation';

export type PanelBadge = { label: string; tone: 'admin' | 'reseller' | 'brand' };

export function AppSidebarHeader({ breadcrumbs = [], badge }: { breadcrumbs?: Crumbs; badge?: PanelBadge }) {
    const { t } = useTrans();
    const { workspace } = usePage().props;
    const translated = breadcrumbs.map((b) => ({ ...b, title: b.raw ? b.title : t(b.title) }));

    return (
        <header className="sticky top-[env(safe-area-inset-top)] z-20 flex h-14 shrink-0 items-center gap-2 border-b bg-background/60 px-3 backdrop-blur-xl md:rounded-t-2xl md:px-4">
            <SidebarTrigger className="-ml-1 rounded-full" />
            <Separator orientation="vertical" className="mr-1 hidden !h-5 md:block" />
            <PanelSwitcher fallback={badge} />
            <div className="hidden min-w-0 md:block">
                <Breadcrumbs breadcrumbs={translated} />
            </div>
            {workspace && !badge && <span className="truncate text-sm font-medium md:hidden">{workspace.name}</span>}
            <div className="ml-auto flex items-center gap-0.5 sm:gap-1">
                <CommandMenu />
                <WhatsNewButton />
                <NotificationsMenu />
                <ThemeToggle />
                <div className="hidden sm:block">
                    <LanguageSwitcher />
                </div>
                <UserNav />
            </div>
        </header>
    );
}
