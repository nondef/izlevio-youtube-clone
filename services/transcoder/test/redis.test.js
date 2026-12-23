import {test} from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import {buildApp} from '../src/app.js'
import {EventPublisher} from '../src/events.js'
import {STATUS} from '../src/status.js'
import {createStorage} from '../src/storage.js'
import {createHarness, fakeFfmpeg, skipWithoutRedis, waitFor} from './helpers.js'

const skip = skipWithoutRedis

async function withHarness(options, run) {
    const harness = await createHarness(options)
    fs.writeFileSync(path.join(harness.config.inputRoot, 'video.mp4'), 'sahte')
    try {
        await run(harness)
    } finally {
        await harness.cleanup()
    }
}

const finished = async (h, jobId) => [STATUS.COMPLETED, STATUS.FAILED].includes((await h.statuses.get(jobId))?.status)
// İlerleme olaylarının sayısı zamanlamaya bağlı; sıra kontrolünde dışarıda bırakılır
const milestones = events => events.filter(e => e.event !== 'job.progress').map(e => e.event)
const outputDir = h => path.join(h.config.outputRoot, 'media/video-1/hls')

/**
 * Nesnenin verilen yöntemlerini değiştirir. Sınıflar özel (#) alanlar kullandığı için diğer
 * yöntemler asıl nesneye bağlanır.
 */
const override = (target, methods) => new Proxy(target, {
    get: (object, name) => name in methods
        ? methods[name]
        : typeof object[name] === 'function' ? object[name].bind(object) : object[name],
})

test('iş hazırlanır, her parçanın her kalitesi ayrı işlenir, en düşük kalite önce izlenebilir olur', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    const worker = h.makeWorker()
    await worker.start()

    await waitFor(() => finished(h, jobId))
    await worker.stop()

    const job = await h.statuses.get(jobId)
    assert.equal(job.status, STATUS.COMPLETED)
    assert.equal(job.progress, 100)
    assert.equal(job.result.playlist, 'media/video-1/hls/master.m3u8')
    assert.equal(job.result.thumbnail, 'media/video-1/hls/thumbnail.jpg')
    assert.deepEqual(job.result.renditions.map(r => r.name), ['720p', '480p', '360p'])
    // Segmentlerin toplam boyutu: 3 kalite × 3 parça (20 sn / 6 sn, kalan son parçaya) × "ts" (2 bayt)
    // + 4 ses segmenti × "aac" (3 bayt)
    assert.equal(job.result.storage_bytes, 3 * 3 * 2 + 4 * 3)
    assert.equal(await h.pendingCount(), 0, 'bütün mesajlar onaylanmalı')

    // Tek yuvada: önce hazırlık, sonra öncelikli 360p, ardından küçükten büyüğe
    assert.deepEqual(milestones(h.events), ['job.started', 'job.rendition_ready', 'job.rendition_ready', 'job.completed'])
    const ready = h.events.filter(e => e.event === 'job.rendition_ready')
    assert.deepEqual(ready.map(e => e.rendition), ['360p', '480p'])
    assert.deepEqual(ready[0].result.renditions.map(r => r.name), ['360p'])
    assert.equal(ready[0].result.playlist, 'media/video-1/hls/master.m3u8')
    assert.equal(h.events.at(-1).job_id, jobId)
    assert.equal(h.events.at(-1).external_id, 'video-1')

    const master = fs.readFileSync(path.join(outputDir(h), 'master.m3u8'), 'utf8')
    assert.deepEqual(master.match(/^\d+p\/index\.m3u8$/gm), ['720p/index.m3u8', '480p/index.m3u8', '360p/index.m3u8'])
    assert.ok(fs.existsSync(path.join(outputDir(h), 'thumbnail.jpg')))

    // Ses bütün kalitelerin paylaştığı tek bir listede
    assert.match(master, /#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="audio".*URI="audio\/index\.m3u8"/)
    assert.equal((master.match(/AUDIO="audio"/g) ?? []).length, 3)
    assert.deepEqual(fs.readFileSync(path.join(outputDir(h), 'audio', 'index.m3u8'), 'utf8').match(/^segment_\d+\.ts$/gm).length, 4)

    // Her kalitenin listesi, 3 parçanın segmentlerinden sırayla birleştirilir
    for (const name of ['720p', '480p', '360p']) {
        const playlist = fs.readFileSync(path.join(outputDir(h), name, 'index.m3u8'), 'utf8')
        assert.deepEqual(playlist.match(/^segment_\d+\.ts$/gm), ['segment_00000.ts', 'segment_00001.ts', 'segment_00002.ts'], name)
        assert.match(playlist, /#EXT-X-ENDLIST\n$/)
        assert.deepEqual(fs.readdirSync(path.join(outputDir(h), name)).sort(), ['index.m3u8', 'segment_00000.ts', 'segment_00001.ts', 'segment_00002.ts'])
    }
}))

test('aynı videonun parçaları farklı servis örneklerine dağılır', {skip}, () => {
    const first = {running: 0, maxRunning: 0, runs: 0}
    const second = {running: 0, maxRunning: 0, runs: 0}

    return withHarness({}, async h => {
        const {jobId} = await h.enqueue()
        const workers = [
            h.makeWorker({runCommand: fakeFfmpeg({delayMs: 100, stats: first}), config: {...h.config, consumerName: 'ornek-1'}}),
            h.makeWorker({runCommand: fakeFfmpeg({delayMs: 100, stats: second}), config: {...h.config, consumerName: 'ornek-2'}}),
        ]
        await Promise.all(workers.map(worker => worker.start()))

        await waitFor(() => finished(h, jobId))
        await Promise.all(workers.map(worker => worker.stop()))

        assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
        // 3 kalite × 3 parça = 9 görüntü birimi (ve ses), iki örnek paylaşır
        assert.equal(first.runs + second.runs, 9)
        assert.ok(first.runs > 0 && second.runs > 0, `dağılım: ${first.runs} / ${second.runs}`)
    })
})

test('aynı videonun birimleri boştaki yuvalarda aynı anda işlenir', {skip}, () => {
    const stats = {running: 0, maxRunning: 0}

    return withHarness({runCommand: fakeFfmpeg({delayMs: 300, stats}), concurrency: 3}, async h => {
        const {jobId} = await h.enqueue()
        const worker = h.makeWorker()
        await worker.start()

        await waitFor(() => finished(h, jobId))
        await worker.stop()

        assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
        assert.equal(stats.maxRunning, 3, 'üç birim aynı anda üretilmeli')
    })
})

test('bir kalitenin parçası üretilemezse kalitenin kalanı atlanır, video kalan kalitelerle tamamlanır', {skip}, () => {
    const stats = {running: 0, maxRunning: 0, runs: 0}

    return withHarness({runCommand: fakeFfmpeg({fail: 720, stats})}, async h => {
        const {jobId} = await h.enqueue()
        const worker = h.makeWorker()
        await worker.start()

        await waitFor(() => finished(h, jobId))
        await worker.stop()

        const job = await h.statuses.get(jobId)
        assert.equal(job.status, STATUS.COMPLETED)
        assert.deepEqual(job.result.renditions.map(r => r.name), ['480p', '360p'])

        const master = fs.readFileSync(path.join(outputDir(h), 'master.m3u8'), 'utf8')
        assert.doesNotMatch(master, /720p/)
        assert.equal(await h.pendingCount(), 0)
        // 720p'nin ilk parçası başarısız olunca diğer iki parçası FFmpeg çalıştırılmadan atlanır
        assert.equal(stats.runs, 7)
    })
})

test('Laravel\'in sınırlarını aşan video dönüştürülmeden reddedilir; üst kalite sınırı uygulanır', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    // Sahte kaynak 20 sn, 1280x720
    const {jobId: tooLong} = await h.enqueue({max_duration: '15'})
    const {jobId: tooLarge} = await h.enqueue({max_source_height: '480'})
    const {jobId: capped} = await h.enqueue({max_duration: '900', max_rendition: '480'})
    const worker = h.makeWorker()
    await worker.start()

    await waitFor(async () => (await Promise.all([tooLong, tooLarge, capped].map(id => finished(h, id)))).every(Boolean))
    await worker.stop()

    const long = await h.statuses.get(tooLong)
    assert.equal(long.status, STATUS.FAILED)
    assert.equal(long.error, 'Video en fazla 0 dk 15 sn olabilir; bu video 0 dk 20 sn.')
    assert.equal((await h.statuses.get(tooLarge)).error, 'Video çözünürlüğü en fazla 480p olabilir; bu video 720p.')

    const job = await h.statuses.get(capped)
    assert.equal(job.status, STATUS.COMPLETED)
    assert.deepEqual(job.result.renditions.map(r => r.name), ['480p', '360p'])
    assert.equal(await h.pendingCount(), 0)
}))

test('hiçbir kalite üretilemezse iş başarısız olur ve yine onaylanır', {skip}, () => withHarness({runCommand: fakeFfmpeg({fail: true})}, async h => {
    const {jobId} = await h.enqueue()
    const worker = h.makeWorker()
    await worker.start()

    await waitFor(() => finished(h, jobId))
    await worker.stop()

    const job = await h.statuses.get(jobId)
    assert.equal(job.status, STATUS.FAILED)
    assert.match(job.error, /Invalid data/)
    assert.deepEqual(milestones(h.events), ['job.started', 'job.failed'])
    assert.equal(await h.pendingCount(), 0)
}))

test('ses üretilemezse iş kalan birimleri beklemeden başarısız olur', {skip}, () => {
    const stats = {running: 0, maxRunning: 0, runs: 0}

    return withHarness({runCommand: fakeFfmpeg({failAudio: true, stats})}, async h => {
        const {jobId} = await h.enqueue()
        const worker = h.makeWorker()
        await worker.start()

        await waitFor(() => finished(h, jobId))
        await waitFor(async () => await h.pendingCount() === 0 && await h.redis.xLen(h.config.tasksStream) > 0
            && (await h.redis.xInfoGroups(h.config.tasksStream))[0].lag === 0)
        await worker.stop()

        const job = await h.statuses.get(jobId)
        assert.equal(job.status, STATUS.FAILED)
        assert.match(job.error, /audio decode error/)
        assert.deepEqual(milestones(h.events), ['job.started', 'job.failed'])
        // Ses ilk işlenir; başarısız olunca görüntü birimleri FFmpeg çalıştırılmadan atlanır
        assert.equal(stats.runs, 0)
        assert.equal(h.events.filter(e => e.event === 'job.rendition_ready').length, 0)
    })
})

test('kapanışta yarıda kalan birim onaylanmaz; yeniden başlayan örnek kaldığı yerden alır', {skip}, () => withHarness({runCommand: fakeFfmpeg({delayMs: 2000})}, async h => {
    const {jobId} = await h.enqueue()
    const first = h.makeWorker()
    await first.start()

    // Hazırlık ve ses bitti, 360p'nin ilk parçası üretiliyor
    await waitFor(async () => await h.redis.hExists(h.statuses.key(jobId, 'progress'), '360p:0'))
    await first.stop()
    assert.equal(await h.pendingCount(), 1, 'birim Redis\'te beklemeli')

    // Aynı tüketici adıyla yeniden başlayan örnek önce kendi yarım işlerini alır
    const second = h.makeWorker({runCommand: fakeFfmpeg()})
    await second.start()
    await waitFor(() => finished(h, jobId))
    await second.stop()

    const job = await h.statuses.get(jobId)
    assert.equal(job.status, STATUS.COMPLETED)
    assert.equal(job.attempts, 1, 'hazırlık tekrarlanmamalı')
    assert.equal(await h.redis.hGet(h.statuses.key(jobId, 'attempts'), '360p:0'), '2')
    assert.equal(await h.pendingCount(), 0)
}))

test('çöken örneğin işi, başka bir örnek tarafından devralınır', {skip}, () => withHarness({runCommand: fakeFfmpeg(), claimIdleMs: 300}, async h => {
    const {jobId} = await h.enqueue()

    // "Çöken" örnek: mesajı okudu ama hiç onaylamadı
    await h.queue.ensureGroup()
    const reader = h.redis.duplicate()
    await reader.connect()
    try {
        assert.equal((await h.queue.readNew(reader, 'cokmus-ornek', 100)).length, 1)
    } finally {
        await reader.quit()
    }
    assert.equal(await h.pendingCount(), 1)

    await new Promise(resolve => setTimeout(resolve, 400))

    const worker = h.makeWorker()
    await worker.start()
    await waitFor(() => finished(h, jobId))
    await worker.stop()

    assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
    assert.equal(await h.pendingCount(), 0)
}))

test('ikinci kez gelen hazırlık mesajı iş birimlerini yeniden yazmaz', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    const worker = h.makeWorker()
    await worker.start()
    await waitFor(() => finished(h, jobId))

    // Aynı iş (ör. örnek onaylayamadan çöktüğü için) yeniden kuyruğa düştü
    await h.enqueue({job_id: jobId})
    await waitFor(async () => (await h.redis.xInfoGroups(h.config.stream))[0]['entries-read'] === 2)
    await waitFor(async () => await h.pendingCount() === 0)
    await worker.stop()

    assert.equal(await h.redis.xLen(`${h.config.tasksStream}:high`), 4, 'ses ve 360p\'nin 3 parçası')
    assert.equal(await h.redis.xLen(h.config.tasksStream), 6, '480p ve 720p\'nin 3\'er parçası')
    assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
    assert.equal(h.events.filter(e => e.event === 'job.completed').length, 1)
}))

test('deneme sınırı aşılınca iş kalıcı olarak başarısız sayılır', {skip}, () => withHarness({runCommand: fakeFfmpeg(), maxAttempts: 1}, async h => {
    const {jobId} = await h.enqueue()
    await h.statuses.start(jobId, 'video-1') // önceki (başarısız) deneme

    const worker = h.makeWorker()
    await worker.start()
    await waitFor(async () => (await h.statuses.get(jobId))?.status === STATUS.FAILED)
    await worker.stop()

    assert.match((await h.statuses.get(jobId)).error, /1 denemede/)
    assert.equal(await h.pendingCount(), 0)
}))

test('iptal edilmiş ve eksik alanlı mesajlar işlenmeden onaylanır', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    await h.statuses.cancel(jobId)
    await h.redis.xAdd(h.config.stream, '*', {job_id: 'eksik'})
    await h.redis.xAdd(h.config.tasksStream, '*', {job_id: 'x', external_id: 'v', input: 'a', output_dir: 'b', rendition: 'json değil', source: '{}'})

    const worker = h.makeWorker()
    await worker.start()
    await waitFor(async () => await h.pendingCount() === 0
        && (await h.redis.xInfoGroups(h.config.stream))[0]['entries-read'] === 2
        && (await h.redis.xInfoGroups(h.config.tasksStream))[0]['entries-read'] === 1)
    await worker.stop()

    assert.equal((await h.statuses.get(jobId)).status, STATUS.CANCELED)
    assert.equal(h.events.length, 0)
}))

test('çalışan iş iptal edilince FFmpeg durdurulur ve bir kez bildirilir', {skip}, () => withHarness({runCommand: fakeFfmpeg({delayMs: 5000}), concurrency: 3}, async h => {
    const {jobId} = await h.enqueue()
    const worker = h.makeWorker()
    await worker.start()
    // Üç yuvada da görüntü birimi çalışıyor (ses hemen bitti)
    await waitFor(async () => (await h.redis.hKeys(h.statuses.key(jobId, 'progress'))).filter(unit => unit !== 'audio').length === 3)

    await h.statuses.cancel(jobId)
    worker.abort(jobId) // sunucuda bu, pub/sub mesajıyla tetiklenir

    await waitFor(async () => await h.pendingCount() === 0)
    await worker.stop()
    assert.equal(h.events.filter(e => e.event === 'job.canceled').length, 1)
    assert.equal((await h.statuses.get(jobId)).status, STATUS.CANCELED)
}))

test('iptal, birim segmentlerini yüklerken gelirse oynatma listeleri yazılmaz ve olay gönderilmez', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    const real = createStorage(h.config)
    // Laravel'in DELETE /jobs/:id isteği, ilk birimin segmentleri yüklenirken ulaşır
    const storage = override(real, {
        publishSegments: async (...args) => {
            await h.statuses.cancel(jobId)
            return real.publishSegments(...args)
        },
    })

    const worker = h.makeWorker({storage})
    await worker.start()
    await waitFor(async () => (await h.statuses.get(jobId))?.status === STATUS.CANCELED && await h.pendingCount() === 0)
    await worker.stop()

    const written = fs.existsSync(outputDir(h)) ? fs.readdirSync(outputDir(h), {recursive: true}).map(String) : []
    assert.ok(!written.some(file => file.endsWith('.m3u8')), `oynatma listesi yazılmamalı: ${written}`)
    assert.deepEqual(milestones(h.events).filter(event => event !== 'job.started'), [])
}))

test('depolamaya geçici olarak ulaşılamazsa birim başarısız sayılmaz, yeniden denenip tamamlanır', {skip}, () => withHarness({runCommand: fakeFfmpeg(), claimIdleMs: 300}, async h => {
    const {jobId} = await h.enqueue()
    const real = createStorage(h.config)
    let failures = 0
    const storage = override(real, {
        prepare: async (job, signal, key) => {
            // Ses biriminin ilk denemesinde bağlantı kopuyor
            if (key === 'audio' && failures++ === 0) throw Object.assign(new Error('socket hang up'), {code: 'ECONNRESET'})
            return real.prepare(job, signal, key)
        },
    })

    const worker = h.makeWorker({storage})
    await worker.start()
    await waitFor(() => finished(h, jobId), 10_000)
    await worker.stop()

    assert.equal(failures, 2)
    assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
    assert.deepEqual((await h.statuses.units(jobId)).failed, [])
    assert.ok(!h.events.some(e => e.event === 'job.failed'))
    assert.equal(await h.pendingCount(), 0)
}))

test('kapanış, birim kaynağa bağlanırken gelirse birim başarısız sayılmaz; yeniden başlayan örnek bitirir', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    const real = createStorage(h.config)
    let waiting = false
    // S3 isteği gibi: kapanış sinyali gelince AbortError ile düşer (CanceledError değil)
    const hanging = override(real, {
        prepare: async (job, signal, key) => {
            if (key === 'prepare') return real.prepare(job, signal, key)
            waiting = true
            return new Promise((resolve, reject) => signal.addEventListener('abort', () => reject(Object.assign(new Error('Request aborted'), {name: 'AbortError'}))))
        },
    })

    const first = h.makeWorker({storage: hanging})
    await first.start()
    await waitFor(() => waiting)
    await first.stop()

    assert.ok(await h.pendingCount() > 0, 'birim Redis\'te beklemeli')
    assert.deepEqual((await h.statuses.units(jobId)).failed, [])
    assert.ok(!h.events.some(e => e.event === 'job.failed'))

    const second = h.makeWorker()
    await second.start()
    await waitFor(() => finished(h, jobId), 10_000)
    await second.stop()

    assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
}))

test('örnek işi sonuçlandırırken çökerse yeniden teslim edilen mesaj işi tamamlar', {skip}, () => withHarness({runCommand: fakeFfmpeg(), claimIdleMs: 300}, async h => {
    const {jobId} = await h.enqueue()
    let crashed = false
    // Sonuçlandırma hakkı alındı (finalized) ama sonuç yazılamadan "çöküş"
    const statuses = override(h.statuses, {
        complete: async (...args) => {
            if (!crashed) {
                crashed = true
                throw new Error('örnek çöktü')
            }
            return h.statuses.complete(...args)
        },
    })

    const worker = h.makeWorker({statuses})
    await worker.start()
    await waitFor(() => finished(h, jobId), 15_000)
    await worker.stop()

    assert.ok(crashed)
    assert.equal((await h.statuses.get(jobId)).status, STATUS.COMPLETED)
    // Sonuç yazılırken çıkan hata, üretilmiş birimi başarısız saymaz
    assert.deepEqual((await h.statuses.units(jobId)).failed, [])
    assert.equal(h.events.filter(e => e.event === 'job.completed').length, 1)
    assert.ok(fs.existsSync(path.join(outputDir(h), 'master.m3u8')))
    assert.equal(await h.pendingCount(), 0)
}))

test('HTTP API: kimlik doğrulama, durum sorgulama ve iptal', {skip}, () => withHarness({}, async h => {
    const app = buildApp({statuses: h.statuses, redis: h.redis, config: h.config, logger: false})
    const auth = {authorization: `Bearer ${h.config.apiToken}`}

    assert.equal((await app.inject({method: 'GET', url: '/health'})).statusCode, 200)
    assert.equal((await app.inject({method: 'GET', url: '/jobs/x'})).statusCode, 401)
    assert.equal((await app.inject({method: 'GET', url: '/jobs/x', headers: {authorization: 'Bearer yanlis'}})).statusCode, 401)

    // Henüz başlamamış iş: 404 = hâlâ kuyrukta
    assert.equal((await app.inject({method: 'GET', url: '/jobs/yeni', headers: auth})).statusCode, 404)

    await h.statuses.start('is-1', 'video-1')
    const running = (await app.inject({method: 'GET', url: '/jobs/is-1', headers: auth})).json()
    assert.equal(running.status, STATUS.PROCESSING)
    assert.equal(running.external_id, 'video-1')

    const canceled = await app.inject({method: 'DELETE', url: '/jobs/is-1', headers: auth})
    assert.equal(canceled.json().status, STATUS.CANCELED)
    assert.equal((await app.inject({method: 'DELETE', url: '/jobs/is-1', headers: auth})).statusCode, 409)
}))

test('işin olayları Laravel için Redis olay kuyruğuna sırayla yazılır', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const {jobId} = await h.enqueue()
    const worker = h.makeWorker({events: new EventPublisher(h.redis, {stream: h.config.eventsStream})})
    await worker.start()

    await waitFor(() => finished(h, jobId))
    await worker.stop()

    const entries = (await h.redis.xRange(h.config.eventsStream, '-', '+')).map(entry => entry.message)
    assert.deepEqual(milestones(entries), ['job.started', 'job.rendition_ready', 'job.rendition_ready', 'job.completed'])

    const completed = entries.at(-1)
    assert.equal(completed.job_id, jobId)
    assert.equal(completed.external_id, 'video-1')
    assert.equal(JSON.parse(completed.payload).result.playlist, 'media/video-1/hls/master.m3u8')
}))

test('aynı birim iki örnekte başarılı ve başarısız biterse başarı kazanır, birim iki kez sayılmaz', {skip}, () => withHarness({runCommand: fakeFfmpeg()}, async h => {
    const jobId = 'overlap-job'
    const segments = [{uri: 'segment_00000.ts', duration: 4}]

    // Önce başarısız, sonra başarılı biten birim "failed"dan çıkar
    await h.statuses.finishUnit(jobId, 'u1', null)
    let units = await h.statuses.finishUnit(jobId, 'u1', segments)
    assert.deepEqual(units.done, ['u1'])
    assert.deepEqual(units.failed, [])

    // Bitmiş birim sonradan "failed"a yazılmaz
    units = await h.statuses.finishUnit(jobId, 'u1', null)
    assert.equal(units.added, false)
    assert.deepEqual(units.done, ['u1'])
    assert.deepEqual(units.failed, [])
}))
