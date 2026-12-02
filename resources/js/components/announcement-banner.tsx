import { usePage } from '@inertiajs/react';
import { Info, Megaphone, TriangleAlert, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

const key = (id: number, updated: number) => `announcement-dismissed:${id}:${updated}`;

/** Admin announcements as dismissible banners (dismissal remembered per browser). */
export function AnnouncementBanner() {
    const { announcements } = usePage().props as { announcements?: { id: number; title: string; body: string | null; level: string; display?: string; updated: number }[] };
    const { t } = useTrans();
    const [hidden, setHidden] = useState<Record<string, boolean>>({});

    useEffect(() => {
        try {
            setHidden(Object.fromEntries((announcements ?? []).map((a) => [key(a.id, a.updated), localStorage.getItem(key(a.id, a.updated)) === '1'])));
        } catch {
            /* storage unavailable */
        }
    }, [announcements]);

    const visible = (announcements ?? []).filter((a) => (a.display ?? 'banner') === 'banner' && !hidden[key(a.id, a.updated)]);
    const modal = (announcements ?? []).find((a) => a.display === 'modal' && !hidden[key(a.id, a.updated)]);
    const dismiss = (id: number, updated: number) => {
        try {
            localStorage.setItem(key(id, updated), '1');
        } catch {
            /* ignore */
        }
        setHidden((h) => ({ ...h, [key(id, updated)]: true }));
    };

    if (visible.length === 0 && !modal) {
        return null;
    }

    return (
        <>
        {modal && Object.keys(hidden).length > 0 && (
            <Dialog open onOpenChange={(o) => !o && dismiss(modal.id, modal.updated)}>
                <DialogContent className="rounded-2xl sm:max-w-md" data-test="announcement-modal">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2"><Megaphone className="size-4 text-brand" />{modal.title}</DialogTitle>
                        {modal.body && <DialogDescription className="whitespace-pre-wrap">{modal.body}</DialogDescription>}
                    </DialogHeader>
                    <DialogFooter><Button onClick={() => dismiss(modal.id, modal.updated)}>{t('Got it')}</Button></DialogFooter>
                </DialogContent>
            </Dialog>
        )}
        {visible.length > 0 && (
        <div className="grid gap-2 px-3 pt-3 md:px-4">
            {visible.map((a) => {
                const Icon = a.level === 'warning' ? TriangleAlert : a.level === 'success' ? Megaphone : Info;

                return (
                    <div
                        key={a.id}
                        role="status"
                        className={cn(
                            'flex items-start gap-3 rounded-xl border px-4 py-3 text-sm',
                            a.level === 'warning' && 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_12%,transparent)]',
                            a.level === 'success' && 'border-[color-mix(in_oklab,var(--success)_35%,transparent)] bg-[color-mix(in_oklab,var(--success)_10%,transparent)]',
                            a.level === 'info' && 'border-[color-mix(in_oklab,var(--info)_35%,transparent)] bg-[color-mix(in_oklab,var(--info)_10%,transparent)]',
                        )}
                    >
                        <Icon className="mt-0.5 size-4 shrink-0" />
                        <div className="grid flex-1 gap-0.5">
                            <span className="font-medium">{a.title}</span>
                            {a.body && <span className="text-muted-foreground">{a.body}</span>}
                        </div>
                        <button
                            type="button"
                            aria-label={t('Dismiss')}
                            className="rounded-md p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                            onClick={() => {
                                try {
                                    localStorage.setItem(key(a.id, a.updated), '1');
                                } catch {
                                    /* ignore */
                                }
                                setHidden((h) => ({ ...h, [key(a.id, a.updated)]: true }));
                            }}
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                );
            })}
        </div>
        )}
        </>
    );
}
