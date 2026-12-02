import { Head, Link } from '@inertiajs/react';
import { ExternalLink, LifeBuoy } from 'lucide-react';
import { HelpArticles } from '@/components/docs/help-articles';
import type { HelpArticle } from '@/components/docs/help-articles';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

/** In-app help centre: the same articles as the public docs (/docs), with links into the app. */
export default function Help({ articles }: { articles: HelpArticle[] }) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Help centre')} />
            <PageBody>
                <PageHeader
                    icon={LifeBuoy}
                    tone="emerald"
                    title={t('Help centre')}
                    description={t('Short guides for every part of the app.')}
                    actions={
                        <>
                            <Button variant="gradient" asChild>
                                <Link href="/support?new=1" data-test="contact-support">{t('Contact support')}</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={locale === 'hi' ? '/docs/api?lang=hi' : '/docs/api'} target="_blank" rel="noreferrer"><ExternalLink />{t('API reference')}</a>
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={locale === 'hi' ? '/docs?lang=hi' : '/docs'} target="_blank" rel="noreferrer"><ExternalLink />{t('Public docs')}</a>
                            </Button>
                        </>
                    }
                />
                <HelpArticles articles={articles} linkFor={(a) => a.href} openLabel={t('Open')} />
            </PageBody>
        </>
    );
}

Help.layout = { breadcrumbs: [{ title: 'Help centre', href: '/help' }] };
