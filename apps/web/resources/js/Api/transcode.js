/**
 * Video işleme (transcode) durumuyla ilgili sunucu istekleri ve kurallar. Yükleme paneli
 * (useUploadManager) ve stüdyo sayfaları (useTranscodeStatus) aynı uç noktaları kullanır.
 */

/** İşleme bitti mi (başarılı ya da başarısız)? */
export const isTranscodeFinal = status => status === 'ready' || status === 'failed'

// İşlem bitmeden önceki aşamaların sırası; gecikmiş bir cevap daha geri bir aşamayı geri getirmesin
const STAGE = {pending: 0, queued: 0, processing: 1}

/**
 * Elimizdeki durumla sunucudan yeni gelen durumu birleştirir (durum sorgusu ve canlı olay aynı
 * biçimdedir). Sorgu cevabı canlı olaydan sonra gelebilir; bu yüzden:
 *  - "ready" geri alınmaz (hazır video yeniden denenemez),
 *  - bitmemiş bir video daha önceki bir aşamaya dönmez,
 *  - aynı aşamada ilerleme geri gitmez.
 * "failed" sonrası her durum kabul edilir: yeniden deneme videoyu yeniden sıraya sokar.
 */
export function mergeStatus(previous, next) {
    if (!previous) return next

    const before = previous.transcode_status
    const after = next.transcode_status

    if (before === 'ready' && after !== 'ready') return previous
    if (before in STAGE && after in STAGE && STAGE[after] < STAGE[before]) return previous

    if (before === after) {
        return {...next, processing_percentage: Math.max(previous.processing_percentage ?? 0, next.processing_percentage ?? 0)}
    }

    return next
}

/** Videonun güncel işleme durumu (durum sorgusu; canlı olaylar da aynı biçimdedir) */
export const fetchTranscodeStatus = async videoId =>
    (await axios.get(route('channel-dashboard.video.upload.show', {video: videoId}))).data

/** Başarısız işlemeyi yeniden başlatır; videonun yeni durumunu döner */
export const requestTranscodeRetry = async videoId =>
    (await axios.post(route('channel-dashboard.video.transcode.retry', {video: videoId}))).data
