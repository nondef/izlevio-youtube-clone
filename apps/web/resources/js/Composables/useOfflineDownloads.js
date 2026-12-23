import {computed, reactive} from "vue";
import {usePage} from "@inertiajs/vue3";
import {
    absolute,
    cacheDownloadsPage,
    deleteUrls,
    offlineMaster,
    openVideoCache,
    segmentUrls,
    storageFor,
} from "../Services/offlineDownloads.js";
import {t} from "@Utils/i18n.js";

/**
 * İndirme işlemleri ve süren indirmelerin durumu. Önbellek, ana liste ayrıştırma ve
 * çıkışta temizlik bkz. Services/offlineDownloads.js
 */

const PARALLEL_REQUESTS = 4

// Sayfa değişse de süren indirmeler: {videoId: {progress, quality, controller}}
const active = reactive({})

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
            const cache = await openVideoCache()
            const queue = []

            // Kalitenin listesi ve (ayrıysa) sesin listesi; ikisinin de parçaları indirilir
            for (const url of [variant.url, variant.audioUrl].filter(Boolean)) {
                const playlistResponse = await fetch(url, {signal: controller.signal})
                if (!playlistResponse.ok) throw new Error(t('Video listesi alınamadı'))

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
                    if (!response.ok) throw new Error(t('Video parçası alınamadı'))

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
                ? new Error(t('Cihazda yeterli depolama alanı yok.'))
                : new Error(t('Video indirilemedi. İnternet bağlantınızı kontrol edip tekrar deneyin.'))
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
