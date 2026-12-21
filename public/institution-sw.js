const CACHE_NAME = 'eshikkha-institution-offline-v1';
const PRECACHE_URLS = [
    '/institution',
    '/institution/attendance',
    '/institution/routines',
    '/institution/homework-diary',
    '/institution/notices',
    '/js/institution-offline-sync.js',
];

self.addEventListener('install', (event) => {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) =>
            Promise.allSettled(
                PRECACHE_URLS.map((url) =>
                    fetch(url, { credentials: 'same-origin' })
                        .then((res) => (res.ok ? cache.put(url, res) : null))
                        .catch(() => null)
                )
            )
        )
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== CACHE_NAME)
                    .map((key) => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    const isInstitutionPage = url.origin === self.location.origin && url.pathname.startsWith('/institution');
    const isStaticAsset =
        url.origin === self.location.origin &&
        (url.pathname.startsWith('/js/') || url.pathname.startsWith('/build/'));

    if (!isInstitutionPage && !isStaticAsset) {
        return;
    }

    // Never serve stale sync API JSON from cache; network-first for pages and assets.
    if (url.pathname.startsWith('/institution/offline-sync/')) {
        return;
    }

    event.respondWith(
        fetch(request)
            .then((response) => {
                if (response && response.status === 200) {
                    const cloned = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, cloned)).catch(() => {});
                }
                return response;
            })
            .catch(() =>
                caches.match(request).then((cached) => {
                    if (cached) {
                        return cached;
                    }
                    return caches.match('/institution');
                })
            )
    );
});
