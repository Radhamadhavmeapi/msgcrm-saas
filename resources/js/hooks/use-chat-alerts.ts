import { usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import type { ChatShared } from '@/lib/chat-alerts';
import { hasPushSubscription, playSound, pushSupported, registerServiceWorker, setFaviconBadge, setTitleCount, subscribePush } from '@/lib/chat-alerts';

type InboxEvent = { conversation: { id: number; name: string | null; phone: string; assigned_to: { id: number } | null; unread: number; status: string; number_badge?: { nickname: string; last4: string } | null }; message: { direction: string; body: string | null } | null };

/**
 * App-wide Live Chat alerts (mounted once in the app layout): unread count in the tab title and
 * favicon, sound on new incoming messages (per the user's scope), a page notification when the tab
 * is hidden and Web Push is not active (same tag as push, so never twice), and silent re-subscribe
 * when permission was granted earlier.
 */
export function useChatAlerts() {
    const page = usePage<{ chat: ChatShared; workspace?: { id: number } }>();
    const chat = page.props.chat;
    const workspaceId = page.props.workspace?.id ?? 0;
    const [unread, setUnread] = useState(chat?.unread ?? 0);
    const pushOn = useRef(false);
    const refresh = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => setUnread(chat?.unread ?? 0), [chat?.unread]);

    // Title + favicon follow the count (and survive Inertia title changes).
    useEffect(() => {
        setTitleCount(unread);
        setFaviconBadge(unread);
        const title = document.querySelector('title');
        const obs = title ? new MutationObserver(() => setTitleCount(unread)) : null;
        if (title) obs?.observe(title, { childList: true });

        return () => obs?.disconnect();
    }, [unread]);

    // Service worker (PWA + push) and silent re-subscribe on browsers that already allowed it.
    useEffect(() => {
        if (!chat) return;
        void registerServiceWorker();
        if (chat.vapidPublic && chat.alerts.push && pushSupported() && Notification.permission === 'granted') {
            void subscribePush(chat.vapidPublic).then((ok) => (pushOn.current = ok));
        } else {
            void hasPushSubscription().then((on) => (pushOn.current = on));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [chat?.vapidPublic, chat?.alerts.push]);

    useEcho<InboxEvent>(
        page.props.workspace?.live_channel ?? `workspace.${workspaceId}`,
        '.inbox.updated',
        (e) => {
            if (!chat) return;
            if (refresh.current) clearTimeout(refresh.current);
            refresh.current = setTimeout(() => {
                fetch('/live-chat/unread', { headers: { Accept: 'application/json' } })
                    .then((r) => (r.ok ? r.json() : null))
                    .then((d) => d && setUnread(d.unread))
                    .catch(() => undefined);
            }, 800);

            if (e.message?.direction !== 'in') return;
            const c = e.conversation;
            const wanted = chat.alerts.scope === 'all' || (chat.alerts.scope === 'assigned' && c.assigned_to?.id === chat.userId);
            if (!wanted) return;
            const who = c.name || `+${c.phone}`;
            const nb = c.number_badge;
            // "New message on Sales ·5202 from Rajesh": which of the workspace's numbers it came in on.
            const title = nb ? `New message on ${nb.last4 ? `${nb.nickname} ·${nb.last4}` : nb.nickname} from ${who}` : who;
            if (chat.alerts.sound) {
                playSound(chat.alerts.sound_name);
                const here = window.location.pathname === '/live-chat' && new URLSearchParams(window.location.search).get('c') === String(c.id);
                if (!document.hidden && !here) toast(title, { description: e.message?.body ?? '', action: { label: 'Open', onClick: () => (window.location.href = `/live-chat?c=${c.id}`) } });
            }
            if (document.hidden && !pushOn.current && typeof Notification !== 'undefined' && Notification.permission === 'granted') {
                void navigator.serviceWorker?.getRegistration('/').then((reg) =>
                    reg?.showNotification(title, { body: e.message?.body ?? '', tag: `conv-${c.id}`, icon: '/icons/icon-192.png', data: { url: `/live-chat?c=${c.id}` } }),
                );
            }
        },
        [workspaceId, chat?.alerts.scope, chat?.alerts.sound, chat?.alerts.sound_name],
    );

    return unread;
}
