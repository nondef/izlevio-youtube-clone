import {randomUUID} from 'node:crypto'
import {chunkLength, unitId, WHOLE_VIDEO} from './chunks.js'

export const STATUS = Object.freeze({
    QUEUED: 'queued',
    PROCESSING: 'processing',
    COMPLETED: 'completed',
    FAILED: 'failed',
    CANCELED: 'canceled',
})

export const FINAL_STATUSES = [STATUS.COMPLETED, STATUS.FAILED, STATUS.CANCELED]

/** Bitmiş işlerin durum kaydı bu kadar süre saklanır */
const FINISHED_TTL_SECONDS = 7 * 24 * 60 * 60

/** Kalite işleri stream'lerinde en fazla yaklaşık bu kadar kayıt tutulur */
const TASKS_MAX_LENGTH = 100_000

/**
 * Planı ve kalite işlerini tek adımda yazar. İş daha önce planlandıysa (hazırlık mesajı ikinci kez
 * işlendi) hiçbir şey yazmaz; böylece kalite işleri iki kez kuyruğa girmez.
 * KEYS: iş kaydı, kalite işleri stream'leri. ARGV[1]: plan alanları, ARGV[2]: işler (JSON)
 */
const PLAN_SCRIPT = `
if redis.call('HSETNX', KEYS[1], 'planned', '1') == 0 then return 0 end
redis.call('HSET', KEYS[1], unpack(cjson.decode(ARGV[1])))
for _, task in ipairs(cjson.decode(ARGV[2])) do
    redis.call('XADD', KEYS[task.key], 'MAXLEN', '~', ARGV[3], '*', unpack(task.fields))
end
return 1
`

/**
 * Birimin sonucunu tek adımda yazar. Aynı birim iki örnekte birden işlenebilir (sinyal veremeyecek kadar
 * duraklayan örneğin mesajı devralındıysa); biri başarılı biri başarısız biterse birim iki kümede birden
 * olur, birimler iki kez sayılır ve iş erken sonuçlanırdı. Başarı kazanır: biten birim "failed"dan çıkar,
 * bitmiş birim "failed"a yazılmaz.
 * KEYS: done, failed, segments. ARGV: birim, '1' başarılı / '0' başarısız, segmentler (JSON)
 */
const FINISH_UNIT_SCRIPT = `
local added
if ARGV[2] == '1' then
    redis.call('HSET', KEYS[3], ARGV[1], ARGV[3])
    redis.call('SREM', KEYS[2], ARGV[1])
    added = redis.call('SADD', KEYS[1], ARGV[1])
elseif redis.call('SISMEMBER', KEYS[1], ARGV[1]) == 1 then
    added = 0
else
    added = redis.call('SADD', KEYS[2], ARGV[1])
end
return {added, redis.call('SMEMBERS', KEYS[1]), redis.call('SMEMBERS', KEYS[2])}
`

/** Kilidi yalnızca hâlâ sahibiyse bırakır (süresi dolup başkasına geçmiş kilidi silmez) */
const UNLOCK_SCRIPT = `
if redis.call('GET', KEYS[1]) == ARGV[1] then return redis.call('DEL', KEYS[1]) end
return 0
`

/**
 * Her işin durumu Redis'te tutulur; hangi servis örneği işlerse işlesin GET /jobs/:id aynı cevabı
 * verir. İptaller pub/sub ile tüm örneklere duyurulur.
 *
 * Bir iş, iş birimlerinden oluşur: her zaman parçasının her kalitesi ("720p:3", bkz. chunks.js).
 *
 *   <prefix>:job:<id>           durum, ilerleme, sonuç, plan (kaliteler, parçalar, kaynak bilgisi)
 *   <prefix>:job:<id>:done      biten iş birimleri (küme)
 *   <prefix>:job:<id>:failed    kalıcı olarak başarısız olan iş birimleri (küme)
 *   <prefix>:job:<id>:segments  biten birimlerin segmentleri, kalitenin oynatma listesi için (hash, JSON)
 *   <prefix>:job:<id>:progress  birim başına ilerleme, 0-1 (hash)
 *   <prefix>:job:<id>:attempts  birim başına deneme sayısı (hash)
 *   <prefix>:job:<id>:lock      ana oynatma listesini yazma kilidi
 */
export class JobStatusStore {
    constructor(client, {keyPrefix}) {
        this.client = client
        this.keyPrefix = keyPrefix
        this.cancelChannel = `${keyPrefix}:cancel`
    }

    key(jobId, part = null) {
        return `${this.keyPrefix}:job:${jobId}${part ? `:${part}` : ''}`
    }

    async get(jobId) {
        const data = await this.client.hGetAll(this.key(jobId))

        if (!data || !data.status) return null

        return {
            id: jobId,
            externalId: data.external_id,
            status: data.status,
            progress: Number(data.progress ?? 0),
            attempts: Number(data.attempts ?? 0),
            error: data.error || null,
            result: data.result ? JSON.parse(data.result) : null,
            updatedAt: data.updated_at,
        }
    }

    /** Hazırlık başlarken çağrılır; deneme sayısını artırıp döner. */
    async start(jobId, externalId) {
        const key = this.key(jobId)
        const [attempts] = await this.client.multi()
            .hIncrBy(key, 'attempts', 1)
            .hSet(key, {status: STATUS.PROCESSING, progress: 0, external_id: externalId, error: '', updated_at: now()})
            .hSetNX(key, 'started_at', String(Date.now()))
            .exec()

        return Number(attempts)
    }

    async progress(jobId, progress) {
        await this.client.hSet(this.key(jobId), {progress, updated_at: now()})
    }

    async isPlanned(jobId) {
        return (await this.client.hGet(this.key(jobId), 'planned')) === '1'
    }

    /**
     * Hazırlığın sonucunu (kaliteler, parçalar, kaynak bilgisi) kaydeder ve iş birimlerini kuyruğa yazar.
     * @param tasks  [{stream, fields: {...}}]
     * @returns iş daha önce planlanmışsa false
     */
    async plan(jobId, {renditions, chunks, source}, tasks) {
        const streams = [...new Set(tasks.map(task => task.stream))]
        const fields = {
            renditions: JSON.stringify(renditions),
            chunks: JSON.stringify(chunks),
            source: JSON.stringify(source),
            updated_at: now(),
        }

        const planned = await this.client.eval(PLAN_SCRIPT, {
            keys: [this.key(jobId), ...streams],
            arguments: [
                JSON.stringify(Object.entries(fields).flat()),
                JSON.stringify(tasks.map(task => ({
                    // Lua dizileri 1'den başlar; 1. anahtar iş kaydı
                    key: streams.indexOf(task.stream) + 2,
                    fields: Object.entries(task.fields).flat().map(String),
                }))),
                String(TASKS_MAX_LENGTH),
            ],
        })

        return planned === 1
    }

    /** @returns {{renditions: object[], chunks: object[], source: object, startedAt: number}|null} */
    async getPlan(jobId) {
        const [renditions, chunks, source, startedAt] = await this.client.hmGet(this.key(jobId), ['renditions', 'chunks', 'source', 'started_at'])

        if (!renditions) return null

        return {
            renditions: JSON.parse(renditions),
            chunks: chunks ? JSON.parse(chunks) : [WHOLE_VIDEO],
            source: JSON.parse(source),
            startedAt: Number(startedAt) || Date.now(),
        }
    }

    /** İş birimi başlarken çağrılır; o birimin deneme sayısını artırıp döner. */
    async startUnit(jobId, unit) {
        const [attempts] = await this.client.multi()
            .hIncrBy(this.key(jobId, 'attempts'), unit, 1)
            .hSet(this.key(jobId, 'progress'), unit, 0)
            .exec()

        return Number(attempts)
    }

    async unitProgress(jobId, unit, fraction) {
        await this.client.hSet(this.key(jobId, 'progress'), unit, String(fraction))
    }

    /**
     * Bütün birimlerin ilerlemesinden genel yüzde (0-99). Birimler piksel sayısı × parça uzunluğuyla
     * ağırlıklandırılır: 1080p'yi üretmek 360p'den kat kat uzun sürer.
     */
    async overallProgress(jobId) {
        const [plan, progress, done] = await Promise.all([
            this.getPlan(jobId),
            this.client.hGetAll(this.key(jobId, 'progress')),
            this.client.sMembers(this.key(jobId, 'done')),
        ])

        if (!plan) return 0

        const doneSet = new Set(done)
        let total = 0
        let completed = 0

        for (const rendition of plan.renditions) {
            for (const chunk of plan.chunks) {
                const unit = unitId(rendition, chunk)
                const weight = rendition.height ** 2 * Math.max(1, chunkLength(chunk, plan.source.duration))
                const fraction = doneSet.has(unit) ? 1 : Math.min(1, Number(progress?.[unit] ?? 0))
                total += weight
                completed += weight * fraction
            }
        }

        return Math.min(99, Math.floor((completed / total) * 100))
    }

    /**
     * Bir iş birimi bitti (segments verildiyse) ya da kalıcı olarak başarısız oldu (segments null).
     * Segmentler ve küme tek adımda yazılır: birimi biten olarak gören, segmentlerini de görür.
     *
     * @returns {{added: boolean, done: string[], failed: string[]}}  added: bu çağrıyla mı eklendi
     *          (aynı birim iki kez bildirilirse ikincisi false olur)
     */
    async finishUnit(jobId, unit, segments) {
        const ok = Array.isArray(segments)

        const [added, done, failed] = await this.client.eval(FINISH_UNIT_SCRIPT, {
            keys: [this.key(jobId, 'done'), this.key(jobId, 'failed'), this.key(jobId, 'segments')],
            arguments: [unit, ok ? '1' : '0', ok ? JSON.stringify(segments) : ''],
        })

        return {added: Number(added) === 1, done, failed}
    }

    async units(jobId) {
        const [done, failed] = await Promise.all([
            this.client.sMembers(this.key(jobId, 'done')),
            this.client.sMembers(this.key(jobId, 'failed')),
        ])

        return {done, failed}
    }

    /** Birimlerin segmentleri, verilen sırayla uç uca: [{duration, uri}] */
    async segments(jobId, units) {
        const values = await this.client.hmGet(this.key(jobId, 'segments'), units)

        return values.flatMap(value => (value ? JSON.parse(value) : []))
    }

    /**
     * İş sonuçlandı mı? Sonuçlandırma hakkı alınmış ama sonuç yazılmamışsa (hakkı alan örnek çöktü)
     * sonuçlanmamış sayılır; kalan birimler işi sonuçlandırabilsin (bkz. claimFinish).
     */
    async isFinalized(jobId) {
        const [finalized, status] = await this.client.hmGet(this.key(jobId), ['finalized', 'status'])

        return finalized === '1' && FINAL_STATUSES.includes(status)
    }

    /** İş sürerken ulaşılan ara sonuç (ör. ilk kaliteler hazır); GET /jobs/:id bunu da döner. */
    async partial(jobId, result) {
        await this.client.hSet(this.key(jobId), {result: JSON.stringify(result), updated_at: now()})
    }

    /**
     * İşi sonuçlandırma hakkını alır. Aynı işin birden fazla birimi aynı anda bitebilir;
     * "bitti / başarısız / iptal" yalnızca bir kez bildirilsin diye ilk çağıran true alır.
     */
    async claimFinish(jobId) {
        if (Number(await this.client.hSetNX(this.key(jobId), 'finalized', '1')) === 1) return true

        // Hakkı alan örnek sonucu (tamamlandı / başarısız) yazamadan çöktüyse iş sonsuza dek
        // "işleniyor" kalırdı: sonuç yazılmamışsa yeniden teslim edilen mesaj işi sonuçlandırır.
        // Nadiren iki örnek birlikte sonuçlandırabilir; ikinci olayı Laravel yok sayar.
        return !FINAL_STATUSES.includes(await this.client.hGet(this.key(jobId), 'status'))
    }

    /**
     * fn'i işin kilidi altında çalıştırır (aynı anda tamamlanan kaliteler ana oynatma listesini sırayla
     * yazsın). Kilit, sahibi çökerse ttlMs sonra kendiliğinden düşer.
     */
    async withLock(jobId, fn, {ttlMs = 30_000, waitMs = 30_000} = {}) {
        const key = this.key(jobId, 'lock')
        const token = randomUUID()
        const until = Date.now() + waitMs

        while (await this.client.set(key, token, {condition: 'NX', expiration: {type: 'PX', value: ttlMs}}) !== 'OK') {
            if (Date.now() > until) throw new Error('Oynatma listesi kilidi alınamadı')
            await new Promise(resolve => setTimeout(resolve, 50))
        }

        try {
            return await fn()
        } finally {
            await this.client.eval(UNLOCK_SCRIPT, {keys: [key], arguments: [token]})
        }
    }

    async complete(jobId, result) {
        await this.#finish(jobId, {status: STATUS.COMPLETED, progress: 100, result: JSON.stringify(result)})
    }

    async fail(jobId, error, externalId) {
        await this.#finish(jobId, {status: STATUS.FAILED, error: String(error).slice(0, 2000), ...(externalId ? {external_id: externalId} : {})})
    }

    /**
     * İşi iptal eder. Henüz başlamamışsa çalışan örnek onu alınca atlar; çalışıyorsa
     * yayınlanan mesajla durdurulur. Bitmiş iş iptal edilemez.
     */
    async cancel(jobId) {
        const current = await this.get(jobId)

        if (current && FINAL_STATUSES.includes(current.status)) {
            return false
        }

        await this.#finish(jobId, {status: STATUS.CANCELED})
        await this.client.publish(this.cancelChannel, jobId)

        return true
    }

    async isCanceled(jobId) {
        return (await this.client.hGet(this.key(jobId), 'status')) === STATUS.CANCELED
    }

    async #finish(jobId, fields) {
        const multi = this.client.multi().hSet(this.key(jobId), {...fields, updated_at: now()})

        for (const key of [this.key(jobId), ...['done', 'failed', 'segments', 'progress', 'attempts'].map(part => this.key(jobId, part))]) {
            multi.expire(key, FINISHED_TTL_SECONDS)
        }

        await multi.exec()
    }
}

const now = () => new Date().toISOString()
