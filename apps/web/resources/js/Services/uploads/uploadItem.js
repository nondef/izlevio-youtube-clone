import {reactive} from "vue";
import {isTranscodeFinal} from "../../Api/transcode.js";
import {t} from "@Utils/i18n.js";

/**
 * Yükleme panelindeki öğe ve onunla ilgili kurallar.
 *
 * Öğe: {key, fileName, size, channelId, uploadId, resumable, state, progress, error, video, transcode, controller}
 * state: 'uploading' | 'uploaded' | 'failed' | 'canceled'
 */

let nextKey = 0

/** Verilen alanlar varsayılanların üzerine yazılır; key her öğe için yenidir */
export const createItem = fields => reactive({
    fileName: null,
    size: null,
    channelId: null,
    uploadId: null,
    resumable: false,
    state: 'uploading',
    progress: 0,
    error: null,
    video: null,
    transcode: {status: 'pending', progress: 0, error: null, thumbnail: null, playable: false},
    controller: null,
    ...fields,
    key: ++nextKey,
})

/** Sunucudan gelen video durumundan öğenin işleme bilgisi */
export const transcodeFrom = data => ({
    status: data.transcode_status,
    progress: data.processing_percentage ?? 0,
    error: data.transcode_error,
    thumbnail: data.video_thumbnail,
    // İlk kalite hazır: diğer kaliteler işlenirken video izlenebilir
    playable: Boolean(data.playable_at),
})

/** Video oluşturuldu ama işlemesi henüz bitmedi */
export const isProcessing = item => Boolean(item.video) && !isTranscodeFinal(item.transcode.status)

/**
 * Saklanan bir öğeyi (bkz. uploadPersistence.js) geri kurar; artık gösterilmesi gerekmeyenler için
 * null döner. Yalnızca hâlâ süren işler geri gelir: yüklenen/işlenen videolar ve "Devam et" ile
 * sürdürülebilecek yüklemeler. Bitmiş ya da hata almış videolar İçerik sayfasında görünür.
 */
export function fromStored(stored) {
    if (!stored || typeof stored !== 'object') return null
    if (stored.state === 'canceled') return null
    if (stored.state === 'failed' && !stored.uploadId) return null
    if (stored.state === 'uploaded' && isTranscodeFinal(stored.transcode?.status)) return null

    const item = createItem({...stored, controller: null})

    // Dosyası saklanmamış bir yükleme yenilemeden sonra sürdürülemez; bir kez gösterilir
    if (item.state === 'uploading' && !item.uploadId) {
        item.state = 'failed'
        item.error = t('Sayfa yenilendiği için yükleme yarıda kaldı. Videoyu yeniden yükleyin.')
    }

    return item
}

/** Başka sekmede ya da cihazda yüklenip hâlâ işlenen video (bkz. Api/uploads.js fetchActiveVideos) */
export const fromActiveVideo = (video, channelId) => createItem({
    fileName: video.title,
    channelId,
    state: 'uploaded',
    progress: 100,
    video: {id: video.id, title: video.title},
    transcode: transcodeFrom(video),
})
