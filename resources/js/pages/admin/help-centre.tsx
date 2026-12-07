import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, BookOpen, ExternalLink, MessageSquareText, Pencil, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useMemo, useState } from 'react';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { formatDateTime } from '@/lib/time';

type Row = { slug: string; section: string; title: string; title_hi: string | null; minutes: number; level: string; edited: boolean; edited_hi: boolean; hidden: boolean; yes: number; no: number; comments: number };
type Comment = { id: number; slug: string; locale: string; helpful: boolean; comment: string; source: string; at: string };
type Props = { sections: { id: string; title: string }[]; articles: Row[]; comments: Comment[]; totals: { yes: number; no: number }; problems: string[] };

/** Admin → Help centre: every guide with its votes; edit opens the per-language editor. */
export default function HelpCentreAdmin({ sections, articles, comments, totals, problems }: Props) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const [sort, setSort] = useState<'section' | 'unhelpful'>('section');
    const titles = useMemo(() => Object.fromEntries(articles.map((a) => [a.slug, a.title])), [articles]);
    const list = useMemo(() => {
        const n = q.trim().toLowerCase();
        const l = articles.filter((a) => !n || `${a.slug} ${a.title} ${a.title_hi ?? ''}`.toLowerCase().includes(n));

        return sort === 'unhelpful' ? [...l].sort((a, b) => b.no - a.no || a.yes - b.yes) : l;
    }, [articles, q, sort]);
    const total = totals.yes + totals.no;

    return (
        <>
            <Head title={t('Help centre')} />
            <PageBody>
                <PageHeader
                    icon={BookOpen}
                    tone="emerald"
                    title={t('Help centre')}
                    description={t('Edit the guides shown at /docs and in the in-app Help, and see what readers think of them.')}
                    actions={<Button variant="outline" asChild><a href="/docs" target="_blank" rel="noreferrer"><ExternalLink />{t('Open /docs')}</a></Button>}
                />
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-2xl border bg-card p-4"><p className="text-sm text-muted-foreground">{t('Guides')}</p><p className="text-2xl font-semibold">{articles.length}</p></div>
                    <div className="rounded-2xl border bg-card p-4"><p className="text-sm text-muted-foreground">{t('Votes')}</p><p className="text-2xl font-semibold">{total}</p></div>
                    <div className="rounded-2xl border bg-card p-4"><p className="text-sm text-muted-foreground">{t('Found it helpful')}</p><p className="text-2xl font-semibold">{total ? `${Math.round((totals.yes / total) * 100)}%` : '—'}</p></div>
                </div>
                {problems.length > 0 && (
                    <div className="rounded-2xl border border-amber-500/40 bg-amber-500/5 p-4 text-sm">
                        <p className="mb-1 flex items-center gap-2 font-medium"><AlertTriangle className="size-4 text-amber-600" />{t('Content problems')}</p>
                        <ul className="ml-5 list-disc text-muted-foreground">{problems.slice(0, 20).map((p) => <li key={p}>{p}</li>)}</ul>
                    </div>
                )}
                <div className="flex flex-wrap items-center gap-2">
                    <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search guides')} className="max-w-xs" />
                    <Button size="sm" variant={sort === 'section' ? 'default' : 'outline'} onClick={() => setSort('section')}>{t('By section')}</Button>
                    <Button size="sm" variant={sort === 'unhelpful' ? 'default' : 'outline'} onClick={() => setSort('unhelpful')}>{t('Least helpful first')}</Button>
                </div>
                <div className="overflow-x-auto rounded-2xl border bg-card">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr><th className="px-3 py-2">{t('Guide')}</th><th className="px-3 py-2">{t('Section')}</th><th className="px-3 py-2">{t('Status')}</th><th className="px-3 py-2 text-right">{t('Helpful')}</th><th className="px-3 py-2" /></tr>
                        </thead>
                        <tbody>
                            {list.map((a) => (
                                <tr key={a.slug} className="border-t">
                                    <td className="px-3 py-2"><p className="font-medium">{a.title}</p><p className="text-xs text-muted-foreground">{a.title_hi} · /{a.slug}</p></td>
                                    <td className="px-3 py-2 text-muted-foreground">{sections.find((s) => s.id === a.section)?.title ?? a.section}</td>
                                    <td className="px-3 py-2"><span className="flex flex-wrap gap-1">{a.hidden && <Badge variant="outline">{t('Hidden')}</Badge>}{a.edited && <Badge variant="outline">{t('Edited (EN)')}</Badge>}{a.edited_hi && <Badge variant="outline">{t('Edited (HI)')}</Badge>}</span></td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums"><span className="inline-flex items-center gap-1 text-emerald-600"><ThumbsUp className="size-3.5" />{a.yes}</span> <span className="ml-2 inline-flex items-center gap-1 text-rose-600"><ThumbsDown className="size-3.5" />{a.no}</span>{a.comments > 0 && <span className="ml-2 inline-flex items-center gap-1 text-muted-foreground"><MessageSquareText className="size-3.5" />{a.comments}</span>}</td>
                                    <td className="px-3 py-2 text-right"><Button size="sm" variant="outline" asChild><Link href={`/admin/help-centre/${a.slug}`}><Pencil />{t('Edit')}</Link></Button></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <section className="grid gap-2">
                    <h2 className="font-semibold">{t('Latest comments')}</h2>
                    {comments.length === 0 && <p className="text-sm text-muted-foreground">{t('No comments yet.')}</p>}
                    <ul className="grid gap-2">
                        {comments.map((c) => (
                            <li key={c.id} className="rounded-xl border bg-card p-3 text-sm">
                                <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">{c.helpful ? <ThumbsUp className="size-3.5 text-emerald-600" /> : <ThumbsDown className="size-3.5 text-rose-600" />}<Link href={`/admin/help-centre/${c.slug}`} className="font-medium text-foreground hover:underline">{titles[c.slug] ?? c.slug}</Link> · {c.locale.toUpperCase()} · {c.source === 'app' ? t('In-app') : t('Public')} · {formatDateTime(c.at)}</p>
                                <p className="mt-1 whitespace-pre-wrap">{c.comment}</p>
                            </li>
                        ))}
                    </ul>
                </section>
            </PageBody>
        </>
    );
}

HelpCentreAdmin.layout = { breadcrumbs: [{ title: 'Help centre', href: '/admin/help-centre' }] };
