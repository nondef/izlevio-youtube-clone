import {useStorage} from "@vueuse/core";

/**
 * Videoları internetsiz izlemek için tarayıcıya indirir.
 *
 * Videolar HLS olarak tutulduğundan seçilen kalitenin listesi (index.m3u8), varsa ayrı ses listesi
 * ve tüm parçaları Cache Storage'a yazılır; public/sw.js bunları ağ yerine önbellekten verir.
 * Hangi videoların indirildiği (başlık, kalite, boyut...) localStorage'da, kullanıcıya
 * özel bir anahtarda durur; böylece aynı tarayıcıdaki başka hesap bunları görmez.
 */


const VIDEO_CACHE = 'offline-videos-v1'
const SHELL_CACHE = 'app-shell-v1'

export const offlineSupported = typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'caches' in window

// Yalnızca herkese açık ve işlenmiş videolar indirilebilir
export const canDownload = video => offlineSupported && !!video.video_url && !!video.is_published

const storages = {}
export const storageFor = userId => storages[userId] ??= useStorage(`offline-downloads:${userId}`, {})

export const absolute = (uri, base) => new URL(uri, base).href

/**
 * Ana listedeki kalite seçenekleri: [{height, bandwidth, url, audioUrl, estimatedBytes}]
 * Yeni videolarda kalitelerin listelerinde yalnızca görüntü vardır; ses, bütün kalitelerin paylaştığı
 * ayrı bir listededir (audioUrl). Eski videolarda ses kalitenin içindedir (audioUrl yok).
 */
export async function fetchVariants(video) {
    const response = await fetch(video.video_url)
    const text = await response.text()
    const lines = text.split('\n').map(line => line.trim())

    // Ses grupları: GROUP-ID -> ses listesinin adresi
    const audioGroups = Object.fromEntries(lines
        .filter(line => line.startsWith('#EXT-X-MEDIA:') && line.includes('TYPE=AUDIO'))
        .map(line => [line.match(/GROUP-ID="([^"]+)"/)?.[1], line.match(/URI="([^"]+)"/)?.[1]])
        .filter(([group, uri]) => group && uri)
        .map(([group, uri]) => [group, absolute(uri, response.url)]))

    const variants = []

    lines.forEach((line, index) => {
        if (!line.startsWith('#EXT-X-STREAM-INF:')) {
            return
        }

        const bandwidth = Number(line.match(/BANDWIDTH=(\d+)/)?.[1] ?? 0)
        const height = Number(line.match(/RESOLUTION=\d+x(\d+)/)?.[1] ?? 0)
        const uri = lines.slice(index + 1).find(next => next && !next.startsWith('#'))

        if (uri) {
            variants.push({
                height,
                bandwidth,
                url: absolute(uri, response.url),
                audioUrl: audioGroups[line.match(/AUDIO="([^"]+)"/)?.[1]] ?? null,
                masterUrl: response.url,
                estimatedBytes: video.duration ? Math.round(bandwidth / 8 * video.duration) : null,
            })
        }
    })

    return variants.sort((a, b) => b.height - a.height)
}

/**
 * Ses ayrı listedeyse indirilen kalite tek başına sessiz oynar. Oynatıcıya, indirilen kaliteyi ve
 * sesi birlikte gösteren küçük bir ana liste verilir; bu liste de önbelleğe yazılır.
 */
export const offlineMaster = variant => [
    '#EXTM3U',
    '#EXT-X-VERSION:3',
    `#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="audio",NAME="Ses",DEFAULT=YES,AUTOSELECT=YES,URI="${variant.audioUrl}"`,
    `#EXT-X-STREAM-INF:BANDWIDTH=${variant.bandwidth},AUDIO="audio"`,
    variant.url,
    '',
].join('\n')

/** Medya listesindeki tüm dosyalar: parçalar, başlangıç parçası (EXT-X-MAP) ve anahtarlar */
export const segmentUrls = (playlist, base) => playlist.split('\n')
    .map(line => line.trim())
    .flatMap(line => {
        if (!line) return []
        if (!line.startsWith('#')) return [absolute(line, base)]

        const uri = line.match(/^#EXT-X-(?:MAP|KEY):.*URI="([^"]+)"/)?.[1]
        return uri ? [absolute(uri, base)] : []
    })

export const openVideoCache = () => caches.open(VIDEO_CACHE)

export const deleteUrls = async urls => {
    const cache = await openVideoCache()
    await Promise.all(urls.map(url => cache.delete(url)))
}

/**
 * İndirilenler sayfasının HTML'i ve derlenmiş dosyaları önbelleğe yazılır ki internet
 * yokken de açılabilsin. Vite geliştirme sunucusu açıkken (manifest yok) atlanır.
 */
export async function cacheDownloadsPage() {
    try {
        const manifest = await fetch('/build/manifest.json', {cache: 'no-store'}).then(response => {
            if (!response.ok) throw new Error('manifest yok')
            return response.json()
        })

        const files = new Set()
        const collect = key => {
            const entry = manifest[key]
            if (!entry || files.has(`/build/${entry.file}`)) return
            files.add(`/build/${entry.file}`)
            entry.css?.forEach(file => files.add(`/build/${file}`))
            entry.imports?.forEach(collect)
        }
        collect('resources/js/app.js')
        collect('resources/js/Pages/Feed/Downloads.vue')

        const page = await fetch(route('feed.downloads.index'), {headers: {Accept: 'text/html'}})
        if (!page.ok || page.redirected) return

        // Eski sürümün dosyaları birikmesin
        await caches.delete(SHELL_CACHE)
        const cache = await caches.open(SHELL_CACHE)
        await cache.put('/feed/downloads', page)
        await cache.addAll([...files])
    } catch {
        // Sayfa önbelleğe alınamazsa indirilen videolar yine internet varken izlenebilir
    }
}

/** Çıkış yapılırken bu tarayıcıdaki tüm indirmeler ve kaydedilen sayfa silinir */
export async function clearOfflineData() {
    if (!offlineSupported) return

    Object.values(storages).forEach(storage => storage.value = {})
    Object.keys(localStorage)
        .filter(key => key.startsWith('offline-downloads:'))
        .forEach(key => localStorage.removeItem(key))

    await Promise.all([caches.delete(VIDEO_CACHE), caches.delete(SHELL_CACHE)])
}
