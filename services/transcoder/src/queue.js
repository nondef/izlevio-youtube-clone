/**
 * Redis Streams üzerinde iş kuyruğu.
 *
 * Birden fazla stream'i öncelik sırasıyla okur:
 *  - Laravel'in yazdığı hazırlık işleri: `XADD transcode:jobs * job_id ... input ... output_dir ...`
 *  - Hazırlığın her kalite için yazdığı kalite işleri: `transcode:tasks:high` (en düşük kalite)
 *    ve `transcode:tasks` (diğerleri).
 *
 * Servis örnekleri aynı tüketici grubundan okur; Redis her mesajı gruptaki tek bir örneğe verir.
 * Örnek işi bitirince XACK ile onaylar. Onaylanmamış (örneğin örnek çöktüğü için yarıda kalmış)
 * mesajlar bir süre sonra XAUTOCLAIM ile başka bir örnek tarafından devralınır.
 *
 * Mesajlar {stream, id, fields} biçimindedir; hangi stream'den geldiği işin türünü belirler.
 */
export class RedisJobQueue {
    /**
     * @param streams  okunacak stream'ler, öncelik sırasıyla
     */
    constructor(client, {streams, group}) {
        this.client = client
        this.streams = streams
        this.group = group
    }

    /** Tüketici gruplarını (ve gerekirse stream'leri) oluşturur; zaten varsa bir şey yapmaz. */
    async ensureGroup() {
        for (const stream of this.streams) {
            try {
                // '0': grup oluşturulmadan önce eklenmiş mesajlar da işlensin
                await this.client.xGroupCreate(stream, this.group, '0', {MKSTREAM: true})
            } catch (error) {
                if (!String(error.message).includes('BUSYGROUP')) throw error
            }
        }
    }

    /**
     * Yeni mesaj alır. Önce stream'lere öncelik sırasıyla engellemeden bakılır; hepsi boşsa
     * herhangi birine mesaj gelene kadar (en fazla blockMs) beklenir. BLOCK bağlantıyı meşgul
     * ettiği için her eşzamanlı okuma kendi bağlantısını (reader) kullanmalı.
     *
     * Bekleme aynı anda birden fazla stream'e mesaj gelince bitebilir; bu yüzden dizi döner.
     * Dizideki tüm mesajlar bu tüketiciye verilmiştir ve işlenmeleri gerekir.
     */
    async readNew(reader, consumer, blockMs) {
        for (const stream of this.streams) {
            const reply = await reader.xReadGroup(this.group, consumer, {key: stream, id: '>'}, {COUNT: 1})
            const message = toMessage(stream, reply?.[0]?.messages?.[0])

            if (message) return [message]
        }

        const reply = await reader.xReadGroup(
            this.group,
            consumer,
            this.streams.map(key => ({key, id: '>'})),
            {COUNT: 1, BLOCK: blockMs},
        )

        return toMessages(reply)
    }

    /** Bu tüketiciye daha önce verilmiş ama onaylanmamış mesajlar (yeniden başlatma sonrası). */
    async readOwnPending(consumer, count = 100) {
        const messages = []

        for (const stream of this.streams) {
            const reply = await this.client.xReadGroup(this.group, consumer, {key: stream, id: '0'}, {COUNT: count})
            messages.push(...toMessages(reply))
        }

        return messages
    }

    /**
     * minIdleMs boyunca dokunulmamış (sahibi muhtemelen çökmüş) bir mesajı devralır.
     *
     * XAUTOCLAIM bir çağrıda bekleyen listenin (PEL) en fazla COUNT × 10 kaydına bakar ve kaldığı yeri
     * döner. İmleç izlenmezse yalnızca ilk 10 kayıt taranır: 10'dan fazla iş sürerken (çalışanlar sinyal
     * verdiği için boşta sayılmaz) sonraki sıralardaki çökmüş bir işin mesajı hiç devralınmazdı.
     */
    async claimStale(consumer, minIdleMs) {
        for (const stream of this.streams) {
            let cursor = '0-0'

            do {
                const reply = await this.client.xAutoClaim(stream, this.group, consumer, minIdleMs, cursor, {COUNT: 1})
                const message = toMessage(stream, reply.messages.find(Boolean))

                if (message) return message

                cursor = reply.nextId
            } while (cursor && cursor !== '0-0')
        }

        return null
    }

    /**
     * Uzun süren işlerde "hâlâ üzerinde çalışıyorum" sinyali: mesajın boşta kalma süresini
     * sıfırlar, böylece başka bir örnek onu çökmüş sanıp devralmaz.
     */
    async touch(consumer, message) {
        await this.client.xClaimJustId(message.stream, this.group, consumer, 0, message.id)
    }

    async ack(message) {
        await this.client.xAck(message.stream, this.group, message.id)
    }
}

function toMessages(reply) {
    return (reply ?? []).flatMap(({name, messages}) => messages.map(entry => toMessage(name, entry))).filter(Boolean)
}

function toMessage(stream, entry) {
    if (!entry) return null

    return {stream, id: entry.id, fields: {...entry.message}}
}
