/**
 * Videonun zaman parçalarına bölünmesi. Her parçanın her kalitesi ayrı bir iştir (iş birimi);
 * böylece uzun bir video da onlarca yuvaya / makineye dağılabilir.
 *
 * Parça sınırları segment süresinin katıdır (ör. 60 sn = 10 × 6 sn): her parça tam segmentlerle
 * başlayıp biter, parçaların segmentleri yeniden kodlanmadan aynı oynatma listesinde uç uca eklenir.
 */

/** Parçalara bölünmemiş eski planlar ve iş birimleri için: tek parça, videonun tamamı */
export const WHOLE_VIDEO = Object.freeze({index: 0, start: 0, duration: null, startNumber: 0, total: 1})

/**
 * @returns {{index: number, start: number, duration: number|null, startNumber: number, total: number}[]}
 *          duration null: videonun sonuna kadar. startNumber: parçanın ilk segmentinin numarası
 *          (segment adları bütün parçalarda benzersiz ve sıralı olsun diye). total: parça sayısı
 */
export function planChunks(duration, {chunkSeconds, segmentSeconds}) {
    // Son parça kalan kısmı da alır (en fazla iki parça boyu); sonda neredeyse boş bir parça kalmaz
    const count = Math.max(1, Math.floor(duration / chunkSeconds))
    const segmentsPerChunk = chunkSeconds / segmentSeconds

    return Array.from({length: count}, (_, index) => ({
        index,
        start: index * chunkSeconds,
        duration: index === count - 1 ? null : chunkSeconds,
        startNumber: index * segmentsPerChunk,
        total: count,
    }))
}

/** Parçanın gerçek uzunluğu (saniye) */
export function chunkLength(chunk, totalDuration) {
    return chunk.duration ?? Math.max(0, totalDuration - chunk.start)
}

/** İş biriminin kimliği: "720p:3" (720p kalitesinin 3. parçası) */
export function unitId(rendition, chunk) {
    return `${rendition.name}:${chunk.index}`
}

/** Sesin iş birimi: ses parçalara bölünmez, videonun tamamı tek birimdir */
export const AUDIO_UNIT = 'audio'

/** İşin toplam birim sayısı: her kalitenin her parçası, varsa ses */
export function totalUnits(plan) {
    return plan.renditions.length * plan.chunks.length + (plan.source.hasAudio ? 1 : 0)
}

/**
 * Biten / başarısız iş birimlerinden işin durumu. Bir kalite, bütün parçaları bitince hazırdır;
 * parçalarından biri kalıcı olarak başarısız olursa o kalite üretilemez. Sesli videoda ses de
 * hazır olmadan hiçbir kalite oynatılamaz.
 *
 * @returns {{complete: string[], failed: string[], audioReady: boolean, audioFailed: boolean}}
 *          complete / failed: kalite adları, plandaki sırayla
 */
export function renditionState(plan, done, failed) {
    const doneSet = new Set(done)
    const failedSet = new Set(failed)
    const complete = []
    const failedRenditions = []

    for (const rendition of plan.renditions) {
        const units = plan.chunks.map(chunk => unitId(rendition, chunk))

        if (units.some(unit => failedSet.has(unit))) failedRenditions.push(rendition.name)
        else if (units.every(unit => doneSet.has(unit))) complete.push(rendition.name)
    }

    return {
        complete,
        failed: failedRenditions,
        audioReady: !plan.source.hasAudio || doneSet.has(AUDIO_UNIT),
        audioFailed: failedSet.has(AUDIO_UNIT),
    }
}
