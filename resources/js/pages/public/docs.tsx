import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { DocsShell } from '@/components/docs/docs-shell';
import { HelpArticles } from '@/components/docs/help-articles';
import type { HelpArticle } from '@/components/docs/help-articles';
import { useTrans } from '@/hooks/use-trans';

type Props = { articles: HelpArticle[]; article: HelpArticle | null; brandName: string; loggedIn: boolean };

/** Public help centre (/docs) and one article (/docs/{id}). Same content as the in-app Help page. */
export default function PublicDocs({ articles, article, brandName, loggedIn }: Props) {
    const { t, locale } = useTrans();
    const q = locale === 'hi' ? '?lang=hi' : '';

    if (article) {
        const related = articles.filter((a) => a.area === article.area && a.id !== article.id);

        return (
            <DocsShell title={`${article.title} · ${t('Help centre')}`} description={article.summary} active="help" loggedIn={loggedIn}>
                <Link href={`/docs${q}`} className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Help centre')}</Link>
                <article className="grid max-w-3xl gap-4 rounded-2xl border bg-card/80 p-6 shadow-soft" data-test="docs-article">
                    <p className="text-xs font-semibold tracking-wide text-brand uppercase">{article.area}</p>
                    <h1 className="text-2xl font-semibold tracking-tight">{article.title}</h1>
                    <p className="text-muted-foreground">{article.summary}</p>
                    <ol className="ml-5 list-decimal space-y-2">
                        {article.steps.map((s, i) => <li key={i}>{s}</li>)}
                    </ol>
                    <Link href={loggedIn ? article.href : '/login'} className="inline-flex w-fit items-center gap-1 text-sm font-medium text-brand hover:underline">
                        {loggedIn ? t('Open in the app') : t('Log in to try it')}<ArrowRight className="size-3.5" />
                    </Link>
                </article>
                {related.length > 0 && (
                    <section className="grid max-w-3xl gap-2">
                        <h2 className="text-sm font-medium">{t('Related guides')}</h2>
                        <ul className="grid gap-1 text-sm">
                            {related.map((a) => <li key={a.id}><Link href={`/docs/${a.id}${q}`} className="text-brand hover:underline">{a.title}</Link></li>)}
                        </ul>
                    </section>
                )}
            </DocsShell>
        );
    }

    return (
        <DocsShell title={t('Help centre')} description={t(':app help centre: short guides for numbers, campaigns, Live Chat, automation, groups, channels and the API.', { app: brandName })} active="help" loggedIn={loggedIn}>
            <div className="grid gap-1">
                <h1 className="text-3xl font-semibold tracking-tight">{t('How can we help?')}</h1>
                <p className="text-muted-foreground">{t('Short guides for every part of :app.', { app: brandName })}</p>
            </div>
            <HelpArticles articles={articles} linkFor={(a) => `/docs/${a.id}${q}`} openLabel={t('Read the guide')} />
        </DocsShell>
    );
}
