import { router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Item = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string | null;
};

export function NotificationsMenu() {
    const { notificationsUnread } = usePage().props;
    const { t, locale } = useTrans();
    const [items, setItems] = useState<Item[] | null>(null);

    const load = async () => {
        const res = await fetch('/notifications', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (res.ok) {
            setItems((await res.json()).notifications);
        }
    };

    const fmt = (iso: string | null) =>
        iso
            ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', {
                  dateStyle: 'medium',
                  timeStyle: 'short',
              }).format(new Date(iso))
            : '';

    return (
        <Popover onOpenChange={(open) => open && void load()}>
            <PopoverTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={t('Notifications')}
                    data-test="notifications-trigger"
                >
                    <Bell className="size-5" />
                    {notificationsUnread > 0 && (
                        <span className="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] leading-4 font-semibold text-primary-foreground">
                            {notificationsUnread > 9 ? '9+' : notificationsUnread}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between border-b px-4 py-3">
                    <p className="text-sm font-semibold">{t('Notifications')}</p>
                    {notificationsUnread > 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="h-7 gap-1 text-xs"
                            onClick={() =>
                                router.post('/notifications/read', {}, {
                                    preserveScroll: true,
                                    onSuccess: () => void load(),
                                })
                            }
                        >
                            <CheckCheck className="size-3.5" />
                            {t('Mark all read')}
                        </Button>
                    )}
                </div>
                <div className="max-h-96 overflow-y-auto">
                    {items === null ? (
                        <div className="flex justify-center py-8">
                            <Spinner />
                        </div>
                    ) : items.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-4 py-10 text-center">
                            <Bell className="size-8 text-muted-foreground/50" />
                            <p className="text-sm text-muted-foreground">
                                {t("You're all caught up.")}
                            </p>
                        </div>
                    ) : (
                        items.map((n) => (
                            <button
                                key={n.id}
                                type="button"
                                onClick={() => n.url && router.visit(n.url)}
                                className={cn(
                                    'flex w-full gap-3 border-b px-4 py-3 text-left last:border-0 hover:bg-muted/50',
                                    !n.read && 'bg-accent/40',
                                )}
                            >
                                <span
                                    className={cn(
                                        'mt-1.5 size-2 shrink-0 rounded-full',
                                        n.read ? 'bg-transparent' : 'bg-primary',
                                    )}
                                />
                                <span className="grid gap-0.5">
                                    <span className="text-sm font-medium">{n.title}</span>
                                    {n.body && (
                                        <span className="text-xs text-muted-foreground">{n.body}</span>
                                    )}
                                    <span className="text-[11px] text-muted-foreground">
                                        {fmt(n.created_at)}
                                    </span>
                                </span>
                            </button>
                        ))
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
