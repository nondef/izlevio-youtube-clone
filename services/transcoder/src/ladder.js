/**
 * Kalite basamakları. Bit hızları H.264 için yaygın kullanılan değerlerdir.
 */
export const RENDITIONS = Object.freeze([
    {name: '1080p', height: 1080, videoBitrate: 5000, maxrate: 5350, bufsize: 7500},
    {name: '720p', height: 720, videoBitrate: 2800, maxrate: 2996, bufsize: 4200},
    {name: '480p', height: 480, videoBitrate: 1400, maxrate: 1498, bufsize: 2100},
    {name: '360p', height: 360, videoBitrate: 800, maxrate: 856, bufsize: 1200},
])

/**
 * Kaynaktan büyük kalite üretmek dosyayı büyütür ama görüntüyü iyileştirmez;
 * bu yüzden yalnızca kaynak yüksekliğine eşit ya da küçük basamaklar seçilir.
 * Kaynak en küçük basamaktan bile küçükse (ör. 240p), kendi yüksekliğinde tek kalite üretilir.
 *
 * Dikey videolarda "kalite" kısa kenara göre belirlenir (1080x1920 dikey video = 1080p).
 *
 * @param maxHeight  üretilecek en yüksek kalite (Laravel'den, ör. depolama dolarken 720); yoksa sınır yok
 */
export function selectRenditions({width, height}, {maxHeight = null} = {}) {
    const shortSide = Math.min(width, height, maxHeight ?? Infinity)
    const selected = RENDITIONS.filter(rendition => rendition.height <= shortSide)

    if (selected.length) {
        return selected
    }

    const smallest = RENDITIONS.at(-1)
    const even = shortSide - (shortSide % 2)

    return [{...smallest, name: `${even}p`, height: even}]
}

/**
 * Ölçekleme filtresi. Kısa kenar hedef yüksekliğe ayarlanır, diğer kenar oranı
 * koruyacak şekilde çift sayıya yuvarlanır (H.264 tek sayı boyut kabul etmez).
 */
export function scaleFilter({width, height}, targetShortSide) {
    return width >= height
        ? `scale=-2:${targetShortSide}`
        : `scale=${targetShortSide}:-2`
}

/** Ses bit hızı (kbps); her kaliteye aynı ses eklenir */
export const AUDIO_BITRATE = 128

/**
 * scaleFilter'ın üreteceği görüntü boyutu. FFmpeg "-2" kenarı orana göre hesaplayıp en yakın çift
 * sayıya yuvarlar; ana oynatma listesindeki RESOLUTION değeri bununla aynı olmalı.
 */
export function outputSize({width, height}, targetShortSide) {
    const even = value => Math.round(value / 2) * 2

    return width >= height
        ? {width: even(targetShortSide * width / height), height: targetShortSide}
        : {width: targetShortSide, height: even(targetShortSide * height / width)}
}
