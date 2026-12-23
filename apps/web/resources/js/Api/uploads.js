import axios from "axios";

/**
 * Yüklemeyle ilgili sunucu istekleri: route() ve axios yalnızca burada çağrılır.
 * İşleme durumunun iki ucu (durum sorgusu, yeniden deneme) stüdyo sayfalarıyla ortak
 * olduğu için Api/transcode.js'tedir.
 *
 * Her fonksiyon yanıt gövdesini döner; hata olursa axios hatasını olduğu gibi fırlatır
 * (yeniden deneme kararı için durum kodu gerekir, bkz. Services/uploads/transports.js).
 */

/** Yüklemeyi açar; sunucu hangi yoldan (direct/proxy) gönderileceğini söyler */
export const openUpload = async (channelId, file, signal) => (await axios.post(
    route('channel-dashboard.video.upload.store', {channel: channelId}),
    {file_name: file.name, size: file.size},
    {signal},
)).data

/** Yarıda kalan yüklemenin sunucudaki durumu: ne kadarı ulaştı */
export const fetchUploadSession = async (uploadId, signal) =>
    (await axios.get(route('channel-dashboard.video.upload.session', {upload: uploadId}), {signal})).data

/** Yarım yüklemeyi sunucudan siler */
export const cancelUpload = uploadId =>
    axios.delete(route('channel-dashboard.video.upload.cancel', {upload: uploadId}))

/** Kanalın işlenmekte olan videoları (başka sekme ya da cihazda yüklenenler dahil) */
export const fetchActiveVideos = async channelId =>
    (await axios.get(route('channel-dashboard.video.upload.active', {channel: channelId}))).data

// ---- direct: parçalar doğrudan depolamaya ----

/** Bir parça için kısa süreli imzalı yükleme adresi */
export const requestPartUrl = async (uploadId, partNumber, signal) => (await axios.post(
    route('channel-dashboard.video.upload.part', {upload: uploadId}),
    {part_number: partNumber},
    {signal},
)).data.url

/** Parçayı imzalı adresle depolamaya gönderir */
export const putPart = (url, blob, {signal, onUploadProgress}) => axios.put(url, blob, {
    signal,
    headers: {'Content-Type': 'application/octet-stream'},
    onUploadProgress,
})

/** Depolamadaki parçaları birleştirip videoyu oluşturur */
export const completeUpload = async (uploadId, signal) =>
    (await axios.post(route('channel-dashboard.video.upload.complete', {upload: uploadId}), {}, {signal})).data

// ---- proxy: parçalar Laravel'e ----

/** "start" konumundan başlayan parçayı gönderir; sunucu yeni konumu ya da son parçada videoyu döner */
export const sendChunk = async (uploadId, blob, start, {signal, onUploadProgress}) => (await axios.patch(
    route('channel-dashboard.video.upload.chunk', {upload: uploadId}),
    blob,
    {
        signal,
        headers: {'Content-Type': 'application/octet-stream', 'Upload-Offset': start},
        onUploadProgress,
    },
)).data

export const isCanceled = error => axios.isCancel(error)

export const canceledError = () => new axios.CanceledError()
