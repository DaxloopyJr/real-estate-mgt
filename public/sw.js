const VERSION = 'smart-tenant-v3';
const STATIC_CACHE = `${VERSION}-static`;
const SAFE_ASSETS = ['/offline', '/icon-192.png', '/icon-512.png', '/favicon.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(SAFE_ASSETS)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('smart-tenant-') && key !== STATIC_CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => (await caches.match('/offline')) || Response.error())
        );
        return;
    }

    const safe = url.pathname.startsWith('/build/') || SAFE_ASSETS.includes(url.pathname) || url.pathname === '/apple-touch-icon.png';
    if (!safe) return;
    event.respondWith(
        caches.match(request).then((cached) => {
            const network = fetch(request).then((response) => {
                if (response.ok) caches.open(STATIC_CACHE).then((cache) => cache.put(request, response.clone()));
                return response;
            });
            return cached || network;
        })
    );
});

self.addEventListener('push', (event) => {
    let data = { title: 'Property update', body: 'You have a new account update.' };
    if (event.data) {
        try { data = { ...data, ...event.data.json() }; } catch (error) { data.body = event.data.text(); }
    }
    event.waitUntil(self.registration.showNotification(data.title, {
        body: data.body,
        icon: '/icon-192.png',
        badge: '/favicon.png',
        data: { url: data.url || '/notifications' },
        tag: data.tag || 'smart-tenant-update',
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            const existing = clients.find((client) => client.url.includes(self.location.origin));
            if (existing) { existing.navigate(event.notification.data.url); return existing.focus(); }
            return self.clients.openWindow(event.notification.data.url);
        })
    );
});

self.addEventListener('sync', (event) => {
    if (event.tag === 'smart-tenant-outbox') event.waitUntil(replayOutbox());
});

function openOutbox() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('smart-tenant-outbox', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('operations', { keyPath: 'id', autoIncrement: true });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}
function requestResult(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}
function replayOutbox() {
    if (navigator.locks?.request) {
        return navigator.locks.request('smart-tenant-outbox-replay', replayOutboxNow);
    }

    return replayOutboxNow();
}

async function replayOutboxNow() {
    const db = await openOutbox();
    const operations = await requestResult(db.transaction('operations', 'readonly').objectStore('operations').getAll());
    for (const operation of operations) {
        const body = new FormData();
        operation.entries.forEach(([key, value]) => body.append(key, value));
        const response = await fetch(operation.url, {
            method: operation.method,
            body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok || new URL(response.url).pathname === '/login') throw new Error('Queued operation needs attention');
        await requestResult(db.transaction('operations', 'readwrite').objectStore('operations').delete(operation.id));
    }
}
