import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AnnouncementBanner } from '@/components/announcement-banner';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { BillingBanner } from '@/components/billing-banner';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { IosInstallPrompt } from '@/components/ios-install-guide';
import { AppBackground } from '@/components/ui/app-background';
import { PageTransition } from '@/components/ui/motion';
import { MobileTabBar } from '@/components/mobile-tab-bar';
import { PlatformFooter } from '@/components/platform-footer';
import { useChatAlerts } from '@/hooks/use-chat-alerts';
import { useMobileTableCards } from '@/hooks/use-mobile-table-cards';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: AppLayoutProps) {
    const { url } = usePage();
    const chatOpen = url.startsWith('/live-chat') && /[?&]c=\d+/.test(url);
    useChatAlerts(); // unread badge in title/favicon, sounds, background notifications
    useMobileTableCards(); // tables become cards on phones

    return (
        <>
            <AppBackground />
            <ImpersonationBanner />
            <AppShell variant="sidebar">
                <AppSidebar />
                <AppContent variant="sidebar" className="min-w-0 overflow-x-clip" id="main" tabIndex={-1}>
                    {/* Phones: an open chat is full-screen, like WhatsApp (header and banners come back on "back"). */}
                    <div className={chatOpen ? 'max-md:hidden' : undefined}>
                        <AppSidebarHeader breadcrumbs={breadcrumbs} />
                        <BillingBanner />
                        <AnnouncementBanner />
                    </div>
                    <PageTransition key={url.split('?')[0]} className="flex flex-1 flex-col">
                        {children}
                    </PageTransition>
                    {!chatOpen && <PlatformFooter />}
                    {/* Room for the phone tab bar */}
                    {!chatOpen && <div className="h-16 md:hidden" aria-hidden />}
                </AppContent>
                <MobileTabBar />
            </AppShell>
            <IosInstallPrompt />
        </>
    );
}
