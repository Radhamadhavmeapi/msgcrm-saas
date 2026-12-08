import { router, usePage } from '@inertiajs/react';
import { Bell, Check, CheckCheck, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { Illustration } from '@/components/illustrations';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/lib/time';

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

    // Each action changes only this user's own notices; the unread badge refreshes at once.
    const act = async (method: 'POST' | 'DELETE', url: string, update: (list: Item[]) => Item[]) => {
        setItems((list) => (list ? update(list) : list));
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        await fetch(url, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
        router.reload({ only: ['notificationsUnread'] });
    };
    const readOne = (id: string) => act('POST', `/notifications/${id}/read`, (l) => l.map((n) => (n.id === id ? { ...n, read: true } : n)));
    const removeOne = (id: string) => act('DELETE', `/notifications/${id}`, (l) => l.filter((n) => n.id !== id));
    const readAll = () => act('POST', '/notifications/read', (l) => l.map((n) => ({ ...n, read: true })));
    const clearAll = () => act('DELETE', '/notifications', () => []);

    const fmt = (iso: string | null) =>
        iso ? formatDateTime(iso) : '';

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
                    <div className="mr-6 flex gap-1">
                        {notificationsUnread > 0 && (
                            <Button variant="ghost" size="sm" className="gap-1 text-xs" onClick={() => void readAll()} data-test="notifications-read-all">
                                <CheckCheck className="size-3.5" />
                                {t('Mark all as read')}
                            </Button>
                        )}
                        {!!items?.length && (
                            <Button variant="ghost" size="sm" className="gap-1 text-xs" onClick={() => void clearAll()} data-test="notifications-clear">
                                <Trash2 className="size-3.5" />
                                {t('Clear all')}
                            </Button>
                        )}
                    </div>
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
                            <div key={n.id} className={cn('group flex border-b transition-colors hover:bg-accent', !n.read && 'bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (!n.read) void readOne(n.id);
                                        if (n.url) {
                                            setOpen(false);
                                            router.visit(n.url);
                                        }
                                    }}
                                    className="flex min-w-0 flex-1 gap-3 py-4 pl-5 text-left"
                                >
                                    <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-brand-gradient')} />
                                    <span className="grid gap-0.5">
                                        <span className="text-sm font-medium">{n.title}</span>
                                        {n.body && <span className="text-xs text-muted-foreground">{n.body}</span>}
                                        <span className="text-[11px] text-muted-foreground">{fmt(n.created_at)}</span>
                                    </span>
                                </button>
                                <div className="flex shrink-0 flex-col gap-1 px-2 py-3">
                                    {!n.read && (
                                        <button type="button" onClick={() => void readOne(n.id)} aria-label={t('Mark as read')} title={t('Mark as read')} className="rounded-md p-1 text-muted-foreground hover:bg-background hover:text-foreground" data-test="notification-read">
                                            <Check className="size-3.5" />
                                        </button>
                                    )}
                                    <button type="button" onClick={() => void removeOne(n.id)} aria-label={t('Delete')} title={t('Delete')} className="rounded-md p-1 text-muted-foreground hover:bg-background hover:text-foreground" data-test="notification-delete">
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            </div>
                        ))
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
