import {createClient} from 'redis'
import {buildApp} from './app.js'
import {loadConfig} from './config.js'
import {EventPublisher} from './events.js'
import {RedisJobQueue} from './queue.js'
import {JobStatusStore} from './status.js'
import {Worker, workStreams} from './worker.js'

let config

try {
    config = loadConfig()
} catch (error) {
    console.error(error.message)
    process.exit(1)
}

const redis = createClient({url: config.redisUrl})
redis.on('error', error => app?.log.error({err: error.message}, 'Redis bağlantı hatası'))

const statuses = new JobStatusStore(redis, {keyPrefix: config.keyPrefix})
const queue = new RedisJobQueue(redis, {streams: workStreams(config), group: config.group})
const app = buildApp({statuses, redis, config, logger: {level: process.env.LOG_LEVEL || 'info'}})

const worker = new Worker({
    queue,
    statuses,
    config,
    logger: app.log,
    // Laravel'e giden ilerleme ve sonuçlar Redis'teki olay kuyruğundan geçer
    events: new EventPublisher(redis, {stream: config.eventsStream}),
    // Her eşzamanlı okuma (BLOCK) kendi bağlantısını kullanır
    createReader: async () => {
        const reader = redis.duplicate()
        reader.on('error', () => {})
        await reader.connect()
        return reader
    },
})

// İptaller tüm servis örneklerine yayınlanır; işi çalıştıran örnek FFmpeg'i durdurur
const subscriber = redis.duplicate()
subscriber.on('error', () => {})

const shutdown = async signal => {
    app.log.info({signal}, 'Kapanıyor; yarıda kalan işler Redis\'te bekleyip yeniden işlenecek')
    await app.close()
    await worker.stop()
    await Promise.allSettled([subscriber.quit(), redis.quit()])
    process.exit(0)
}

process.on('SIGINT', shutdown)
process.on('SIGTERM', shutdown)

try {
    await redis.connect()
    await subscriber.connect()
    await subscriber.subscribe(statuses.cancelChannel, jobId => worker.abort(jobId))
    await worker.start()
    await app.listen({host: config.host, port: config.port})

    app.log.info({
        redis: config.redisUrl.replace(/\/\/.*@/, '//***@'),
        streams: workStreams(config),
        events: config.eventsStream,
        consumer: config.consumerName,
        storage: config.storage.driver === 's3'
            ? {driver: 's3', endpoint: config.storage.endpoint, input: config.storage.inputBucket, output: config.storage.outputBucket}
            : {driver: 'fs', input: config.inputRoot, output: config.outputRoot},
        encoder: config.encoder,
    }, 'Dönüştürme servisi hazır')
} catch (error) {
    app.log.error({err: error.message}, 'Servis başlatılamadı')
    process.exit(1)
}
