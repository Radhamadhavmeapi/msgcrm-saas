import { Head, usePage } from '@inertiajs/react';
import { Download, ShieldCheck, Smartphone } from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import { IosSteps, OpenInSafari } from '@/components/ios-install-guide';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { detectDevice, isIosSafari, type Device } from '@/lib/device';
import { formatBytes } from '@/lib/template';

type Latest = { version_name: string; version_code: number; notes: string; apk_url: string; size: number | null; published_at: string | null; sha256: string | null };
type BrandProps = { brand?: { app_name?: string; logo_url?: string | null; is_platform?: boolean } };

/**
 * login.msgcrm.in/app: get the app. Android = the APK + 3-step install guide; iPhone = add to the home screen (Safari).
 * The visitor's own device is shown first; a QR code for computers. White-label domains: home-screen app only
 * (the APK carries the MsgCRM brand), in the partner's name.
 */
export default function AppDownload({ latest, pageUrl, loggedIn }: { latest: Latest | null; pageUrl: string; loggedIn: boolean }) {
    const { t } = useTrans();
    const brand = usePage<BrandProps>().props.brand;
    const platform = brand?.is_platform !== false;
    const name = brand?.app_name || 'MsgCRM';
    const [qr, setQr] = useState<string | null>(null);
    const [device, setDevice] = useState<Device>('desktop');
    const [safari, setSafari] = useState(true);
    useEffect(() => {
        setDevice(detectDevice());
        setSafari(isIosSafari());
        QRCode.toDataURL(pageUrl, { width: 360, margin: 1, color: { dark: '#0A1F1A', light: '#FFFFFF' } }).then(setQr).catch(() => setQr(null));
    }, [pageUrl]);
    const date = latest?.published_at ? new Date(latest.published_at).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : null;
    const steps = [
        { title: t('Allow installs from this source'), text: t('When Android asks, tap Settings and turn on "Allow from this source" for your browser.') },
        { title: t('Install'), text: t('Go back and tap Install.') },
        { title: t('Open'), text: t('Tap Open and sign in with your MsgCRM email and password.') },
    ];

    const android = platform && (
        <section key="android" id="android" className="grid scroll-mt-6 gap-5" data-test="app-android">
            <span className="inline-flex w-fit items-center gap-2 rounded-full bg-[#16BF8B]/15 px-3 py-1 text-xs font-semibold text-[#0E8F69]"><Smartphone className="size-3.5" />Android</span>
            <h2 className="text-2xl font-semibold tracking-tight md:text-3xl">{t('MsgCRM for Android')}</h2>
            {latest ? (
                <div className="grid gap-3" data-test="app-latest">
                    <Button asChild size="lg" className="h-14 w-full rounded-2xl bg-[#16BF8B] text-lg font-semibold text-white hover:bg-[#0E8F69] sm:w-fit sm:px-10">
                        <a href={latest.apk_url} data-test="app-download"><Download className="size-5" />{t('Download for Android')}</a>
                    </Button>
                    <p className="text-sm text-[#0A1F1A]/60">v{latest.version_name}{date ? ` · ${date}` : ''}{latest.size ? ` · ${formatBytes(latest.size)}` : ''}</p>
                    {latest.notes && (
                        <div className="rounded-2xl border border-[#0A1F1A]/10 bg-white p-4">
                            <h3 className="text-sm font-semibold">{t("What's new")}</h3>
                            <p className="mt-1 text-sm whitespace-pre-line text-[#0A1F1A]/70">{latest.notes}</p>
                        </div>
                    )}
                </div>
            ) : (
                <p className="rounded-2xl border border-[#0A1F1A]/10 bg-white p-4 text-sm" data-test="app-soon">{t('The Android app is coming soon. Meanwhile, open MsgCRM in your phone browser.')}</p>
            )}
            <ol className="grid gap-3 sm:grid-cols-3">
                {steps.map((s, i) => (
                    <li key={s.title} className="rounded-2xl border border-[#0A1F1A]/10 bg-white p-4">
                        <span className="flex size-8 items-center justify-center rounded-full bg-[#0A1F1A] text-sm font-semibold text-white">{i + 1}</span>
                        <h3 className="mt-3 text-sm font-semibold">{s.title}</h3>
                        <p className="mt-1 text-xs text-[#0A1F1A]/65">{s.text}</p>
                    </li>
                ))}
            </ol>
            <p className="flex gap-2 rounded-2xl bg-[#0A1F1A]/5 p-4 text-xs text-[#0A1F1A]/70"><ShieldCheck className="size-4 shrink-0 text-[#0E8F69]" />{t('On the first install Android may say the app was "scanned by Play Protect" or is from an "unknown" source. That is normal for apps installed outside the Play Store: tap Install anyway / More details → Install.')}</p>
        </section>
    );
    // The page is always light: the shared guide's theme colours are pinned to light here.
    const iphone = (
        <section key="iphone" id="iphone" className="grid scroll-mt-6 gap-5 text-[#0A1F1A] [--background:#fff] [--border:rgb(10_31_26/0.1)] [--card:#fff] [--foreground:#0A1F1A] [--muted-foreground:rgb(10_31_26/0.65)] [--muted:#eef5f1]" data-test="app-iphone">
            <span className="inline-flex w-fit items-center gap-2 rounded-full bg-[#0A1F1A]/10 px-3 py-1 text-xs font-semibold"><Smartphone className="size-3.5" />iPhone</span>
            <h2 className="text-2xl font-semibold tracking-tight md:text-3xl">{t(':name on your iPhone', { name })}</h2>
            <p className="max-w-xl text-[#0A1F1A]/70">{t('Add it to your home screen from Safari: it opens full-screen with its own icon, like any app.')}</p>
            {device === 'ios' && !safari && <OpenInSafari />}
            <IosSteps />
        </section>
    );
    // iPhone visitors see the iPhone section first; Android phones and computers see Android first.
    const sections = device === 'ios' ? [iphone, android] : [android, iphone];

    return (
        <div className="min-h-dvh bg-[#F4FBF8] text-[#0A1F1A]">
            <Head title={t('Get the app')} />
            <header className="mx-auto flex max-w-5xl items-center justify-between px-5 py-5">
                {platform ? (
                    <a href="https://msgcrm.in"><img src="/brand/msgcrm-logo.svg" alt="MsgCRM" className="h-8" /></a>
                ) : brand?.logo_url ? (
                    <img src={brand.logo_url} alt={name} className="h-8" />
                ) : (
                    <span className="text-lg font-semibold">{name}</span>
                )}
                <a href={loggedIn ? '/dashboard' : '/login'} className="text-sm font-medium text-[#0E8F69] hover:underline">{loggedIn ? t('Open dashboard') : t('Log in')}</a>
            </header>
            <main className="mx-auto grid max-w-5xl gap-10 px-5 pt-6 pb-16 md:grid-cols-[1.2fr_1fr] md:items-start">
                <div className="grid gap-12">
                    <div className="grid gap-3">
                        <h1 className="text-4xl font-semibold tracking-tight md:text-5xl">{t('Get the :name app', { name })}</h1>
                        <p className="max-w-xl text-lg text-[#0A1F1A]/70">{t('Reply to customers, manage contacts and run campaigns from your phone.')}</p>
                    </div>
                    {sections}
                </div>
                <aside className="hidden rounded-3xl bg-[#0A1F1A] p-6 text-center text-white md:sticky md:top-6 md:block">
                    {qr && <img src={qr} alt={t('QR code for this page')} className="mx-auto w-56 rounded-xl bg-white p-2" data-test="app-qr" />}
                    <p className="mt-4 text-sm text-white/80">{t('On a computer? Scan this with your phone to open this page.')}</p>
                </aside>
            </main>
        </div>
    );
}
