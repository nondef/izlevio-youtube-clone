import {timingSafeEqual} from 'node:crypto'
import Fastify from 'fastify'

/**
 * HTTP API. İşler Redis kuyruğundan geldiği için burada iş oluşturma yok; yalnızca
 * sağlık kontrolü, durum sorgulama ve iptal. Sağlık kontrolü dışındaki uçlar
 * "Authorization: Bearer <API_TOKEN>" ister.
 */
export function buildApp({statuses, redis, config, logger = true}) {
    const app = Fastify({logger, bodyLimit: 16 * 1024})

    app.addHook('onRequest', async (request, reply) => {
        if (request.routeOptions.url === '/health') return

        if (!tokenMatches(request.headers.authorization, config.apiToken)) {
            return reply.code(401).send({message: 'Geçersiz ya da eksik API anahtarı'})
        }
    })

    app.get('/health', async (request, reply) => {
        try {
            await redis.ping()
        } catch {
            return reply.code(503).send({status: 'redis-unavailable'})
        }

        return {status: 'ok', encoder: config.encoder, concurrency: config.concurrency, consumer: config.consumerName}
    })

    // Henüz hiçbir örnek tarafından alınmamış işin kaydı yoktur; 404 "hâlâ kuyrukta" anlamına gelir
    app.get('/jobs/:id', async (request, reply) => {
        const job = await statuses.get(request.params.id)

        return job ? present(job) : reply.code(404).send({message: 'İş henüz başlamadı ya da bulunamadı'})
    })

    app.delete('/jobs/:id', async (request, reply) => {
        const canceled = await statuses.cancel(request.params.id)

        if (!canceled) {
            return reply.code(409).send({message: 'İş zaten bitmiş', ...present(await statuses.get(request.params.id))})
        }

        return present(await statuses.get(request.params.id))
    })

    return app
}

function present(job) {
    return {
        id: job.id,
        external_id: job.externalId,
        status: job.status,
        progress: job.progress,
        attempts: job.attempts,
        error: job.error,
        result: job.result,
        updated_at: job.updatedAt,
    }
}

/** Zamanlama saldırılarına karşı sabit sürede karşılaştırma */
function tokenMatches(header, expected) {
    const given = Buffer.from(String(header ?? '').replace(/^Bearer\s+/i, ''))
    const wanted = Buffer.from(expected)

    return given.length === wanted.length && timingSafeEqual(given, wanted)
}
