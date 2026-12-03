import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Eye, RotateCcw, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import InputError from '@/components/input-error';
import { PageBody } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type Version = { title: string; summary: string; body: string; hidden: boolean; edited: boolean; has_file: boolean; updated_at: string | null };
type Props = { slug: string; meta: { section: string; minutes: number; level: string; app: string }; versions: Record<'en' | 'hi', Version>; feedback: { helpful: boolean; comment: string | null; locale: string; source: string; created_at: string }[] };

function Editor({ slug, locale, v }: { slug: string; locale: 'en' | 'hi'; v: Version }) {
    const { t } = useTrans();
    const ask = useAsk();
    const form = useForm({ title: v.title, summary: v.summary, body: v.body, hidden: v.hidden });
    const [preview, setPreview] = useState<string | null>(null);
    const [err, setErr] = useState<string | null>(null);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/admin/help-centre/${slug}/${locale}`, { preserveScroll: true });
    };
    const showPreview = async () => {
        const r = await postJson<{ html: string }>('/admin/help-centre/preview', { body: form.data.body, locale });
        if (r.ok) {
            setPreview(r.data.html);
            setErr(null);
        } else setErr(firstError(r.data, t('Preview failed.')));
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-center gap-2">
                {v.edited ? <Badge variant="outline">{t('Edited by an admin')}</Badge> : <Badge variant="outline">{t('Default text')}</Badge>}
                {!v.has_file && <Badge variant="outline">{t('No file for this language: shows English until you save')}</Badge>}
                {locale === 'en' && (
                    <label className="ml-auto flex items-center gap-2 text-sm"><Switch checked={form.data.hidden} onCheckedChange={(c) => form.setData('hidden', c)} />{t('Hide this guide (all languages)')}</label>
                )}
            </div>
            <div className="grid gap-2"><Label htmlFor={`t-${locale}`}>{t('Title')}</Label><Input id={`t-${locale}`} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required maxLength={160} /><InputError message={form.errors.title} /></div>
            <div className="grid gap-2"><Label htmlFor={`s-${locale}`}>{t('Summary')}</Label><Input id={`s-${locale}`} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} maxLength={300} /></div>
            <div className="grid gap-2">
                <Label htmlFor={`b-${locale}`}>{t('Text (Markdown)')}</Label>
                <Textarea id={`b-${locale}`} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} rows={24} className="font-mono text-xs leading-relaxed" />
                <p className="text-xs text-muted-foreground">{t('Headings start with ##, steps with "1.", images ![alt](/docs/img/...). Tips: > [!TIP], > [!WARNING]. Write :app for the product name.')}</p>
                <InputError message={form.errors.body} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" variant="gradient" disabled={form.processing}><Save />{t('Save')}</Button>
                <Button type="button" variant="outline" onClick={showPreview}><Eye />{t('Preview')}</Button>
                {v.edited && <Button type="button" variant="outline" onClick={() => ask(t('Reset this guide to the default text?'), () => router.delete(`/admin/help-centre/${slug}/${locale}`, { preserveScroll: true }), { description: t('Your edits in this language are removed. The original text from the app comes back.') })}><RotateCcw />{t('Reset to default')}</Button>}
            </div>
            {err && <p className="text-sm text-destructive">{err}</p>}
            {preview !== null && <div className="docs-prose rounded-2xl border p-4" dangerouslySetInnerHTML={{ __html: preview }} />}
        </form>
    );
}

/** Admin → Help centre → one guide: English and Hindi text side by side in tabs, plus its feedback. */
export default function HelpCentreEdit({ slug, meta, versions, feedback }: Props) {
    const { t } = useTrans();
    const [tab, setTab] = useState<'en' | 'hi'>('en');

    return (
        <>
            <Head title={versions.en.title} />
            <PageBody>
                <Link href="/admin/help-centre" className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Help centre')}</Link>
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-2xl font-semibold">{versions.en.title}</h1>
                    <Badge variant="outline">{meta.section}</Badge><Badge variant="outline">{t(':n min', { n: meta.minutes })}</Badge><Badge variant="outline">{meta.level}</Badge>
                    <Button size="sm" variant="outline" className="ml-auto" asChild><a href={`/docs/${slug}${tab === 'hi' ? '?lang=hi' : ''}`} target="_blank" rel="noreferrer">{t('View live')}</a></Button>
                </div>
                <div className="flex gap-1" role="tablist">
                    {(['en', 'hi'] as const).map((l) => <button key={l} type="button" role="tab" aria-selected={tab === l} onClick={() => setTab(l)} className={cn('rounded-full px-4 py-1.5 text-sm', tab === l ? 'bg-accent font-medium' : 'text-muted-foreground')}>{l === 'en' ? 'English' : 'हिन्दी'}</button>)}
                </div>
                <Editor key={`${tab}-${versions[tab].updated_at}`} slug={slug} locale={tab} v={versions[tab]} />
                <section className="grid gap-2">
                    <h2 className="font-semibold">{t('Feedback on this guide')}</h2>
                    {feedback.length === 0 && <p className="text-sm text-muted-foreground">{t('No votes yet.')}</p>}
                    <ul className="grid gap-1 text-sm">
                        {feedback.map((f, i) => <li key={i} className="rounded-lg border px-3 py-2">{f.helpful ? '👍' : '👎'} <span className="text-xs text-muted-foreground">{f.locale.toUpperCase()} · {f.source} · {new Date(f.created_at).toLocaleDateString()}</span>{f.comment && <p className="mt-1 whitespace-pre-wrap">{f.comment}</p>}</li>)}
                    </ul>
                </section>
            </PageBody>
        </>
    );
}

HelpCentreEdit.layout = { breadcrumbs: [{ title: 'Help centre', href: '/admin/help-centre' }] };
