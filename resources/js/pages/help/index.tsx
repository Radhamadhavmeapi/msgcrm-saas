import { Head, Link } from '@inertiajs/react';
import { ExternalLink, LifeBuoy } from 'lucide-react';
import { HelpCentreView } from '@/components/docs/help-centre';
import type { HelpArticleFull, HelpIndexItem, HelpSection, HelpSupport } from '@/components/docs/help-centre';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Props = { sections: HelpSection[]; articles: HelpIndexItem[]; article: HelpArticleFull | null; support: HelpSupport; brand?: { app_name?: string } };

/** In-app Help (/help, /help/{slug}): the same guides as the public docs (/docs), links stay inside the app. */
export default function Help({ sections, articles, article, support, brand }: Props) {
    const { t, locale } = useTrans();
    const path = article ? `/help/${article.slug}` : '/help';
    const publicHref = `${article ? `/docs/${article.slug}` : '/docs'}${locale === 'hi' ? '?lang=hi' : ''}`;

    return (
        <>
            <Head title={article ? `${article.title} · ${t('Help centre')}` : t('Help centre')} />
            <PageBody>
                {!article && (
                    <PageHeader
                        icon={LifeBuoy}
                        tone="emerald"
                        title={t('Help centre')}
                        description={t('Step-by-step guides for every part of the app.')}
                        actions={
                            <>
                                <Button variant="outline" asChild>
                                    <a href={locale === 'hi' ? '/docs/api?lang=hi' : '/docs/api'} target="_blank" rel="noreferrer"><ExternalLink />{t('API reference')}</a>
                                </Button>
                                <Button variant="outline" asChild>
                                    <a href={publicHref} target="_blank" rel="noreferrer"><ExternalLink />{t('Public docs')}</a>
                                </Button>
                            </>
                        }
                    />
                )}
                <div className="flex justify-end">
                    <span className="flex overflow-hidden rounded-full border text-xs" role="group" aria-label={t('Language')}>
                        <Link href={`${path}?lang=en`} className={cn('px-2.5 py-1', locale !== 'hi' && 'bg-accent font-medium')} hrefLang="en">EN</Link>
                        <Link href={`${path}?lang=hi`} className={cn('px-2.5 py-1', locale === 'hi' && 'bg-accent font-medium')} hrefLang="hi">हिन्दी</Link>
                    </span>
                </div>
                <HelpCentreView sections={sections} articles={articles} article={article} base="help" support={support} loggedIn brandName={brand?.app_name ?? ''} />
            </PageBody>
        </>
    );
}

Help.layout = { breadcrumbs: [{ title: 'Help centre', href: '/help' }] };
