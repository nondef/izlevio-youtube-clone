import {computed, reactive} from "vue";
import {usePage} from "@inertiajs/vue3";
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
const PARALLEL_REQUESTS = 4

export const offlineSupported = typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'caches' in window

// Yalnızca herkese açık ve işlenmiş videolar indirilebilir
export const canDownload = video => offlineSupported && !!video.video_url && !!video.is_published

// Sayfa değişse de süren indirmeler: {videoId: {progress, quality, controller}}
const active = reactive({})

const storages = {}
const storageFor = userId => storages[userId] ??= useStorage(`offline-downloads:${userId}`, {})

const absolute = (uri, base) => new URL(uri, base).href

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
const offlineMaster = variant => [
    '#EXTM3U',
    '#EXT-X-VERSION:3',
    `#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="audio",NAME="Ses",DEFAULT=YES,AUTOSELECT=YES,URI="${variant.audioUrl}"`,
    `#EXT-X-STREAM-INF:BANDWIDTH=${variant.bandwidth},AUDIO="audio"`,
    variant.url,
    '',
].join('\n')

/** Medya listesindeki tüm dosyalar: parçalar, başlangıç parçası (EXT-X-MAP) ve anahtarlar */
const segmentUrls = (playlist, base) => playlist.split('\n')
    .map(line => line.trim())
    .flatMap(line => {
        if (!line) return []
        if (!line.startsWith('#')) return [absolute(line, base)]

        const uri = line.match(/^#EXT-X-(?:MAP|KEY):.*URI="([^"]+)"/)?.[1]
        return uri ? [absolute(uri, base)] : []
    })

const deleteUrls = async urls => {
    const cache = await caches.open(VIDEO_CACHE)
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

/** Oturumdaki kullanıcının indirmeleri ve işlemleri */
export function useOfflineDownloads() {
    const page = usePage()
    const downloads = storageFor(page.props.auth.user?.id ?? 'guest')

    const list = computed(() => Object.values(downloads.value)
        .sort((a, b) => b.downloadedAt.localeCompare(a.downloadedAt)))

    const totalBytes = computed(() => list.value.reduce((sum, item) => sum + (item.size ?? 0), 0))

    const download = async (video, variant) => {
        if (active[video.id] || downloads.value[video.id]) {
            return
        }

        const controller = new AbortController()
        active[video.id] = {progress: 0, quality: variant.height, controller, title: video.title, thumbnail: video.video_thumbnail}

        // Tarayıcı yer açmak için önbelleği kendiliğinden silmesin
        navigator.storage?.persist?.().catch(() => {})

        const saved = []

        try {
            const cache = await caches.open(VIDEO_CACHE)
            const queue = []

            // Kalitenin listesi ve (ayrıysa) sesin listesi; ikisinin de parçaları indirilir
            for (const url of [variant.url, variant.audioUrl].filter(Boolean)) {
                const playlistResponse = await fetch(url, {signal: controller.signal})
                if (!playlistResponse.ok) throw new Error('Video listesi alınamadı')

                const playlist = await playlistResponse.clone().text()
                await cache.put(url, playlistResponse)
                saved.push(url)
                queue.push(...segmentUrls(playlist, url))
            }

            let playlistUrl = variant.url

            if (variant.audioUrl) {
                playlistUrl = absolute(`offline-${variant.height}.m3u8`, variant.masterUrl)
                await cache.put(playlistUrl, new Response(offlineMaster(variant), {
                    headers: {'Content-Type': 'application/vnd.apple.mpegurl'},
                }))
                saved.push(playlistUrl)
            }

            const total = queue.length
            let done = 0
            let size = 0

            const worker = async () => {
                while (queue.length) {
                    const url = queue.shift()
                    const response = await fetch(url, {signal: controller.signal})
                    if (!response.ok) throw new Error('Video parçası alınamadı')

                    const blob = await response.blob()
                    await cache.put(url, new Response(blob, {headers: response.headers}))
                    saved.push(url)

                    size += blob.size
                    active[video.id].progress = ++done / total
                }
            }

            // Bir parça alınamazsa diğer istekler de durdurulur ve hepsinin bitmesi beklenir; yoksa
            // silme bittikten sonra önbelleğe parça yazmaya ve ilerleme güncellemeye devam ederlerdi
            let failure = null
            await Promise.all(Array.from({length: PARALLEL_REQUESTS}, () => worker().catch(error => {
                failure ??= error
                controller.abort()
            })))
            if (failure) throw failure

            // Küçük resim başka sunucudaysa (CORS yoksa) atlanır; video yine oynar
            if (video.video_thumbnail) {
                try {
                    const thumbnail = await fetch(video.video_thumbnail, {signal: controller.signal})
                    if (thumbnail.ok) {
                        await cache.put(video.video_thumbnail, thumbnail)
                        saved.push(video.video_thumbnail)
                    }
                } catch {
                    // önemsiz
                }
            }

            downloads.value = {
                ...downloads.value,
                [video.id]: {
                    id: video.id,
                    title: video.title,
                    thumbnail: video.video_thumbnail,
                    duration: video.duration,
                    channel: video.channel ? {name: video.channel.name, identifier: video.channel.identifier} : null,
                    quality: variant.height,
                    size,
                    playlistUrl,
                    // Safari'nin yerel oynatıcısı istekleri Service Worker'dan geçirmez; önbellekteki
                    // ana liste sunucuda olmadığından o oynatıcıya sunucudaki gerçek liste verilir
                    nativeUrl: variant.audioUrl ? variant.masterUrl : variant.url,
                    urls: saved,
                    downloadedAt: new Date().toISOString(),
                },
            }

            cacheDownloadsPage()
        } catch (error) {
            await deleteUrls(saved)

            if (error.name === 'AbortError') {
                return
            }

            throw error.name === 'QuotaExceededError'
                ? new Error('Cihazda yeterli depolama alanı yok.')
                : new Error('Video indirilemedi. İnternet bağlantınızı kontrol edip tekrar deneyin.')
        } finally {
            delete active[video.id]
        }
    }

    const cancel = id => active[id]?.controller.abort()

    const remove = async id => {
        const item = downloads.value[id]
        if (!item) return

        const {[id]: _, ...rest} = downloads.value
        downloads.value = rest
        await deleteUrls(item.urls)
    }

    return {downloads, list, active, totalBytes, download, cancel, remove}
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

export const formatBytes = bytes => {
    if (!bytes) return '0 MB'
    const units = ['B', 'KB', 'MB', 'GB']
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
    return `${new Intl.NumberFormat('tr', {maximumFractionDigits: index > 2 ? 1 : 0}).format(bytes / 1024 ** index)} ${units[index]}`
}
