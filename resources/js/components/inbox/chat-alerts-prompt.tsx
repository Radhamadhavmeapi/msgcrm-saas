import { Link, usePage } from '@inertiajs/react';
import { BellRing, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import type { ChatShared } from '@/lib/chat-alerts';
import { playSound, pushSupported, registerServiceWorker, subscribePush } from '@/lib/chat-alerts';

const DISMISS_KEY = 'chat-alerts-prompt-dismissed';

/**
 * Friendly, dismissible card asking to turn on notifications. The browser permission dialog is
 * only opened when the person clicks "Turn on", never on page load.
 */
export function ChatAlertsPrompt() {
    const { t } = useTrans();
    const chat = usePage<{ chat: ChatShared }>().props.chat;
    const [state, setState] = useState<'hidden' | 'ask' | 'working' | 'done' | 'denied'>('hidden');

    useEffect(() => {
        if (!chat || typeof Notification === 'undefined') return;
        const dismissed = Number(localStorage.getItem(DISMISS_KEY) ?? 0);
        if (Notification.permission === 'default' && Date.now() - dismissed > 7 * 86400_000) setState('ask');
    }, [chat]);

    if (!chat || state === 'hidden') return null;

    const enable = async () => {
        setState('working');
        await registerServiceWorker();
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            setState('denied');
            return;
        }
        if (chat.vapidPublic && pushSupported()) await subscribePush(chat.vapidPublic).catch(() => false);
        if (chat.alerts.sound) playSound(chat.alerts.sound_name);
        setState('done');
        setTimeout(() => setState('hidden'), 4000);
    };

    return (
        <div role="status" className="flex items-start gap-3 rounded-2xl border border-[color-mix(in_oklab,var(--primary)_35%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)] p-3 text-sm">
            <BellRing className="mt-0.5 size-5 shrink-0 text-brand" />
            <div className="grid min-w-0 flex-1 gap-1">
                {state === 'done' ? (
                    <p className="font-medium">{t('Notifications are on. You will hear and see new messages even with this tab in the background.')}</p>
                ) : state === 'denied' ? (
                    <p>{t('Your browser blocked notifications. You can allow them from the lock icon in the address bar.')}</p>
                ) : (
                    <>
                        <p className="font-medium">{t('Never miss a customer message')}</p>
                        <p className="text-muted-foreground">
                            {chat.vapidPublic ? t('Get a notification and a sound for new chats, even when this tab is in the background or closed.') : t('Get a notification and a sound for new chats while this tab is open.')}{' '}
                            <Link href="/settings/notifications" className="underline">
                                {t('Choose which chats')}
                            </Link>
                        </p>
                        <div className="mt-1 flex gap-2">
                            <Button size="sm" variant="gradient" onClick={enable} disabled={state === 'working'}>
                                {t('Turn on notifications')}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                    localStorage.setItem(DISMISS_KEY, String(Date.now()));
                                    setState('hidden');
                                }}
                            >
                                {t('Not now')}
                            </Button>
                        </div>
                    </>
                )}
            </div>
            {(state === 'denied' || state === 'done') && (
                <Button size="icon" variant="ghost" className="size-7" aria-label={t('Close')} onClick={() => setState('hidden')}>
                    <X className="size-4" />
                </Button>
            )}
        </div>
    );
}
