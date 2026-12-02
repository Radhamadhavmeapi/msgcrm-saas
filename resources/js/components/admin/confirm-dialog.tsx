import type { ReactNode } from 'react';
import { createContext, useCallback, useContext, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

export type ConfirmOptions = {
    title: string;
    /** What happens, in plain words. */
    description: ReactNode;
    confirmLabel?: string;
    destructive?: boolean;
    /** Type this word to enable the button (very destructive actions). */
    typeToConfirm?: string;
    /** Ask for a reason (stored in the audit log). */
    reason?: { label: string; required?: boolean };
};

type Result = { ok: boolean; reason: string };
const Ctx = createContext<(o: ConfirmOptions) => Promise<Result>>(async () => ({ ok: false, reason: '' }));

/** Every destructive admin action goes through this: says what will happen, optional reason / typed word. */
export function ConfirmProvider({ children }: { children: ReactNode }) {
    const { t } = useTrans();
    const [opts, setOpts] = useState<ConfirmOptions | null>(null);
    const [typed, setTyped] = useState('');
    const [reason, setReason] = useState('');
    const resolver = useRef<(r: Result) => void>(null);

    const confirm = useCallback((o: ConfirmOptions) => {
        setTyped('');
        setReason('');
        setOpts(o);

        return new Promise<Result>((resolve) => {
            resolver.current = resolve;
        });
    }, []);
    const close = (ok: boolean) => {
        resolver.current?.({ ok, reason });
        resolver.current = null;
        setOpts(null);
    };
    const blocked = !!opts && ((!!opts.typeToConfirm && typed.trim() !== opts.typeToConfirm) || (!!opts.reason?.required && reason.trim().length < 3));

    return (
        <Ctx.Provider value={confirm}>
            {children}
            <Dialog open={!!opts} onOpenChange={(o) => !o && close(false)}>
                {opts && (
                    <DialogContent className="rounded-2xl sm:max-w-md" data-test="confirm-dialog">
                        <DialogHeader>
                            <DialogTitle>{opts.title}</DialogTitle>
                            <DialogDescription asChild><div className="grid gap-2 text-sm text-muted-foreground">{opts.description}</div></DialogDescription>
                        </DialogHeader>
                        {opts.reason && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="confirm-reason">{opts.reason.label}</Label>
                                <Textarea id="confirm-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} data-test="confirm-reason" />
                            </div>
                        )}
                        {opts.typeToConfirm && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="confirm-typed">{t('Type :word to confirm', { word: opts.typeToConfirm })}</Label>
                                <Input id="confirm-typed" value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="off" />
                            </div>
                        )}
                        <DialogFooter>
                            <Button variant="ghost" onClick={() => close(false)}>{t('Cancel')}</Button>
                            <Button variant={opts.destructive ? 'destructive' : 'default'} disabled={blocked} onClick={() => close(true)} data-test="confirm-ok">
                                {opts.confirmLabel ?? t('Confirm')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                )}
            </Dialog>
        </Ctx.Provider>
    );
}

export function useConfirm() {
    return useContext(Ctx);
}

/**
 * Shorthand for destructive one-liners: `ask(t('Delete X?'), () => router.delete(...))`. The
 * dialog says the action is audit-logged; pass `description` to explain consequences.
 */
export function useAsk() {
    const confirm = useContext(Ctx);
    const { t } = useTrans();

    return (title: string, run: () => void, opts: Partial<ConfirmOptions> = {}) => {
        void confirm({ title, description: t('This is recorded in the audit log.'), destructive: true, confirmLabel: t('Yes, continue'), ...opts }).then((r) => {
            if (r.ok) run();
        });
    };
}
