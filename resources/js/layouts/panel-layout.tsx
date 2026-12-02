import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AnnouncementBanner } from '@/components/announcement-banner';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { PanelBadge } from '@/components/app-sidebar-header';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { NavMain } from '@/components/nav-main';
import { AppBackground } from '@/components/ui/app-background';
import { Badge } from '@/components/ui/badge';
import { PageTransition } from '@/components/ui/motion';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTrans } from '@/hooks/use-trans';
import type { BreadcrumbItem, NavItem } from '@/types';
import type { Crumbs } from '@/types/navigation';

/**
 * Shell for the reseller and super-admin panels: own sidebar, same top bar as the app.
 */
export function PanelLayout({
    title,
    items,
    breadcrumbs = [],
    badge,
    children,
}: {
    title: string;
    items: NavItem[];
    breadcrumbs?: Crumbs;
    badge: PanelBadge;
    children: ReactNode;
}) {
    const { t } = useTrans();
    const { workspace } = usePage().props;
    const { url } = usePage();

    return (
        <>
            <AppBackground />
            <ImpersonationBanner />
            <AppShell variant="sidebar">
                <Sidebar collapsible="icon" variant="inset">
                    <SidebarHeader>
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton size="lg" asChild>
                                    <Link href={items[0]?.href ?? '/'}>
                                        <AppLogo
                                            subtitle={
                                                <Badge variant={badge.tone} className="h-4 px-1.5 text-[10px]">
                                                    {t(title)}
                                                </Badge>
                                            }
                                        />
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarHeader>
                    <SidebarContent className="pt-2">
                        <NavMain items={items} />
                    </SidebarContent>
                    {workspace && (
                        <SidebarFooter>
                            <SidebarMenu>
                                <SidebarMenuItem>
                                    <SidebarMenuButton asChild tooltip={{ children: t('Back to app') }}>
                                        <Link href="/dashboard">
                                            <ArrowLeft />
                                            <span>{t('Back to app')}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            </SidebarMenu>
                        </SidebarFooter>
                    )}
                </Sidebar>
                <AppContent variant="sidebar" className="min-w-0 overflow-x-clip" id="main" tabIndex={-1}>
                    <AppSidebarHeader breadcrumbs={breadcrumbs} badge={badge} />
                    <AnnouncementBanner />
                    <PageTransition key={url.split('?')[0]} className="flex flex-1 flex-col">
                        {children}
                    </PageTransition>
                </AppContent>
            </AppShell>
        </>
    );
}
