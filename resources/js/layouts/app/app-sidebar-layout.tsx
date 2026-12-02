import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AnnouncementBanner } from '@/components/announcement-banner';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { BillingBanner } from '@/components/billing-banner';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { AppBackground } from '@/components/ui/app-background';
import { PageTransition } from '@/components/ui/motion';
import { useChatAlerts } from '@/hooks/use-chat-alerts';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: AppLayoutProps) {
    const { url } = usePage();
    useChatAlerts(); // unread badge in title/favicon, sounds, background notifications

    return (
        <>
            <AppBackground />
            <ImpersonationBanner />
            <AppShell variant="sidebar">
                <AppSidebar />
                <AppContent variant="sidebar" className="min-w-0 overflow-x-clip" id="main" tabIndex={-1}>
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                    <BillingBanner />
                    <AnnouncementBanner />
                    <PageTransition key={url.split('?')[0]} className="flex flex-1 flex-col">
                        {children}
                    </PageTransition>
                </AppContent>
            </AppShell>
        </>
    );
}
