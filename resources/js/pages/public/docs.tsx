import { DocsShell } from '@/components/docs/docs-shell';
import { HelpCentreView } from '@/components/docs/help-centre';
import type { HelpArticleFull, HelpIndexItem, HelpSection, HelpSupport } from '@/components/docs/help-centre';
import { useTrans } from '@/hooks/use-trans';

type Props = { sections: HelpSection[]; articles: HelpIndexItem[]; article: HelpArticleFull | null; brandName: string; loggedIn: boolean; support: HelpSupport };

/** Public help centre (/docs) and one guide (/docs/{slug}). Same content as the in-app Help (/help). */
export default function PublicDocs({ sections, articles, article, brandName, loggedIn, support }: Props) {
    const { t } = useTrans();

    return (
        <DocsShell
            title={article ? `${article.title} · ${t('Help centre')}` : t('Help centre')}
            description={article ? article.summary : t(':app help centre: simple step-by-step guides for WhatsApp numbers, contacts, campaigns, Live Chat, automation and more.', { app: brandName })}
            active="help"
            loggedIn={loggedIn}
            wide
        >
            <HelpCentreView sections={sections} articles={articles} article={article} base="docs" support={support} loggedIn={loggedIn} brandName={brandName} />
        </DocsShell>
    );
}
