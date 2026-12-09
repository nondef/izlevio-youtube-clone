import {randomUUID} from 'node:crypto'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import {createClient} from 'redis'
import {CanceledError} from '../src/ffmpeg.js'
import {RedisJobQueue} from '../src/queue.js'
import {JobStatusStore} from '../src/status.js'
import {Worker, workStreams} from '../src/worker.js'

/**
 * Redis gerektiren testler TEST_REDIS_URL tanımlıysa çalışır, değilse atlanır.
 * Ör: docker run -d --rm -p 6390:6379 redis:7-alpine  →  TEST_REDIS_URL=redis://127.0.0.1:6390
 */
export const redisUrl = process.env.TEST_REDIS_URL
export const skipWithoutRedis = !redisUrl && 'TEST_REDIS_URL tanımlı değil'

export const silentLogger = {info() {}, warn() {}, error() {}, child() { return silentLogger }}

/** Her test kendi stream'ini ve anahtar önekini kullanır; testler birbirini etkilemez. */
export async function createHarness({runCommand, concurrency = 1, maxAttempts = 3, claimIdleMs = 60_000} = {}) {
    const id = randomUUID().slice(0, 8)
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'transcoder-test-'))

    const config = {
        apiToken: 't'.repeat(40),
        eventsStream: `test:${id}:events`,
        stream: `test:${id}:jobs`,
        tasksStream: `test:${id}:tasks`,
        group: 'transcoders',
        consumerName: `test-${id}`,
        keyPrefix: `test:${id}`,
        maxAttempts,
        claimIdleMs,
        inputRoot: path.join(root, 'input'),
        outputRoot: path.join(root, 'output'),
        concurrency,
        ffmpegPath: 'ffmpeg',
        ffprobePath: 'ffprobe',
        encoder: 'cpu',
        segmentSeconds: 6,
        // Sahte kaynak 20 sn: her kalite 3 parça (0-6, 6-12, 12-20)
        chunkSeconds: 6,
        jobTimeoutSeconds: 60,
    }
    fs.mkdirSync(config.inputRoot, {recursive: true})
    fs.mkdirSync(config.outputRoot, {recursive: true})

    const redis = createClient({url: redisUrl})
    await redis.connect()

    const queue = new RedisJobQueue(redis, {streams: workStreams(config), group: config.group})
    const statuses = new JobStatusStore(redis, {keyPrefix: config.keyPrefix})
    const events = []
    const readers = []

    const makeWorker = (overrides = {}) => new Worker({
        queue,
        statuses,
        config: {...config, ...overrides.config},
        logger: silentLogger,
        runCommand,
        blockMs: 100,
        events: {publish: async (event, payload) => (events.push({event, ...payload}), true)},
        createReader: async () => {
            const reader = redis.duplicate()
            await reader.connect()
            readers.push(reader)
            return reader
        },
        ...overrides,
    })

    /** Laravel'in yaptığı gibi kuyruğa iş ekler */
    const enqueue = (fields = {}) => {
        const jobId = fields.job_id ?? randomUUID()
        return redis.xAdd(config.stream, '*', {
            job_id: jobId,
            external_id: 'video-1',
            input: 'video.mp4',
            output_dir: 'media/video-1/hls',
            ...fields,
        }).then(messageId => ({jobId, messageId}))
    }

    /** Bütün stream'lerde onaylanmamış mesaj sayısı */
    const pendingCount = async () => {
        let total = 0
        for (const stream of workStreams(config)) {
            if (await redis.exists(stream)) total += (await redis.xPending(stream, config.group)).pending
        }
        return total
    }

    const cleanup = async () => {
        const keys = await redis.keys(`test:${id}:*`)
        if (keys.length) await redis.del(keys)
        await Promise.allSettled(readers.map(reader => reader.quit()))
        await redis.quit()
        fs.rmSync(root, {recursive: true, force: true})
    }

    return {config, redis, queue, statuses, events, makeWorker, enqueue, pendingCount, cleanup}
}

/**
 * FFmpeg olmadan dönüştürme: ffprobe sahte bilgi döner (20 sn, 1280x720, sesli), FFmpeg her parça
 * için tek bir segment ve onun oynatma listesini yazar.
 *
 * @param fail        bütün kaliteler hata versin (true) ya da yalnızca bu yükseklikteki (ör. 720)
 * @param failAudio   ses üretilemesin
 * @param delayMs     her birim bu kadar sürsün (iptal / kapanış testleri için)
 * @param stats       aynı anda en fazla kaç birimin üretildiğini ve toplam kaç birim üretildiğini kaydeder: {running, maxRunning, runs}
 */
export function fakeFfmpeg({fail = false, failAudio = false, delayMs = 0, stats = {running: 0, maxRunning: 0, runs: 0}} = {}) {
    return async (command, args, {onProgress, signal} = {}) => {
        if (command === 'ffprobe') {
            return {stdout: JSON.stringify({
                format: {duration: '20.0'},
                streams: [{codec_type: 'video', width: 1280, height: 720}, {codec_type: 'audio'}],
            })}
        }

        if (!args.includes('-hls_segment_filename')) {
            fs.writeFileSync(args.at(-1), 'jpg') // küçük resim
            return {stdout: ''}
        }

        // Ses (tek birim): baştan sona 4 segment
        if (args.includes('-vn')) {
            if (failAudio) throw new Error('ffmpeg 1 koduyla çıktı: audio decode error')
            const outputDir = path.dirname(args.at(-1))
            const names = [0, 1, 2, 3].map(n => `segment_0000${n}.ts`)
            names.forEach(name => fs.writeFileSync(path.join(outputDir, name), 'aac'))
            fs.writeFileSync(args.at(-1), `#EXTM3U\n${names.map(name => `#EXTINF:5.000000,\n${name}`).join('\n')}\n#EXT-X-ENDLIST\n`)
            return {stdout: ''}
        }

        // "scale=-2:720" ya da dikeyde "scale=720:-2"
        const height = Math.max(...args[args.indexOf('-vf') + 1].match(/-?\d+/g).map(Number))
        stats.running++
        stats.runs = (stats.runs ?? 0) + 1
        stats.maxRunning = Math.max(stats.maxRunning, stats.running)

        try {
            if (delayMs) {
                await new Promise((resolve, reject) => {
                    const timer = setTimeout(resolve, delayMs)
                    signal?.addEventListener('abort', () => {
                        clearTimeout(timer)
                        reject(new CanceledError())
                    })
                })
            }
            if (fail === true || fail === height) throw new Error('ffmpeg 1 koduyla çıktı: Invalid data found')

            onProgress?.(10)
            const outputDir = path.dirname(args.at(-1))
            const segment = `segment_${args[args.indexOf('-start_number') + 1].padStart(5, '0')}.ts`
            fs.writeFileSync(path.join(outputDir, segment), 'ts')
            fs.writeFileSync(args.at(-1), `#EXTM3U\n#EXTINF:6.000000,\n${segment}\n#EXT-X-ENDLIST\n`)
        } finally {
            stats.running--
        }

        return {stdout: ''}
    }
}

export const waitFor = async (check, ms = 5000) => {
    const until = Date.now() + ms
    while (Date.now() < until) {
        if (await check()) return
        await new Promise(resolve => setTimeout(resolve, 20))
    }
    throw new Error('Zaman aşımı')
}
