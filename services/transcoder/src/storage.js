import fs from 'node:fs/promises'
import path from 'node:path'
import {GetObjectCommand, HeadObjectCommand, PutObjectCommand, S3Client} from '@aws-sdk/client-s3'
import {getSignedUrl} from '@aws-sdk/s3-request-presigner'
import {resolveInside, toPosix} from './paths.js'

/**
 * Kaynak videoyu okuma ve HLS çıktısını yayınlama. İki uygulaması var:
 *
 *  - s3: SeaweedFS ya da başka bir S3 uyumlu servis. Kaynak indirilmez: FFmpeg'e süreli, imzalı bir
 *        adres verilir ve FFmpeg yalnızca ihtiyaç duyduğu bölümü okur (bir zaman parçası işlenirken
 *        o parçanın baytları). Çıktı bucket'a yüklenir. Laravel ile aynı bilgisayarda olmak gerekmez.
 *  - fs: Laravel'in storage klasörleri doğrudan okunur/yazılır (paylaşılan klasör).
 *
 * Bir işin çıktısı birden fazla parçadan oluşur ve parçalar farklı servis örneklerinde üretilebilir:
 * her kalitenin segmentleri kendi alt klasörüne (720p/...) eklenir; küçük resim, kalitelerin ve ana
 * oynatma listeleri ayrı ayrı yazılır. Her dönüştürme kendi klasörüne (job.outputDir, Laravel iş
 * kimliğini içerir) yazdığı için yeni çıktı eskisinin üzerine yazılmaz; eskisini Laravel siler.
 *
 * Her ikisi de aynı arayüzü sunar:
 *   prepare(job, signal, key) -> {input, outputDir, scratchDir}  kaynak (yol ya da adres) ve boş bir çalışma klasörü
 *   publishSegments(job, localDir, subdir)                      çalışma klasöründeki segmentleri çıktının alt
 *                                                               klasörüne ekler (oynatma listeleri hariç)
 *   writeFile(job, name, body)                                  çıktıya tek dosya yazar
 *   location(job) -> 'göreli/çıktı/yolu'                        Laravel'e bildirilecek çıktı klasörü
 *   cleanup(prepared)                                           geçici dosyaları siler
 *
 * key: aynı işin aynı anda çalışan birimlerinin (hazırlık, 720p:3...) çalışma klasörleri ayrı olsun diye.
 */
export function createStorage(config) {
    return config.storage?.driver === 's3' ? new S3Storage(config.storage) : new FsStorage(config)
}

export class SourceNotFoundError extends Error {}

/** Laravel'in storage klasörleri (aynı bilgisayar ya da Docker'da paylaşılan klasör) */
export class FsStorage {
    constructor({inputRoot, outputRoot}) {
        this.inputRoot = inputRoot
        this.outputRoot = outputRoot
    }

    async prepare(job, signal, key) {
        const input = resolveInside(this.inputRoot, job.input)

        await fs.access(input).catch(() => {
            throw new SourceNotFoundError(`Kaynak dosya bulunamadı: ${job.input}`)
        })

        // Çıktı önce yanındaki geçici klasöre yazılır, bitince yerine taşınır
        const outputDir = `${this.#finalDir(job)}.tmp-${safeKey(key)}`
        await fs.rm(outputDir, {recursive: true, force: true})
        await fs.mkdir(outputDir, {recursive: true})

        return {input, outputDir, scratchDir: outputDir}
    }

    async publishSegments(job, localDir, subdir) {
        const target = resolveInside(this.#finalDir(job), subdir)
        await fs.mkdir(target, {recursive: true})

        for (const file of await listFiles(localDir)) {
            if (!file.endsWith('.m3u8')) await fs.rename(file, path.join(target, path.basename(file)))
        }
    }

    async writeFile(job, name, body) {
        const target = resolveInside(this.#finalDir(job), name)
        const temporary = `${target}.tmp-${process.pid}-${Date.now()}`

        // Önce geçici dosyaya yazılıp yerine taşınır: okuyan biri yarım dosya görmez
        await fs.mkdir(path.dirname(target), {recursive: true})
        await fs.writeFile(temporary, body)
        await fs.rename(temporary, target)
    }

    location(job) {
        return toPosix(path.relative(this.outputRoot, this.#finalDir(job)))
    }

    async cleanup({scratchDir}) {
        await fs.rm(scratchDir, {recursive: true, force: true})
    }

    #finalDir(job) {
        return resolveInside(this.outputRoot, job.outputDir)
    }
}

const CONTENT_TYPES = {
    '.m3u8': 'application/vnd.apple.mpegurl',
    '.ts': 'video/mp2t',
    '.m4s': 'video/iso.segment',
    '.mp4': 'video/mp4',
    '.jpg': 'image/jpeg',
}

/** S3 uyumlu nesne depolama (SeaweedFS, Cloudflare R2, AWS S3, Backblaze B2...) */
export class S3Storage {
    /**
     * @param sourceUrlTtlSeconds  kaynağın imzalı adresi bu kadar süre geçerli (en uzun iş süresinden uzun olmalı)
     */
    constructor({endpoint, region, accessKey, secretKey, pathStyle, inputBucket, outputBucket, workDir, uploadConcurrency = 8, sourceUrlTtlSeconds = 6 * 60 * 60, client}) {
        this.inputBucket = inputBucket
        this.outputBucket = outputBucket
        this.workDir = workDir
        this.uploadConcurrency = uploadConcurrency
        this.sourceUrlTtlSeconds = sourceUrlTtlSeconds
        this.client = client ?? new S3Client({
            endpoint: endpoint || undefined,
            region,
            forcePathStyle: pathStyle,
            credentials: {accessKeyId: accessKey, secretAccessKey: secretKey},
            // AWS dışı servislerin hepsi yeni sağlama (checksum) başlıklarını desteklemiyor
            requestChecksumCalculation: 'WHEN_REQUIRED',
            responseChecksumValidation: 'WHEN_REQUIRED',
        })
    }

    async prepare(job, signal, key) {
        const inputKey = normalizeKey(job.input)
        normalizeKey(job.outputDir)

        try {
            await this.client.send(new HeadObjectCommand({Bucket: this.inputBucket, Key: inputKey}), {abortSignal: signal})
        } catch (error) {
            if (error.name === 'NotFound' || error.name === 'NoSuchKey' || error.$metadata?.httpStatusCode === 404) {
                throw new SourceNotFoundError(`Kaynak dosya bulunamadı: ${job.input}`)
            }
            throw error
        }

        const input = await getSignedUrl(
            this.client,
            new GetObjectCommand({Bucket: this.inputBucket, Key: inputKey}),
            {expiresIn: this.sourceUrlTtlSeconds},
        )

        const scratchDir = path.join(this.workDir, `job-${job.id}-${safeKey(key)}`)
        await fs.rm(scratchDir, {recursive: true, force: true})
        await fs.mkdir(path.join(scratchDir, 'out'), {recursive: true})

        return {input, outputDir: path.join(scratchDir, 'out'), scratchDir}
    }

    /** Segmentleri yükler; aynı birim yeniden üretilirse dosyalar aynı adlarla üzerine yazılır. */
    async publishSegments(job, localDir, subdir) {
        const prefix = `${this.location(job)}/${normalizeKey(subdir)}`
        const files = (await listFiles(localDir)).filter(file => !file.endsWith('.m3u8'))

        await mapLimit(files, this.uploadConcurrency, async file => {
            // HLS parçaları küçüktür (birkaç MB); bellekten gönderilince SDK geçici
            // hatalarda otomatik yeniden dener (akışla gönderilen gövde tekrar okunamaz)
            await this.#put(`${prefix}/${toPosix(path.relative(localDir, file))}`, await fs.readFile(file))
        })
    }

    async writeFile(job, name, body) {
        await this.#put(`${this.location(job)}/${normalizeKey(name)}`, body)
    }

    location(job) {
        return normalizeKey(job.outputDir)
    }

    async cleanup({scratchDir}) {
        await fs.rm(scratchDir, {recursive: true, force: true})
    }

    async #put(key, body) {
        const playlist = key.endsWith('.m3u8')

        await this.client.send(new PutObjectCommand({
            Bucket: this.outputBucket,
            Key: key,
            Body: body,
            ContentType: CONTENT_TYPES[path.extname(key)] ?? 'application/octet-stream',
            // Ana oynatma listesi kaliteler bittikçe güncellenir; tarayıcı eski halini önbellekten okumasın
            ...(playlist ? {CacheControl: 'no-cache'} : {}),
        }))
    }
}

/**
 * İşte gelen anahtarı doğrular: göreli olmalı, ".." ile üst klasöre çıkamaz.
 * (fs kipindeki resolveInside ile aynı kurallar; sanal bir kök üzerinde denetlenir.)
 */
export function normalizeKey(key) {
    const root = path.resolve('/__bucket__')
    return toPosix(path.relative(root, resolveInside(root, key)))
}

/** Çalışma klasörü adlarında kullanılacak güvenli parça ("720p:3" → "720p_3") */
function safeKey(key) {
    return String(key).replace(/[^a-zA-Z0-9_-]/g, '_')
}

async function listFiles(dir) {
    const entries = await fs.readdir(dir, {recursive: true, withFileTypes: true})
    return entries.filter(entry => entry.isFile()).map(entry => path.join(entry.parentPath, entry.name))
}

async function mapLimit(items, limit, task) {
    const queue = [...items]
    const runners = Array.from({length: Math.min(limit, queue.length)}, async () => {
        while (queue.length) await task(queue.shift())
    })
    await Promise.all(runners)
}
