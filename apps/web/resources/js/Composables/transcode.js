/**
 * Video işleme (transcode) durumuyla ilgili sunucu istekleri ve kurallar. Yükleme paneli
 * (useUploadManager) ve stüdyo sayfaları (useTranscodeStatus) aynı uç noktaları kullanır.
 */

/** İşleme bitti mi (başarılı ya da başarısız)? */
export const isTranscodeFinal = status => status === 'ready' || status === 'failed'

/** Videonun güncel işleme durumu (durum sorgusu; canlı olaylar da aynı biçimdedir) */
export const fetchTranscodeStatus = async videoId =>
    (await axios.get(route('channel-dashboard.video.upload.show', {video: videoId}))).data

/** Başarısız işlemeyi yeniden başlatır; videonun yeni durumunu döner */
export const requestTranscodeRetry = async videoId =>
    (await axios.post(route('channel-dashboard.video.transcode.retry', {video: videoId}))).data
