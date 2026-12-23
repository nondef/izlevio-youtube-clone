import fs from 'node:fs/promises'
import path from 'node:path'
import {AUDIO_UNIT, chunkLength, planChunks, renditionState, totalUnits, unitId, WHOLE_VIDEO} from './chunks.js'
import {buildAudioArgs, buildChunkArgs, buildThumbnailArgs, CanceledError, probe, run} from './ffmpeg.js'
import {selectRenditions} from './ladder.js'
import {buildMasterPlaylist, buildMediaPlaylist, parseMediaPlaylist} from './playlist.js'
import {STATUS} from './status.js'
import {createStorage, SourceNotFoundError} from './storage.js'

const REQUIRED_FIELDS = ['job_id', 'external_id', 'input', 'output_dir']
const VIDEO_UNIT_FIELDS = [...REQUIRED_FIELDS, 'rendition', 'source']
const AUDIO_UNIT_FIELDS = [...REQUIRED_FIELDS, 'source']

/** Hazırlık ve iş birimi stream'leri, okunma (öncelik) sırasıyla */
export function workStreams(config) {
    return [`${config.tasksStream}:high`, config.stream, config.tasksStream]
}

/**
 * Redis kuyruğundan işleri alıp FFmpeg ile işler. Bir video iki aşamada işlenir:
 *
 *  1. Hazırlık (Laravel'in yazdığı iş): kaynak incelenir, küçük resim çıkarılır, kaliteler seçilir,
 *     video zaman parçalarına bölünür ve iş birimleri kuyruğa yazılır: ses (bir birim) ve her
 *     parçanın her kalitesi. Ses ve en düşük kalitenin birimleri öncelikli stream'e gider; böylece
 *     kuyruk dolu olsa bile her video kısa sürede izlenebilir olur.
 *  2. İş birimleri: her biri sesi ya da bir parçanın tek bir kalitesini üretip segmentlerini yükler.
 *     Birimler farklı yuvalarda ya da farklı servis örneklerinde aynı anda işlenir; uzun bir video da
 *     onlarca makineye dağılabilir. Bir kalitenin son parçası bitince o kalitenin oynatma listesi
 *     parçaların segmentlerinden birleştirilir, ana oynatma listesi güncellenir ve Laravel'e
 *     bildirilir; bütün birimler bitince iş tamamlanır.
 *
 * Aynı anda en fazla `concurrency` iş (hazırlık ya da birim) çalışır; her eşzamanlı yuva kendi
 * Redis bağlantısıyla bekler.
 */
export class Worker {
    /**
     * @param createReader  () => Promise<redisClient>  BLOCK'lu okuma için ayrı bağlantı üretir
     * @param events  olay yayıncısı (EventPublisher): Laravel'e giden ilerleme ve sonuçlar
     */
    constructor({queue, statuses, config, logger, createReader, events, storage, runCommand = run, blockMs = 5000}) {
        this.queue = queue
        this.statuses = statuses
        this.config = config
        // Verilmezse yapılandırmaya göre seçilir (s3 ya da fs)
        this.storage = storage ?? createStorage(config)
        this.logger = logger
        this.createReader = createReader
        this.runCommand = runCommand
        this.events = events
        this.blockMs = blockMs
        this.highStream = `${config.tasksStream}:high`
        this.active = new Map() // jobId -> Set<AbortController> (aynı işin birden fazla birimi çalışabilir)
        this.loops = []
        this.readers = []
        this.stopping = false
    }

    async start() {
        await this.queue.ensureGroup()

        // Önceki çalıştırmadan bu örneğe kalmış, onaylanmamış işler
        this.backlog = await this.queue.readOwnPending(this.config.consumerName)
        if (this.backlog.length) this.logger.info({count: this.backlog.length}, 'Yarıda kalan işler yeniden işlenecek')

        for (let slot = 0; slot < this.config.concurrency; slot++) {
            const reader = await this.createReader()
            this.readers.push(reader)
            this.loops.push(this.#loop(reader))
        }
    }

    /** Bir işin çalışan bütün birimlerini durdurur (iptal pub/sub mesajı geldiğinde çağrılır). */
    abort(jobId, reason = 'cancel') {
        for (const controller of this.active.get(jobId) ?? []) controller.abort(reason)
    }

    /**
     * Yeni iş almayı bırakır, çalışan FFmpeg süreçlerini durdurur. Bu işler onaylanmadığı
     * için Redis'te bekler; bir sonraki açılışta ya da başka bir örnek tarafından işlenir.
     */
    async stop() {
        this.stopping = true
        for (const jobId of this.active.keys()) this.abort(jobId, 'shutdown')
        await Promise.allSettled(this.loops)
        await Promise.allSettled(this.readers.map(reader => reader.quit?.()))
    }

    async #loop(reader) {
        let lastClaimCheck = 0

        while (!this.stopping) {
            try {
                let message = this.backlog.shift() ?? null

                // Arada bir, çökmüş örneklerden kalan işleri devral
                if (!message && Date.now() - lastClaimCheck > this.config.claimIdleMs / 2) {
                    lastClaimCheck = Date.now()
                    message = await this.queue.claimStale(this.config.consumerName, this.config.claimIdleMs)
                }

                if (!message) {
                    const [first, ...rest] = await this.queue.readNew(reader, this.config.consumerName, this.blockMs)
                    // Bekleme birden fazla mesajla bitebilir; fazlası boşalan ilk yuvaya kalır
                    this.backlog.push(...rest)
                    message = first ?? null
                }

                // Kapanış, okuma beklenirken başladıysa yeni iş başlatılmaz: stop() çalışan işleri çoktan
                // durdurdu, bu iş durdurulamaz ve kapanışı bekletirdi. Mesaj onaylanmadığı için kuyrukta
                // kalır; yeniden açılan ya da başka bir örnek devralır.
                if (this.stopping) break
                if (message) await this.handle(message)
            } catch (error) {
                if (this.stopping) break
                this.logger.error({err: error.message}, 'Kuyruk okunamadı; tekrar denenecek')
                await new Promise(resolve => setTimeout(resolve, 2000))
            }
        }
    }

    /** Tek bir kuyruk mesajını işler ve sonuca göre onaylar. */
    async handle(message) {
        const fields = message.fields
        const kind = message.stream === this.config.stream ? 'prepare' : fields.unit === AUDIO_UNIT ? 'audio' : 'video'
        const required = {prepare: REQUIRED_FIELDS, audio: AUDIO_UNIT_FIELDS, video: VIDEO_UNIT_FIELDS}[kind]
        const missing = required.filter(field => !fields[field])
        let unit = null

        try {
            if (kind === 'audio') unit = {source: JSON.parse(fields.source)}
            if (kind === 'video') {
                unit = {
                    rendition: JSON.parse(fields.rendition),
                    source: JSON.parse(fields.source),
                    chunk: fields.chunk ? JSON.parse(fields.chunk) : WHOLE_VIDEO,
                }
            }
        } catch {
            missing.push('rendition/source/chunk (JSON)')
        }

        if (missing.length) {
            this.logger.warn({messageId: message.id, stream: message.stream, missing}, 'Eksik alanlı mesaj atlandı')
            await this.queue.ack(message)
            return
        }

        const job = {
            id: fields.job_id,
            externalId: fields.external_id,
            input: fields.input,
            outputDir: fields.output_dir,
            limits: jobLimits(fields),
        }

        if (await this.statuses.isCanceled(job.id)) {
            await this.queue.ack(message)
            return
        }

        const controller = new AbortController()
        if (!this.active.has(job.id)) this.active.set(job.id, new Set())
        this.active.get(job.id).add(controller)

        // İş sürerken düzenli "hâlâ çalışıyorum" sinyali
        const heartbeat = setInterval(
            () => this.queue.touch(this.config.consumerName, message).catch(() => {}),
            Math.max(1000, this.config.claimIdleMs / 3),
        )

        try {
            const outcome = kind === 'prepare'
                ? await this.prepare(job, controller.signal)
                : await this.processUnit(job, unit, controller.signal)

            // Kapanış nedeniyle durdurulan ya da geçici bir hatayla yarım kalan iş onaylanmaz; Redis'te
            // bekler ve claimIdleMs sonra (bu ya da başka bir örnek tarafından) yeniden işlenir.
            // Deneme sayısı (maxAttempts) sonsuz döngüyü önler.
            if (outcome !== 'shutdown' && outcome !== 'retry') await this.queue.ack(message)
        } finally {
            clearInterval(heartbeat)
            const controllers = this.active.get(job.id)
            controllers?.delete(controller)
            if (!controllers?.size) this.active.delete(job.id)
        }
    }

    /**
     * 1. aşama: kaynağı inceler, küçük resmi yayınlar, videoyu parçalara böler ve iş birimlerini
     * kuyruğa yazar.
     * @returns {'planned'|'failed'|'canceled'|'shutdown'}
     */
    async prepare(job, signal) {
        const log = this.logger.child({jobId: job.id, externalId: job.externalId})

        // Mesaj ikinci kez geldi (ör. örnek, birimleri yazıp onaylayamadan çöktü): iş sürüyor
        if (await this.statuses.isPlanned(job.id)) return 'planned'

        const attempts = await this.statuses.start(job.id, job.externalId)

        if (attempts > this.config.maxAttempts) {
            await this.#failJob(job, `İş ${this.config.maxAttempts} denemede tamamlanamadı`)
            return 'failed'
        }

        let prepared = null

        try {
            log.info('İş başladı')
            this.#send(job, 'job.started', STATUS.PROCESSING, {progress: 0})

            prepared = await this.storage.prepare(job, signal, 'prepare')
            const {input, outputDir: workDir} = prepared

            const source = await probe(this.config.ffprobePath, input, this.runCommand, {signal})
            checkLimits(source, job.limits)
            const renditions = selectRenditions(source, {maxHeight: job.limits.maxRendition})
            const chunks = planChunks(source.duration, this.config)
            log.info({source, renditions: renditions.map(r => r.name), chunks: chunks.length}, 'Kaynak analiz edildi')

            const thumbnail = path.join(workDir, 'thumbnail.jpg')
            await this.runCommand(this.config.ffmpegPath, buildThumbnailArgs({
                input,
                output: thumbnail,
                duration: source.duration,
            }), {signal, timeoutMs: 60_000})
            await this.storage.writeFile(job, 'thumbnail.jpg', await fs.readFile(thumbnail))

            const common = {
                job_id: job.id,
                external_id: job.externalId,
                input: job.input,
                output_dir: job.outputDir,
                source: JSON.stringify(source),
            }

            // Önce ses ve en düşük kalitenin bütün parçaları (öncelikli stream'e); diğer kaliteler
            // küçükten büyüğe, her kalite kendi içinde baştan sona. Böylece kaliteler sırayla tamamlanır.
            const tasks = [
                ...(source.hasAudio ? [{stream: this.highStream, fields: {...common, unit: AUDIO_UNIT}}] : []),
                ...[...renditions].reverse().flatMap((rendition, index) => chunks.map(chunk => ({
                    stream: index === 0 ? this.highStream : this.config.tasksStream,
                    fields: {...common, rendition: JSON.stringify(rendition), chunk: JSON.stringify(chunk)},
                }))),
            ]

            await this.statuses.plan(job.id, {renditions, chunks, source}, tasks)
            log.info({units: tasks.length}, 'İş birimleri kuyruğa yazıldı')

            return 'planned'
        } catch (error) {
            return this.#handleError(job, error, signal, log)
        } finally {
            if (prepared) await this.storage.cleanup(prepared).catch(() => {})
        }
    }

    /**
     * 2. aşama: bir iş birimini (sesi ya da bir parçanın tek bir kalitesini) üretip segmentlerini
     * yayınlar.
     * @param rendition  ses biriminde yok
     * @returns {'completed'|'failed'|'skipped'|'canceled'|'shutdown'|'retry'}
     */
    async processUnit(job, {rendition = null, chunk = null, source}, signal) {
        const unit = rendition ? unitId(rendition, chunk) : AUDIO_UNIT
        const log = this.logger.child({jobId: job.id, externalId: job.externalId, unit})

        // İş sonuçlandı (ör. bütün kaliteler başarısız oldu ya da iptal edildi): kalan birimler boşuna işlenmez
        if (await this.statuses.isFinalized(job.id)) return 'skipped'

        // İşin durumu yok (süresi dolup silinmiş): birim üretilse de sonuçlandırılamaz. Mesaj onaylanır;
        // yoksa her yeniden teslimde aynı hatayla düşüp kuyrukta sonsuza dek dönerdi.
        if (!await this.statuses.getPlan(job.id)) {
            log.warn('İşin planı bulunamadı; birim atlandı')
            return 'skipped'
        }

        const {done, failed} = await this.statuses.units(job.id)

        // Birim daha önce üretilip kaydedilmiş, ama örnek sonrasını (liste yazma, sonuçlandırma)
        // bitiremeden çökmüş: yeniden üretmeden kalan adımlar tamamlanır
        if (done.includes(unit)) {
            return this.#finishUnit(job, unit, rendition, await this.statuses.segments(job.id, [unit]), null, log)
        }

        // Bu kalitenin başka bir parçası kalıcı olarak başarısız oldu: kalite zaten üretilemeyecek
        if (rendition && failed.some(other => other.startsWith(`${rendition.name}:`))) {
            return this.#finishUnit(job, unit, rendition, null, `${rendition.name} üretilemedi`, log)
        }

        const attempts = await this.statuses.startUnit(job.id, unit)

        if (attempts > this.config.maxAttempts) {
            return this.#finishUnit(job, unit, rendition, null, `${unit} ${this.config.maxAttempts} denemede üretilemedi`, log)
        }

        let prepared = null
        let segments

        try {
            prepared = await this.storage.prepare(job, signal, unit)
            const {input, outputDir} = prepared
            const segmentSeconds = this.config.segmentSeconds

            const args = rendition
                ? buildChunkArgs({input, outputDir, source, rendition, chunk, encoder: this.config.encoder, segmentSeconds})
                : buildAudioArgs({input, outputDir, segmentSeconds})
            const progressChunk = chunk ?? WHOLE_VIDEO

            await this.runCommand(this.config.ffmpegPath, args, {
                signal,
                timeoutMs: this.config.jobTimeoutSeconds * 1000,
                onProgress: this.#progressReporter(job, unit, progressChunk, chunkLength(progressChunk, source.duration)),
            })

            // İş bu sırada iptal edildiyse sonucu yayınlama
            if (await this.statuses.isCanceled(job.id)) {
                throw new CanceledError()
            }

            segments = parseMediaPlaylist(await fs.readFile(path.join(outputDir, 'index.m3u8'), 'utf8'))
            if (!segments.length) throw new Error(`${unit} hiç segment üretmedi`)

            // Segment boyutları birimin kaydıyla birlikte saklanır: yeniden işlenen birim üzerine yazar,
            // toplam (storage_bytes) iki kez sayılmaz
            segments = await Promise.all(segments.map(async segment => ({
                ...segment,
                bytes: (await fs.stat(path.join(outputDir, segment.uri))).size,
            })))

            await this.storage.publishSegments(job, outputDir, rendition ? rendition.name : AUDIO_UNIT)
        } catch (error) {
            if (error instanceof CanceledError || isShutdown(signal) || isTransient(error)) {
                return this.#handleError(job, error, signal, log)
            }

            log.error({err: error.message}, 'İş birimi üretilemedi')
            return this.#finishUnit(job, unit, rendition, null, error.message, log)
        } finally {
            if (prepared) await this.storage.cleanup(prepared).catch(() => {})
        }

        // Birim üretildi. Sonuç yazılırken çıkan hata (Redis, depolama) birimi başarısız saymaz:
        // mesaj onaylanmadan kalır ve yeniden teslim edildiğinde sonuç yeniden yazılır.
        return this.#finishUnit(job, unit, rendition, segments, null, log)
    }

    /**
     * Birim bitti (segments verildiyse) ya da kalıcı olarak başarısız oldu.
     *
     *  - Bir kalitenin son parçası ya da ses bittiyse o listenin oynatma listesi birleştirilir.
     *  - Oynatılabilir kaliteler değiştiyse (ses hazır ve en az bir kalite tamam) ana liste güncellenir;
     *    video izlenebilir olur.
     *  - İş sonuçlandırılır: bütün birimler bittiyse tamamlandı; ses ya da bütün kaliteler başarısız
     *    olduysa (kalan birimleri beklemeden) başarısız.
     */
    async #finishUnit(job, unit, rendition, segments, error, log) {
        // İş bu birim sürerken iptal edildi (ör. video silindi): oynatma listeleri yazılmaz, olay
        // gönderilmez. Yoksa silinmiş videonun çıktısı depolamaya yeniden yazılırdı.
        if (await this.statuses.isCanceled(job.id)) {
            log.info('İş iptal edilmiş; birimin sonucu yayınlanmadı')
            return 'canceled'
        }

        const ok = !error
        const {added, done, failed} = await this.statuses.finishUnit(job.id, unit, ok ? segments : null)
        const outcome = ok ? 'completed' : 'failed'

        // added === false: aynı birim daha önce kaydedilmiş, mesaj ikinci kez geldi. Erken dönülmez:
        // önceki örnek birimi kaydedip oynatma listesini yazamadan ya da işi sonuçlandıramadan
        // çökmüş olabilir. Aşağıdaki adımlar tekrarlanabilir (listeler aynı içerikle yeniden yazılır,
        // sonuç bir kez yazılır); tekrar gönderilen olayları Laravel yok sayar.
        if (!added) log.info('Birim daha önce kaydedilmiş; kalan adımlar yeniden denenecek')

        const plan = await this.statuses.getPlan(job.id)

        if (!plan) {
            log.warn('İşin planı bulunamadı; birimin sonucu yayınlanmadı')
            return 'skipped'
        }

        const state = renditionState(plan, done, failed)
        // Birim kümeye tek adımda eklendiği için, bir listeyi tamamlayan birimi normalde yalnızca bir çağrı
        // görür; ikinci kez gelen mesaj aynı listeyi aynı içerikle yeniden yazar
        const completedRendition = ok && rendition && state.complete.includes(rendition.name)
        const completedAudio = ok && unit === AUDIO_UNIT
        const playableChanged = (completedRendition || completedAudio) && state.audioReady && state.complete.length > 0
        // Birleşim: eski sürümlerin bıraktığı, iki kümede birden olan birim iki kez sayılmasın
        const accounted = new Set([...done, ...failed]).size >= totalUnits(plan)

        if (completedRendition) {
            const units = plan.chunks.map(chunk => unitId(rendition, chunk))
            await this.storage.writeFile(job, `${rendition.name}/index.m3u8`, buildMediaPlaylist(await this.statuses.segments(job.id, units)))
        }

        if (completedAudio) {
            await this.storage.writeFile(job, `${AUDIO_UNIT}/index.m3u8`, buildMediaPlaylist(segments))
        }

        if (playableChanged) {
            await this.#writeMasterPlaylist(job, plan)
            log.info({renditions: state.complete}, 'Oynatılabilir kaliteler güncellendi')
        }

        if (state.audioFailed || state.failed.length === plan.renditions.length) {
            if (await this.statuses.claimFinish(job.id)) {
                await this.statuses.fail(job.id, error)
                log.error({err: error}, state.audioFailed ? 'İş başarısız: ses üretilemedi' : 'İş başarısız: hiçbir kalite üretilemedi')
                await this.#send(job, 'job.failed', STATUS.FAILED, {error: publicError(error)}, {retries: 6})
            }

            return outcome
        }

        if (accounted) {
            if (await this.statuses.claimFinish(job.id)) {
                const result = await this.#result(job, plan, state.complete, done)
                await this.statuses.complete(job.id, result)
                log.info({seconds: result.processing_seconds, renditions: state.complete}, 'İş tamamlandı')
                await this.#send(job, 'job.completed', STATUS.COMPLETED, {progress: 100, result}, {retries: 6})
            }

            return outcome
        }

        if (playableChanged) {
            const result = await this.#result(job, plan, state.complete, done)
            await this.statuses.partial(job.id, result)
            this.#send(job, 'job.rendition_ready', STATUS.PROCESSING, {
                progress: await this.statuses.overallProgress(job.id),
                rendition: rendition?.name ?? null,
                result,
            })
        }

        return outcome
    }

    /**
     * Ana oynatma listesini o ana kadar tamamlanan kalitelerle yazar. Kilit sayesinde aynı anda
     * tamamlanan kaliteler sırayla yazar ve her biri güncel durumu okur; tamamlanan kaliteler
     * yalnızca arttığı için en son yazılan liste her zaman en eksiksiz olanıdır.
     */
    async #writeMasterPlaylist(job, plan) {
        await this.statuses.withLock(job.id, async () => {
            const {done, failed} = await this.statuses.units(job.id)
            const {complete} = renditionState(plan, done, failed)
            const renditions = plan.renditions.filter(rendition => complete.includes(rendition.name))

            await this.storage.writeFile(job, 'master.m3u8', buildMasterPlaylist(renditions, plan.source))
        })
    }

    async #result(job, plan, completeNames, doneUnits) {
        const location = this.storage.location(job)
        const segments = await this.statuses.segments(job.id, doneUnits)

        return {
            playlist: `${location}/master.m3u8`,
            thumbnail: `${location}/thumbnail.jpg`,
            duration: Math.round(plan.source.duration),
            width: plan.source.width,
            height: plan.source.height,
            renditions: plan.renditions
                .filter(rendition => completeNames.includes(rendition.name))
                .map(({name, height, videoBitrate}) => ({name, height, bitrate: videoBitrate})),
            processing_seconds: Math.round((Date.now() - plan.startedAt) / 1000),
            // Depolamada kapladığı yer (segmentler; oynatma listeleri ve küçük resim birkaç KB).
            // Başarısız kalitelerin üretilmiş parçaları da depolamadadır, onlar da sayılır.
            storage_bytes: segments.reduce((total, segment) => total + (segment.bytes ?? 0), 0),
        }
    }

    async #handleError(job, error, signal, log) {
        // Kapanış, FFmpeg sırasında değil de indirme / yükleme sırasında gelirse hata CanceledError
        // değil (ör. AbortError) olur; yine de iş yarıda bırakılır, başarısız sayılmaz
        if (isShutdown(signal)) {
            log.info('Kapanış nedeniyle durduruldu; yeniden işlenecek')
            return 'shutdown'
        }

        // Depolama ya da ağ geçici olarak ulaşılamıyor: videonun hatası değil, yeniden denenir
        if (!(error instanceof CanceledError) && isTransient(error)) {
            log.warn({err: error.message, code: error.code ?? error.name}, 'Geçici hata; iş yeniden denenecek')
            return 'retry'
        }

        if (error instanceof CanceledError) {

            log.info('İş iptal edildi')
            // Aynı işin birden fazla birimi durdurulmuş olabilir; Laravel'e bir kez bildirilir
            if (await this.statuses.claimFinish(job.id)) {
                await this.#send(job, 'job.canceled', STATUS.CANCELED, {}, {retries: 3})
            }
            return 'canceled'
        }

        log.error({err: error.message}, 'İş başarısız')
        await this.#failJob(job, error.message)

        return 'failed'
    }

    async #failJob(job, error) {
        if (!await this.statuses.claimFinish(job.id)) return

        await this.statuses.fail(job.id, error)
        await this.#send(job, 'job.failed', STATUS.FAILED, {error: publicError(error)}, {retries: 6})
    }

    /**
     * Birimin kendi ilerlemesini her %1'de kaydeder. Genel ilerlemeyi (bütün birimlerin ağırlıklı
     * ortalaması) iş kaydına ve Laravel'e (olay kuyruğu) en fazla 3 saniyede bir ve en az %5
     * değişimle bildirir; her olay Laravel'de bir veritabanı yazması ve canlı yayın demektir.
     */
    #progressReporter(job, unit, chunk, length) {
        let offset = null
        let lastSaved = 0
        let lastSent = 0
        let lastCheckedAt = 0
        let checking = false

        return seconds => {
            // FFmpeg'in bildirdiği süre parçanın başından mı yoksa (zaman kaydırması nedeniyle)
            // videonun başından mı sayılıyor; ilk bildirimden anlaşılır
            offset ??= chunk.start > 0 && seconds >= chunk.start / 2 ? chunk.start : 0

            const own = Math.max(0, Math.min(99, Math.floor(((seconds - offset) / length) * 100)))
            if (own <= lastSaved) return

            lastSaved = own
            this.statuses.unitProgress(job.id, unit, own / 100).catch(() => {})

            if (checking || Date.now() - lastCheckedAt < 3000) return

            checking = true
            lastCheckedAt = Date.now()

            this.statuses.overallProgress(job.id)
                .then(progress => {
                    if (progress - lastSent < 5) return

                    lastSent = progress
                    this.statuses.progress(job.id, progress).catch(() => {})
                    this.#send(job, 'job.progress', STATUS.PROCESSING, {progress})
                })
                .catch(() => {})
                .finally(() => checking = false)
        }
    }

    /** Olayı Laravel'e iletmek için Redis'teki olay kuyruğuna yazar */
    #send(job, event, status, payload, {retries = 0} = {}) {
        return this.events.publish(
            event,
            {job_id: job.id, external_id: job.externalId, status, ...payload},
            {retries, logger: this.logger},
        )
    }
}

/**
 * Laravel'in işle gönderdiği sınırlar. Alan yoksa (eski sürümün kuyruğa yazdığı iş) sınır yoktur.
 */
export function jobLimits(fields) {
    const positive = value => {
        const number = Number(value)
        return Number.isInteger(number) && number > 0 ? number : null
    }

    return {
        maxDuration: positive(fields.max_duration),
        maxSourceHeight: positive(fields.max_source_height),
        maxRendition: positive(fields.max_rendition),
    }
}

/** Sınırı aşan kaynak dönüştürülmeden reddedilir; hata kalıcıdır (yeniden denenmez) ve kullanıcıya gösterilir */
export function checkLimits(source, {maxDuration = null, maxSourceHeight = null} = {}) {
    if (maxDuration && source.duration > maxDuration) {
        throw new Error(`Video en fazla ${formatMinutes(maxDuration)} olabilir; bu video ${formatMinutes(source.duration)}.`)
    }

    const shortSide = Math.min(source.width, source.height)

    if (maxSourceHeight && shortSide > maxSourceHeight) {
        throw new Error(`Video çözünürlüğü en fazla ${maxSourceHeight}p olabilir; bu video ${shortSide}p.`)
    }
}

function formatMinutes(seconds) {
    const minutes = Math.floor(seconds / 60)
    const rest = Math.round(seconds % 60)

    return rest ? `${minutes} dk ${rest} sn` : `${minutes} dakika`
}

function isShutdown(signal) {
    return Boolean(signal?.aborted) && signal.reason === 'shutdown'
}

/** Ağ katmanında kopma / zaman aşımı; aynı istek biraz sonra başarılı olabilir */
const TRANSIENT_CODES = new Set([
    'ECONNRESET', 'ECONNREFUSED', 'ECONNABORTED', 'ETIMEDOUT', 'EPIPE', 'EAI_AGAIN', 'EHOSTUNREACH', 'ENETUNREACH',
    'ENOTCONN', 'UND_ERR_SOCKET', 'UND_ERR_CONNECT_TIMEOUT', 'UND_ERR_HEADERS_TIMEOUT', 'UND_ERR_BODY_TIMEOUT',
])

/**
 * Depolama ya da ağ kaynaklı, kendiliğinden geçebilecek hata mı? Kaynağın bulunamaması, bozuk
 * video (FFmpeg'in hata koduyla çıkması) ve 4xx yanıtlar kalıcıdır.
 */
export function isTransient(error) {
    if (!error || error instanceof SourceNotFoundError) return false
    if (TRANSIENT_CODES.has(error.code) || TRANSIENT_CODES.has(error.cause?.code)) return true
    // AWS SDK: SDK'nın kendi yeniden denemeleri bittikten sonra gelen 5xx / 429 / zaman aşımı
    if (error.$retryable) return true
    const status = error.$metadata?.httpStatusCode
    if (status === 429 || status >= 500) return true

    return ['TimeoutError', 'RequestTimeout', 'NetworkingError', 'ServiceUnavailable', 'SlowDown', 'InternalError'].includes(error.name)
}

/** FFmpeg hata çıktısı uzun ve teknik olabilir; Laravel'e kısaltılmış hali gider. */
function publicError(error) {
    return String(error).split('\n')[0].slice(0, 500)
}
