import { usePage } from '@inertiajs/react';
import { Check, Compass, Copy, PlusSquare, Share, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useTrans } from '@/hooks/use-trans';
import { detectDevice, isIosSafari, isNativeApp, isStandalone } from '@/lib/device';

type BrandProps = { brand?: { app_name?: string; app_icon_url?: string | null; is_platform?: boolean } };

/** The brand's name and home-screen icon (MsgCRM: the M on white; white-label: the partner's own). */
export function useAppBrand() {
    const { props } = usePage<BrandProps>();
    const b = props.brand;
    const name = b?.app_name || 'MsgCRM';
    const icon = b?.app_icon_url || '/apple-touch-icon-neutral.png';

    return { name, icon };
}

/** Three illustrated steps: Share → Add to Home Screen → open the app from the home screen. */
export function IosSteps({ compact = false }: { compact?: boolean }) {
    const { t } = useTrans();
    const { name, icon } = useAppBrand();
    const box = 'flex h-20 items-center justify-center rounded-xl border bg-muted/40';
    const steps = [
        {
            title: t('Tap Share'),
            text: t('The square with an arrow ⬆️ at the bottom of Safari.'),
            art: (
                <div className={`${box} items-end pb-2`}>
                    <div className="flex w-[85%] items-center justify-around rounded-lg bg-background px-2 py-1.5 shadow-sm">
                        <span className="size-2 rounded-full bg-muted-foreground/30" />
                        <span className="size-2 rounded-full bg-muted-foreground/30" />
                        <span className="flex size-7 items-center justify-center rounded-md bg-[#007AFF]/15 ring-2 ring-[#007AFF]"><Share className="size-4 text-[#007AFF]" /></span>
                        <span className="size-2 rounded-full bg-muted-foreground/30" />
                        <span className="size-2 rounded-full bg-muted-foreground/30" />
                    </div>
                </div>
            ),
        },
        {
            title: t('Add to Home Screen'),
            text: t('Scroll the list down a little and tap "Add to Home Screen".'),
            art: (
                <div className={`${box} flex-col gap-1 px-3`}>
                    <div className="h-2 w-full rounded bg-muted-foreground/15" />
                    <div className="flex w-full items-center justify-between rounded-md bg-background px-2 py-1 text-[10px] font-medium shadow-sm ring-2 ring-[#007AFF]">
                        <span>{t('Add to Home Screen')}</span>
                        <PlusSquare className="size-3.5" />
                    </div>
                    <div className="h-2 w-full rounded bg-muted-foreground/15" />
                </div>
            ),
        },
        {
            title: t('Tap Add'),
            text: t('Open :name from your home screen, like any app.', { name }),
            art: (
                <div className={box}>
                    <div className="flex flex-col items-center gap-1">
                        <img src={icon} alt="" className="size-10 rounded-[10px] border bg-white shadow-sm" />
                        <span className="max-w-20 truncate text-[10px] font-medium">{name}</span>
                    </div>
                </div>
            ),
        },
    ];

    return (
        <ol className={compact ? 'grid gap-2' : 'grid gap-3 sm:grid-cols-3'} data-test="ios-steps">
            {steps.map((s, i) => (
                <li key={i} className={compact ? 'grid grid-cols-[6rem_1fr] items-center gap-3' : 'grid gap-2 rounded-2xl border bg-card p-3'}>
                    {s.art}
                    <div>
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-foreground text-[11px] text-background">{i + 1}</span>
                            {s.title}
                        </h3>
                        <p className="mt-0.5 text-xs text-muted-foreground">{s.text}</p>
                    </div>
                </li>
            ))}
        </ol>
    );
}

/** On iPhone outside Safari (Chrome, in-app browsers): iOS installs home-screen apps from Safari only. */
export function OpenInSafari() {
    const { t } = useTrans();
    const [copied, setCopied] = useState(false);
    const copy = () => {
        const url = location.origin + '/dashboard';
        navigator.clipboard?.writeText(url).then(() => setCopied(true)).catch(() => setCopied(false));
    };

    return (
        <div className="grid gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm" data-test="ios-open-safari">
            <p className="flex items-start gap-2 font-medium"><Compass className="mt-0.5 size-4 shrink-0" />{t('Open this page in Safari first. iPhone only lets Safari add apps to the home screen.')}</p>
            <button type="button" onClick={copy} className="inline-flex min-h-11 w-fit items-center gap-2 rounded-xl border bg-background px-4 font-medium">
                {copied ? <Check className="size-4 text-brand" /> : <Copy className="size-4" />}
                {copied ? t('Link copied: paste it in Safari') : t('Copy link')}
            </button>
        </div>
    );
}

/** Bottom sheet with the iPhone steps (or "open in Safari" outside Safari). */
export function IosInstallSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useTrans();
    const { name } = useAppBrand();
    const safari = isIosSafari();

    return (
        <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
            <SheetContent side="bottom" className="mx-auto max-h-[90dvh] max-w-lg gap-3 overflow-y-auto rounded-t-2xl px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] [&>button]:hidden" data-test="ios-install-sheet">
                <SheetHeader className="flex-row items-start justify-between gap-3 p-0">
                    <div>
                        <SheetTitle className="text-base">{t('Install :name on your iPhone', { name })}</SheetTitle>
                        <SheetDescription>{safari ? t('Tap Share ⬆️ → Add to Home Screen. It opens full-screen, like an app.') : t('Takes 10 seconds, in Safari.')}</SheetDescription>
                    </div>
                    <button type="button" onClick={onClose} className="-m-2 flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-muted" aria-label={t('Close')} data-test="ios-install-close">
                        <X className="size-5" />
                    </button>
                </SheetHeader>
                {!safari && <OpenInSafari />}
                <IosSteps compact />
            </SheetContent>
        </Sheet>
    );
}

const SEEN = 'ios-install-sheet:v1';

/** Shown once on iPhone (browser tab, not the home-screen app): how to add it to the home screen. */
export function IosInstallPrompt() {
    const [open, setOpen] = useState(false);
    useEffect(() => {
        if (detectDevice() !== 'ios' || isStandalone() || isNativeApp()) return;
        try {
            if (localStorage.getItem(SEEN)) return;
        } catch {
            return; // private mode without storage: never nag
        }
        const timer = window.setTimeout(() => {
            setOpen(true);
            try {
                localStorage.setItem(SEEN, String(Date.now()));
            } catch {
                /* ignore */
            }
        }, 2500);

        return () => window.clearTimeout(timer);
    }, []);

    return <IosInstallSheet open={open} onClose={() => setOpen(false)} />;
}
