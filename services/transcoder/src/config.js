import os from 'node:os'
import path from 'node:path'

/**
 * Ortam değişkenlerinden yapılandırmayı okur ve doğrular.
 * Eksik ya da hatalı bir değer varsa servis hiç başlamaz; böylece yanlış
 * ayarla sessizce çalışıp sonradan şaşırtmaz.
 */
export function loadConfig(env = process.env) {
    const errors = []

    const required = name => {
        const value = env[name]?.trim()
        if (!value) errors.push(`${name} tanımlı değil`)
        return value
    }

    const integer = (name, fallback, {min = 1} = {}) => {
        const raw = env[name]
        if (raw === undefined || raw === '') return fallback
        const value = Number(raw)
        if (!Number.isInteger(value) || value < min) errors.push(`${name} en az ${min} olan bir tam sayı olmalı`)
        return value
    }

    const config = {
        host: env.HOST || '0.0.0.0',
        port: integer('PORT', 4000),

        // Durum sorgulama / iptal uçları için "Authorization: Bearer <token>"
        apiToken: required('API_TOKEN'),

        redisUrl: env.REDIS_URL || 'redis://127.0.0.1:6379',
        // Laravel işleri bu stream'e yazar; servisler bu tüketici grubundan okur
        stream: env.REDIS_STREAM || 'transcode:jobs',
        // Hazırlık aşamasının her kalite için yazdığı işler. En düşük kalite önce izlenebilsin diye
        // "<ad>:high" stream'ine yazılır ve diğerlerinden önce alınır.
        tasksStream: env.REDIS_TASKS_STREAM || 'transcode:tasks',
        // Servis işin olaylarını (ilerleme, bitti...) bu stream'e yazar; Laravel buradan okur
        eventsStream: env.REDIS_EVENTS_STREAM || 'transcode:events',
        group: env.REDIS_GROUP || 'transcoders',
        // Bu servis örneğinin gruptaki adı; her örnek farklı olmalı
        consumerName: env.CONSUMER_NAME || `${os.hostname()}-${process.pid}`,
        // İş durumu kayıtlarının ön eki: <prefix>:job:<id>
        keyPrefix: env.REDIS_KEY_PREFIX || 'transcode',
        // Bir iş bu kadar denemede başaramazsa kalıcı olarak "başarısız" olur
        maxAttempts: integer('MAX_ATTEMPTS', 3),
        // Bu kadar süre sinyal vermeyen (çökmüş) bir örneğin işi başka örnek tarafından devralınır
        claimIdleMs: integer('CLAIM_IDLE_SECONDS', 60) * 1000,

        // STORAGE_DRIVER=fs: kaynak videoların okunduğu ve çıktıların yazıldığı kök klasörler.
        // İşlerde gelen yollar bu klasörlerin dışına çıkamaz.
        inputRoot: path.resolve(env.INPUT_ROOT || './data/input'),
        outputRoot: path.resolve(env.OUTPUT_ROOT || './data/output'),

        // Dosyaların nerede durduğu: 's3' (SeaweedFS ya da S3 uyumlu servis) ya da 'fs' (klasör)
        storage: storageConfig(env, errors),

        concurrency: integer('CONCURRENCY', 1),
        ffmpegPath: env.FFMPEG_PATH || 'ffmpeg',
        ffprobePath: env.FFPROBE_PATH || 'ffprobe',
        // 'cpu' (libx264) ya da 'nvenc' (NVIDIA ekran kartı, h264_nvenc)
        encoder: env.ENCODER || 'cpu',
        segmentSeconds: integer('HLS_SEGMENT_SECONDS', 6),
        // Video bu uzunlukta zaman parçalarına bölünür; her parçanın her kalitesi ayrı bir iştir ve
        // farklı yuvalarda / örneklerde aynı anda işlenir. Segment süresinin katı olmalı: parçaların
        // segmentleri yeniden kodlanmadan uç uca eklenir.
        chunkSeconds: integer('CHUNK_SECONDS', 60),
        // Tek bir işin (bir parçanın bir kalitesi) en uzun süresi; aşılırsa FFmpeg durdurulur
        jobTimeoutSeconds: integer('JOB_TIMEOUT_SECONDS', 2 * 60 * 60),
    }

    if (!['cpu', 'nvenc'].includes(config.encoder)) {
        errors.push("ENCODER 'cpu' ya da 'nvenc' olmalı")
    }

    if (config.apiToken && config.apiToken.length < 32) errors.push('API_TOKEN en az 32 karakter olmalı')

    if (config.chunkSeconds % config.segmentSeconds !== 0) {
        errors.push("CHUNK_SECONDS, HLS_SEGMENT_SECONDS'in katı olmalı")
    }

    if (errors.length) {
        throw new Error(`Geçersiz yapılandırma:\n - ${errors.join('\n - ')}`)
    }

    return config
}

function storageConfig(env, errors) {
    const driver = env.STORAGE_DRIVER || 'fs'

    if (driver === 'fs') return {driver}

    if (driver !== 's3') {
        errors.push("STORAGE_DRIVER 's3' ya da 'fs' olmalı")
        return {driver}
    }

    for (const name of ['S3_ACCESS_KEY', 'S3_SECRET_KEY']) {
        if (!env[name]?.trim()) errors.push(`${name} tanımlı değil (STORAGE_DRIVER=s3)`)
    }

    // Medya bucket'ı herkese açık okunur; HLS oraya yazılırsa gizlenen video da izlenebilir kalır
    if ((env.S3_VIDEOS_BUCKET || 'videos') === (env.S3_MEDIA_BUCKET || 'media')) {
        errors.push('S3_VIDEOS_BUCKET, herkese açık S3_MEDIA_BUCKET ile aynı olamaz')
    }

    return {
        driver,
        // AWS S3 için boş bırakılır; SeaweedFS, R2 vb. için servisin adresi
        endpoint: env.S3_ENDPOINT || null,
        region: env.S3_REGION || 'us-east-1',
        accessKey: env.S3_ACCESS_KEY,
        secretKey: env.S3_SECRET_KEY,
        // SeaweedFS ve çoğu yerel servis adresi "endpoint/bucket/anahtar" biçiminde ister
        pathStyle: (env.S3_PATH_STYLE ?? 'true') !== 'false',
        // Laravel'in ham videoları yazdığı ve HLS çıktısının (küçük resim dahil) yazıldığı bucket'lar.
        // İkisi de herkese açık OLMAMALI: Laravel HLS dosyalarını görme iznini denetleyerek verir,
        // küçük resmi de kendisi herkese açık medya bucket'ına kopyalar.
        inputBucket: env.S3_UPLOADS_BUCKET || 'uploads',
        outputBucket: env.S3_VIDEOS_BUCKET || 'videos',
        // Kaynağın indirildiği ve çıktının hazırlandığı geçici klasör
        workDir: path.resolve(env.WORK_DIR || path.join(os.tmpdir(), 'transcoder')),
    }
}
