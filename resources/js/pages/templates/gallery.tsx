import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Braces, ImageIcon, LayoutTemplate, ListOrdered, MessageSquareText, Search, Sparkles, Workflow } from 'lucide-react';
import { useMemo, useState } from 'react';
import { WhatsAppPreview } from '@/components/messaging/whatsapp-preview';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FilterChips } from '@/components/ui/filter-chips';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { renderTemplate, SAMPLE_VARS, waFormat } from '@/lib/template';
import { cn } from '@/lib/utils';

type Lang = 'en' | 'hi' | 'hinglish';
type TplContent = { body?: string | null; payload?: { question?: string; options?: string[]; selectable?: number } };
type FlowContent = { keywords: string[]; steps: { type: string; text: string; options: string[] }[] };
type Item = {
    id: number; kind: 'template' | 'flow'; slug: string; industry: string; category: string; title: string; description: string | null;
    type: string; media_type: string | null; format: 'message' | 'media' | 'poll'; languages: Lang[]; variables: string[]; uses: number;
    content: Record<string, TplContent | FlowContent>;
};
type Props = {
    tab: 'templates' | 'flows'; items: Item[]; industries: Record<string, string>; categories: Record<string, string>;
    languages: Record<Lang, string>; defaultLang: Lang; canManage: boolean; flowsAllowed: boolean;
};

const FORMAT_ICON = { message: MessageSquareText, media: ImageIcon, poll: BarChart3 } as const;
const VARS = { ...SAMPLE_VARS };

function isMenu(i: Item) {
    return i.category === 'menu' && i.format === 'message';
}

function bodyOf(item: Item, lang: Lang): TplContent {
    return (item.content[lang] ?? item.content.en ?? {}) as TplContent;
}

export default function Gallery({ tab, items, industries, categories, languages, defaultLang, canManage, flowsAllowed }: Props) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const [lang, setLang] = useState<Lang>(defaultLang);
    const [industry, setIndustry] = useState('any');
    const [category, setCategory] = useState<string | null>(null);
    const [format, setFormat] = useState<string | null>(null);
    const [open, setOpen] = useState<Item | null>(null);
    const [busy, setBusy] = useState(false);
    const flows = tab === 'flows';

    const filtered = useMemo(() => {
        const needle = q.trim().toLowerCase();

        return items.filter((i) => {
            if (industry !== 'any' && i.industry !== industry && !(industry !== 'all' && i.industry === 'all')) return false;
            if (category && i.category !== category) return false;
            if (format === 'menu' ? !isMenu(i) : format && i.format !== format) return false;
            if (!needle) return true;
            const hay = [i.title, t(i.title), i.description ?? '', industries[i.industry], t(industries[i.industry] ?? ''), categories[i.category], JSON.stringify(i.content)].join(' ').toLowerCase();

            return hay.includes(needle);
        });
    }, [items, q, industry, category, format, industries, categories, t]);

    const usedCategories = useMemo(() => Object.keys(categories).filter((c) => items.some((i) => i.category === c)), [items, categories]);
    const use = (item: Item) => {
        setBusy(true);
        router.post(item.kind === 'flow' ? `/flows/gallery/${item.id}/use` : `/templates/gallery/${item.id}/use`, { lang }, { onFinish: () => setBusy(false) });
    };
    const disabledUse = !canManage || (flows && !flowsAllowed);

    return (
        <>
            <Head title={flows ? t('Flow gallery') : t('Template gallery')} />
            <PageBody>
                <PageHeader
                    icon={flows ? Workflow : LayoutTemplate}
                    tone="violet"
                    title={flows ? t('Flow gallery') : t('Template gallery')}
                    description={flows ? t('Ready-made chatbot flows: copy one, adjust the texts and publish.') : t('Ready-made messages for your industry and festivals, in English, Hindi and Hinglish. Use one to copy it to your templates.')}
                    stats={[{ label: flows ? t('Flows') : t('Templates'), value: items.length }, ...(!flows ? [{ label: t('Industries'), value: Object.keys(industries).length - 1 }, { label: t('Languages'), value: 3 }] : [])]}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={flows ? '/flows' : '/templates'}>{flows ? t('My flows') : t('My templates')}</Link>
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label={t('Gallery')}>
                    {(['templates', 'flows'] as const).map((k) => (
                        <Link key={k} role="tab" aria-selected={tab === k} href={k === 'flows' ? '/templates/gallery?tab=flows' : '/templates/gallery'} className={cn('inline-flex h-9 items-center gap-2 rounded-full border px-4 text-sm font-medium transition-colors', tab === k ? 'border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand' : 'text-muted-foreground hover:bg-accent hover:text-foreground')}>
                            {k === 'flows' ? <Workflow className="size-4" /> : <LayoutTemplate className="size-4" />}
                            {k === 'flows' ? t('Flows') : t('Message templates')}
                        </Link>
                    ))}
                </div>

                <div className="grid gap-3 rounded-2xl border bg-card/70 p-3 shadow-soft">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative min-w-56 flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={flows ? t('Search flows…') : t('Search templates, e.g. diwali, appointment, sale…')} className="pl-9" aria-label={t('Search')} data-test="gallery-search" />
                        </div>
                        {!flows && (
                            <Select value={industry} onValueChange={setIndustry}>
                                <SelectTrigger className="w-52" aria-label={t('Industry')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="any">{t('All industries')}</SelectItem>
                                    {Object.entries(industries).filter(([k]) => k !== 'all').map(([k, v]) => <SelectItem key={k} value={k}>{t(v)}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        )}
                        <Select value={lang} onValueChange={(v) => setLang(v as Lang)}>
                            <SelectTrigger className="w-36" aria-label={t('Language')}><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {(Object.entries(languages) as [Lang, string][]).filter(([k]) => !flows || k !== 'hinglish').map(([k, v]) => <SelectItem key={k} value={k}>{v}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    {!flows && (
                        <>
                            <FilterChips label={t('Use case')} value={category} onChange={setCategory} chips={[{ value: null, label: t('All') }, ...usedCategories.map((c) => ({ value: c, label: t(categories[c]), count: items.filter((i) => i.category === c).length }))]} />
                            <FilterChips label={t('Format')} value={format} onChange={setFormat} chips={[{ value: null, label: t('Any format') }, { value: 'message', label: t('Text') }, { value: 'media', label: t('With media') }, { value: 'poll', label: t('Poll') }, { value: 'menu', label: t('Numbered menu') }]} />
                        </>
                    )}
                </div>

                {flows && !flowsAllowed && <p className="rounded-xl border bg-muted/50 p-3 text-sm text-muted-foreground">{t('Your plan does not include the flow builder. You can browse the gallery; upgrade to use a flow.')}</p>}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-test="gallery-grid">
                    {filtered.map((item) => (flows ? <FlowCard key={item.id} item={item} lang={lang} onOpen={() => setOpen(item)} /> : <TemplateCard key={item.id} item={item} lang={lang} industries={industries} onOpen={() => setOpen(item)} />))}
                </div>
                {filtered.length === 0 && (
                    <div className="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                        {t('Nothing matches. Try another word or clear the filters.')}
                    </div>
                )}
            </PageBody>

            <Dialog open={!!open} onOpenChange={(v) => !v && setOpen(null)}>
                {open && (
                    <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle>{t(open.title)}</DialogTitle>
                            <DialogDescription>
                                {open.description ? t(open.description) : `${t(industries[open.industry] ?? '')} · ${t(categories[open.category] ?? '')}`}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {open.languages.map((l) => (
                                <button key={l} type="button" onClick={() => setLang(l)} aria-pressed={lang === l} className={cn('h-7 rounded-full border px-3 text-xs font-medium', lang === l ? 'border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand' : 'text-muted-foreground hover:bg-accent')}>
                                    {languages[l]}
                                </button>
                            ))}
                        </div>
                        {open.kind === 'flow' ? <FlowPreview content={(open.content[lang] ?? open.content.en) as FlowContent} /> : <TemplatePreview item={open} lang={lang} />}
                        {open.variables.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                <Braces className="size-3.5" />
                                {t('Variables')}:
                                {open.variables.map((v) => <code key={v} className="rounded bg-muted px-1.5 py-0.5">{`{{${v}}}`}</code>)}
                            </div>
                        )}
                        <DialogFooter className="items-center gap-2 sm:justify-between">
                            <span className="text-xs text-muted-foreground">
                                {open.kind === 'flow' ? t('Creates a draft flow you can edit before publishing.') : open.media_type ? t('Opens the editor so you can pick your :media, then save.', { media: t(open.media_type) }) : t('Copies it to your templates. Custom fields fill in per contact.')}
                            </span>
                            <Button variant={open.kind === 'flow' ? 'ai' : 'gradient'} disabled={disabledUse || busy} onClick={() => use(open)} data-test="gallery-use">
                                <Sparkles />
                                {open.kind === 'flow' ? t('Use flow') : t('Use template')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                )}
            </Dialog>
        </>
    );
}

function TemplateCard({ item, lang, industries, onOpen }: { item: Item; lang: Lang; industries: Record<string, string>; onOpen: () => void }) {
    const { t } = useTrans();
    const c = bodyOf(item, lang);
    const Icon = isMenu(item) ? ListOrdered : FORMAT_ICON[item.format];
    const text = item.format === 'poll' ? `📊 ${c.payload?.question ?? ''}\n${(c.payload?.options ?? []).map((o) => `○ ${o}`).join('\n')}` : renderTemplate(c.body, VARS, () => 0);

    return (
        <button type="button" onClick={onOpen} className="group grid content-start gap-3 rounded-2xl border bg-card/80 p-4 text-left shadow-soft transition hover:-translate-y-0.5 hover:border-[color-mix(in_oklab,var(--primary)_40%,transparent)] focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none" data-test="gallery-card">
            <div className="flex items-start gap-2">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                    <Icon className="size-4" />
                </span>
                <div className="grid min-w-0 flex-1">
                    <span className="truncate text-sm font-semibold">{t(item.title)}</span>
                    <span className="truncate text-xs text-muted-foreground">{t(industries[item.industry] ?? '')}</span>
                </div>
                {item.media_type && <Badge variant="muted" className="capitalize">{t(item.media_type)}</Badge>}
            </div>
            <p className="line-clamp-4 rounded-xl bg-muted/50 p-3 text-xs leading-relaxed whitespace-pre-line" dangerouslySetInnerHTML={{ __html: waFormat(text) }} />
            <span className="text-xs font-medium text-brand opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">{t('Preview & use')} →</span>
        </button>
    );
}

function TemplatePreview({ item, lang }: { item: Item; lang: Lang }) {
    const c = bodyOf(item, lang);
    const text = renderTemplate(c.body, VARS, () => 0);
    const type = item.format === 'poll' ? 'poll' : (item.media_type ?? 'text');

    return (
        <div className="rounded-2xl bg-[#efeae2] p-3 dark:bg-[#0b141a]">
            <WhatsAppPreview content={{ type, text, media: null, poll: item.format === 'poll' ? c.payload : undefined }} />
        </div>
    );
}

function FlowCard({ item, lang, onOpen }: { item: Item; lang: Lang; onOpen: () => void }) {
    const { t } = useTrans();
    const c = (item.content[lang] ?? item.content.en) as FlowContent;

    return (
        <button type="button" onClick={onOpen} className="group grid content-start gap-3 rounded-2xl border bg-card/80 p-4 text-left shadow-soft transition hover:-translate-y-0.5 hover:border-[color-mix(in_oklab,var(--primary)_40%,transparent)] focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none" data-test="gallery-card">
            <div className="flex items-center gap-2">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                    <Workflow className="size-4" />
                </span>
                <span className="flex-1 truncate text-sm font-semibold">{t(item.title)}</span>
                <Badge variant="muted">{t(':n steps', { n: c.steps.length })}</Badge>
            </div>
            {item.description && <p className="text-xs text-muted-foreground">{t(item.description)}</p>}
            <div className="flex flex-wrap gap-1">
                {c.keywords.slice(0, 4).map((k) => <code key={k} className="rounded bg-muted px-1.5 py-0.5 text-[11px]">{k}</code>)}
            </div>
        </button>
    );
}

function FlowPreview({ content }: { content: FlowContent }) {
    const { t } = useTrans();

    return (
        <div className="grid gap-2 rounded-2xl bg-[#efeae2] p-3 text-sm dark:bg-[#0b141a]">
            <span className="w-fit max-w-[80%] justify-self-end rounded-lg bg-[#d9fdd3] px-2.5 py-1.5 text-[#111b21] shadow-sm">{content.keywords[0] ?? 'hi'}</span>
            {content.steps.map((s, i) => (
                <div key={i} className="grid w-fit max-w-[85%] gap-1 rounded-lg bg-white px-2.5 py-1.5 text-[#111b21] shadow-sm dark:bg-[#202c33] dark:text-[#e9edef]">
                    <span className="whitespace-pre-line" dangerouslySetInnerHTML={{ __html: waFormat(renderTemplate(s.text, VARS, () => 0)) }} />
                    {s.options.length > 0 && <span className="text-xs whitespace-pre-line opacity-80">{s.options.map((o, n) => `${n + 1}. ${o}`).join('\n')}</span>}
                    {s.type === 'question' && <span className="text-[10px] tracking-wide uppercase opacity-60">{t('Waits for a reply')}</span>}
                    {s.type === 'handoff' && <span className="text-[10px] tracking-wide uppercase opacity-60">{t('Hands over to your team')}</span>}
                </div>
            ))}
        </div>
    );
}

Gallery.layout = (props: Props) => ({
    breadcrumbs: [{ title: 'Templates', href: '/templates' }, { title: props.tab === 'flows' ? 'Flow gallery' : 'Template gallery', href: '/templates/gallery' }],
});
