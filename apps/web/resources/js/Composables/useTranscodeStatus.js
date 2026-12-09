import {onBeforeUnmount, ref} from "vue";
import {useToast} from "./useToast.js";
import {onStudioVideoChange} from "./useUploadManager.js";
import {pollDelay} from "./realtime.js";
import {fetchTranscodeStatus, requestTranscodeRetry} from "./transcode.js";

/**
 * İşlenmekte olan videoların durumunu takip eder. Değişiklikler Reverb ile anında gelir;
 * WebSocket yoksa ya da bağlantı koptuysa durum düzenli aralıklarla sorulur.
 * Asıl işi sunucudaki dönüştürme servisi yapar; bu yalnızca ekranı günceller,
 * sayfa kapatılsa da işlem devam eder.
 */
export function useTranscodeStatus({onUpdate, intervalMs = 4000} = {}) {
    const toast = useToast()
    const retrying = ref(new Set())
    let timer = null
    // Her watch/stop çağrısında artar; süren bir sorgu bittiğinde eski takip yeniden kurulmasın
    let generation = 0
    let watchedIds = () => []

    // Takip edilen videolar için canlı olaylar
    const stopLive = onStudioVideoChange(payload => {
        if (payload.type !== 'deleted' && watchedIds().includes(payload.id)) onUpdate?.(payload)
    })

    const stop = () => {
        generation++
        clearTimeout(timer)
    }

    // ids: () => takip edilecek video kimlikleri
    const watch = ids => {
        stop()
        watchedIds = ids
        const current = generation

        const schedule = () => timer = setTimeout(tick, pollDelay(intervalMs))

        const tick = async () => {
            const pending = ids()
            if (!pending.length) return

            const results = await Promise.allSettled(pending.map(fetchTranscodeStatus))
            results.forEach(result => result.status === 'fulfilled' && onUpdate?.(result.value))

            // Bu arada durdurulduysa (sayfadan çıkış, yeniden watch) ikinci bir zamanlayıcı kurulmaz
            if (current === generation) schedule()
        }

        schedule()
    }

    const retry = async videoId => {
        retrying.value = new Set([...retrying.value, videoId])

        try {
            onUpdate?.(await requestTranscodeRetry(videoId))
            toast.success('Video tekrar işlenmek üzere gönderildi')
        } catch (error) {
            toast.error(error)
        } finally {
            retrying.value = new Set([...retrying.value].filter(id => id !== videoId))
        }
    }

    onBeforeUnmount(() => {
        stop()
        stopLive()
    })

    return {watch, stop, retry, retrying}
}
