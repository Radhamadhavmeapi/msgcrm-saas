import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { CommandMenu } from '@/components/command-menu';
import { NotificationsMenu } from '@/components/notifications-menu';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserNav } from '@/components/user-nav';
import { useTrans } from '@/hooks/use-trans';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { t } = useTrans();
    const { workspace } = usePage().props;
    const translated = breadcrumbs.map((b) => ({ ...b, title: t(b.title) }));

    return (
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border/60 bg-background/80 px-3 backdrop-blur supports-[backdrop-filter]:bg-background/70 md:rounded-t-xl md:px-4">
            <SidebarTrigger className="-ml-1" />
            <Separator orientation="vertical" className="mr-1 hidden !h-5 md:block" />
            <div className="hidden min-w-0 md:block">
                <Breadcrumbs breadcrumbs={translated} />
            </div>
            {workspace && (
                <span className="truncate text-sm font-medium md:hidden">
                    {workspace.name}
                </span>
            )}
            <div className="ml-auto flex items-center gap-1 sm:gap-2">
                <CommandMenu />
                <NotificationsMenu />
                <UserNav />
            </div>
        </header>
    );
}
