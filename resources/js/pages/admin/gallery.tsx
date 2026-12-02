import { Head, Link, router, useForm } from '@inertiajs/react';
import { Eye, EyeOff, LayoutTemplate, Pencil, Plus, RefreshCw, Search, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { useAsk } from '@/components/admin/confirm-dialog';
import { cn } from '@/lib/utils';

type Lang = 'en' | 'hi' | 'hinglish';
type LangContent = { body?: string | null; payload?: { question?: string; options?: string[] } };
type Item = {
    id: number; kind: 'template' | 'flow'; slug: string; industry: string; category: string; title: string; description: string | null; type: string;
    media_type: string | null; format: 'message' | 'media' | 'poll'; languages: Lang[]; uses: number; is_active: boolean; is_builtin: boolean; content: Record<string, LangContent> | null;
};
type Props = { kind: 'template' | 'flow'; items: Item[]; counts: Record<string, number>; industries: Record<string, string>; categories: Record<string, string>; languages: Record<Lang, string> };

function Editor({ item, kind, industries, categories, languages, onClose }: { item: Item | null; kind: Props['kind']; industries: Props['industries']; categories: Props['categories']; languages: Props['languages']; onClose: () => void }) {
    const { t } = useTrans();
    const langs = Object.keys(languages) as Lang[];
    const c = (l: Lang) => item?.content?.[l];
    const form = useForm({
        title: item?.title ?? '',
        description: item?.description ?? '',
        industry: item?.industry ?? 'all',
        category: item?.category ?? 'welcome',
        format: item?.format ?? 'message',
        media_type: item?.media_type ?? 'image',
        is_active: item?.is_active ?? true,
        content: Object.fromEntries(langs.map((l) => [l, { body: c(l)?.body ?? '', question: c(l)?.payload?.question ?? '', options: (c(l)?.payload?.options ?? []).join('\n') }])) as Record<Lang, { body: string; question: string; options: string }>,
    });
    const err = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            media_type: d.format === 'media' ? d.media_type : null,
            content: Object.fromEntries(langs.map((l) => [l, { body: d.content[l].body, question: d.content[l].question, options: d.content[l].options.split('\n') }])),
        }));
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (item) form.patch(`/admin/gallery/${item.id}`, opts);
        else form.post('/admin/gallery', opts);
    };
    const setLang = (l: Lang, key: 'body' | 'question' | 'options', v: string) => form.setData('content', { ...form.data.content, [l]: { ...form.data.content[l], [key]: v } });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92svh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{item ? t('Edit gallery item') : t('New gallery template')}</DialogTitle>
                    <DialogDescription>{t('Every workspace sees active items in the gallery. Use {{first_name|there}} style variables.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="g-title">{t('Title')}</Label>
                        <Input id="g-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                        <InputError message={form.errors.title} />
                    </div>
                    {kind === 'flow' && (
                        <div className="grid gap-2">
                            <Label htmlFor="g-desc">{t('Description')}</Label>
                            <Textarea id="g-desc" rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        </div>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>{t('Industry')}</Label>
                            <Select value={form.data.industry} onValueChange={(v) => form.setData('industry', v)}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>{Object.entries(industries).map(([k, v]) => <SelectItem key={k} value={k}>{t(v)}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Use case')}</Label>
                            <Select value={form.data.category} onValueChange={(v) => form.setData('category', v)}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>{Object.entries(categories).map(([k, v]) => <SelectItem key={k} value={k}>{t(v)}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                    </div>
                    {kind === 'template' && (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>{t('Format')}</Label>
                                    <Select value={form.data.format} onValueChange={(v) => form.setData('format', v as Item['format'])}>
                                        <SelectTrigger><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="message">{t('Text')}</SelectItem>
                                            <SelectItem value="media">{t('With media')}</SelectItem>
                                            <SelectItem value="poll">{t('Poll')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                {form.data.format === 'media' && (
                                    <div className="grid gap-2">
                                        <Label>{t('Media placeholder')}</Label>
                                        <Select value={form.data.media_type} onValueChange={(v) => form.setData('media_type', v)}>
                                            <SelectTrigger><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="image">{t('image')}</SelectItem>
                                                <SelectItem value="video">{t('video')}</SelectItem>
                                                <SelectItem value="document">{t('document')}</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                )}
                            </div>
                            {langs.map((l) => (
                                <fieldset key={l} className="grid gap-2 rounded-xl border p-3">
                                    <legend className="px-1 text-xs font-medium text-muted-foreground">{languages[l]}{l === 'en' && ' *'}</legend>
                                    {form.data.format === 'poll' ? (
                                        <>
                                            <Input value={form.data.content[l].question} onChange={(e) => setLang(l, 'question', e.target.value)} placeholder={t('Question')} aria-label={`${t('Question')} (${languages[l]})`} />
                                            <Textarea rows={3} value={form.data.content[l].options} onChange={(e) => setLang(l, 'options', e.target.value)} placeholder={t('One option per line')} aria-label={`${t('Options')} (${languages[l]})`} />
                                            <InputError message={err[`content.${l}.question`]} />
                                        </>
                                    ) : (
                                        <>
                                            <Textarea rows={4} value={form.data.content[l].body} onChange={(e) => setLang(l, 'body', e.target.value)} aria-label={`${t('Message')} (${languages[l]})`} />
                                            <InputError message={err[`content.${l}.body`]} />
                                        </>
                                    )}
                                </fieldset>
                            ))}
                        </>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', !!v)} />
                        {t('Show in the gallery')}
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={form.processing}>{form.processing && <Spinner />}{t('Save')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminGallery({ kind, items, counts, industries, categories, languages }: Props) {
    const ask = useAsk();
    const { t } = useTrans();
    const [editing, setEditing] = useState<Item | null | 'new'>(null);
    const [q, setQ] = useState('');
    const [industry, setIndustry] = useState('any');
    const shown = useMemo(() => items.filter((i) => (industry === 'any' || i.industry === industry) && (!q || `${i.title} ${i.slug} ${JSON.stringify(i.content ?? '')}`.toLowerCase().includes(q.toLowerCase()))), [items, q, industry]);
    const opts = { preserveScroll: true };

    return (
        <>
            <Head title={t('Template gallery')} />
            <PageBody>
                <PageHeader
                    icon={LayoutTemplate}
                    tone="violet"
                    title={t('Template gallery')}
                    description={t('Ready-made templates and flows every workspace can copy. Built-in items can be edited or hidden; add your own templates too.')}
                    stats={[{ label: t('Templates'), value: counts.template ?? 0 }, { label: t('Flows'), value: counts.flow ?? 0 }, { label: t('Hidden'), value: items.filter((i) => !i.is_active).length }]}
                    actions={
                        <>
                            <Button variant="outline" onClick={() => router.post('/admin/gallery/sync', {}, opts)}>
                                <RefreshCw />
                                {t('Sync built-ins')}
                            </Button>
                            {kind === 'template' && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus />
                                    {t('New template')}
                                </Button>
                            )}
                        </>
                    }
                />
                <div className="flex flex-wrap items-center gap-2">
                    {(['template', 'flow'] as const).map((k) => (
                        <Link key={k} href={`/admin/gallery?kind=${k}`} className={cn('inline-flex h-9 items-center rounded-full border px-4 text-sm font-medium', kind === k ? 'border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand' : 'text-muted-foreground hover:bg-accent')}>
                            {k === 'flow' ? t('Flows') : t('Message templates')}
                        </Link>
                    ))}
                    <div className="relative ml-auto w-full sm:w-64">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search…')} className="pl-9" aria-label={t('Search')} />
                    </div>
                    <Select value={industry} onValueChange={setIndustry}>
                        <SelectTrigger className="w-48" aria-label={t('Industry')}><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="any">{t('All industries')}</SelectItem>
                            {Object.entries(industries).map(([k, v]) => <SelectItem key={k} value={k}>{t(v)}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                    <table className="w-full min-w-[44rem] text-sm">
                        <thead className="text-xs text-muted-foreground">
                            <tr className="border-b">
                                <th className="px-4 py-2 text-left font-medium">{t('Title')}</th>
                                <th className="px-4 py-2 text-left font-medium">{t('Industry')}</th>
                                <th className="px-4 py-2 text-left font-medium">{t('Use case')}</th>
                                <th className="px-4 py-2 text-left font-medium">{t('Languages')}</th>
                                <th className="px-4 py-2 text-right font-medium">{t('Uses')}</th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {shown.map((i) => (
                                <tr key={i.id} className={cn('border-b last:border-0', !i.is_active && 'opacity-55')}>
                                    <td className="px-4 py-2">
                                        <span className="font-medium">{i.title}</span>
                                        <span className="ml-2 inline-flex gap-1 align-middle">
                                            {i.format !== 'message' && <Badge variant="muted">{i.format === 'media' ? t(i.media_type ?? 'image') : t('Poll')}</Badge>}
                                            {!i.is_builtin && <Badge variant="brand">{t('Custom')}</Badge>}
                                            {!i.is_active && <Badge variant="warning">{t('Hidden')}</Badge>}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2 text-muted-foreground">{t(industries[i.industry] ?? i.industry)}</td>
                                    <td className="px-4 py-2 text-muted-foreground">{t(categories[i.category] ?? i.category)}</td>
                                    <td className="px-4 py-2 text-xs text-muted-foreground uppercase">{i.languages.join(' · ')}</td>
                                    <td className="px-4 py-2 text-right tabular">{i.uses}</td>
                                    <td className="px-2 py-1 text-right whitespace-nowrap">
                                        <Button size="icon" variant="ghost" aria-label={i.is_active ? t('Hide') : t('Show')} onClick={() => router.patch(`/admin/gallery/${i.id}`, { is_active: !i.is_active }, opts)}>
                                            {i.is_active ? <EyeOff /> : <Eye />}
                                        </Button>
                                        <Button size="icon" variant="ghost" aria-label={t('Edit')} onClick={() => setEditing(i)}>
                                            <Pencil />
                                        </Button>
                                        {!i.is_builtin && (
                                            <Button size="icon" variant="ghost" aria-label={t('Delete')} onClick={() => ask(t('Delete this gallery template?'), () => router.delete(`/admin/gallery/${i.id}`, opts))}>
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </PageBody>
            {editing && <Editor item={editing === 'new' ? null : editing} kind={kind} industries={industries} categories={categories} languages={languages} onClose={() => setEditing(null)} />}
        </>
    );
}

AdminGallery.layout = { breadcrumbs: [{ title: 'Template gallery', href: '/admin/gallery' }] };
