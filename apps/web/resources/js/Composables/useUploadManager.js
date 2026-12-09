import {computed, effectScope, reactive, watch} from "vue";
import {firstValidationError, useToast} from "./useToast.js";
import {deleteFile, loadFile, pruneFiles, saveFile} from "./uploadFileStore.js";
import {listen, pollDelay} from "./realtime.js";
import {fetchTranscodeStatus, isTranscodeFinal as isFinal, requestTranscodeRetry} from "./transcode.js";

/**
 * Uygulama genelinde video yükleme yöneticisi.
 *
 * Durum bu modülde tutulur, hiçbir sayfaya bağlı değildir: Inertia sayfa değiştirirken
 * JavaScript kapanmadığı için yükleme başka sayfalara geçildiğinde de sürer ve yükleme
 * paneli (stüdyoda UploadTray, ana sitede UploadIndicator) ilerlemeyi göstermeye devam eder.
 *
 * Dosya parça parça, imzalı adreslerle doğrudan depolamaya (SeaweedFS) gönderilir; Laravel
 * yalnızca yüklemeyi açar ve sonunda birleştirir (depolama servisi yoksa parçalar Laravel'e
 * gider). Dosyanın kopyası tarayıcının IndexedDB'sinde saklanır. Sayfa yenilenir
 * ya da sekme kapanıp site yeniden açılırsa liste geri kurulur (restore); dosya
 * IndexedDB'den alınır, sunucuya ne kadarının ulaştığı sorulur ve yükleme kaldığı yerden
 * sürer. Bağlantı koparsa parça birkaç kez yeniden denenir.
 */

// Her öğe: {key, fileName, size, channelId, uploadId, resumable, state, progress, error, video, transcode, controller}
// state: 'uploading' | 'uploaded' | 'failed' | 'canceled'
const uploads = reactive([])
let nextKey = 0
let pollTimer = null
let unloadGuardInstalled = false
let unloading = false
let restoredFor = null
let stopPersisting = null
let stopStudioChannel = null

const POLL_INTERVAL_MS = 3000
const CHUNK_RETRY_LIMIT = 5
const COMPLETE_RETRY_LIMIT = 3
const MAX_BACKOFF_MS = 30_000
const DEFAULT_RETRY_AFTER_SECONDS = 5
const READY_DISMISS_DELAY_MS = 8000

const toast = useToast()

/** Sunucudan gelen video durumundan panel öğesinin işleme bilgisi */
const transcodeFrom = data => ({
    status: data.transcode_status,
    progress: data.processing_percentage ?? 0,
    error: data.transcode_error,
    thumbnail: data.video_thumbnail,
    // İlk kalite hazır: diğer kaliteler işlenirken video izlenebilir
    playable: Boolean(data.playable_at),
})

/** Paneldeki bir öğe (bkz. uploads); verilen alanlar varsayılanların üzerine yazılır */
const createItem = fields => reactive({
    key: ++nextKey,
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
})

const removeItem = item => {
    const index = uploads.indexOf(item)
    if (index !== -1) uploads.splice(index, 1)
}

/** Sunucudaki yüklemeyle bağı koparır ve tarayıcıdaki dosya kopyasını siler */
const forgetUpload = item => {
    if (item.uploadId) deleteFile(item.uploadId)
    item.uploadId = null
    item.resumable = false
}

// Yükleme yüzdesi; sunucu birleştirip videoyu oluşturana kadar %100 gösterilmez
const percentOf = (bytes, total) => Math.min(99, Math.floor(bytes / total * 100))

const uploadingCount = computed(() => uploads.filter(item => item.state === 'uploading').length)
const processingCount = computed(() => uploads.filter(item => item.video && !isFinal(item.transcode.status)).length)
const busy = computed(() => uploadingCount.value + processingCount.value > 0)
const failedCount = computed(() => uploads.filter(item => item.state === 'failed' || item.transcode.status === 'failed').length)

// Panel / gösterge başlığı
const summary = computed(() => {
    if (uploadingCount.value) return `${uploadingCount.value} video yükleniyor`
    if (processingCount.value) return `${processingCount.value} video işleniyor`
    if (failedCount.value) return `${failedCount.value} video başarısız oldu`
    return 'Yüklemeler tamamlandı'
})

// Göstergedeki halka: önce yüklemelerin, yükleme bitince işlemenin ortalama ilerlemesi
const overallProgress = computed(() => {
    const active = uploadingCount.value
        ? uploads.filter(item => item.state === 'uploading').map(item => item.progress)
        : uploads.filter(item => item.video && !isFinal(item.transcode.status)).map(item => item.transcode.progress)

    return active.length ? Math.round(active.reduce((sum, value) => sum + value, 0) / active.length) : 100
})

function installUnloadGuard() {
    if (unloadGuardInstalled) return
    unloadGuardInstalled = true

    // Yalnızca devam ettirilemeyecek (dosyası saklanamamış) bir yükleme sürerken uyarılır;
    // diğerleri yenilemeden sonra kaldığı yerden sürer
    window.addEventListener('beforeunload', event => {
        if (uploads.some(item => item.state === 'uploading' && !item.resumable)) {
            event.preventDefault()
            event.returnValue = ''
        }
    })

    // Sayfa kapanırken tarayıcının kestiği istekler hata sayılmaz; öğe "yükleniyor"
    // olarak saklı kalır ve sayfa yeniden açılınca devam eder
    window.addEventListener('pagehide', () => unloading = true)
    window.addEventListener('pageshow', () => unloading = false)
}

function errorMessage(error) {
    const response = error.response

    if (response?.status === 422) return firstValidationError(response) ?? 'Video kabul edilmedi.'
    if (response?.status === 404) return 'Yüklemenin süresi dolmuş. Videoyu yeniden yükleyin.'
    if (response?.status === 413) return 'Parça sunucunun izin verdiği boyuttan büyük.'
    if (response?.status === 419) return 'Oturumun süresi dolmuş. Sayfayı yenileyip tekrar deneyin.'
    if (response?.status === 503) return response.data.message ?? 'Sunucu şu an meşgul. Biraz sonra tekrar deneyin.'

    return 'Bağlantı koptu. Bağlantınız gelince “Devam et” ile sürdürebilirsiniz.'
}

/** Verilen süre kadar bekler; yükleme iptal edilirse beklemeyi keser */
const wait = (ms, signal) => new Promise((resolve, reject) => {
    const onAbort = () => {
        clearTimeout(timer)
        reject(new axios.CanceledError())
    }
    const timer = setTimeout(() => {
        // Bekleme bitince dinleyici sökülür; uzun yüklemede her denemede birikmesin
        signal?.removeEventListener('abort', onAbort)
        resolve()
    }, ms)

    signal?.addEventListener('abort', onAbort, {once: true})
})

/** 429: sunucunun söylediği kadar (Retry-After) beklenir */
const waitRetryAfter = (error, signal) =>
    wait((Number(error.response.headers['retry-after']) || DEFAULT_RETRY_AFTER_SECONDS) * 1000, signal)

/** Bağlantı hatası: her denemede iki katına çıkan bekleme */
const waitBackoff = (attempts, signal) => wait(Math.min(MAX_BACKOFF_MS, 1000 * 2 ** attempts), signal)

// ---- Olaylar: açık sayfalar listelerini yenileyebilsin (bkz. useLiveVideoList) ----

const videoListeners = new Set()

/**
 * Yüklenen videolarla ilgili olayları dinler: 'uploaded' (video oluşturuldu),
 * 'ready' (izlenmeye hazır), 'deleted'. Başka sekme ya da cihazdan gelenler de dahildir
 * (Reverb). Dinlemeyi bırakan fonksiyonu döner.
 */
export function onVideoEvent(listener) {
    videoListeners.add(listener)
    return () => videoListeners.delete(listener)
}

function emitVideoEvent(type, video) {
    for (const listener of videoListeners) listener(type, video)
}

const studioListeners = new Set()

/**
 * Kanalın tüm videolarındaki canlı durum değişikliklerini dinler (Reverb). Gelen veri,
 * durum sorgusunun (video.upload.show) döndürdüğüyle aynı biçimdedir.
 */
export function onStudioVideoChange(listener) {
    studioListeners.add(listener)
    return () => studioListeners.delete(listener)
}

/**
 * Sunucudan gelen durumu (durum sorgusu ya da canlı olay) panel öğesine uygular;
 * hazır olunca bildirim gösterir ve öğeyi bir süre sonra panelden kaldırır.
 */
function applyStatus(item, data) {
    const wasFinal = isFinal(item.transcode.status)

    const transcode = transcodeFrom(data)

    // Gecikmeli gelen eski bir sorgu cevabı ilerlemeyi geri almasın
    if (transcode.status === item.transcode.status) {
        transcode.progress = Math.max(item.transcode.progress, transcode.progress)
    }

    item.transcode = transcode

    if (!wasFinal && data.transcode_status === 'ready') {
        toast.success(`“${item.video.title}” izlenmeye hazır`)
        // Hazır olan video kısa bir süre görünür, sonra panelden kalkar
        setTimeout(() => dismiss(item), READY_DISMISS_DELAY_MS)
        emitVideoEvent('ready', item.video)
    }
    if (!wasFinal && data.transcode_status === 'failed') toast.error(`“${item.video.title}” işlenemedi`)
}

/** Stüdyo kanalından gelen canlı olay (App\Events\StudioVideoChanged) */
function handleStudioEvent(payload) {
    const item = uploads.find(candidate => candidate.video?.id === payload.id)

    if (payload.type === 'deleted') {
        if (item) removeItem(item)
        emitVideoEvent('deleted', payload)
    } else if (item) {
        // Paneldeki video: hazır olunca applyStatus 'ready' olayını kendisi yayınlar
        applyStatus(item, payload)
    } else if (payload.type === 'created') {
        emitVideoEvent('uploaded', payload)
    } else if (payload.changes.includes('transcode_status') && payload.transcode_status === 'ready') {
        emitVideoEvent('ready', payload)
    }

    for (const listener of studioListeners) listener(payload)
}

/**
 * İşlenmekte olan videoların durumunu tek bir zamanlayıcıyla sorar. WebSocket bağlıyken
 * güncellemeler zaten anında geldiği için sorgu seyrek ve yalnızca yedek olarak yapılır.
 */
function schedulePolling() {
    clearTimeout(pollTimer)

    const pending = uploads.filter(item => item.video && !isFinal(item.transcode.status))
    if (!pending.length) return

    pollTimer = setTimeout(async () => {
        await Promise.allSettled(pending.map(async item => applyStatus(item, await fetchTranscodeStatus(item.video.id))))

        schedulePolling()
    }, pollDelay(POLL_INTERVAL_MS))
}

// ---- Parça parça gönderim ----

/**
 * Aynı yüklemeyi iki sekmenin birden göndermemesi için tarayıcı kilidi. Kilit başka
 * sekmedeyse yüklemeyi o sekme sürdürür; bu sekmedeki kopya listeden kalkar.
 */
function withLock(item, task) {
    if (!navigator.locks) return task()

    return navigator.locks.request(`video-upload:${item.uploadId}`, {ifAvailable: true}, lock => {
        if (lock) return task()

        removeItem(item)
    })
}

/** Sunucunun döndüğü yükleme durumuna göre gönderimi başlatır ya da sürdürür */
function upload(item, file, state) {
    return state.mode === 'direct'
        ? sendDirect(item, file, state)
        : send(item, file, state.offset, state.chunk_size)
}

/** Depolamaya gönderim hatası; Laravel'in reddettiği isteklerden ayırt etmek için */
class StorageError extends Error {
    constructor(cause) {
        super(cause.message)
        this.cause = cause
    }
}

/**
 * direct: parçaları imzalı adreslerle doğrudan depolamaya (SeaweedFS) gönderir; dosya
 * Laravel'den geçmez. Depolamada zaten olan parçalar atlanır (kaldığı yerden devam).
 * Sonunda Laravel parçaları birleştirir ve videoyu oluşturur.
 */
async function sendDirect(item, file, state, completeAttempts = 0) {
    const {part_size: partSize, parts_total: partsTotal} = state
    const done = new Map(Object.entries(state.uploaded_parts ?? {}).map(([part, bytes]) => [Number(part), Number(bytes)]))
    const doneBytes = () => [...done.values()].reduce((sum, bytes) => sum + bytes, 0)
    const report = loaded => {
        item.progress = percentOf(doneBytes() + loaded, file.size)
    }
    const signal = item.controller.signal

    report(0)

    for (let part = 1; part <= partsTotal; part++) {
        if (done.has(part)) continue

        const blob = file.slice((part - 1) * partSize, part * partSize)
        let attempts = 0

        while (true) {
            try {
                // İmzalı adres kısa sürelidir; her denemede yenisi alınır
                const {data} = await axios.post(
                    route('channel-dashboard.video.upload.part', {upload: item.uploadId}),
                    {part_number: part},
                    {signal},
                )

                await axios.put(data.url, blob, {
                    signal,
                    headers: {'Content-Type': 'application/octet-stream'},
                    onUploadProgress: event => report(event.loaded),
                }).catch(error => {
                    throw axios.isCancel(error) ? error : new StorageError(error)
                })

                done.set(part, blob.size)
                break
            } catch (error) {
                // İptal, sayfa kapanışı ve Laravel'in reddettiği istekler yeniden denenmez
                if (axios.isCancel(error) || unloading) throw error
                if (error.response?.status === 429) {
                    await waitRetryAfter(error, signal)
                    continue
                }
                if (!(error instanceof StorageError) && error.response && error.response.status < 500) throw error
                if (++attempts > CHUNK_RETRY_LIMIT) throw error.cause ?? error

                await waitBackoff(attempts, signal)
            }
        }

        report(0)
    }

    try {
        const {data} = await axios.post(
            route('channel-dashboard.video.upload.complete', {upload: item.uploadId}),
            {},
            {signal}
        )
        return finish(item, data.video)
    } catch (error) {
        // Depolama bazı parçaları almamış ya da yükleme o an meşgul: eksikler gönderilip tekrar denenir
        if (error.response?.status === 409 && error.response.data.uploaded_parts && completeAttempts < COMPLETE_RETRY_LIMIT) {
            await wait(1000, signal)
            return sendDirect(item, file, {...state, uploaded_parts: error.response.data.uploaded_parts}, completeAttempts + 1)
        }

        throw error
    }
}

/** proxy: dosyayı "offset"ten başlayarak sırayla parçalar halinde Laravel'e gönderir */
async function send(item, file, offset, chunkSize) {
    let attempts = 0

    while (offset < file.size) {
        const start = offset

        try {
            const {data} = await axios.patch(
                route('channel-dashboard.video.upload.chunk', {upload: item.uploadId}),
                file.slice(start, start + chunkSize),
                {
                    signal: item.controller.signal,
                    headers: {'Content-Type': 'application/octet-stream', 'Upload-Offset': start},
                    onUploadProgress: event => item.progress = percentOf(start + event.loaded, file.size),
                },
            )

            if (data.video) return finish(item, data.video)

            offset = data.offset
            attempts = 0
        } catch (error) {
            // Sunucu başka bir konumda: oradan devam
            if (error.response?.status === 409) {
                offset = error.response.data.offset
                continue
            }

            // Sınıra takıldı: sunucunun söylediği kadar bekleyip aynı parçayı tekrar gönder
            if (error.response?.status === 429) {
                await waitRetryAfter(error, item.controller.signal)
                continue
            }

            // İptal, sayfa kapanışı ve sunucunun reddettiği parçalar yeniden denenmez
            if (axios.isCancel(error) || unloading || (error.response && error.response.status < 500)) throw error
            if (++attempts > CHUNK_RETRY_LIMIT) throw error

            await waitBackoff(attempts, item.controller.signal)
        }

        item.progress = percentOf(offset, file.size)
    }
}

function finish(item, video) {
    forgetUpload(item)
    item.state = 'uploaded'
    item.progress = 100
    item.video = video
    item.transcode.status = 'queued'
    schedulePolling()
    emitVideoEvent('uploaded', video)
}

function fail(item, error) {
    if (unloading) return

    if (axios.isCancel(error)) {
        item.state = 'canceled'
        return
    }

    item.state = 'failed'
    item.error = errorMessage(error)

    // Sunucu yüklemeyi tanımıyorsa ya da dosyayı reddettiyse devam edilemez
    if ([404, 422].includes(error.response?.status)) forgetUpload(item)
}

/**
 * Yüklemeyi başlatır ve reaktif öğeyi döner. Sayfa bu öğeyi izleyebilir; sayfa kapansa
 * da yükleme sürer.
 */
function start(file, channelId) {
    installUnloadGuard()

    const item = createItem({fileName: file.name, size: file.size, channelId, controller: new AbortController()})

    uploads.unshift(item)

    ;(async () => {
        try {
            const {data} = await axios.post(
                route('channel-dashboard.video.upload.store', {channel: channelId}),
                {file_name: file.name, size: file.size},
                {signal: item.controller.signal},
            )

            item.uploadId = data.id
            // Dosya kopyalanırken gönderim başlar; kopyalama bitince yükleme yenilemeye dayanıklı olur
            saveFile(data.id, file).then(saved => {
                item.resumable = saved && item.uploadId === data.id
            })

            await withLock(item, () => upload(item, file, data))
        } catch (error) {
            fail(item, error)
        }
    })()

    return item
}

/** Yarıda kalmış bir yüklemeyi saklanan dosyayla kaldığı yerden sürdürür */
async function resume(item) {
    installUnloadGuard()

    item.state = 'uploading'
    item.error = null
    item.controller = new AbortController()

    try {
        const file = await loadFile(item.uploadId)

        if (!file) {
            item.state = 'failed'
            item.error = 'Dosyaya artık erişilemiyor. Videoyu yeniden yükleyin.'
            forgetUpload(item)
            return
        }

        item.resumable = true

        const {data} = await axios.get(
            route('channel-dashboard.video.upload.session', {upload: item.uploadId}),
            {signal: item.controller.signal},
        )
        if (data.mode !== 'direct') item.progress = percentOf(data.offset, file.size)

        await withLock(item, () => upload(item, file, data))
    } catch (error) {
        fail(item, error)
    }
}

function cancel(item) {
    item.controller?.abort()
    discardUpload(item)
}

/** Sunucudaki yarım dosyayı ve tarayıcıdaki kopyayı siler */
function discardUpload(item) {
    if (!item.uploadId) return

    axios.delete(route('channel-dashboard.video.upload.cancel', {upload: item.uploadId})).catch(() => {})
    forgetUpload(item)
}

function dismiss(item) {
    if (item.state !== 'uploading') discardUpload(item)

    // İşlenmekte olan video panelden kaldırıldıysa sayfa yenilenince geri gelmesin;
    // işleme sunucuda sürer, durumu İçerik sayfasında görünür
    if (item.video && !isFinal(item.transcode.status)) hideVideo(item.video.id)

    removeItem(item)
}

async function retryTranscode(item) {
    try {
        const data = await requestTranscodeRetry(item.video.id)
        item.transcode = {...item.transcode, status: data.transcode_status, progress: 0, error: null}
        schedulePolling()
    } catch (error) {
        toast.error(error)
    }
}

/**
 * Paneli kapatır: yüklenmekte olanlar dışındaki her şey kalkar. İşlenen videolar
 * sunucuda işlenmeye devam eder; yalnızca panelde gösterilmezler.
 */
function clearFinished() {
    for (const item of [...uploads]) {
        if (item.state !== 'uploading') dismiss(item)
    }
}

// Yükleme sürmüyorsa panel kapatılabilir (işleme sunucuda sürer)
const canClose = computed(() => uploadingCount.value === 0)

// ---- Sayfa yenilemeye dayanıklılık ----

const STORAGE_PREFIX = 'uploads:'
const HIDDEN_PREFIX = 'uploads-hidden:'

// Depolama kapalıysa (gizli pencere vb.) ya da içerik bozuksa liste boş sayılır;
// yazılamazsa liste yalnızca bu oturumda tutulur
function readList(key) {
    try {
        const list = JSON.parse(localStorage.getItem(key) ?? '[]')
        return Array.isArray(list) ? list : []
    } catch {
        return []
    }
}

function writeList(key, list) {
    try {
        localStorage.setItem(key, JSON.stringify(list))
    } catch {
        // önemli değil
    }
}

const readHidden = () => new Set(readList(HIDDEN_PREFIX + restoredFor))

const writeHidden = ids => writeList(HIDDEN_PREFIX + restoredFor, [...ids])

function hideVideo(videoId) {
    if (!restoredFor) return
    writeHidden(readHidden().add(videoId))
}

function persist(userId) {
    // İptal edilenler saklanmaz; AbortController saklanamaz
    writeList(STORAGE_PREFIX + userId, uploads
        .filter(item => item.state !== 'canceled')
        .map(({controller, ...item}) => item))
}

/** Tarayıcıdaki tüm kullanıcıların listelerinde geçen yükleme kimlikleri */
function storedUploadIds() {
    try {
        return Object.keys(localStorage)
            .filter(key => key.startsWith(STORAGE_PREFIX))
            .flatMap(readList)
            .map(item => item?.uploadId)
            .filter(Boolean)
    } catch {
        return []
    }
}

/**
 * Saklanan bir öğeyi geri kurar; artık gösterilmesi gerekmeyenler için null döner.
 * Yalnızca hâlâ süren işler geri gelir: yüklenen/işlenen videolar ve "Devam et" ile
 * sürdürülebilecek yüklemeler. Bitmiş ya da hata almış videolar İçerik sayfasında görünür.
 */
function restoredItem(stored) {
    if (stored.state === 'canceled') return null
    if (stored.state === 'failed' && !stored.uploadId) return null
    if (stored.state === 'uploaded' && isFinal(stored.transcode?.status)) return null

    const item = reactive({...stored, key: ++nextKey, controller: null})

    // Dosyası saklanmamış bir yükleme yenilemeden sonra sürdürülemez; bir kez gösterilir
    if (item.state === 'uploading' && !item.uploadId) {
        item.state = 'failed'
        item.error = 'Sayfa yenilendiği için yükleme yarıda kaldı. Videoyu yeniden yükleyin.'
    }

    return item
}

/**
 * Oturum açmış kullanıcının yükleme listesini geri kurar ve yarıda kalan yüklemeleri
 * sürdürür. Her sayfa yüklemesinde bir kez çalışır; layout'lardaki panel ve gösterge çağırır.
 */
async function restore(auth) {
    const userId = auth?.user?.id
    const channelId = auth?.channel?.id

    if (restoredFor === (userId ?? null)) return

    // Çıkış yapıldıysa ya da başka bir kullanıcıya geçildiyse önceki liste ekrandan kalkar
    stopPersisting?.()
    stopPersisting = null
    stopStudioChannel?.()
    stopStudioChannel = null
    clearTimeout(pollTimer)
    for (const item of uploads) item.controller?.abort()
    uploads.splice(0, uploads.length)
    restoredFor = userId ?? null

    if (!userId) return

    uploads.push(...readList(STORAGE_PREFIX + userId).map(restoredItem).filter(Boolean))

    // Bağımsız kapsam: restore'u çağıran bileşen (ör. sayfa değişince kalkan layout)
    // kaldırıldığında kayıt durmasın
    const scope = effectScope(true)
    scope.run(() => watch(uploads, () => persist(userId), {deep: true}))
    stopPersisting = () => scope.stop()

    // Yarıda kalan yüklemeler kaldığı yerden sürer
    uploads.filter(item => item.state === 'uploading').forEach(resume)

    // Listede karşılığı kalmamış saklı dosyalar silinir
    pruneFiles(storedUploadIds())

    // Kanalın videolarındaki değişiklikler anında gelir (Reverb; yoksa durum sorgusu çalışır)
    if (channelId) {
        stopStudioChannel = listen(`studio.${channelId}`, 'video.changed', handleStudioEvent, {isPrivate: true})
    }

    // Başka sekmede/cihazda yüklenip hâlâ işlenen videolar da listeye eklenir
    if (channelId) {
        try {
            const {data} = await axios.get(route('channel-dashboard.video.upload.active', {channel: channelId}))
            const known = new Set(uploads.map(item => item.video?.id).filter(Boolean))
            const hidden = readHidden()

            // Gizlenenlerden işlemesi bitmiş olanlar listeden düşer; liste büyümez
            writeHidden(new Set([...hidden].filter(id => data.some(video => video.id === id))))

            for (const video of data.filter(video => !known.has(video.id) && !hidden.has(video.id))) {
                uploads.push(createItem({
                    fileName: video.title,
                    channelId,
                    state: 'uploaded',
                    progress: 100,
                    video: {id: video.id, title: video.title},
                    transcode: transcodeFrom(video),
                }))
            }
        } catch {
            // Liste alınamazsa saklanan kopyayla devam edilir
        }
    }

    schedulePolling()
}

export function useUploadManager() {
    return {
        uploads, uploadingCount, processingCount, failedCount, busy, canClose, summary, overallProgress,
        start, resume, cancel, dismiss, retryTranscode, clearFinished, restore,
    }
}
