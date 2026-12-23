import {spawn} from 'node:child_process'
import {AUDIO_BITRATE, scaleFilter} from './ladder.js'

/**
 * Kaynak videonun açılabileceği biçimler (FFmpeg demuxer adı). Laravel yalnızca MP4 kabul eder;
 * FFmpeg ise biçimi uzantıdan değil içerikten seçer. Kısıt olmadan ".mp4" adlı bir HLS listesi ya da
 * concat dosyası açılır ve FFmpeg içindeki adreslere (iç ağ, bulut metadata servisi) istek atar.
 */
export const SOURCE_FORMATS = 'mov'

/**
 * Kaynağın açılabileceği protokoller. Biçim kısıtına ek olarak: izin verilen biçimin içinden bile
 * başka bir adrese (iç ağ, metadata servisi) ya da yerel dosyaya ulaşılamaz. Yerel kaynak yalnızca
 * dosya olarak, imzalı adresten gelen kaynak yalnızca HTTP(S) olarak okunur.
 */
export const FILE_PROTOCOLS = 'file'
export const HTTP_PROTOCOLS = 'http,https,tcp,tls'

/** Kaynak videonun girdi seçenekleri (her "-i"den önce) */
export function sourceInputOptions(input) {
    return [
        '-format_whitelist', SOURCE_FORMATS,
        '-protocol_whitelist', /^https?:\/\//i.test(input) ? HTTP_PROTOCOLS : FILE_PROTOCOLS,
    ]
}

/** ffprobe'un en uzun süresi; takılan bir bağlantı yuvayı süresiz meşgul etmesin */
export const PROBE_TIMEOUT_MS = 60_000

/** Çıktısı belleğe alınan komutlarda (ffprobe) en fazla stdout */
const MAX_STDOUT_BYTES = 8 * 1024 * 1024

/**
 * ffprobe ile videonun süresini, boyutunu ve ses kanalı olup olmadığını okur.
 *
 * @param source  true: kaynak video (yalnızca SOURCE_FORMATS açılır); false: kendi ürettiğimiz çıktı
 */
export async function probe(ffprobePath, input, runCommand = run, {signal, timeoutMs = PROBE_TIMEOUT_MS, source = true} = {}) {
    const {stdout} = await runCommand(ffprobePath, [
        '-v', 'error',
        ...(source ? sourceInputOptions(input) : []),
        '-print_format', 'json',
        '-show_format',
        '-show_streams',
        input,
    ], {signal, timeoutMs})

    const data = JSON.parse(stdout)
    const video = data.streams?.find(stream => stream.codec_type === 'video')

    if (!video) {
        throw new Error('Dosyada video akışı bulunamadı')
    }

    const duration = Number(data.format?.duration ?? video.duration)

    if (!Number.isFinite(duration) || duration <= 0) {
        throw new Error('Videonun süresi okunamadı')
    }

    // Telefonla dikey çekilen videolarda görüntü yan kaydedilip "döndür" bilgisi eklenir.
    // FFmpeg çözerken döndürdüğü için 90/270 derecede genişlik ve yükseklik yer değiştirir.
    const rotation = Math.abs(Number(
        video.side_data_list?.find(item => item.rotation !== undefined)?.rotation ?? video.tags?.rotate ?? 0
    )) % 180
    const [width, height] = rotation === 90 ? [video.height, video.width] : [video.width, video.height]

    return {
        duration,
        width,
        height,
        hasAudio: data.streams.some(stream => stream.codec_type === 'audio'),
    }
}

/**
 * Videonun bir zaman parçasının tek bir kalitesini HLS olarak üretir (outputDir/index.m3u8 ve
 * segmentleri). Her parça × kalite ayrı bir iştir; gerekirse ayrı makinelerde üretilir.
 *
 *  - Anahtar kareler zamana göre (her segment başında) zorlanır ve parça sınırları segment süresinin
 *    katıdır; bu yüzden ayrı üretilen kalitelerin ve parçaların segment sınırları aynı yere düşer.
 *  - Parçanın zaman damgaları videodaki yerinden başlar (-output_ts_offset); parçaların segmentleri
 *    aynı listede uç uca eklenince zaman çizelgesi kesintisiz olur.
 *  - Segment numaraları parçanın yerinden başlar (-start_number); adlar bütün parçalarda benzersizdir.
 *
 * Ses parçalara eklenmez (bkz. buildAudioArgs): her parçanın sesi ayrı kodlansaydı AAC kodlayıcısının
 * başa eklediği ısınma çerçeveleri parça sınırlarında duyulabilir kısa kesintiler yaratırdı.
 *
 * input bir dosya yolu ya da (S3'te) imzalı bir adres olabilir; adreste FFmpeg yalnızca parçanın
 * ihtiyaç duyduğu bölümü okur, kaynağın tamamını indirmez.
 *
 * @param chunk  {start, duration|null, startNumber} (bkz. chunks.js)
 */
export function buildChunkArgs({input, outputDir, source, rendition, chunk, encoder, segmentSeconds}) {
    const args = [...inputPrefix(input)]

    // Girdi seçenekleri: parçanın başına atla (yeniden kodlamada kare doğruluğunda) ve yalnızca parçayı oku
    if (chunk.start > 0) args.push('-ss', String(chunk.start))
    if (chunk.duration) args.push('-t', String(chunk.duration))

    args.push(
        '-i', input,
        '-map', '0:v:0',
        '-vf', scaleFilter(source, rendition.height),
    )

    if (encoder === 'nvenc') {
        args.push('-c:v', 'h264_nvenc', '-preset', 'p4', '-rc', 'vbr')
    } else {
        args.push('-c:v', 'libx264', '-preset', 'veryfast', '-sc_threshold', '0')
    }

    // B-kareli kodlamada akışın ilk karelerinin çözme zamanı (DTS) gösterim zamanının gerisinde başlar;
    // ayrı kodlanan parçalar uç uca eklenince sınırda DTS geriye gider. Video parçalara bölündüyse
    // B-kare kullanılmaz (aynı kalite için bit hızı biraz artar); tek parçada sınır yoktur.
    if (chunk.total > 1) args.push('-bf', '0')

    args.push(
        '-profile:v', 'main',
        '-b:v', `${rendition.videoBitrate}k`,
        '-maxrate', `${rendition.maxrate}k`,
        '-bufsize', `${rendition.bufsize}k`,
    )

    args.push(
        '-pix_fmt', 'yuv420p',
        '-force_key_frames', `expr:gte(t,n_forced*${segmentSeconds})`,
        '-output_ts_offset', String(chunk.start),
        '-f', 'hls',
        '-hls_time', String(segmentSeconds),
        '-hls_playlist_type', 'vod',
        '-hls_flags', 'independent_segments',
        '-start_number', String(chunk.startNumber),
        '-hls_segment_filename', `${outputDir}/segment_%05d.ts`,
        '-progress', 'pipe:1',
        `${outputDir}/index.m3u8`,
    )

    return args
}

/**
 * Videonun sesini tek parça halinde, ayrı bir HLS ses listesi olarak üretir (outputDir/index.m3u8).
 * Bütün kaliteler bu tek sesi paylaşır (ana listede ses grubu); ses kesintisiz ve bir kez kodlanır.
 * Ses kodlamak görüntüye göre çok hızlıdır; uzun videoda bile parçalara bölmeye gerek yoktur.
 */
export function buildAudioArgs({input, outputDir, segmentSeconds}) {
    return [
        ...inputPrefix(input),
        '-i', input,
        '-vn',
        '-map', '0:a:0',
        '-c:a', 'aac', '-b:a', `${AUDIO_BITRATE}k`, '-ac', '2',
        '-f', 'hls',
        '-hls_time', String(segmentSeconds),
        '-hls_playlist_type', 'vod',
        '-hls_segment_filename', `${outputDir}/segment_%05d.ts`,
        '-progress', 'pipe:1',
        `${outputDir}/index.m3u8`,
    ]
}

/** Ortak başlangıç seçenekleri; girdi bir adresse bağlantı koparsa kaldığı yerden yeniden bağlanır */
function inputPrefix(input) {
    const args = ['-hide_banner', '-nostats', '-loglevel', 'error', '-y', ...sourceInputOptions(input)]

    if (/^https?:\/\//.test(input)) {
        args.push('-reconnect', '1', '-reconnect_on_network_error', '1', '-reconnect_delay_max', '5')
    }

    return args
}

/**
 * Videonun yaklaşık %10'undan (en az 1 sn, en fazla 30 sn) bir kare alır.
 * İlk saniyeler çoğu zaman siyah ya da logo olduğu için tam başından alınmaz.
 */
export function buildThumbnailArgs({input, output, duration}) {
    const at = Math.min(Math.max(duration * 0.1, Math.min(1, duration / 2)), 30)

    return [
        '-hide_banner', '-nostats', '-loglevel', 'error', '-y', ...sourceInputOptions(input),
        '-ss', at.toFixed(2),
        '-i', input,
        '-frames:v', '1',
        '-vf', 'scale=w=1280:h=1280:force_original_aspect_ratio=decrease:force_divisible_by=2',
        '-q:v', '3',
        output,
    ]
}

/**
 * Bir komutu çalıştırır. FFmpeg'in "-progress pipe:1" çıktısındaki out_time_us
 * satırlarını saniyeye çevirip onProgress'e iletir.
 */
export function run(command, args, {onProgress, signal, timeoutMs} = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, {windowsHide: true})
        let stdout = ''
        let stdoutBytes = 0
        let stderr = ''
        let buffered = ''
        let settled = false

        const finish = (error, value) => {
            if (settled) return
            settled = true
            clearTimeout(timer)
            signal?.removeEventListener('abort', onAbort)
            error ? reject(error) : resolve(value)
        }

        const timer = timeoutMs
            ? setTimeout(() => {
                child.kill('SIGKILL')
                finish(new Error(`İşlem ${Math.round(timeoutMs / 1000)} saniyede bitmediği için durduruldu`))
            }, timeoutMs)
            : null

        const onAbort = () => {
            child.kill('SIGKILL')
            finish(new CanceledError())
        }

        if (signal?.aborted) return onAbort()
        signal?.addEventListener('abort', onAbort, {once: true})

        child.stdout.on('data', chunk => {
            const text = chunk.toString()

            if (!onProgress) {
                // ffprobe çıktısı normalde birkaç KB; olağandışı büyükse (binlerce akış ya da etiket)
                // süreç bellek dolmadan durdurulur
                stdoutBytes += chunk.length
                if (stdoutBytes > MAX_STDOUT_BYTES) {
                    child.kill('SIGKILL')
                    finish(new Error(`${command} çıktısı ${MAX_STDOUT_BYTES / 1024 / 1024} MB'ı aştığı için durduruldu`))
                    return
                }

                stdout += text
                return
            }

            buffered += text
            const lines = buffered.split('\n')
            buffered = lines.pop()

            for (const line of lines) {
                const match = line.match(/^out_time_us=(\d+)/)
                if (match) onProgress(Number(match[1]) / 1_000_000)
            }
        })

        // Hata ayıklama için yalnızca son kısım tutulur
        child.stderr.on('data', chunk => {
            stderr = (stderr + chunk.toString()).slice(-4000)
        })

        child.on('error', error => {
            finish(error.code === 'ENOENT'
                ? new Error(`"${command}" bulunamadı. FFmpeg kurulu mu ve yolu doğru mu?`)
                : error)
        })

        child.on('close', code => {
            if (code === 0) {
                finish(null, {stdout, stderr})
            } else {
                finish(new Error(`${command} ${code} koduyla çıktı: ${stderr.trim() || 'ayrıntı yok'}`))
            }
        })
    })
}

export class CanceledError extends Error {
    constructor() {
        super('İş iptal edildi')
    }
}
