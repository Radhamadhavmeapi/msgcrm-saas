import { router } from '@inertiajs/react';
import { Download, Loader2, RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { translate } from '@/hooks/use-trans';

/**
 * Behaviour inside the MsgCRM Android app (Capacitor shell loading this site). Does nothing in a normal browser.
 * - X-App-Version header on every request the page makes (the WebView's User-Agent also ends in "MsgCRMApp/x+y").
 * - Android back button: closes an open popup, else goes back, else leaves the app in the background.
 * - Pull down at the top of a page to refresh it.
 * - Links to other sites (wa.me, maps, docs…) open outside the app.
 * - Update check on launch and on resume (GET /api/app/latest): optional → [Update] [Later]; below the minimum → blocking.
 *   "Update" downloads the APK inside the app and opens the Android installer (ApkUpdater plugin).
 */
type Listener = { remove: () => void };
type Cap = {
    isNativePlatform?: () => boolean;
    Plugins: {
        App?: {
            getInfo: () => Promise<{ version: string; build: string }>;
            addListener: (event: string, cb: (e: any) => void) => Promise<Listener> | Listener;
            minimizeApp?: () => Promise<void>;
            exitApp?: () => Promise<void>;
        };
        ApkUpdater?: {
            downloadAndInstall: (o: { url: string; sha256?: string | null }) => Promise<void>;
            addListener: (event: string, cb: (e: { percent: number }) => void) => Promise<Listener> | Listener;
        };
    };
};
type Latest = { version_name: string; version_code: number; notes: string; apk_url: string; sha256: string | null; required: boolean; min_version_code: number | null };

const cap = (): Cap | null => {
    const c = (window as unknown as { Capacitor?: Cap }).Capacitor;

    return c?.isNativePlatform?.() ? c : null;
};

let translations: Record<string, string> = {};
const tr = (k: string, r?: Record<string, string | number>) => translate(translations, k, r);

let installed = false;
function installOnce(version: string) {
    if (installed) return;
    installed = true;

    // Version header on fetch + XHR to this site.
    const same = (url: string) => {
        try {
            return new URL(url, location.href).origin === location.origin;
        } catch {
            return false;
        }
    };
    const origFetch = window.fetch.bind(window);
    window.fetch = (input: RequestInfo | URL, init?: RequestInit) => {
        const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url;
        if (!same(url)) return origFetch(input, init);
        const headers = new Headers(init?.headers ?? (input instanceof Request ? input.headers : undefined));
        headers.set('X-App-Version', version);

        return origFetch(input, { ...init, headers });
    };
    const open = XMLHttpRequest.prototype.open;
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (this: XMLHttpRequest & { __same?: boolean }, method: string, url: string | URL, ...rest: unknown[]) {
        this.__same = same(String(url));

        return (open as (...a: unknown[]) => void).call(this, method, url, ...rest);
    } as typeof XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.send = function (this: XMLHttpRequest & { __same?: boolean }, body?: Document | XMLHttpRequestBodyInit | null) {
        if (this.__same) {
            try {
                this.setRequestHeader('X-App-Version', version);
            } catch {
                /* already sent */
            }
        }

        return send.call(this, body);
    };

    // Links to other sites open outside the app (Android hands wa.me to WhatsApp, the rest to the browser).
    document.addEventListener(
        'click',
        (e) => {
            const a = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
            if (!a || e.defaultPrevented) return;
            const href = a.getAttribute('href') ?? '';
            if (/^(mailto|sms|whatsapp|geo|intent):/i.test(href)) return; // the WebView already sends these to Android
            let url: URL;
            try {
                url = new URL(href, location.href);
            } catch {
                return;
            }
            if (!/^https?:$/.test(url.protocol) || url.origin === location.origin) return;
            e.preventDefault();
            location.href = url.href; // not an allowed host → Capacitor opens it with Android (browser / WhatsApp)
        },
        true,
    );

    // Pull to refresh (only when everything under the finger is scrolled to the top).
    const bar = document.createElement('div');
    bar.setAttribute('aria-hidden', 'true');
    bar.style.cssText = 'position:fixed;left:50%;top:0;z-index:60;width:36px;height:36px;margin-left:-18px;border-radius:999px;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.2);display:flex;align-items:center;justify-content:center;transform:translateY(-48px);transition:transform .15s;color:#16BF8B;font:600 18px system-ui';
    bar.textContent = '↻';
    document.body.appendChild(bar);
    let startY = -1;
    let pull = 0;
    const atTop = (el: Element | null) => {
        for (let n = el; n && n !== document.documentElement; n = n.parentElement) {
            if (n.scrollTop > 0) return false;
        }

        return window.scrollY <= 0;
    };
    document.addEventListener('touchstart', (e) => {
        const target = e.target as Element;
        startY = e.touches.length === 1 && !document.querySelector('[role=dialog][data-state=open]') && !target.closest('input,textarea,[contenteditable=true],[data-no-pull]') && atTop(target) ? e.touches[0].clientY : -1;
        pull = 0;
    }, { passive: true });
    document.addEventListener('touchmove', (e) => {
        if (startY < 0) return;
        pull = Math.max(0, e.touches[0].clientY - startY);
        bar.style.transition = 'none';
        bar.style.transform = `translateY(${Math.min(pull, 120) * 0.6 - 48}px) rotate(${pull * 2}deg)`;
    }, { passive: true });
    document.addEventListener('touchend', () => {
        if (startY >= 0 && pull > 90) {
            bar.style.transition = 'transform .15s';
            bar.style.transform = 'translateY(24px)';
            router.reload({ onFinish: () => (bar.style.transform = 'translateY(-48px)') });
        } else {
            bar.style.transition = 'transform .15s';
            bar.style.transform = 'translateY(-48px)';
        }
        startY = -1;
        pull = 0;
    });
}

export function NativeApp() {
    const [latest, setLatest] = useState<Latest | null>(null);
    const [mode, setMode] = useState<'optional' | 'required' | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const build = useRef(0);

    useEffect(() => {
        const removeNav = router.on('navigate', (e) => {
            translations = ((e.detail.page.props as { translations?: Record<string, string> }).translations) ?? translations;
        });
        const c = cap();
        const App = c?.Plugins.App;
        if (!c || !App) return removeNav;
        const subs: Array<Promise<Listener> | Listener> = [];

        const check = async () => {
            try {
                const res = await fetch('/api/app/latest', { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) return;
                const l = (await res.json()) as Latest;
                setLatest(l);
                if (build.current && l.min_version_code && build.current < l.min_version_code) setMode('required');
                else if (build.current && build.current < l.version_code) {
                    const later = Number(localStorage.getItem(`app-update-later:${l.version_code}`) ?? 0);
                    setMode(Date.now() - later > 24 * 3600 * 1000 ? 'optional' : null);
                } else setMode(null);
            } catch {
                /* offline: try again on the next resume */
            }
        };

        App.getInfo().then((info) => {
            build.current = Number(info.build) || 0;
            installOnce(`${info.version}+${info.build}`);
            void check();
        });
        subs.push(App.addListener('resume', () => void check()));
        subs.push(App.addListener('backButton', (e: { canGoBack: boolean }) => {
            const dialog = document.querySelector('[role=dialog][data-state=open]');
            if (dialog) {
                document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
                dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            } else if (e.canGoBack && history.length > 1) history.back();
            else void App.minimizeApp?.();
        }));
        const upd = c.Plugins.ApkUpdater;
        if (upd) subs.push(upd.addListener('progress', (p) => setProgress(Math.round(p.percent))));

        return () => {
            removeNav();
            subs.forEach((s) => void Promise.resolve(s).then((l) => l.remove()));
        };
    }, []);

    if (!mode || !latest) return null;

    const update = async () => {
        const upd = cap()?.Plugins.ApkUpdater;
        setError(null);
        if (!upd) {
            location.href = latest.apk_url; // older shells: let Android download it
            return;
        }
        setProgress(0);
        try {
            await upd.downloadAndInstall({ url: latest.apk_url, sha256: latest.sha256 });
        } catch (e) {
            setError((e as Error)?.message || tr('The download failed. Check your internet and try again.'));
        } finally {
            setProgress(null);
        }
    };
    const later = () => {
        localStorage.setItem(`app-update-later:${latest.version_code}`, String(Date.now()));
        setMode(null);
    };
    const required = mode === 'required';

    return (
        <Dialog open onOpenChange={(o) => !o && !required && later()}>
            <DialogContent className={required ? '[&>button:last-child]:hidden' : undefined} onEscapeKeyDown={(e) => required && e.preventDefault()} onPointerDownOutside={(e) => required && e.preventDefault()} data-test="app-update">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2"><RefreshCw className="size-5 text-brand" />{required ? tr('Update required') : tr('Update available v:v', { v: latest.version_name })}</DialogTitle>
                    <DialogDescription>{required ? tr('This version of the app is no longer supported. Update to keep using MsgCRM.') : tr("What's new")}</DialogDescription>
                </DialogHeader>
                {latest.notes && <p className="max-h-60 overflow-y-auto text-sm whitespace-pre-line text-muted-foreground">{latest.notes}</p>}
                {error && <p className="text-sm text-destructive">{error}</p>}
                <DialogFooter className="gap-2">
                    {!required && <Button variant="outline" className="min-h-11" onClick={later} disabled={progress !== null}>{tr('Later')}</Button>}
                    <Button variant="gradient" className="min-h-11" onClick={update} disabled={progress !== null} data-test="app-update-now">
                        {progress !== null ? <><Loader2 className="animate-spin" />{progress}%</> : <><Download />{required ? tr('Update now') : tr('Update')}</>}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
