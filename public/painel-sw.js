/*
 * Service worker do painel do lojista: recebe o push de pedido novo
 * mesmo com o navegador fechado (ou o painel em outra aba) e abre o pedido no clique.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: 'Novo pedido', body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(self.registration.showNotification(data.title || 'Novo pedido', {
        body: data.body || '',
        icon: data.icon || undefined,
        tag: data.tag || undefined,
        renotify: Boolean(data.tag),
        data: { url: data.url || '/painel' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/painel';

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if (client.url.includes('/painel') && 'focus' in client) {
                try { await client.navigate(url); } catch (e) {}
                return client.focus();
            }
        }

        return self.clients.openWindow(url);
    })());
});
