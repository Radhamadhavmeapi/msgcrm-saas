import { Link, usePage } from '@inertiajs/react';
import { PhoneMockup } from '@/components/auth/phone-mockup';
import { LogoMark, StackedLogo, Wordmark } from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { AppBackground } from '@/components/ui/app-background';
import { PageTransition } from '@/components/ui/motion';
import { useTrans } from '@/hooks/use-trans';

/** Split-screen auth: form on the left, animated WhatsApp automation preview on the right. */
export default function AuthLayout({ title = '', description = '', children }: { title?: string; description?: string; children: React.ReactNode }) {
    const { t } = useTrans();
    const { brand, url } = { ...usePage().props, url: usePage().url };

    return (
        <div className="relative grid min-h-svh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
            <AppBackground />
            <div className="flex flex-col px-5 py-6 sm:px-10">
                <header className="flex items-center justify-between">
                    <Link href="/" className="flex items-center gap-2.5 font-semibold tracking-tight" aria-label={brand.app_name}>
                        {brand.logo_is_wordmark ? (
                            <span className="block h-7">
                                <Wordmark className="h-7" />
                            </span>
                        ) : (
                            <>
                                <LogoMark />
                                <span>{brand.app_name}</span>
                            </>
                        )}
                    </Link>
                    <div className="flex items-center gap-1">
                        <ThemeToggle />
                        <LanguageSwitcher compact={false} />
                    </div>
                </header>
                <main id="main" className="flex flex-1 items-center justify-center py-10">
                    <PageTransition key={url.split('?')[0]} className="w-full max-w-sm">
                        {(url.startsWith('/login') || url.startsWith('/register')) && brand.stacked_url && (
                            <div className="mb-6 flex justify-center">
                                <StackedLogo className="h-24" />
                            </div>
                        )}
                        <div className="mb-8 space-y-2">
                            <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t(title)}</h1>
                            {description && <p className="text-sm text-muted-foreground">{t(description)}</p>}
                        </div>
                        {children}
                    </PageTransition>
                </main>
                <footer className="text-xs text-muted-foreground">
                    {brand.footer_text ?? `© ${new Date().getFullYear()} ${brand.app_name}`}
                    {brand.terms_url && (
                        <>
                            {' · '}
                            <a className="hover:text-foreground" href={brand.terms_url} target="_blank" rel="noreferrer">
                                {t('Terms')}
                            </a>
                        </>
                    )}
                    {brand.privacy_url && (
                        <>
                            {' · '}
                            <a className="hover:text-foreground" href={brand.privacy_url} target="_blank" rel="noreferrer">
                                {t('Privacy')}
                            </a>
                        </>
                    )}
                    {brand.support_email && (
                        <>
                            {' · '}
                            <a className="hover:text-foreground" href={`mailto:${brand.support_email}`}>
                                {brand.support_email}
                            </a>
                        </>
                    )}
                </footer>
            </div>

            <aside className="relative hidden overflow-hidden border-l bg-surface/40 lg:flex lg:flex-col lg:items-center lg:justify-center" aria-hidden>
                <div className="absolute inset-0 bg-grid opacity-70 mask-radial" />
                <div className="absolute top-1/4 left-1/2 size-[480px] -translate-x-1/2 rounded-full bg-brand-gradient opacity-20 blur-[110px]" />
                <div className="absolute right-0 bottom-10 size-[360px] rounded-full bg-ai-gradient opacity-15 blur-[120px]" />
                <div className="relative mb-10 max-w-md px-8 text-center">
                    <p className="text-2xl font-semibold tracking-tight xl:text-3xl">
                        <span className="text-gradient">{t('WhatsApp marketing')}</span> {t('that runs itself.')}
                    </p>
                    <p className="mt-3 text-sm text-muted-foreground">{t('Campaigns, a shared inbox and AI auto-replies, all on your own numbers.')}</p>
                </div>
                <div className="relative">
                    <PhoneMockup />
                </div>
            </aside>
        </div>
    );
}
