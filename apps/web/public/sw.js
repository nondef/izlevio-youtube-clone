/*
 * Çevrimdışı indirmeler için Service Worker.
 *
 * - "offline-videos": indirilen videoların HLS listeleri, parçaları ve küçük resimleri.
 *   Bu önbelleği sayfa doldurur (resources/js/Composables/useOfflineDownloads.js, Services/offlineDownloads.js);
 *   burada yalnızca okunur. İstek önbellekte varsa ağa hiç gidilmez.
 * - "app-shell": İndirilenler sayfasının HTML'i ve derlenmiş dosyaları; internet
 *   yokken /feed/downloads açılabilsin diye. Bunu da sayfa doldurur.
 */

const VIDEO_CACHE = 'offline-videos-v1'
const SHELL_CACHE = 'app-shell-v1'
const DOWNLOADS_PATH = '/feed/downloads'

// Yalnızca video ve görsel dosyaları önbelleğe bakılarak yanıtlanır
const MEDIA_FILE = /\.(m3u8|ts|m4s|mp4|aac|jpe?g|png|webp|avif)$/i

self.addEventListener('install', () => self.skipWaiting())

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keep = [VIDEO_CACHE, SHELL_CACHE]
        const names = await caches.keys()
        await Promise.all(names.filter(name => !keep.includes(name)).map(name => caches.delete(name)))
        await self.clients.claim()
    })())
})

self.addEventListener('fetch', event => {
    const request = event.request

    if (request.method !== 'GET') {
        return
    }

    const url = new URL(request.url)

    if (MEDIA_FILE.test(url.pathname)) {
        event.respondWith(fromCacheOrNetwork(VIDEO_CACHE, request))
        return
    }

    if (url.origin === self.location.origin && url.pathname === DOWNLOADS_PATH && request.mode === 'navigate') {
        event.respondWith(networkThenShell(request))
        return
    }

    // Derlenmiş dosyaların adları içeriğe göre değişir; önbellekteki sürüm her zaman doğrudur
    if (url.origin === self.location.origin && url.pathname.startsWith('/build/')) {
        event.respondWith(fromCacheOrNetwork(SHELL_CACHE, request))
    }
})

async function fromCacheOrNetwork(cacheName, request) {
    const cached = await caches.open(cacheName).then(cache => cache.match(request.url))

    return cached ?? fetch(request)
}

// İnternet varken sayfa her zaman sunucudan gelir; yoksa son kaydedilen kopya açılır
async function networkThenShell(request) {
    try {
        return await fetch(request)
    } catch (error) {
        const cached = await caches.open(SHELL_CACHE).then(cache => cache.match(DOWNLOADS_PATH))

        if (cached) {
            return cached
        }

        throw error
    }
}
