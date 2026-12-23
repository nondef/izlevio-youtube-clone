import {firstValidationError} from "../../Utils/httpErrors.js";
import * as api from "../../Api/uploads.js";
import {t} from "@Utils/i18n.js";

/**
 * Dosyanın sunucuya parça parça gönderimi. Saf fonksiyonlar: panel öğesini bilmez ve
 * değiştirmez; ilerlemeyi onProgress ile bildirir, bitince sunucunun oluşturduğu videoyu döner,
 * başaramazsa hata fırlatır.
 *
 * İki yol var; hangisi olduğunu yüklemeyi açan sunucu söyler (session.mode):
 *  - direct: parçalar imzalı adreslerle doğrudan depolamaya (SeaweedFS) gider, Laravel sonunda birleştirir
 *  - proxy:  depolama servisi yoksa parçalar sırayla Laravel'e gider
 */

export const CHUNK_RETRY_LIMIT = 5
// 429'da sunucunun söylediği kadar beklenir; sunucu sürekli sınırlıyorsa parça sonsuza dek beklemesin
export const RATE_LIMIT_RETRY_LIMIT = 10
const COMPLETE_RETRY_LIMIT = 3
// direct: aynı anda depolamaya gönderilen parça sayısı (tek bağlantı bant genişliğini dolduramıyor)
export const PARALLEL_PARTS = 3
const MAX_BACKOFF_MS = 30_000
const DEFAULT_RETRY_AFTER_SECONDS = 5

/**
 * @param {Blob} file
 * @param {object} session  sunucunun döndüğü yükleme durumu (açılışta ya da devam ederken)
 * @param {object} options
 * @param {string} options.uploadId
 * @param {AbortSignal} options.signal
 * @param {(percent: number) => void} options.onProgress
 * @param {() => boolean} [options.isUnloading]  sayfa kapanıyorsa kesilen istek yeniden denenmez
 * @returns {Promise<object>} oluşturulan video
 */
export function uploadFile(file, session, options) {
    options = {isUnloading: () => false, ...options}

    return session.mode === 'direct'
        ? sendDirect(file, session, options)
        : sendProxy(file, session.offset, session.chunk_size, options)
}

/** Kullanıcıya gösterilecek hata metni */
export function errorMessage(error) {
    const response = error.response

    if (error instanceof UnfinishedUploadError) return t('Video sunucuda oluşturulamadı. Videoyu yeniden yükleyin.')
    if (response?.status === 422) return firstValidationError(response) ?? t('Video kabul edilmedi.')
    if (response?.status === 404) return t('Yüklemenin süresi dolmuş. Videoyu yeniden yükleyin.')
    if (response?.status === 413) return t('Parça sunucunun izin verdiği boyuttan büyük.')
    if (response?.status === 419) return t('Oturumun süresi dolmuş. Sayfayı yenileyip tekrar deneyin.')
    if (response?.status === 429) return t('Sunucu şu an çok fazla istek alıyor. Biraz sonra “Devam et” ile sürdürebilirsiniz.')
    if (response?.status === 503) return response.data.message ?? t('Sunucu şu an meşgul. Biraz sonra tekrar deneyin.')

    return t('Bağlantı koptu. Bağlantınız gelince “Devam et” ile sürdürebilirsiniz.')
}

// Yükleme yüzdesi; sunucu birleştirip videoyu oluşturana kadar %100 gösterilmez
export const percentOf = (bytes, total) => Math.min(99, Math.floor(bytes / total * 100))

/** Verilen süre kadar bekler; yükleme iptal edilirse beklemeyi keser */
const wait = (ms, signal) => new Promise((resolve, reject) => {
    if (signal?.aborted) return reject(api.canceledError())

    const onAbort = () => {
        clearTimeout(timer)
        reject(api.canceledError())
    }
    const timer = setTimeout(() => {
        // Bekleme bitince dinleyici sökülür; uzun yüklemede her denemede birikmesin
        signal?.removeEventListener('abort', onAbort)
        resolve()
    }, ms)

    signal?.addEventListener('abort', onAbort, {once: true})
})

/** Depolamaya gönderim hatası; Laravel'in reddettiği isteklerden ayırt etmek için */
/** Dosyanın tamamı gönderildi ama sunucu videoyu oluşturmadı; sürdürülemez, yeniden yüklenmeli */
export class UnfinishedUploadError extends Error {
    constructor() {
        super('Sunucu yüklemeyi tamamlamadı')
    }
}

class StorageError extends Error {
    constructor(cause) {
        super(cause.message)
        this.cause = cause
    }
}

// Bağlantı hatası ya da sunucu hatası: yeniden denenebilir. Sunucunun reddettiği istek (4xx) denenmez.
const isTransient = error => error instanceof StorageError || !error.response || error.response.status >= 500

const unwrap = error => error instanceof StorageError ? error.cause : error

/**
 * Bir parçayı gönderen isteği yeniden dener:
 *  - 429: sunucunun söylediği kadar (Retry-After) beklenir, en fazla RATE_LIMIT_RETRY_LIMIT kez
 *  - geçici hata: her denemede iki katına çıkan aralıkla en fazla CHUNK_RETRY_LIMIT kez
 * İptal, sayfa kapanışı ve kalıcı hatalar hemen fırlatılır. Her başarısız denemeden sonra
 * onFailure çağrılır (ör. yarım kalan denemenin ilerlemesini geri almak için).
 */
export async function retrying(task, {signal, isUnloading, onFailure = () => {}}) {
    let attempts = 0
    let rateLimited = 0

    while (true) {
        try {
            return await task()
        } catch (error) {
            onFailure()

            if (api.isCanceled(error) || isUnloading()) throw unwrap(error)

            if (error.response?.status === 429 && ++rateLimited <= RATE_LIMIT_RETRY_LIMIT) {
                await wait((Number(error.response.headers?.['retry-after']) || DEFAULT_RETRY_AFTER_SECONDS) * 1000, signal)
                continue
            }

            if (!isTransient(error) || ++attempts > CHUNK_RETRY_LIMIT) throw unwrap(error)

            await wait(Math.min(MAX_BACKOFF_MS, 1000 * 2 ** attempts), signal)
        }
    }
}

/**
 * direct: depolamada zaten olan parçalar atlanır (kaldığı yerden devam). Sonunda Laravel
 * parçaları birleştirir ve videoyu oluşturur.
 */
async function sendDirect(file, session, options, completeAttempts = 0) {
    const {uploadId, signal, onProgress} = options
    const {part_size: partSize, parts_total: partsTotal} = session
    const done = new Map(Object.entries(session.uploaded_parts ?? {}).map(([part, bytes]) => [Number(part), Number(bytes)]))
    // Gönderilmekte olan parçaların o ana kadar giden baytları
    const inFlight = new Map()
    const sum = map => [...map.values()].reduce((total, bytes) => total + bytes, 0)
    const report = () => onProgress(percentOf(sum(done) + sum(inFlight), file.size))

    report()

    const queue = []
    for (let part = 1; part <= partsTotal; part++) if (!done.has(part)) queue.push(part)

    // Bir parça kalıcı hata verirse diğer işçiler yeni parça almaz
    let failed = false

    const sendParts = async () => {
        while (queue.length && !failed) {
            const part = queue.shift()
            const blob = file.slice((part - 1) * partSize, part * partSize)

            try {
                await retrying(async () => {
                    // İmzalı adres kısa sürelidir; her denemede yenisi alınır
                    const url = await api.requestPartUrl(uploadId, part, signal)

                    await api.putPart(url, blob, {signal, onUploadProgress: event => {
                        inFlight.set(part, event.loaded)
                        report()
                    }}).catch(error => {
                        throw api.isCanceled(error) ? error : new StorageError(error)
                    })
                }, {...options, onFailure: () => {
                    // Yarım kalan denemenin ilerlemesi geri alınır
                    inFlight.delete(part)
                    report()
                }})
            } catch (error) {
                failed = true
                throw error
            }

            inFlight.delete(part)
            done.set(part, blob.size)
            report()
        }
    }

    // Parçalar PARALLEL_PARTS kadar aynı anda gönderilir
    await Promise.all(Array.from({length: Math.min(PARALLEL_PARTS, queue.length)}, sendParts))

    try {
        return (await api.completeUpload(uploadId, signal)).video
    } catch (error) {
        // Depolama bazı parçaları almamış ya da yükleme o an meşgul: eksikler gönderilip tekrar denenir
        if (error.response?.status === 409 && error.response.data?.uploaded_parts && completeAttempts < COMPLETE_RETRY_LIMIT) {
            await wait(1000, signal)
            return sendDirect(file, {...session, uploaded_parts: error.response.data.uploaded_parts}, options, completeAttempts + 1)
        }

        throw error
    }
}

/** proxy: dosyayı "offset"ten başlayarak sırayla parçalar halinde Laravel'e gönderir */
async function sendProxy(file, offset, chunkSize, options) {
    const {uploadId, signal, onProgress} = options

    while (offset < file.size) {
        const start = offset

        const result = await retrying(async () => {
            try {
                return await api.sendChunk(uploadId, file.slice(start, start + chunkSize), start, {
                    signal,
                    onUploadProgress: event => onProgress(percentOf(start + event.loaded, file.size)),
                })
            } catch (error) {
                // Sunucu başka bir konumda: oradan devam
                if (error.response?.status === 409) return {offset: error.response.data.offset}
                throw error
            }
        }, {...options, onFailure: () => onProgress(percentOf(start, file.size))})

        if (result.video) return result.video

        offset = result.offset
        onProgress(percentOf(offset, file.size))
    }

    // Son parçayı alan sunucu videoyu döner. Dönmediyse (ör. sunucu o an videoyu kaydedemedi ya da
    // sayfa yenilendiğinde dosyanın tamamı zaten sunucudaydı) dosyanın sonundan boş bir parça
    // gönderilir: sunucu yalnızca son adımı (video oluşturma) yeniden dener
    const result = await retrying(
        () => api.sendChunk(uploadId, new Blob([]), file.size, {signal, onUploadProgress: () => {}}),
        options,
    )

    if (result.video) return result.video

    throw new UnfinishedUploadError()
}
