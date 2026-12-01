import { router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useState } from 'react';
import { Illustration } from '@/components/illustrations';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Item = { id: string; title: string; body: string; url: string | null; read: boolean; created_at: string | null };

/** Notifications drawer (slides in from the right). */
export function NotificationsMenu() {
    const { notificationsUnread } = usePage().props;
    const { t, locale } = useTrans();
    const [items, setItems] = useState<Item[] | null>(null);
    const [open, setOpen] = useState(false);

    const load = async () => {
        const res = await fetch('/notifications', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

        if (res.ok) {
            setItems((await res.json()).notifications);
        }
    };

    const fmt = (iso: string | null) =>
        iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '';

    return (
        <Sheet
            open={open}
            onOpenChange={(o) => {
                setOpen(o);

                if (o) {
                    void load();
                }
            }}
        >
            <SheetTrigger asChild>
                <Button variant="ghost" size="icon" className="relative rounded-full" aria-label={t('Notifications')} data-test="notifications-trigger">
                    <Bell className="size-[18px]" />
                    {notificationsUnread > 0 && (
                        <span className="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded-full bg-brand-gradient px-1 text-[10px] leading-4 font-semibold text-primary-foreground ring-2 ring-background">
                            {notificationsUnread > 9 ? '9+' : notificationsUnread}
                        </span>
                    )}
                </Button>
            </SheetTrigger>
            <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-md">
                <SheetHeader className="flex-row items-center justify-between border-b px-5 py-4">
                    <div>
                        <SheetTitle>{t('Notifications')}</SheetTitle>
                        <SheetDescription className="text-xs">{t('Invitations, number alerts and campaign updates.')}</SheetDescription>
                    </div>
                    {notificationsUnread > 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="mr-6 gap-1 text-xs"
                            onClick={() => router.post('/notifications/read', {}, { preserveScroll: true, onSuccess: () => void load() })}
                        >
                            <CheckCheck className="size-3.5" />
                            {t('Mark all read')}
                        </Button>
                    )}
                </SheetHeader>
                <div className="flex-1 overflow-y-auto">
                    {items === null ? (
                        <div className="grid gap-3 p-5">
                            {[0, 1, 2].map((i) => (
                                <div key={i} className="flex gap-3">
                                    <Skeleton className="size-2 rounded-full" />
                                    <div className="grid flex-1 gap-2">
                                        <Skeleton className="h-3.5 w-2/3" />
                                        <Skeleton className="h-3 w-full" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : items.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-6 py-16 text-center">
                            <Illustration name="empty" className="w-36" />
                            <p className="text-sm font-medium">{t("You're all caught up.")}</p>
                        </div>
                    ) : (
                        items.map((n) => (
                            <button
                                key={n.id}
                                type="button"
                                onClick={() => {
                                    if (n.url) {
                                        setOpen(false);
                                        router.visit(n.url);
                                    }
                                }}
                                className={cn('flex w-full gap-3 border-b px-5 py-4 text-left transition-colors hover:bg-accent', !n.read && 'bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}
                            >
                                <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-brand-gradient')} />
                                <span className="grid gap-0.5">
                                    <span className="text-sm font-medium">{n.title}</span>
                                    {n.body && <span className="text-xs text-muted-foreground">{n.body}</span>}
                                    <span className="text-[11px] text-muted-foreground">{fmt(n.created_at)}</span>
                                </span>
                            </button>
                        ))
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
