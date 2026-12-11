import { Download, Smartphone } from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import { DismissButton, useDismissed } from '@/components/dismiss-button';
import { IosInstallSheet, useAppBrand } from '@/components/ios-install-guide';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { detectDevice, isNativeApp, isStandalone, type Device } from '@/lib/device';
import { formatBytes } from '@/lib/template';

/** Latest published APK (MsgCRM only; white-label brands get the home-screen app instead). */
export type GetApp = { android: { url: string; version: string; size: number | null } | null; pageUrl: string } | null;

/**
 * Dashboard "Get the app" card: Android → download the APK, iPhone → add to the home screen (steps in a sheet).
 * The visitor's own device comes first; a computer shows both and a QR code to /app. × hides it for this user.
 * Never inside the Android app (server sends null) or when already opened from the home screen.
 */
export function GetAppCard({ app }: { app: GetApp }) {
    const { t } = useTrans();
    const { name } = useAppBrand();
    const [hidden, dismiss] = useDismissed('get-app');
    const [device, setDevice] = useState<Device | null>(null);
    const [installed, setInstalled] = useState(true);
    const [iosOpen, setIosOpen] = useState(false);
    const [qr, setQr] = useState<string | null>(null);

    useEffect(() => {
        setDevice(detectDevice());
        setInstalled(isStandalone() || isNativeApp());
    }, []);
    useEffect(() => {
        if (device === 'desktop' && app) {
            QRCode.toDataURL(app.pageUrl, { width: 240, margin: 1, color: { dark: '#0A1F1A', light: '#FFFFFF' } }).then(setQr).catch(() => setQr(null));
        }
    }, [device, app]);

    if (!app || hidden || installed || !device) return null;

    const android = app.android && (
        <Button asChild size="lg" variant={device === 'ios' ? 'outline' : 'gradient'} className="min-h-11 justify-start" key="android">
            <a href={app.android.url} data-test="get-app-android">
                <Download />
                <span className="flex flex-col items-start leading-tight">
                    {t('Download Android app')}
                    <span className="text-[11px] font-normal opacity-80">v{app.android.version}{app.android.size ? ` · ${formatBytes(app.android.size)}` : ''}</span>
                </span>
            </a>
        </Button>
    );
    const ios = (
        <Button size="lg" variant={device === 'ios' || !app.android ? 'gradient' : 'outline'} className="min-h-11 justify-start" onClick={() => setIosOpen(true)} data-test="get-app-ios" key="ios">
            <Smartphone />
            {t('Add to iPhone home screen')}
        </Button>
    );
    const buttons = device === 'ios' ? [ios, android] : [android, ios];

    return (
        <section className="relative flex flex-col gap-4 rounded-2xl border bg-card p-4 shadow-soft sm:flex-row sm:items-center sm:p-5" data-test="get-app-card" data-device={device}>
            <DismissButton onClick={dismiss} className="absolute top-2 right-2 p-2" />
            <div className="min-w-0 flex-1 pr-8">
                <h2 className="flex items-center gap-2 font-semibold"><Smartphone className="size-5 text-brand" />{t('Get the :name app', { name })}</h2>
                <p className="mt-1 text-sm text-muted-foreground">{t('Reply to chats and get alerts on your phone, full-screen like any app.')}</p>
                <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">{buttons}</div>
            </div>
            {device === 'desktop' && qr && (
                <a href="/app" className="hidden shrink-0 flex-col items-center gap-1 sm:mr-8 text-center text-[11px] text-muted-foreground sm:flex" data-test="get-app-qr">
                    <img src={qr} alt={t('QR code for this page')} className="size-28 rounded-lg border bg-white p-1" />
                    {t('Scan with your phone')}
                </a>
            )}
            <IosInstallSheet open={iosOpen} onClose={() => setIosOpen(false)} />
        </section>
    );
}
