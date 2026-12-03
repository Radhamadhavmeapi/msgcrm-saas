import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    Bot,
    Check,
    CheckCircle2,
    ChevronDown,
    Clock,
    Code2,
    Copy,
    HelpCircle,
    KanbanSquare,
    LifeBuoy,
    Mail,
    Menu,
    MessageCircle,
    MessagesSquare,
    QrCode,
    Rocket,
    Search,
    Send,
    Settings,
    Smartphone,
    Store,
    ThumbsDown,
    ThumbsUp,
    Users,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

export type HelpSection = { id: string; title: string; icon: string };
export type HelpIndexItem = { slug: string; section: string; order: number; minutes: number; level: 'beginner' | 'intermediate' | 'advanced'; app: string; path: number | null; title: string; summary: string };
type Ref = { slug: string; title: string };
export type HelpArticleFull = HelpIndexItem & {
    section_title: string;
    html: string;
    toc: { id: string; text: string; level: number }[];
    edited: boolean;
    fallback: boolean;
    next: Ref[];
    journey: { step: number; total: number; prev: Ref | null; next: Ref | null; steps: Ref[] } | null;
};
export type HelpSupport = { email?: string | null; whatsapp?: string | null };

const ICONS: Record<string, LucideIcon> = { rocket: Rocket, users: Users, kanban: KanbanSquare, send: Send, messages: MessagesSquare, bot: Bot, smartphone: Smartphone, qr: QrCode, code: Code2, settings: Settings, store: Store, help: HelpCircle };
const DONE_KEY = 'help:done';

function readDone(): string[] {
    try {
        return JSON.parse(localStorage.getItem(DONE_KEY) ?? '[]');
    } catch {
        return [];
    }
}

/** Where links go: public docs keep ?lang=hi, the in-app Help keeps ?lang only when it was chosen on this page. */
export function useHelpLinks(base: 'docs' | 'help') {
    const { locale } = useTrans();
    const explicit = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('lang') : null;
    const suffix = base === 'docs' ? (locale === 'hi' ? '?lang=hi' : '') : explicit ? `?lang=${explicit}` : '';

    return {
        home: `/${base}${suffix}`,
        to: (slug: string) => `/${base}/${slug}${suffix}`,
    };
}

export function LevelBadge({ level }: { level: HelpIndexItem['level'] }) {
    const { t } = useTrans();
    const tone = { beginner: 'border-emerald-500/40 text-emerald-700 dark:text-emerald-300', intermediate: 'border-amber-500/40 text-amber-700 dark:text-amber-300', advanced: 'border-rose-500/40 text-rose-700 dark:text-rose-300' }[level];

    return <Badge variant="outline" className={cn('rounded-full font-medium', tone)}>{t({ beginner: 'Beginner', intermediate: 'Intermediate', advanced: 'Advanced' }[level])}</Badge>;
}

export function TimeBadge({ minutes }: { minutes: number }) {
    const { t } = useTrans();

    return <Badge variant="outline" className="gap-1 rounded-full font-medium"><Clock className="size-3" />{t(':n min', { n: minutes })}</Badge>;
}

/** Search box with live results from /docs/search (works logged in or out). */
export function HelpSearch({ base, autoFocus, large }: { base: 'docs' | 'help'; autoFocus?: boolean; large?: boolean }) {
    const { t, locale } = useTrans();
    const links = useHelpLinks(base);
    const [q, setQ] = useState('');
    const [results, setResults] = useState<{ slug: string; title: string; section: string; snippet: string }[] | null>(null);
    const [active, setActive] = useState(0);
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const needle = q.trim();
        if (needle.length < 2) {
            setResults(null);

            return;
        }
        const ctrl = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/docs/search?q=${encodeURIComponent(needle)}&lang=${locale}`, { signal: ctrl.signal, headers: { Accept: 'application/json' } })
                .then((r) => r.json())
                .then((d) => {
                    setResults(d.results ?? []);
                    setActive(0);
                })
                .catch(() => {});
        }, 180);

        return () => {
            clearTimeout(timer);
            ctrl.abort();
        };
    }, [q, locale]);

    useEffect(() => {
        const close = (e: MouseEvent) => !box.current?.contains(e.target as Node) && setResults(null);
        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, []);

    const go = (slug: string) => {
        setResults(null);
        setQ('');
        router.visit(links.to(slug));
    };

    return (
        <div ref={box} className="relative w-full" role="search">
            <Search className={cn('pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted-foreground', large ? 'size-5' : 'size-4')} />
            <input
                type="search"
                value={q}
                autoFocus={autoFocus}
                onChange={(e) => setQ(e.target.value)}
                onKeyDown={(e) => {
                    if (!results?.length) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((a) => Math.min(a + 1, results.length - 1));
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((a) => Math.max(a - 1, 0));
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        go(results[active].slug);
                    } else if (e.key === 'Escape') {
                        setResults(null);
                    }
                }}
                placeholder={t('Search the guides, e.g. "QR code" or "import Excel"')}
                aria-label={t('Search the guides')}
                className={cn('w-full rounded-full border bg-background/80 shadow-sm outline-none focus:border-brand focus:ring-2 focus:ring-brand/20', large ? 'h-13 pr-4 pl-11 text-base' : 'h-9 pr-3 pl-9 text-sm')}
                data-test="help-search"
            />
            {results && (
                <div className="absolute inset-x-0 top-full z-30 mt-2 max-h-[60vh] overflow-y-auto rounded-2xl border bg-popover p-1.5 shadow-xl" role="listbox">
                    {results.length === 0 && <p className="px-3 py-4 text-sm text-muted-foreground">{t('No guides found. Try another word, or contact support.')}</p>}
                    {results.map((r, i) => (
                        <button key={r.slug} type="button" role="option" aria-selected={i === active} onMouseEnter={() => setActive(i)} onClick={() => go(r.slug)} className={cn('block w-full rounded-xl px-3 py-2.5 text-left', i === active && 'bg-accent')}>
                            <span className="block text-xs text-muted-foreground">{r.section}</span>
                            <span className="block font-medium">{r.title}</span>
                            <span className="line-clamp-2 block text-xs text-muted-foreground">{r.snippet}</span>
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Left navigation: sections with their guides; the current one is open. */
function Sidebar({ sections, articles, current, base, done, onNavigate }: { sections: HelpSection[]; articles: HelpIndexItem[]; current: string | null; base: 'docs' | 'help'; done: string[]; onNavigate?: () => void }) {
    const { t } = useTrans();
    const links = useHelpLinks(base);
    const currentSection = articles.find((a) => a.slug === current)?.section ?? 'getting-started';
    const [open, setOpen] = useState<string[]>([currentSection]);

    useEffect(() => setOpen((o) => (o.includes(currentSection) ? o : [...o, currentSection])), [currentSection]);

    return (
        <nav aria-label={t('Guides')} className="grid gap-1 text-sm">
            <Link href={links.home} onClick={onNavigate} className={cn('flex items-center gap-2 rounded-lg px-2 py-1.5 font-medium', current === null ? 'bg-accent' : 'hover:bg-accent/60')}><BookOpen className="size-4" />{t('All guides')}</Link>
            {sections.map((s) => {
                const items = articles.filter((a) => a.section === s.id);
                if (!items.length) return null;
                const Icon = ICONS[s.icon] ?? BookOpen;
                const isOpen = open.includes(s.id);

                return (
                    <div key={s.id}>
                        <button type="button" onClick={() => setOpen((o) => (isOpen ? o.filter((x) => x !== s.id) : [...o, s.id]))} className="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left font-medium hover:bg-accent/60" aria-expanded={isOpen}>
                            <Icon className="size-4 text-brand" />
                            <span className="flex-1">{s.title}</span>
                            <ChevronDown className={cn('size-3.5 text-muted-foreground transition-transform', !isOpen && '-rotate-90')} />
                        </button>
                        {isOpen && (
                            <ul className="mt-0.5 mb-1 ml-4 grid gap-0.5 border-l pl-2">
                                {items.map((a) => (
                                    <li key={a.slug}>
                                        <Link href={links.to(a.slug)} onClick={onNavigate} aria-current={a.slug === current ? 'page' : undefined} className={cn('flex items-start gap-1.5 rounded-md px-2 py-1 leading-snug', a.slug === current ? 'bg-brand/10 font-medium text-brand' : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground')}>
                                            {a.path && <span className="mt-0.5 shrink-0 text-[10px] font-semibold tabular-nums">{done.includes(a.slug) ? <Check className="size-3 text-emerald-600" /> : a.path}</span>}
                                            <span>{a.title}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                );
            })}
        </nav>
    );
}

/** "On this page": headings of the guide, the visible one highlighted. */
function Toc({ toc }: { toc: HelpArticleFull['toc'] }) {
    const { t } = useTrans();
    const [active, setActive] = useState<string | null>(null);

    useEffect(() => {
        const els = toc.map((h) => document.getElementById(h.id)).filter(Boolean) as HTMLElement[];
        const io = new IntersectionObserver((entries) => {
            const vis = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
            if (vis) setActive(vis.target.id);
        }, { rootMargin: '-80px 0px -65% 0px' });
        els.forEach((e) => io.observe(e));

        return () => io.disconnect();
    }, [toc]);

    if (toc.length < 2) return null;

    return (
        <nav aria-label={t('On this page')} className="grid gap-1 text-sm">
            <p className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">{t('On this page')}</p>
            {toc.map((h) => (
                <a key={h.id} href={`#${h.id}`} className={cn('rounded-md py-0.5 leading-snug hover:text-foreground', h.level === 3 ? 'pl-3' : '', active === h.id ? 'font-medium text-brand' : 'text-muted-foreground')}>{h.text}</a>
            ))}
        </nav>
    );
}

/** Article body: server HTML + copy buttons on code + click-to-zoom screenshots. */
function Body({ html }: { html: string }) {
    const { t } = useTrans();
    const ref = useRef<HTMLDivElement>(null);
    const [zoom, setZoom] = useState<{ src: string; alt: string } | null>(null);

    useEffect(() => {
        const root = ref.current;
        if (!root) return;
        root.querySelectorAll('pre').forEach((pre) => {
            if (pre.querySelector('.copy-code')) return;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'copy-code absolute top-2 right-2 rounded-md border border-white/15 bg-white/10 px-2 py-1 text-xs text-white/90 hover:bg-white/20';
            btn.textContent = t('Copy');
            btn.addEventListener('click', () => {
                navigator.clipboard?.writeText(pre.querySelector('code')?.textContent ?? pre.textContent ?? '').then(() => {
                    btn.textContent = t('Copied');
                    setTimeout(() => (btn.textContent = t('Copy')), 1500);
                });
            });
            pre.appendChild(btn);
        });
        const onClick = (e: MouseEvent) => {
            const img = (e.target as HTMLElement).closest('img[data-zoom]') as HTMLImageElement | null;
            if (img) setZoom({ src: img.src, alt: img.alt });
        };
        root.addEventListener('click', onClick);

        return () => root.removeEventListener('click', onClick);
    }, [html, t]);

    useEffect(() => {
        if (!zoom) return;
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && setZoom(null);
        document.addEventListener('keydown', esc);

        return () => document.removeEventListener('keydown', esc);
    }, [zoom]);

    return (
        <>
            <div ref={ref} className="docs-prose" dangerouslySetInnerHTML={{ __html: html }} data-test="docs-article-body" />
            {zoom && (
                <div role="dialog" aria-modal="true" aria-label={zoom.alt} className="fixed inset-0 z-50 grid cursor-zoom-out place-items-center bg-black/80 p-4 backdrop-blur-sm" onClick={() => setZoom(null)}>
                    <img src={zoom.src} alt={zoom.alt} className="max-h-full max-w-full rounded-xl shadow-2xl" />
                    <button type="button" className="absolute top-4 right-4 rounded-full bg-white/15 p-2 text-white hover:bg-white/25" aria-label={t('Close')}><X className="size-5" /></button>
                    <p className="absolute inset-x-0 bottom-4 text-center text-sm text-white/85">{zoom.alt}</p>
                </div>
            )}
        </>
    );
}

/** Was this helpful? Yes/No, then an optional comment. Stored for admins (Admin → Help centre). */
function Feedback({ slug, source }: { slug: string; source: 'public' | 'app' }) {
    const { t, locale } = useTrans();
    const key = `help:vote:${slug}`;
    const [vote, setVote] = useState<boolean | null>(null);
    const [comment, setComment] = useState('');
    const [sent, setSent] = useState(false);

    useEffect(() => {
        const v = localStorage.getItem(key);
        setVote(v === null ? null : v === '1');
        setSent(false);
        setComment('');
    }, [key]);

    const send = (helpful: boolean, text?: string) => {
        setVote(helpful);
        localStorage.setItem(key, helpful ? '1' : '0');
        postJson('/docs/feedback', { slug, locale, helpful, source, ...(text !== undefined ? { comment: text } : {}) });
    };

    return (
        <section className="grid gap-3 rounded-2xl border bg-muted/30 p-4" data-test="help-feedback">
            <div className="flex flex-wrap items-center gap-3">
                <p className="font-medium">{t('Was this guide helpful?')}</p>
                <div className="flex gap-2">
                    <Button size="sm" variant={vote === true ? 'default' : 'outline'} onClick={() => send(true)} aria-pressed={vote === true}><ThumbsUp />{t('Yes')}</Button>
                    <Button size="sm" variant={vote === false ? 'default' : 'outline'} onClick={() => send(false)} aria-pressed={vote === false}><ThumbsDown />{t('No')}</Button>
                </div>
                {vote !== null && <span className="text-sm text-muted-foreground">{t('Thanks for telling us!')}</span>}
            </div>
            {vote !== null && !sent && (
                <form className="grid gap-2" onSubmit={(e) => { e.preventDefault(); send(vote, comment.trim()); setSent(true); }}>
                    <label htmlFor={`fb-${slug}`} className="text-sm text-muted-foreground">{vote ? t('Anything we could make clearer? (optional)') : t('What was missing or confusing? (optional)')}</label>
                    <Textarea id={`fb-${slug}`} value={comment} onChange={(e) => setComment(e.target.value)} maxLength={1000} rows={2} />
                    <Button size="sm" variant="outline" type="submit" className="w-fit" disabled={!comment.trim()}>{t('Send')}</Button>
                </form>
            )}
            {sent && <p className="text-sm text-muted-foreground">{t('We read every comment. Thank you.')}</p>}
        </section>
    );
}

/** "Still stuck?" box at the end of each guide. */
function SupportBox({ support, loggedIn }: { support: HelpSupport; loggedIn: boolean }) {
    const { t } = useTrans();
    const wa = support.whatsapp?.replace(/\D/g, '');

    return (
        <section className="flex flex-wrap items-center gap-3 rounded-2xl border p-4">
            <LifeBuoy className="size-6 text-brand" />
            <div className="min-w-48 flex-1">
                <p className="font-medium">{t('Still stuck?')}</p>
                <p className="text-sm text-muted-foreground">{t('Our team will help you. Tell us which guide you were following.')}</p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button variant="gradient" asChild><Link href={loggedIn ? '/support?new=1' : '/login'} data-test="contact-support"><LifeBuoy />{t('Contact support')}</Link></Button>
                {wa && <Button variant="outline" asChild><a href={`https://wa.me/${wa}`} target="_blank" rel="noopener noreferrer"><MessageCircle />WhatsApp</a></Button>}
                {!loggedIn && support.email && <Button variant="outline" asChild><a href={`mailto:${support.email}`}><Mail />{t('Email')}</a></Button>}
            </div>
        </section>
    );
}

/** "Getting started" path bar: Step N of M with the steps as dots, and mark-as-done. */
function Journey({ article, base, done, toggleDone }: { article: HelpArticleFull; base: 'docs' | 'help'; done: string[]; toggleDone: () => void }) {
    const { t } = useTrans();
    const links = useHelpLinks(base);
    const j = article.journey!;
    const isDone = done.includes(article.slug);

    return (
        <div className="grid gap-3 rounded-2xl border border-brand/30 bg-brand/5 p-4" data-test="help-journey">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-semibold text-brand">{t('Getting started · Step :n of :total', { n: j.step, total: j.total })}</p>
                <Button size="sm" variant={isDone ? 'default' : 'outline'} onClick={toggleDone}>{isDone ? <><CheckCircle2 />{t('Done')}</> : t('Mark as done')}</Button>
            </div>
            <ol className="flex gap-1.5" aria-label={t('Getting started')}>
                {j.steps.map((s, i) => (
                    <li key={s.slug} className="flex-1">
                        <Link href={links.to(s.slug)} title={s.title} aria-label={`${i + 1}. ${s.title}`} className={cn('block h-1.5 rounded-full', s.slug === article.slug ? 'bg-brand' : done.includes(s.slug) ? 'bg-emerald-500/70' : 'bg-muted-foreground/20')} />
                    </li>
                ))}
            </ol>
        </div>
    );
}

/** The full help centre: sidebar, home or guide, table of contents. Used by /docs and the in-app /help. */
export function HelpCentreView({ sections, articles, article, base, support, loggedIn, brandName }: { sections: HelpSection[]; articles: HelpIndexItem[]; article: HelpArticleFull | null; base: 'docs' | 'help'; support: HelpSupport; loggedIn: boolean; brandName: string }) {
    const { t } = useTrans();
    const links = useHelpLinks(base);
    const [done, setDone] = useState<string[]>([]);
    const [menu, setMenu] = useState(false);

    useEffect(() => setDone(readDone()), []);
    const toggleDone = () => {
        if (!article) return;
        const next = done.includes(article.slug) ? done.filter((s) => s !== article.slug) : [...done, article.slug];
        localStorage.setItem(DONE_KEY, JSON.stringify(next));
        setDone(next);
    };

    const sidebar = <Sidebar sections={sections} articles={articles} current={article?.slug ?? null} base={base} done={done} onNavigate={() => setMenu(false)} />;

    return (
        <div className={cn('grid gap-8', article ? 'lg:grid-cols-[15rem_minmax(0,1fr)] xl:grid-cols-[15rem_minmax(0,1fr)_13rem]' : 'lg:grid-cols-[15rem_minmax(0,1fr)]')}>
            <aside className="hidden lg:block">
                <div className="sticky top-20 grid max-h-[calc(100svh-6rem)] gap-4 overflow-y-auto pr-1 pb-6">
                    <HelpSearch base={base} />
                    {sidebar}
                </div>
            </aside>

            <div className="grid min-w-0 content-start gap-6">
                <div className="flex items-center gap-2 lg:hidden">
                    <Button variant="outline" size="sm" onClick={() => setMenu(true)}><Menu />{t('Browse guides')}</Button>
                    <div className="flex-1"><HelpSearch base={base} /></div>
                </div>
                <Sheet open={menu} onOpenChange={setMenu}>
                    <SheetContent side="left" className="w-80 overflow-y-auto p-4">
                        <SheetHeader className="p-0"><SheetTitle>{t('Guides')}</SheetTitle></SheetHeader>
                        {sidebar}
                    </SheetContent>
                </Sheet>

                {article ? <ArticleView article={article} base={base} support={support} loggedIn={loggedIn} done={done} toggleDone={toggleDone} /> : <Home sections={sections} articles={articles} base={base} done={done} brandName={brandName} support={support} loggedIn={loggedIn} />}
            </div>

            {article && (
                <aside className="hidden xl:block">
                    <div className="sticky top-20 max-h-[calc(100svh-6rem)] overflow-y-auto"><Toc toc={article.toc} /></div>
                </aside>
            )}
            <span className="sr-only"><a href={links.home}>{t('Help centre')}</a></span>
        </div>
    );
}

function ArticleView({ article, base, support, loggedIn, done, toggleDone }: { article: HelpArticleFull; base: 'docs' | 'help'; support: HelpSupport; loggedIn: boolean; done: string[]; toggleDone: () => void }) {
    const { t } = useTrans();
    const links = useHelpLinks(base);
    const appHref = article.app && (base === 'help' || loggedIn) ? article.app : null;

    return (
        <article className="grid gap-6" data-test="docs-article">
            <div className="grid gap-3">
                <nav aria-label={t('Breadcrumb')} className="flex flex-wrap items-center gap-1 text-sm text-muted-foreground">
                    <Link href={links.home} className="hover:text-foreground">{t('Help centre')}</Link>
                    <span aria-hidden>›</span>
                    <span>{article.section_title}</span>
                </nav>
                <h1 className="text-3xl font-semibold tracking-tight text-balance">{article.title}</h1>
                <p className="text-lg text-muted-foreground">{article.summary}</p>
                <div className="flex flex-wrap items-center gap-2">
                    <TimeBadge minutes={article.minutes} />
                    <LevelBadge level={article.level} />
                    {article.fallback && <Badge variant="outline" className="rounded-full">{t('Shown in English')}</Badge>}
                    {appHref && <Button size="sm" variant="outline" className="ml-auto" asChild><Link href={appHref}>{t('Open in the app')}<ArrowRight /></Link></Button>}
                </div>
            </div>
            {article.journey && <Journey article={article} base={base} done={done} toggleDone={toggleDone} />}
            <Body html={article.html} />
            {article.journey && (
                <div className="flex flex-wrap justify-between gap-2">
                    {article.journey.prev ? <Button variant="outline" asChild><Link href={links.to(article.journey.prev.slug)}><ArrowLeft />{article.journey.prev.title}</Link></Button> : <span />}
                    {article.journey.next && <Button variant="gradient" asChild><Link href={links.to(article.journey.next.slug)} onClick={() => !done.includes(article.slug) && toggleDone()}>{t('Next step')}: {article.journey.next.title}<ArrowRight /></Link></Button>}
                </div>
            )}
            <Feedback slug={article.slug} source={base === 'help' ? 'app' : 'public'} />
            <SupportBox support={support} loggedIn={loggedIn} />
        </article>
    );
}

function Home({ sections, articles, base, done, brandName, support, loggedIn }: { sections: HelpSection[]; articles: HelpIndexItem[]; base: 'docs' | 'help'; done: string[]; brandName: string; support: HelpSupport; loggedIn: boolean }) {
    const { t } = useTrans();
    const links = useHelpLinks(base);
    const path = useMemo(() => articles.filter((a) => a.path).sort((a, b) => (a.path ?? 0) - (b.path ?? 0)), [articles]);
    const doneCount = path.filter((a) => done.includes(a.slug)).length;
    const nextStep = path.find((a) => !done.includes(a.slug)) ?? path[0];

    return (
        <div className="grid gap-8">
            <section className="grid gap-4 rounded-3xl border bg-gradient-to-br from-brand/10 via-card to-card p-6 sm:p-8">
                <h1 className="text-3xl font-semibold tracking-tight">{t('How can we help?')}</h1>
                <p className="max-w-2xl text-muted-foreground">{t('Simple step-by-step guides for every part of :app. No technical knowledge needed.', { app: brandName })}</p>
                <div className="max-w-2xl"><HelpSearch base={base} large /></div>
            </section>

            {path.length > 0 && (
                <section className="grid gap-3" aria-labelledby="path-title">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 id="path-title" className="text-xl font-semibold">{t('New here? Start in 6 steps')}</h2>
                            <p className="text-sm text-muted-foreground">{t(':done of :total steps done', { done: doneCount, total: path.length })}</p>
                        </div>
                        {nextStep && <Button variant="gradient" asChild><Link href={links.to(nextStep.slug)}>{doneCount ? t('Continue') : t('Start here')}<ArrowRight /></Link></Button>}
                    </div>
                    <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        {path.map((a) => (
                            <li key={a.slug}>
                                <Link href={links.to(a.slug)} className="flex h-full gap-3 rounded-2xl border bg-card/80 p-4 transition hover:border-brand/50 hover:shadow-sm">
                                    <span className={cn('grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold', done.includes(a.slug) ? 'bg-emerald-500 text-white' : 'bg-brand/10 text-brand')}>{done.includes(a.slug) ? <Check className="size-4" /> : a.path}</span>
                                    <span className="grid gap-0.5">
                                        <span className="font-medium">{a.title}</span>
                                        <span className="text-xs text-muted-foreground">{t(':n min', { n: a.minutes })}</span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ol>
                </section>
            )}

            {sections.map((s) => {
                const items = articles.filter((a) => a.section === s.id);
                if (!items.length) return null;
                const Icon = ICONS[s.icon] ?? BookOpen;

                return (
                    <section key={s.id} className="grid gap-3" aria-labelledby={`sec-${s.id}`}>
                        <h2 id={`sec-${s.id}`} className="flex items-center gap-2 text-lg font-semibold"><Icon className="size-5 text-brand" />{s.title}</h2>
                        <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            {items.map((a) => (
                                <li key={a.slug}>
                                    <Link href={links.to(a.slug)} className="grid h-full gap-1 rounded-2xl border bg-card/80 p-4 transition hover:border-brand/50 hover:shadow-sm">
                                        <span className="font-medium">{a.title}</span>
                                        <span className="line-clamp-2 text-sm text-muted-foreground">{a.summary}</span>
                                        <span className="mt-1 flex gap-1.5"><TimeBadge minutes={a.minutes} /><LevelBadge level={a.level} /></span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                );
            })}
            <SupportBox support={support} loggedIn={loggedIn} />
        </div>
    );
}
