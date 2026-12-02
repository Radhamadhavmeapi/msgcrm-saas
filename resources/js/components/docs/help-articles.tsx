import { Link } from '@inertiajs/react';
import { ArrowRight, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type HelpArticle = { id: string; area: string; title: string; summary: string; steps: string[]; href: string };

/** Searchable article grid, shared by the in-app Help page and the public docs. Text arrives translated. */
export function HelpArticles({ articles, linkFor, openLabel, highlight }: { articles: HelpArticle[]; linkFor: (a: HelpArticle) => string; openLabel: string; highlight?: string | null }) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const list = useMemo(() => {
        const needle = q.trim().toLowerCase();

        return articles.filter((a) => !needle || [a.title, a.summary, a.area, ...a.steps].join(' ').toLowerCase().includes(needle));
    }, [q, articles]);
    const areas = [...new Set(list.map((a) => a.area))];

    return (
        <div className="grid gap-6">
            <div className="relative max-w-xl">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search help, e.g. campaign, QR, invoice')} aria-label={t('Search help')} className="pl-9" data-test="help-search" />
            </div>
            {list.length === 0 ? (
                <EmptyState icon={Search} title={t('No guide matches “:q”', { q })} description={t('Try another word, or contact support from the profile menu.')} />
            ) : (
                areas.map((area) => (
                    <section key={area} className="grid gap-3">
                        <h2 className="text-xs font-semibold tracking-wide text-brand uppercase">{area}</h2>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {list.filter((a) => a.area === area).map((a) => (
                                <article key={a.id} id={a.id} className={cn('flex scroll-mt-24 flex-col gap-2 rounded-2xl border bg-card/80 p-5 shadow-soft', highlight === a.id && 'ring-2 ring-ring')} data-test="help-article">
                                    <h3 className="font-semibold">{a.title}</h3>
                                    <p className="text-sm text-muted-foreground">{a.summary}</p>
                                    <ol className="ml-4 list-decimal space-y-1 text-sm">
                                        {a.steps.map((s, i) => <li key={i}>{s}</li>)}
                                    </ol>
                                    <Link href={linkFor(a)} className="mt-auto inline-flex items-center gap-1 pt-2 text-sm font-medium text-brand hover:underline">
                                        {openLabel}
                                        <ArrowRight className="size-3.5" />
                                    </Link>
                                </article>
                            ))}
                        </div>
                    </section>
                ))
            )}
        </div>
    );
}
