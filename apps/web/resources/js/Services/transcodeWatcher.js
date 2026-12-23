import {createPoller} from "../Utils/poller.js";
import {pollDelay} from "./realtime.js";
import {fetchTranscodeStatus} from "../Api/transcode.js";

/**
 * İşlenen videoların durum sorgusu için tek döngü. Yükleme paneli (Stores/uploadStore.js) ve
 * stüdyo sayfaları (useTranscodeStatus) aynı videoyu takip etse de video turda bir kez sorulur.
 * Değişiklikler normalde Reverb ile anında gelir; bu yalnızca yedektir (bkz. pollDelay).
 */

const POLL_INTERVAL_MS = 4000

/** @type {Map<string, Set<{onStatus: Function, onGone?: Function}>>} video kimliği => dinleyiciler */
const listeners = new Map()

const poller = createPoller(pollOnce, {interval: POLL_INTERVAL_MS, delay: pollDelay})

async function pollOnce() {
    await Promise.allSettled([...listeners.keys()].map(async videoId => {
        try {
            const status = await fetchTranscodeStatus(videoId)
            listeners.get(videoId)?.forEach(listener => listener.onStatus(status))
        } catch (error) {
            // Silinmiş video süresiz sorulmaz
            if (error.response?.status !== 404) return

            const gone = listeners.get(videoId)
            listeners.delete(videoId)
            gone?.forEach(listener => listener.onGone?.(videoId))
        }
    }))

    if (!listeners.size) poller.stop()
}

/**
 * Videonun durumunu takip eder; takibi bırakan fonksiyonu döner.
 *
 * @param {string} videoId
 * @param {{onStatus: (status: Object) => void, onGone?: (videoId: string) => void}} listener
 */
export function watchTranscode(videoId, listener) {
    if (!listeners.has(videoId)) listeners.set(videoId, new Set())
    listeners.get(videoId).add(listener)
    poller.start()

    return () => {
        const set = listeners.get(videoId)
        set?.delete(listener)
        if (set && !set.size) listeners.delete(videoId)
        if (!listeners.size) poller.stop()
    }
}
