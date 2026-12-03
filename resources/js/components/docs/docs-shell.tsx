import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, Code2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { LogoMark, Wordmark } from '@/components/app-logo';
import { ThemeToggle } from '@/components/theme-toggle';
import { AppBackground } from '@/components/ui/app-background';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Brand = { app_name?: string; logo_is_wordmark?: boolean };

/** Public docs frame: brand header, Help centre / API reference tabs, EN | हिन्दी links, theme toggle. */
export function DocsShell({ title, description, active, loggedIn, children, wide = false }: { title: string; description: string; active: 'help' | 'api'; loggedIn: boolean; children: ReactNode; wide?: boolean }) {
    const { t, locale } = useTrans();
    const { url, props } = usePage();
    const brand = (props as { brand?: Brand }).brand;
    const path = url.split('?')[0];
    const langHref = (l: 'en' | 'hi') => `${path}?lang=${l}`;
    const withLang = (href: string) => (locale === 'hi' ? `${href}?lang=hi` : href);

    return (
        <div className="relative min-h-svh">
            <Head title={title}>
                <meta name="description" content={description} />
                <link rel="canonical" href={locale === 'hi' ? `${path}?lang=hi` : path} />
                <link rel="alternate" hrefLang="en" href={path} />
                <link rel="alternate" hrefLang="hi" href={`${path}?lang=hi`} />
            </Head>
            <AppBackground />
            <header className="sticky top-0 z-20 border-b bg-background/70 backdrop-blur-xl">
                <div className={cn('mx-auto flex h-14 items-center gap-3 px-4', wide ? 'max-w-7xl' : 'max-w-6xl')}>
                    <Link href={withLang('/docs')} className="flex items-center gap-2 font-semibold" aria-label={brand?.app_name}>
                        {brand?.logo_is_wordmark ? <span className="block h-6"><Wordmark className="h-6" /></span> : <><LogoMark className="size-7" /><span>{brand?.app_name}</span></>}
                        <span className="text-sm font-medium text-muted-foreground">{t('Docs')}</span>
                    </Link>
                    <nav className="ml-4 hidden items-center gap-1 sm:flex" aria-label={t('Docs')}>
                        <Link href={withLang('/docs')} className={cn('inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-sm', active === 'help' ? 'bg-accent font-medium' : 'text-muted-foreground hover:text-foreground')}><BookOpen className="size-4" />{t('Help centre')}</Link>
                        <Link href={withLang('/docs/api')} className={cn('inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-sm', active === 'api' ? 'bg-accent font-medium' : 'text-muted-foreground hover:text-foreground')}><Code2 className="size-4" />{t('API reference')}</Link>
                    </nav>
                    <div className="ml-auto flex items-center gap-1">
                        <span className="mr-1 flex overflow-hidden rounded-full border text-xs" role="group" aria-label={t('Language')}>
                            <a href={langHref('en')} className={cn('px-2.5 py-1', locale !== 'hi' && 'bg-accent font-medium')} hrefLang="en">EN</a>
                            <a href={langHref('hi')} className={cn('px-2.5 py-1', locale === 'hi' && 'bg-accent font-medium')} hrefLang="hi">हिन्दी</a>
                        </span>
                        <ThemeToggle />
                        <Button size="sm" variant="gradient" asChild>
                            <Link href={loggedIn ? '/dashboard' : '/login'}>{loggedIn ? t('Open app') : t('Log in')}</Link>
                        </Button>
                    </div>
                </div>
                <nav className="flex gap-1 px-4 pb-2 sm:hidden" aria-label={t('Docs')}>
                    <Link href={withLang('/docs')} className={cn('rounded-full px-3 py-1 text-sm', active === 'help' && 'bg-accent font-medium')}>{t('Help centre')}</Link>
                    <Link href={withLang('/docs/api')} className={cn('rounded-full px-3 py-1 text-sm', active === 'api' && 'bg-accent font-medium')}>{t('API reference')}</Link>
                </nav>
            </header>
            <main id="main" className={cn('mx-auto grid gap-6 px-4 py-8', wide ? 'max-w-7xl' : 'max-w-6xl')}>{children}</main>
            <footer className={cn('mx-auto px-4 pb-8 text-xs text-muted-foreground', wide ? 'max-w-7xl' : 'max-w-6xl')}>© {new Date().getFullYear()} {brand?.app_name}</footer>
        </div>
    );
}
