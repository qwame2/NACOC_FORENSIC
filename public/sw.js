const CACHE_VERSION = 'nacoc-forensic-v1';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const OFFLINE_URL = '/offline.html';

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/NACOC_LOGO.png',
    '/favicon.ico',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('nacoc-forensic-') && key !== STATIC_CACHE)
                    .map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

function isStaticAssetRequest(url) {
    if (url.origin !== self.location.origin) {
        return false;
    }
    return url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/vendor/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.startsWith('/js/')
        || url.pathname.startsWith('/css/')
        || url.pathname === '/NACOC_LOGO.png'
        || url.pathname === '/favicon.ico';
}

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Never cache API, auth polling, or storage uploads
    if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/sanctum/')) {
        return;
    }

    // Navigation requests: network-first so live forensic data & CSRF tokens stay fresh
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    // Static assets: stale-while-revalidate for fast loading
    if (isStaticAssetRequest(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) =>
                cache.match(request).then((cached) => {
                    const networkFetch = fetch(request).then((response) => {
                        if (response && response.ok) {
                            cache.put(request, response.clone());
                        }
                        return response;
                    }).catch(() => cached);

                    return cached || networkFetch;
                })
            )
        );
    }
});

