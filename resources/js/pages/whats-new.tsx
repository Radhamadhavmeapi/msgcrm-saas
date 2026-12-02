import { Head } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';

type Entry = { id: number; title: string; body: string | null; level: string; date: string; new: boolean };

/** Product changelog: newest first; "new" since your last visit. */
export default function WhatsNew({ entries }: { entries: Entry[] }) {
    const { t, locale } = useTrans();
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'long' }).format(new Date(iso));

    return (
        <>
            <Head title={t("What's new")} />
            <PageBody>
                <PageHeader icon={Sparkles} tone="violet" title={t("What's new")} description={t('New features and improvements, newest first.')} />
                {entries.length === 0 ? <EmptyState icon={Sparkles} title={t('Nothing new yet')} /> : (
                    <ol className="relative grid max-w-3xl gap-6 border-l pl-6" data-test="changelog">
                        {entries.map((e) => (
                            <li key={e.id} className="relative grid gap-1.5">
                                <span className="absolute top-1.5 -left-[1.95rem] size-3 rounded-full border-2 border-background bg-[var(--series-1)]" aria-hidden />
                                <span className="flex items-center gap-2 text-xs text-muted-foreground">{fmt(e.date)}{e.new && <Badge variant="ai">{t('New')}</Badge>}</span>
                                <h2 className="text-base font-semibold">{e.title}</h2>
                                {e.body && <p className="text-sm whitespace-pre-wrap text-muted-foreground">{e.body}</p>}
                            </li>
                        ))}
                    </ol>
                )}
            </PageBody>
        </>
    );
}

WhatsNew.layout = { breadcrumbs: [{ title: "What's new", href: '/whats-new' }] };
