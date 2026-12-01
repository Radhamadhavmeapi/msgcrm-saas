import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, BookOpen, FileText, Globe, Loader2, RotateCcw, Sparkles, Trash2, Type, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type Source = { id: number; name: string; type: 'file' | 'url' | 'text'; status: 'pending' | 'ready' | 'failed'; error: string | null; chunks: number; characters: number; created_at: string };
type Props = {
    status: { configured: boolean; plan: boolean; provider: string; reason: string | null };
    usage: { used: number; limit: number | null };
    byPurpose: { purpose: string; calls: number; tokens: number }[];
    sources: Source[];
    canManage: boolean;
};

export default function AiPage({ status, usage, byPurpose, sources, canManage }: Props) {
    const { t, locale } = useTrans();
    const [kind, setKind] = useState<'file' | 'url' | 'text'>('file');
    const form = useForm<{ type: string; file: File | null; url: string; name: string; text: string }>({ type: 'file', file: null, url: '', name: '', text: '' });
    const [q, setQ] = useState('');
    const [answer, setAnswer] = useState<{ reply: string | null; confidence: number; sources: string[] } | null>(null);
    const [testing, setTesting] = useState(false);
    const [err, setErr] = useState<string | null>(null);
    const pct = usage.limit ? Math.min(100, Math.round((usage.used / usage.limit) * 100)) : 0;
    const purpose: Record<string, string> = { auto_reply: t('Auto-replies'), assist: t('Writing assistant'), summary: t('Summaries'), embedding: t('Knowledge indexing') };

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, type: kind }));
        form.post('/ai/knowledge', { forceFormData: kind === 'file', preserveScroll: true, onSuccess: () => form.reset() });
    };

    const test = async (e: FormEvent) => {
        e.preventDefault();
        setTesting(true);
        setErr(null);
        const res = await postJson<{ reply: string | null; confidence: number; sources: string[] }>('/ai/test', { question: q });
        setTesting(false);
        res.ok ? setAnswer(res.data) : setErr(firstError(res.data, t('The AI could not help right now.')));
    };

    return (
        <>
            <Head title={t('AI assistant')} />
            <PageBody>
                <PageHeader
                    icon={Sparkles}
                    tone="violet"
                    title={t('AI assistant')}
                    description={t('Teach the AI about your business, let it answer customers, and use it to write and summarise.')}
                    stats={[
                        { label: t('AI tokens this month'), value: usage.used.toLocaleString(), hint: usage.limit !== null ? t('of :limit', { limit: usage.limit.toLocaleString() }) : t('No limit') },
                        { label: t('Knowledge sources'), value: sources.length },
                        { label: t('Passages indexed'), value: sources.reduce((a, s) => a + s.chunks, 0) },
                        { label: t('Provider'), value: status.configured ? (status.provider === 'anthropic' ? 'Claude' : 'OpenAI') : '—' },
                    ]}
                />
                {status.reason && (
                    <div className="flex items-start gap-3 rounded-2xl border border-[color-mix(in_oklab,var(--tile-amber)_45%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_10%,transparent)] p-4 text-sm">
                        <AlertTriangle className="mt-0.5 size-5 shrink-0 text-[var(--tile-amber)]" />
                        <span>
                            {status.reason} {!status.configured && t('The platform admin adds the AI provider key in Admin → Settings → AI.')}
                            {status.configured && !status.plan && (
                                <Link href="/billing" className="ml-1 font-medium underline">
                                    {t('See plans')}
                                </Link>
                            )}
                        </span>
                    </div>
                )}
                {usage.limit !== null && (
                    <div className="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('AI tokens this month')}>
                        <div className={cn('h-full rounded-full', pct > 90 ? 'bg-destructive' : 'bg-ai-gradient')} style={{ width: `${pct}%` }} />
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_380px]">
                    <section className="grid content-start gap-4">
                        <h2 className="flex items-center gap-2 font-medium">
                            <BookOpen className="size-4 text-ai" />
                            {t('Knowledge base')}
                        </h2>
                        {canManage && (
                            <form onSubmit={add} className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                <div role="tablist" className="flex gap-1">
                                    {[
                                        ['file', t('File'), FileText],
                                        ['url', t('Web page'), Globe],
                                        ['text', t('Text'), Type],
                                    ].map(([k, l, I]) => {
                                        const Icon = I as typeof FileText;

                                        return (
                                            <button key={k as string} type="button" role="tab" aria-selected={kind === k} onClick={() => setKind(k as 'file')} className={cn('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm', kind === k ? 'bg-accent font-medium' : 'text-muted-foreground')}>
                                                <Icon className="size-4" />
                                                {l as string}
                                            </button>
                                        );
                                    })}
                                </div>
                                {kind === 'file' && <Input type="file" accept=".pdf,.docx,.txt,.md,.csv" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} aria-label={t('File')} />}
                                {kind === 'url' && <Input type="url" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} placeholder="https://yourshop.com/faq" aria-label={t('Web page')} />}
                                {kind === 'text' && (
                                    <>
                                        <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('Title, e.g. Delivery & returns')} aria-label={t('Title')} />
                                        <Textarea rows={5} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} placeholder={t('Paste prices, timings, policies, FAQs…')} aria-label={t('Text')} />
                                    </>
                                )}
                                <InputError message={form.errors.file ?? form.errors.url ?? form.errors.text ?? form.errors.type} />
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs text-muted-foreground">{t('PDF, Word, text files up to 20 MB, public web pages, or pasted text.')}</p>
                                    <Button type="submit" variant="ai" size="sm" disabled={form.processing}>
                                        <Upload className="size-3.5" />
                                        {t('Add')}
                                    </Button>
                                </div>
                            </form>
                        )}
                        {sources.length === 0 ? (
                            <EmptyState icon={BookOpen} title={t('No knowledge yet')} description={t('Add your price list, FAQ or policies. The AI answers only from what you add here.')} />
                        ) : (
                            <ul className="grid gap-2">
                                {sources.map((s) => (
                                    <li key={s.id} className="flex items-center gap-3 rounded-xl border bg-card/80 px-4 py-3 text-sm">
                                        {s.type === 'url' ? <Globe className="size-4 text-muted-foreground" /> : s.type === 'text' ? <Type className="size-4 text-muted-foreground" /> : <FileText className="size-4 text-muted-foreground" />}
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{s.name}</span>
                                            <span className="text-xs text-muted-foreground">
                                                {s.status === 'ready' ? t(':n passages · :c characters', { n: s.chunks, c: s.characters.toLocaleString() }) : s.status === 'failed' ? s.error : t('Reading…')} · {relativeTime(s.created_at, locale)}
                                            </span>
                                        </span>
                                        <Badge variant={s.status === 'ready' ? 'brand' : s.status === 'failed' ? 'destructive' : 'outline'}>{s.status === 'ready' ? t('Ready') : s.status === 'failed' ? t('Failed') : t('Processing')}</Badge>
                                        {canManage && (
                                            <>
                                                {s.status === 'failed' && (
                                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => router.post(`/ai/knowledge/${s.id}/retry`, {}, { preserveScroll: true })} aria-label={t('Retry')}>
                                                        <RotateCcw className="size-4" />
                                                    </Button>
                                                )}
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Remove ":name" from the knowledge base?', { name: s.name })) && router.delete(`/ai/knowledge/${s.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: s.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <aside className="grid h-fit gap-4">
                        <section className="grid gap-3 rounded-2xl border-gradient-ai p-5 shadow-soft">
                            <h2 className="font-medium">{t('Try it')}</h2>
                            <form onSubmit={test} className="grid gap-2">
                                <Textarea rows={2} value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Ask what a customer would ask…')} aria-label={t('Question')} />
                                <Button type="submit" variant="ai" size="sm" disabled={testing || !q.trim() || !!status.reason}>
                                    {testing ? <Loader2 className="size-3.5 animate-spin" /> : <Sparkles className="size-3.5" />}
                                    {t('Ask the AI')}
                                </Button>
                            </form>
                            {err && <p className="text-xs text-destructive-foreground">{err}</p>}
                            {answer && (
                                <div className="grid gap-2 text-sm">
                                    {answer.reply ? <p className="rounded-xl bg-[#d9fdd3] px-3 py-2 whitespace-pre-wrap text-[#111b21] dark:bg-[#005c4b] dark:text-white">{answer.reply}</p> : <p className="text-muted-foreground">{t('No answer — this would be handed to your team.')}</p>}
                                    <p className="text-xs text-muted-foreground">{t('Confidence: :c%', { c: Math.round(answer.confidence * 100) })}</p>
                                    {answer.sources.length > 0 && (
                                        <details className="text-xs text-muted-foreground">
                                            <summary>{t('Based on :n passages', { n: answer.sources.length })}</summary>
                                            {answer.sources.map((s, i) => (
                                                <p key={i} className="mt-1 line-clamp-3 border-l-2 pl-2">
                                                    {s}
                                                </p>
                                            ))}
                                        </details>
                                    )}
                                </div>
                            )}
                        </section>
                        <section className="grid gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft">
                            <h2 className="font-medium">{t('Where AI works')}</h2>
                            <ul className="grid gap-1.5 text-muted-foreground">
                                <li>
                                    • <Link href="/automation/replies" className="text-ai underline">{t('Auto-reply per number')}</Link> {t('(persona, tone, language, handoff threshold)')}
                                </li>
                                <li>• {t('AI button in Templates, Quick Send and Live Chat (rewrite, shorten, translate, Hinglish)')}</li>
                                <li>• {t('Chat summary on each contact profile')}</li>
                                <li>
                                    • <Link href="/flows" className="text-ai underline">{t('AI reply step in chatbot flows')}</Link>
                                </li>
                            </ul>
                            {byPurpose.length > 0 && (
                                <dl className="mt-2 grid gap-1 border-t pt-2 text-xs">
                                    {byPurpose.map((b) => (
                                        <div key={b.purpose} className="flex justify-between">
                                            <dt className="text-muted-foreground">{purpose[b.purpose] ?? b.purpose}</dt>
                                            <dd className="tabular">{t(':calls calls · :tokens tokens', { calls: b.calls, tokens: Number(b.tokens).toLocaleString() })}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </section>
                    </aside>
                </div>
            </PageBody>
        </>
    );
}

AiPage.layout = { breadcrumbs: [{ title: 'AI assistant', href: '/ai' }] };
