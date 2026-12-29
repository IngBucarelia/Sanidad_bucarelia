import { clientsClaim } from 'workbox-core';
import { precacheAndRoute, cleanupOutdatedCaches, matchPrecache } from 'workbox-precaching';
import { registerRoute } from 'workbox-routing';
import { NetworkFirst } from 'workbox-strategies';

const APP_PATH = '__PWA_APP_PATH__';
const SHELL_CACHE_NAME = 'bucarelia-pwa-shell-v3';
const SHELL_CACHE_PREFIX = 'bucarelia-pwa-shell-';

// The app requests activation only after confirming that no form is open.
// IndexedDB is intentionally never accessed or cleared here: this cache-only
// service worker cannot delete queued/draft records stored by Dexie.
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        event.waitUntil(self.skipWaiting());
    }
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const cacheNames = await caches.keys();

        await Promise.all(
            cacheNames
                .filter((name) => name.startsWith(SHELL_CACHE_PREFIX) && name !== SHELL_CACHE_NAME)
                .map((name) => caches.delete(name))
        );

        await clientsClaim();
    })());
});

cleanupOutdatedCaches();
precacheAndRoute(self.__WB_MANIFEST);

// Cache the /app HTML shell with NetworkFirst so online visits refresh the shell
// and offline visits (even days later) open immediately from cache.
const shellStrategy = new NetworkFirst({
    cacheName: SHELL_CACHE_NAME,
    networkTimeoutSeconds: 4,
});

registerRoute(
    ({ request, url }) => {
        if (request.mode !== 'navigate') {
            return false;
        }

        const isAppRoute = url.pathname === APP_PATH || url.pathname.startsWith(`${APP_PATH}/`);
        const isServiceFile = url.pathname.endsWith('/sw.js') || url.pathname.endsWith('/manifest.webmanifest');

        return isAppRoute && !isServiceFile;
    },
    async ({ event, request }) => {
        try {
            const response = await shellStrategy.handle({ event, request });

            if (response) {
                return response;
            }
        } catch {
            // Fall through to cached shell or precached index.html
        }

        const cache = await caches.open(SHELL_CACHE_NAME);
        const cachedApp = (await cache.match(`${APP_PATH}/`)) || (await cache.match(APP_PATH));

        if (cachedApp) {
            return cachedApp;
        }

        const precachedIndex = await matchPrecache('/build/pwa/index.html');

        if (precachedIndex) {
            return precachedIndex;
        }

        return new Response(
            '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Sin conexión</title></head><body style="font-family:system-ui;padding:2rem;background:#EAF6EE;color:#10261A"><h1>Sin conexión</h1><p>Abre la aplicación una vez con internet para guardarla en el dispositivo.</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }
);
