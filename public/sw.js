/* MsgCRM service worker: Web Push for Live Chat + installable app. No offline caching of app data. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// Network only (needed for installability; never serves stale, private pages from a cache).
self.addEventListener('fetch', () => {});

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: 'New message', body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(
        (async () => {
            // A visible, focused app window already alerts (sound + live list): do not double up.
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            if (windows.some((w) => w.focused && w.visibilityState === 'visible')) {
                return;
            }
            await self.registration.showNotification(data.title || 'New message', {
                body: data.body || '',
                tag: data.tag || 'chat',
                renotify: true,
                icon: '/icons/icon-192.png',
                badge: '/icons/badge-96.png',
                data: { url: data.url || '/live-chat' },
            });
        })(),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/live-chat', self.location.origin).href;

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            const existing = windows.find((w) => new URL(w.url).origin === self.location.origin);
            if (existing) {
                await existing.focus();
                return existing.navigate(url);
            }
            return self.clients.openWindow(url);
        })(),
    );
});
