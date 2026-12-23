import {getCurrentScope, onScopeDispose, reactive, ref, watch} from "vue";
import {useToast} from "./useToast.js";
import {onStudioVideoChange} from "../Services/studioVideoEvents.js";
import {watchTranscode} from "../Services/transcodeWatcher.js";
import {isTranscodeFinal, mergeStatus, requestTranscodeRetry} from "../Api/transcode.js";
import {t} from "@Utils/i18n.js";

/**
 * Verilen videoların işleme (transcode) durumunu canlı tutar. İşlemesi bitmemiş video oldukça
 * kendiliğinden takip eder, kalmayınca durur, yenisi gelince yeniden başlar. Değişiklikler Reverb
 * ile anında gelir; WebSocket yoksa ya da koptuysa durum düzenli sorulur (transcodeWatcher).
 * Asıl işi sunucudaki dönüştürme servisi yapar; sayfa kapatılsa da işlem sürer.
 *
 * @param {() => Array<{id: string, transcode_status: string}>} videos  takip edilecek videolar
 * @returns {{statusOf: (video: Object) => Object, retry: (videoId: string) => Promise<void>, retrying: import('vue').Ref<Set<string>>}}
 *          statusOf: videonun sunucudan gelen en güncel durumuyla birleştirilmiş hali
 */
export function useTranscodeStatus(videos) {
    const toast = useToast()
    const retrying = ref(new Set())
    // Video kimliği => son bilinen durum (sorgu ya da canlı olay)
    const statuses = reactive({})
    // Video kimliği => takibi bırakan fonksiyon
    const watching = new Map()
    // Silinmiş videolar (404): artık takip edilmez
    const gone = new Set()

    const statusOf = video => ({...video, ...statuses[video.id]})

    // Gecikmiş bir cevap canlı olayla gelen ya da sayfayla gelen daha yeni durumu ezmesin
    const apply = data => {
        const previous = statuses[data.id] ?? videos().find(video => video.id === data.id)
        statuses[data.id] = mergeStatus(previous, data)
    }

    const unwatch = videoId => {
        watching.get(videoId)?.()
        watching.delete(videoId)
    }

    const pendingIds = () => videos()
        .filter(video => !gone.has(video.id) && !isTranscodeFinal(statusOf(video).transcode_status))
        .map(video => video.id)

    watch(pendingIds, ids => {
        for (const videoId of watching.keys()) if (!ids.includes(videoId)) unwatch(videoId)

        for (const videoId of ids) {
            if (watching.has(videoId)) continue

            watching.set(videoId, watchTranscode(videoId, {
                onStatus: apply,
                onGone: id => {
                    gone.add(id)
                    watching.delete(id)
                },
            }))
        }
    }, {immediate: true})

    // Sayfadaki videolar için canlı olaylar (başka sekme ya da cihazdan gelenler dahil)
    const stopLive = onStudioVideoChange(payload => {
        if (!videos().some(video => video.id === payload.id)) return

        if (payload.type === 'deleted') {
            gone.add(payload.id)
            unwatch(payload.id)
        } else {
            apply(payload)
        }
    })

    const retry = async videoId => {
        retrying.value = new Set([...retrying.value, videoId])

        try {
            // Yeniden deneme videoyu baştan sıraya sokar: önceki durumla birleştirilmez
            const status = await requestTranscodeRetry(videoId)
            statuses[videoId] = status
            toast.success(t('Video tekrar işlenmek üzere gönderildi'))
        } catch (error) {
            toast.error(error)
        } finally {
            retrying.value = new Set([...retrying.value].filter(id => id !== videoId))
        }
    }

    if (getCurrentScope()) {
        onScopeDispose(() => {
            for (const videoId of [...watching.keys()]) unwatch(videoId)
            stopLive()
        })
    }

    return {statusOf, retry, retrying}
}
