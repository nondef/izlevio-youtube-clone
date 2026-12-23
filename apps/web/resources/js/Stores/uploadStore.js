import {computed, effectScope, reactive} from "vue";
import {watchThrottled} from "@vueuse/core";
import {useToast} from "../Composables/useToast.js";
import {isTranscodeFinal, mergeStatus, requestTranscodeRetry} from "../Api/transcode.js";
import {watchTranscode} from "../Services/transcodeWatcher.js";
import {emitVideoEvent, onStudioVideoChange} from "../Services/studioVideoEvents.js";
import {deleteFile, loadFile, pruneFiles, saveFile} from "../Services/uploads/uploadFileStore.js";
import {createItem, fromActiveVideo, fromStored, isProcessing, transcodeFrom} from "../Services/uploads/uploadItem.js";
import {errorMessage, percentOf, UnfinishedUploadError, uploadFile} from "../Services/uploads/transports.js";
import {hideVideo, readHidden, readUploads, storedUploadIds, writeHidden, writeUploads} from "../Services/uploads/uploadPersistence.js";
import * as api from "../Api/uploads.js";
import {t} from "@Utils/i18n.js";

/**
 * Uygulama genelindeki yükleme listesi ve işlemleri (bkz. useUploadManager.js).
 *
 * Durum bu modülde tutulur, hiçbir sayfaya bağlı değildir: Inertia sayfa değiştirirken
 * JavaScript kapanmadığı için yükleme başka sayfalara geçildiğinde de sürer ve yükleme
 * paneli (stüdyoda UploadTray, ana sitede UploadIndicator) ilerlemeyi göstermeye devam eder.
 *
 * Parçalar transports.js ile gönderilir. Dosyanın kopyası tarayıcının IndexedDB'sinde
 * (uploadFileStore.js), liste localStorage'da (uploadPersistence.js) saklanır. Sayfa yenilenir
 * ya da sekme kapanıp site yeniden açılırsa liste geri kurulur (restore); dosya IndexedDB'den
 * alınır, sunucuya ne kadarının ulaştığı sorulur ve yükleme kaldığı yerden sürer.
 */

// Paneldeki öğeler (bkz. uploadItem.js)
export const uploads = reactive([])

const READY_DISMISS_DELAY_MS = 8000
// Liste en fazla bu sıklıkla kaydedilir; ilerleme saniyede onlarca kez değişir
const PERSIST_THROTTLE_MS = 1000

const toast = useToast()

// Video kimliği => durum sorgusunu bırakan fonksiyon (bkz. syncPolling)
const polling = new Map()
let unloadGuardInstalled = false
let unloading = false
// Listesi gösterilen kullanıcı; restore değiştirir
let restoredFor = null
let stopPersisting = null
let flushPersist = null

export const uploadingCount = computed(() => uploads.filter(item => item.state === 'uploading').length)
export const processingCount = computed(() => uploads.filter(isProcessing).length)
export const busy = computed(() => uploadingCount.value + processingCount.value > 0)
export const failedCount = computed(() => uploads.filter(item => item.state === 'failed' || item.transcode.status === 'failed').length)

// Yükleme sürmüyorsa panel kapatılabilir (işleme sunucuda sürer)
export const canClose = computed(() => uploadingCount.value === 0)

// Göstergedeki halka: önce yüklemelerin, yükleme bitince işlemenin ortalama ilerlemesi
export const overallProgress = computed(() => {
    const active = uploadingCount.value
        ? uploads.filter(item => item.state === 'uploading').map(item => item.progress)
        : uploads.filter(isProcessing).map(item => item.transcode.progress)

    return active.length ? Math.round(active.reduce((sum, value) => sum + value, 0) / active.length) : 100
})

const removeItem = item => {
    const index = uploads.indexOf(item)
    if (index !== -1) uploads.splice(index, 1)
    syncPolling()
}

/** Sunucudaki yüklemeyle bağı koparır ve tarayıcıdaki dosya kopyasını siler */
const forgetUpload = item => {
    if (item.uploadId) deleteFile(item.uploadId)
    item.uploadId = null
    item.resumable = false
}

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
    // olarak saklı kalır ve sayfa yeniden açılınca devam eder. Kayıt seyrek yapıldığı için
    // son durum burada hemen yazılır.
    window.addEventListener('pagehide', () => {
        unloading = true
        flushPersist?.()
    })
    window.addEventListener('pageshow', () => unloading = false)
    // Mobil tarayıcılar sekmeyi pagehide göndermeden kapatabilir
    document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && flushPersist?.())
}

// ---- İşleme durumu: stüdyo kanalı (Reverb) ve yedek durum sorgusu ----

/**
 * Sunucudan gelen durumu (durum sorgusu ya da canlı olay) panel öğesine uygular;
 * hazır olunca bildirim gösterir ve öğeyi bir süre sonra panelden kaldırır.
 */
function applyStatus(item, data) {
    const wasFinal = isTranscodeFinal(item.transcode.status)

    // Gecikmeli gelen eski bir sorgu cevabı canlı olayla gelen yeni durumu ezmesin (bkz. mergeStatus)
    const previous = {transcode_status: item.transcode.status, processing_percentage: item.transcode.progress}
    const merged = mergeStatus(previous, data)
    if (merged === previous) return

    const transcode = transcodeFrom(merged)
    item.transcode = transcode
    syncPolling()

    if (!wasFinal && transcode.status === 'ready') {
        toast.success(t('“:title” izlenmeye hazır', {title: item.video.title}))
        // Hazır olan video kısa bir süre görünür, sonra panelden kalkar
        setTimeout(() => dismiss(item), READY_DISMISS_DELAY_MS)
        // WebSocket yoksa liste yalnızca buradan haberdar olur (varsa olay iki kez gelir; liste
        // yenilemesi kısa aralıktaki olayları birleştirir, bkz. useLiveVideoList)
        emitVideoEvent('ready', item.video)
    }
    if (!wasFinal && transcode.status === 'failed') toast.error(t('“:title” işlenemedi', {title: item.video.title}))
}

// Stüdyo kanalından gelen canlı değişiklik paneldeki öğeye uygulanır (başka sekme ya da
// cihazdan gelenler dahil). Listelere giden olayları studioVideoEvents kendisi yayınlar.
onStudioVideoChange(payload => {
    const item = uploads.find(candidate => candidate.video?.id === payload.id)
    if (!item) return

    if (payload.type === 'deleted') removeItem(item)
    else applyStatus(item, payload)
})

/**
 * İşlenmekte olan videoların durum sorgusunu açar, işlemesi biten ya da panelden kalkanlarınkini
 * kapatır. Sorgu stüdyo sayfalarıyla ortaktır (transcodeWatcher): aynı video iki kez sorulmaz.
 * WebSocket bağlıyken güncellemeler zaten anında geldiği için sorgu seyrek ve yalnızca yedektir.
 */
function syncPolling() {
    const pending = new Set(uploads.filter(isProcessing).map(item => item.video.id))

    for (const [videoId, stop] of polling) {
        if (pending.has(videoId)) continue
        stop()
        polling.delete(videoId)
    }

    for (const videoId of pending) {
        if (polling.has(videoId)) continue

        polling.set(videoId, watchTranscode(videoId, {
            // Öğe o arada değişmiş olabilir; güncel öğe bulunur
            onStatus: data => {
                const item = uploads.find(candidate => candidate.video?.id === data.id)
                if (item) applyStatus(item, data)
            },
            // Video silinmiş: panelden kalkar
            onGone: id => {
                polling.delete(id)
                const item = uploads.find(candidate => candidate.video?.id === id)
                if (item) removeItem(item)
            },
        }))
    }
}

// ---- Gönderim ----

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

/** Sunucunun döndüğü yükleme durumundan başlayarak gönderir; bitince öğeyi "yüklendi" yapar */
async function send(item, file, session) {
    const video = await uploadFile(file, session, {
        uploadId: item.uploadId,
        signal: item.controller.signal,
        onProgress: percent => item.progress = percent,
        isUnloading: () => unloading,
    })

    finish(item, video)
}

function finish(item, video) {
    forgetUpload(item)
    item.state = 'uploaded'
    item.progress = 100
    item.video = video
    item.transcode.status = 'queued'
    syncPolling()
    emitVideoEvent('uploaded', video)
}

function fail(item, error) {
    if (unloading) return

    if (api.isCanceled(error)) {
        item.state = 'canceled'
        return
    }

    item.state = 'failed'
    item.error = errorMessage(error)

    // Sunucu yüklemeyi tanımıyorsa, dosyayı reddettiyse ya da videoyu oluşturamadıysa devam edilemez
    if ([404, 422].includes(error.response?.status) || error instanceof UnfinishedUploadError) forgetUpload(item)
}

/**
 * Yüklemeyi başlatır ve reaktif öğeyi döner. Sayfa bu öğeyi izleyebilir; sayfa kapansa
 * da yükleme sürer.
 */
export function start(file, channelId) {
    installUnloadGuard()

    const item = createItem({fileName: file.name, size: file.size, channelId, controller: new AbortController()})

    uploads.unshift(item)

    ;(async () => {
        try {
            const session = await api.openUpload(channelId, file, item.controller.signal)

            item.uploadId = session.id
            // Dosya kopyalanırken gönderim başlar; kopyalama bitince yükleme yenilemeye dayanıklı olur
            saveFile(session.id, file).then(saved => {
                item.resumable = saved && item.uploadId === session.id
            })

            await withLock(item, () => send(item, file, session))
        } catch (error) {
            fail(item, error)
        }
    })()

    return item
}

/** Yarıda kalmış bir yüklemeyi saklanan dosyayla kaldığı yerden sürdürür */
export async function resume(item) {
    installUnloadGuard()

    item.state = 'uploading'
    item.error = null
    item.controller = new AbortController()

    try {
        const file = await loadFile(item.uploadId)

        if (!file) {
            item.state = 'failed'
            item.error = t('Dosyaya artık erişilemiyor. Videoyu yeniden yükleyin.')
            forgetUpload(item)
            return
        }

        item.resumable = true

        const session = await api.fetchUploadSession(item.uploadId, item.controller.signal)
        if (session.mode !== 'direct') item.progress = percentOf(session.offset, file.size)

        await withLock(item, () => send(item, file, session))
    } catch (error) {
        fail(item, error)
    }
}

export function cancel(item) {
    item.controller?.abort()
    discardUpload(item)
}

/** Sunucudaki yarım dosyayı ve tarayıcıdaki kopyayı siler */
function discardUpload(item) {
    if (!item.uploadId) return

    api.cancelUpload(item.uploadId).catch(() => {})
    forgetUpload(item)
}

export function dismiss(item) {
    if (item.state !== 'uploading') discardUpload(item)

    // İşlenmekte olan video panelden kaldırıldıysa sayfa yenilenince geri gelmesin;
    // işleme sunucuda sürer, durumu İçerik sayfasında görünür
    if (isProcessing(item) && restoredFor) hideVideo(restoredFor, item.video.id)

    removeItem(item)
}

export async function retryTranscode(item) {
    try {
        const data = await requestTranscodeRetry(item.video.id)
        item.transcode = {...item.transcode, status: data.transcode_status, progress: 0, error: null}
        syncPolling()
    } catch (error) {
        toast.error(error)
    }
}

/**
 * Paneli kapatır: yüklenmekte olanlar dışındaki her şey kalkar. İşlenen videolar
 * sunucuda işlenmeye devam eder; yalnızca panelde gösterilmezler.
 */
export function clearFinished() {
    for (const item of [...uploads]) {
        if (item.state !== 'uploading') dismiss(item)
    }
}

// ---- Oturumdaki kullanıcı ----

/**
 * Listeyi kullanıcının saklı kopyasına yazar. Seyrek yazılır (ilerleme sık değişir); sayfa
 * kapanırken flushPersist ile hemen yazılır.
 */
function startPersisting(userId) {
    // Liste başka kullanıcıya geçtikten sonra gecikmeli bir kayıt eski kullanıcının
    // kopyasının üzerine yazmasın
    const persist = () => {
        if (restoredFor === userId) writeUploads(userId, uploads)
    }

    // Bağımsız kapsam: restore'u çağıran bileşen (ör. sayfa değişince kalkan layout)
    // kaldırıldığında kayıt durmasın
    const scope = effectScope(true)
    scope.run(() => watchThrottled(uploads, persist, {deep: true, throttle: PERSIST_THROTTLE_MS}))

    stopPersisting = () => scope.stop()
    flushPersist = persist
}

/** Önceki kullanıcının listesini kaydedip ekrandan kaldırır, süren işlerini durdurur */
function reset() {
    flushPersist?.()
    stopPersisting?.()
    stopPersisting = null
    flushPersist = null
    for (const item of uploads) item.controller?.abort()
    uploads.splice(0, uploads.length)
    syncPolling()
}

/** Başka sekmede/cihazda yüklenip hâlâ işlenen videoları listeye ekler */
async function addActiveVideos(userId, channelId) {
    const videos = await api.fetchActiveVideos(channelId)

    // Beklerken çıkış yapıldıysa ya da başka bir kullanıcıya geçildiyse liste artık onun:
    // bu kanalın videoları eklenmez
    if (restoredFor !== userId) return

    const known = new Set(uploads.map(item => item.video?.id).filter(Boolean))
    const hidden = readHidden(userId)

    // Gizlenenlerden işlemesi bitmiş olanlar listeden düşer; liste büyümez
    writeHidden(userId, new Set([...hidden].filter(id => videos.some(video => video.id === id))))

    uploads.push(...videos
        .filter(video => !known.has(video.id) && !hidden.has(video.id))
        .map(video => fromActiveVideo(video, channelId)))
}

/**
 * Oturum açmış kullanıcının yükleme listesini geri kurar ve yarıda kalan yüklemeleri
 * sürdürür. Kullanıcı değişmediyse bir şey yapmaz (bkz. useUploadManager.js).
 */
export async function restore(auth) {
    const userId = auth?.user?.id ?? null
    const channelId = auth?.channel?.id ?? null

    if (restoredFor === userId) return

    // Çıkış yapıldıysa ya da başka bir kullanıcıya geçildiyse önceki liste ekrandan kalkar
    reset()
    restoredFor = userId

    if (!userId) return

    installUnloadGuard()
    uploads.push(...readUploads(userId).map(fromStored).filter(Boolean))
    startPersisting(userId)

    // Yarıda kalan yüklemeler kaldığı yerden sürer
    uploads.filter(item => item.state === 'uploading').forEach(resume)

    // Listede karşılığı kalmamış saklı dosyalar silinir
    pruneFiles(storedUploadIds())

    if (channelId) {
        try {
            await addActiveVideos(userId, channelId)
        } catch {
            // Liste alınamazsa saklanan kopyayla devam edilir
        }
    }

    if (restoredFor === userId) syncPolling()
}
