import {useStorage} from "@vueuse/core";

/**
 * Oynatma ve indirme tercihleri; bu tarayıcıda saklanır (Ayarlar → Oynatma, İndirmeler).
 *
 * quality: 0 = otomatik, aksi halde yükseklik (1080, 720...). Video bu kaliteye sahip
 * değilse altındaki en yakın kalite seçilir.
 */
export const playerPreferences = useStorage('player-preferences', {
    speed: 1,
    quality: 0,
    autoplay: false,
    // Video bitince sıradaki video (geri sayımla) açılır
    autoplayNext: true,
    // Oynatıcı tam genişlikte (t tuşu)
    theater: false,
    // Koyu temada videonun renkleri oynatıcının arkasına yansır
    ambient: true,
}, localStorage, {mergeDefaults: true})

// 'ask' = her indirmede sor; aksi halde yükseklik
export const downloadQuality = useStorage('download-quality', 'ask')

/** Verilen yüksekliklerden tercihe en yakın olanı (üstüne çıkmadan) seçer */
export const closestHeight = (heights, preferred) => {
    const sorted = [...heights].sort((a, b) => b - a)
    return sorted.find(height => height <= preferred) ?? sorted.at(-1)
}
