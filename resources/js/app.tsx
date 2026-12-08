import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { NativeApp } from '@/components/native-app';
import AdminLayout from '@/layouts/admin-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import ResellerLayout from '@/layouts/reseller-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { configureEcho } from '@laravel/echo-react';
import { router } from '@inertiajs/react';
import { installTimeZoneDefault, setDisplayTimeZone } from '@/lib/time';

// Times show in IST (admin) or the workspace's zone, never the browser's: see lib/time.ts.
installTimeZoneDefault();
try {
    const el = document.getElementById('app');
    const raw = el?.dataset.page ?? document.querySelector('script[data-page]')?.textContent;
    if (raw) setDisplayTimeZone((JSON.parse(raw) as { props?: { tz?: string } }).props?.tz);
} catch {
    // keep IST
}
router.on('navigate', (e) => setDisplayTimeZone((e.detail.page.props as { tz?: string }).tz));

configureEcho({
    broadcaster: 'reverb',
});

// Brand name comes from the server (reseller domains show their own name).
const appName =
    document.querySelector<HTMLMetaElement>('meta[name="application-name"]')?.content ||
    import.meta.env.VITE_APP_NAME ||
    'MsgCRM';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('public/'):
                return undefined; // standalone public pages (chat forms)
            case name.startsWith('auth/'):
            case name.startsWith('workspaces/'):
            case name.startsWith('invitations/'):
            case name === 'workspace-suspended':
            case name === 'maintenance':
                return AuthLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('reseller/'):
                return ResellerLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
                <NativeApp />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
