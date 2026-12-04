/**
 * Contact drawer: the full contact view (same component as the contact page) in a right-side drawer, so boards and
 * lists never lose their place. Full-screen sheet with a back arrow under 768 px.
 *
 * API
 *   <ContactDrawerProvider neighbours={(target) => DrawerTarget[]}>  …page…  </ContactDrawerProvider>
 *     Wrap a page once. It owns the URL state: opening pushes ?contact=<id> (or ?deal=<id>) onto history, browser Back
 *     closes the drawer without reloading the page underneath, and loading a URL with ?contact= / ?deal= opens it.
 *     `neighbours` (optional) returns the ordered targets around the open one (same column / list) for ↑/↓ and the
 *     Prev/Next buttons; return [] or omit it to hide them.
 *
 *   const drawer = useContactDrawer();
 *     drawer.open(42)                          open contact #42
 *     drawer.open({ kind: 'deal', id: 7 })     open deal #7 (deal view: Chat first, then Details, Notes, Tasks, Files…)
 *     drawer.close()
 *     drawer.target                            what is open ({ kind, id }) or null
 *     <a {...drawer.link(42)}>…</a>            real link to the full page (Ctrl/Cmd/middle-click opens a new tab);
 *                                              a plain left click opens the drawer instead
 *   Works without a provider too: open() then navigates to the full page and link() is a plain link.
 *
 *   <ContactDrawer target={42 | { kind, id } | null} onClose={…} />
 *     Stand-alone drawer with no URL state (for pages that manage their own).
 *
 * Data: GET /contacts/panel?contact=<id> returns the contact page's props as JSON (ContactController@panel);
 * GET /deals/<id>/panel returns the deal page's props plus its contact's props (DealController@panel).
 * Layout: the drawer never scrolls sideways (overflow-x hidden, min-width 0 all the way down, long text wraps). Every action in the drawer is a normal Inertia visit that redirects back, so the page
 * underneath reloads its props (board cards update at once, state and scroll are kept); after any successful
 * non-GET visit the drawer refetches its own data.
 */
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { router } from '@inertiajs/react';
import { ArrowLeft, ChevronDown, ChevronUp, ExternalLink, Loader2, X } from 'lucide-react';
import type { ComponentType, MouseEvent, ReactNode } from 'react';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import type { ContactProfileData } from '@/components/contacts/contact-profile';
import { ContactProfile } from '@/components/contacts/contact-profile';
import type { DealProfileData } from '@/components/crm/deal-profile';
import { DealProfile } from '@/components/crm/deal-profile';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type DrawerTarget = { kind: 'contact' | 'deal'; id: number };
type Input = number | DrawerTarget;
type Panel =
    | { kind: 'contact'; contact_id: number; deal_id: null; props: ContactProfileData }
    | { kind: 'deal'; contact_id: number | null; deal_id: number; props: DealProfileData; contact_props: ContactProfileData | null };

const toTarget = (x: Input): DrawerTarget => (typeof x === 'number' ? { kind: 'contact', id: x } : x);
const same = (a: DrawerTarget | null, b: DrawerTarget | null) => !!a && !!b && a.kind === b.kind && a.id === b.id;

/** The page URL without the drawer's own parameters. */
export function withoutDrawerParams(href: string): string {
    const url = new URL(href, window.location.origin);
    url.searchParams.delete('contact');
    url.searchParams.delete('deal');

    return url.pathname + url.search + url.hash;
}

function targetFromUrl(): DrawerTarget | null {
    const q = new URLSearchParams(window.location.search);
    const deal = Number(q.get('deal'));
    const contact = Number(q.get('contact'));
    if (deal > 0) return { kind: 'deal', id: deal };
    if (contact > 0) return { kind: 'contact', id: contact };

    return null;
}

function urlFor(target: DrawerTarget | null): string {
    const url = new URL(window.location.href);
    url.searchParams.delete('contact');
    url.searchParams.delete('deal');
    if (target) url.searchParams.set(target.kind, String(target.id));

    return url.pathname + url.search + url.hash;
}

/** Full page for a target: the contact page with ?from= (so its "← Back" returns here), or the deal page. */
export function fullPageHref(target: DrawerTarget): string {
    const from = typeof window === 'undefined' ? '' : `?from=${encodeURIComponent(withoutDrawerParams(window.location.href))}`;

    return target.kind === 'contact' ? `/contacts/${target.id}${from}` : `/deals/${target.id}`;
}

const isPlainClick = (e: MouseEvent) => e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey && !e.defaultPrevented;

type Ctx = {
    target: DrawerTarget | null;
    open: (x: Input) => void;
    close: () => void;
    /** Props for a real <a>: href is the full page (contact page, or the deal page for a deal); a plain click opens the drawer. */
    link: (x: Input) => { href: string; onClick: (e: MouseEvent) => void };
};
const DrawerContext = createContext<Ctx | null>(null);

export function useContactDrawer(): Ctx {
    const ctx = useContext(DrawerContext);

    return (
        ctx ?? {
            target: null,
            open: (x) => router.visit(fullPageHref(toTarget(x))),
            close: () => undefined,
            link: (x) => ({ href: fullPageHref(toTarget(x)), onClick: () => undefined }),
        }
    );
}

export function ContactDrawerProvider({ children, neighbours }: { children: ReactNode; neighbours?: (target: DrawerTarget) => DrawerTarget[] }) {
    const [target, setTarget] = useState<DrawerTarget | null>(null);
    const targetRef = useRef<DrawerTarget | null>(null);
    // History entries we pushed (so closing goes Back instead of leaving a stale entry to come back to).
    const pushed = useRef(0);
    const lastHref = useRef('');

    useEffect(() => {
        const sync = () => {
            targetRef.current = targetFromUrl();
            setTarget(targetRef.current);
        };
        sync();
        lastHref.current = window.location.href;
        // Back/Forward between the page and its drawer states: handle it here, before Inertia (whose popstate
        // handler would remount the page from its history snapshot and lose the board's scroll and local state).
        const onPop = (e: PopStateEvent) => {
            const from = lastHref.current;
            lastHref.current = window.location.href;
            if (from === window.location.href || withoutDrawerParams(from) !== withoutDrawerParams(window.location.href)) return;
            e.stopImmediatePropagation();
            pushed.current = Math.max(0, pushed.current - 1);
            sync();
        };
        window.addEventListener('popstate', onPop, true);
        // After an Inertia visit on this page: a redirect back keeps ?contact= (drawer stays); anything that
        // drops it (filters, a deleted contact) closes the drawer.
        const afterVisit = () =>
            window.setTimeout(() => {
                lastHref.current = window.location.href;
                if (targetRef.current && !targetFromUrl()) {
                    pushed.current = 0;
                    targetRef.current = null;
                    setTarget(null);
                }
            }, 0);
        const offNavigate = router.on('navigate', afterVisit);
        const offSuccess = router.on('success', afterVisit);

        return () => {
            window.removeEventListener('popstate', onPop, true);
            offNavigate();
            offSuccess();
        };
    }, []);

    const open = useCallback((x: Input) => {
        const next = toTarget(x);
        const cur = targetRef.current;
        if (same(cur, next)) return;
        const href = urlFor(next);
        if (cur) {
            window.history.replaceState(window.history.state, '', href);
        } else {
            window.history.pushState(window.history.state, '', href);
            pushed.current += 1;
        }
        lastHref.current = window.location.href;
        targetRef.current = next;
        setTarget(next);
    }, []);

    const close = useCallback(() => {
        targetRef.current = null;
        setTarget(null);
        if (pushed.current > 0) {
            // popstate (handled above) finishes the job without touching the page.
            window.history.back();
        } else if (targetFromUrl()) {
            window.history.replaceState(window.history.state, '', urlFor(null));
            lastHref.current = window.location.href;
        }
    }, []);

    const link = useCallback(
        (x: Input) => {
            const t = toTarget(x);

            return {
                href: fullPageHref(t),
                onClick: (e: MouseEvent) => {
                    if (!isPlainClick(e)) return;
                    e.preventDefault();
                    open(t);
                },
            };
        },
        [open],
    );

    const ctx = useMemo(() => ({ target, open, close, link }), [target, open, close, link]);
    const list = target && neighbours ? neighbours(target) : [];
    const at = target ? list.findIndex((x) => same(x, target)) : -1;

    return (
        <DrawerContext.Provider value={ctx}>
            {children}
            <ContactDrawer target={target} onClose={close} prev={at > 0 ? () => open(list[at - 1]) : undefined} next={at >= 0 && at < list.length - 1 ? () => open(list[at + 1]) : undefined} />
        </DrawerContext.Provider>
    );
}

// Arrow keys belong to the control only while the person is typing or a list/menu is actually open;
// a closed drop-down trigger (role="combobox", aria-expanded="false") with focus still lets ↑/↓ move between cards.
const editable = (el: EventTarget | null) =>
    !!document.querySelector('[data-radix-popper-content-wrapper],[role="listbox"],[role="menu"]') ||
    (el instanceof HTMLElement &&
        (el.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) ||
            !!el.closest('[role="listbox"],[role="menu"],[role="option"],[role="menuitem"],[role="combobox"][aria-expanded="true"]')));

export function ContactDrawer({ target: input, onClose, prev, next }: { target: Input | null; onClose: () => void; prev?: () => void; next?: () => void }) {
    const { t } = useTrans();
    const target = input === null ? null : toTarget(input);
    const key = target ? `${target.kind}:${target.id}` : '';
    const [panel, setPanel] = useState<{ key: string; data: Panel } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const seq = useRef(0);
    const content = useRef<HTMLDivElement>(null);

    const load = useCallback(
        (quiet = false) => {
            if (!target) return;
            const n = ++seq.current;
            if (!quiet) setError(null);
            const url = target.kind === 'deal' ? `/deals/${target.id}/panel` : `/contacts/panel?contact=${target.id}`;
            fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(async (r) => {
                    if (n !== seq.current) return;
                    if (!r.ok) {
                        setError(
                            r.status === 404
                                ? target.kind === 'deal'
                                    ? t('This deal is not in the workspace you are using. Switch workspace or open the full page.')
                                    : t('This contact is not in the workspace you are using. Switch workspace or open the full page.')
                                : t('Could not load this contact.'),
                        );

                        return;
                    }
                    setPanel({ key, data: { kind: target.kind, ...(await r.json()) } as Panel });
                })
                .catch(() => n === seq.current && setError(t('Could not load this contact.')));
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [key],
    );

    useEffect(() => {
        if (target) load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    // Refresh after any change made while open (notes, tasks, stage, owner, tags, deals, edits…).
    useEffect(() => {
        if (!target) return;

        return router.on('finish', (e) => {
            const v = e.detail.visit;
            if (v.method !== 'get' && v.completed) load(true);
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key, load]);

    // ↑/↓ move to the neighbouring card without closing.
    useEffect(() => {
        if (!target) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || editable(e.target)) return;
            if (e.target instanceof Node && content.current && !content.current.contains(e.target) && e.target !== document.body) return;
            if (e.key === 'ArrowDown' && next) {
                e.preventDefault();
                e.stopPropagation();
                next();
            } else if (e.key === 'ArrowUp' && prev) {
                e.preventDefault();
                e.stopPropagation();
                prev();
            }
        };
        // Capture phase, so a focused (closed) drop-down trigger doesn't open on ↑/↓ instead.
        document.addEventListener('keydown', onKey, true);

        return () => document.removeEventListener('keydown', onKey, true);
    }, [key, prev, next, target]);

    const current = panel && (panel.key === key || !target) ? panel.data : null;
    const shown = current ?? (panel && target ? panel.data : null);
    const loading = !!target && !current && !error;
    const heading = !shown ? (target?.kind === 'deal' ? t('Deal') : t('Contact')) : shown.kind === 'deal' ? shown.props.deal.title : shown.props.contact.name || `+${shown.props.contact.phone}`;
    const fullHref = target ? fullPageHref(target) : '#';

    return (
        <DialogPrimitive.Root open={target !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/40 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0" />
                <DialogPrimitive.Content
                    ref={content}
                    data-test="contact-drawer"
                    aria-describedby={undefined}
                    onOpenAutoFocus={(e) => {
                        e.preventDefault();
                        content.current?.focus();
                    }}
                    tabIndex={-1}
                    data-kind={target?.kind}
                    className="fixed inset-0 z-50 flex max-w-full min-w-0 flex-col overflow-hidden bg-background shadow-lg outline-none data-[state=closed]:animate-out data-[state=closed]:slide-out-to-right data-[state=open]:animate-in data-[state=open]:slide-in-from-right md:inset-y-0 md:right-0 md:left-auto md:w-[min(720px,92vw)] md:border-l"
                >
                    <header className="flex shrink-0 items-center gap-1 border-b px-2 py-2 md:px-3">
                        <Button variant="ghost" size="icon" className="md:hidden" onClick={onClose} aria-label={t('Back')}>
                            <ArrowLeft />
                        </Button>
                        <DialogPrimitive.Title className="min-w-0 flex-1 truncate px-1 text-sm font-semibold">{heading}</DialogPrimitive.Title>
                        {(prev || next) && (
                            <>
                                <Button variant="ghost" size="icon" onClick={prev} disabled={!prev} aria-label={t('Previous')} title={`${t('Previous')} (↑)`} data-test="drawer-prev">
                                    <ChevronUp />
                                </Button>
                                <Button variant="ghost" size="icon" onClick={next} disabled={!next} aria-label={t('Next')} title={`${t('Next')} (↓)`} data-test="drawer-next">
                                    <ChevronDown />
                                </Button>
                            </>
                        )}
                        <Button variant="ghost" size="sm" asChild>
                            <a href={fullHref} data-test="drawer-full-page" onClick={(e) => {
                                if (!isPlainClick(e)) return;
                                e.preventDefault();
                                router.visit(fullHref);
                            }}>
                                <ExternalLink className="size-4" />
                                <span className="hidden sm:inline">{t('Open full page')}</span>
                            </a>
                        </Button>
                        <DialogPrimitive.Close asChild>
                            <Button variant="ghost" size="icon" className="hidden md:inline-flex" aria-label={t('Close')} data-test="drawer-close">
                                <X />
                            </Button>
                        </DialogPrimitive.Close>
                    </header>
                    <div className={cn('min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain p-3 [overflow-wrap:anywhere] md:p-4', loading && shown && 'opacity-60 transition-opacity')} data-test="contact-drawer-body" aria-busy={loading}>
                        {error ? (
                            <div className="grid gap-3 p-6 text-center text-sm text-muted-foreground">
                                <p>{error}</p>
                                <a href={fullHref} className="text-brand hover:underline">{t('Open full page')}</a>
                            </div>
                        ) : shown?.kind === 'deal' ? (
                            <DealProfile key={`d${shown.deal_id}`} data={shown.props} contactData={shown.contact_props} variant="drawer" />
                        ) : shown ? (
                            <ContactProfile key={`c${shown.contact_id}`} data={shown.props} variant="drawer" />
                        ) : (
                            <Loader2 className="mx-auto mt-16 size-6 animate-spin text-muted-foreground" />
                        )}
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

/**
 * Wrap an Inertia page in a ContactDrawerProvider (keeps the page's `layout`). `neighbours(props, target)` lists the
 * targets around the open one for ↑/↓ and Prev/Next.
 */
export function withContactDrawer<P extends object>(Page: ComponentType<P> & { layout?: unknown }, neighbours?: (props: P, target: DrawerTarget) => DrawerTarget[]) {
    const Wrapped = (props: P) => (
        <ContactDrawerProvider neighbours={neighbours ? (target) => neighbours(props, target) : undefined}>
            <Page {...props} />
        </ContactDrawerProvider>
    );
    Wrapped.layout = Page.layout;
    Wrapped.displayName = `withContactDrawer(${Page.displayName ?? Page.name})`;

    return Wrapped;
}

/** Neighbours helper: the list (column, table page…) that contains `target`, or []. */
export function neighboursIn(lists: DrawerTarget[][], target: DrawerTarget): DrawerTarget[] {
    return lists.find((l) => l.some((x) => same(x, target))) ?? [];
}
