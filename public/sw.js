// Hande High School ERP - Minimal Network-First PWA Service Worker
// Intentionally never caches authenticated HTML pages, POST/PUT/DELETE requests,
// or accounting/finance API responses so live ERP data and CSRF tokens are never stale.

const STATIC_CACHE = 'handehigh-pwa-static-v1';
const STATIC_ASSETS = [
    '/manifest.webmanifest',
    '/icons/favicon-32x32.png',
    '/icons/apple-touch-icon.png',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png',
    '/icons/icon-maskable-512x512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(STATIC_ASSETS))
            .catch(() => {})
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== STATIC_CACHE)
                    .map((key) => caches.delete(key))
            )
        )
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Cache-first only for immutable PWA icons/manifest; everything else goes straight to network
    if (STATIC_ASSETS.includes(url.pathname)) {
        event.respondWith(
            caches.match(req).then((cached) => cached || fetch(req))
        );
    }
});
