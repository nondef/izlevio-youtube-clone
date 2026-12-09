/**
 * İşin olaylarını (başladı, ilerleme, bitti, başarısız, iptal) Redis'teki olay
 * kuyruğuna yazar; Laravel bu kuyruğu `php artisan transcoder:listen` ile okur.
 *
 *   XADD transcode:events MAXLEN ~ 100000 * event job.completed job_id … external_id … payload {…}
 *
 * Laravel o an kapalı olsa bile olay kaybolmaz: kuyrukta bekler ve Laravel açılınca
 * işlenir. Servisin Laravel'e ağ üzerinden ulaşması gerekmez; ikisi de Redis'e bağlanır.
 */
export class EventPublisher {
    constructor(client, {stream, maxLength = 100_000, baseDelayMs = 500}) {
        this.client = client
        this.stream = stream
        this.maxLength = maxLength
        this.baseDelayMs = baseDelayMs
    }

    /**
     * @param retries  Redis o an yazılamazsa kaç kez daha denensin (bitti / başarısız olayları için)
     * @returns yazıldıysa true
     */
    async publish(event, payload, {retries = 0, logger} = {}) {
        const fields = {
            event,
            job_id: String(payload.job_id),
            external_id: String(payload.external_id),
            payload: JSON.stringify({...payload, sent_at: new Date().toISOString()}),
        }

        for (let attempt = 0; attempt <= retries; attempt++) {
            try {
                await this.client.xAdd(this.stream, '*', fields, {
                    // Okunmuş eski olaylar budanır; kuyruk sınırsız büyümez
                    TRIM: {strategy: 'MAXLEN', strategyModifier: '~', threshold: this.maxLength},
                })

                return true
            } catch (error) {
                logger?.warn({event, attempt, err: error.message}, 'Olay Redis\'e yazılamadı')
            }

            if (attempt < retries) {
                await new Promise(resolve => setTimeout(resolve, this.baseDelayMs * 2 ** attempt))
            }
        }

        return false
    }
}
