const CACHE_NAME = 'exampilot-static-v4';
const OFFLINE_URL = '/offline.html';
const OFFLINE_PRACTICE_URL = '/offline-practice.html';
const MAX_CACHED_ASSETS = 40;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll([
                OFFLINE_URL,
                OFFLINE_PRACTICE_URL,
                '/pwa-install.js',
                '/offline-practice.js',
                '/offline-store.js',
                '/manifest.webmanifest',
                '/images/pwa-icon.svg',
            ]))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys
                .filter((key) => key.startsWith('exampilot-static-') && key !== CACHE_NAME)
                .map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(async () => {
            const fallback = url.pathname === OFFLINE_PRACTICE_URL ? OFFLINE_PRACTICE_URL : OFFLINE_URL;
            return (await caches.match(fallback)) || Response.error();
        }));
        return;
    }

    if (!isPublicStaticAsset(url.pathname)) return;

    event.respondWith((async () => {
        const cache = await caches.open(CACHE_NAME);
        const cached = await cache.match(request);
        if (cached) return cached;

        const response = await fetch(request);
        if (response.ok && response.type === 'basic') {
            try {
                await cache.put(request, response.clone());
                await trimCache(cache);
            } catch (error) {
                console.warn('ExamPilot could not cache a static asset.', error);
            }
        }
        return response;
    })());
});

function isPublicStaticAsset(pathname) {
    return pathname === '/manifest.webmanifest'
        || pathname === '/pwa-install.js'
        || pathname === '/offline-practice.js'
        || pathname === '/offline-store.js'
        || pathname === '/favicon.svg'
        || pathname.startsWith('/images/')
        || /^\/build\/assets\/[^/]+\.(?:css|js|png|svg|webp|woff2?)$/.test(pathname);
}

async function trimCache(cache) {
    const keys = await cache.keys();
    const excess = keys.length - MAX_CACHED_ASSETS;
    if (excess > 0) {
        await Promise.all(keys.slice(0, excess).map((key) => cache.delete(key)));
    }
}
