import {onBeforeUnmount} from "vue";
import {router} from "@inertiajs/vue3";
import {onVideoEvent} from "../Services/studioVideoEvents.js";
import {listen} from "../Services/realtime.js";

/**
 * Açık sayfadaki video listesini sayfayı yenilemeden günceller: yalnızca verilen
 * prop'lar sunucudan yeniden alınır, kaydırma konumu ve sayfadaki durum korunur.
 *
 * İki kaynak:
 *  - Kanal sahibinin kendi videoları (yükleme paneli + Reverb stüdyo kanalı): `events`
 *  - Sitede herkesin videoları (Reverb "videos" kanalı): `publicUpdates`
 *
 * @param {string[]} only              yeniden alınacak prop'lar
 * @param {string[]} events            'uploaded', 'ready', 'deleted'
 * @param {boolean}  publicUpdates     sitede bir video görünür olunca / kalkınca da yenile
 * @param {?string}  channelId         publicUpdates yalnızca bu kanalın videoları için
 */
// Aynı anda birkaç değişiklik gelirse tek istek gider
const REFRESH_DEBOUNCE_MS = 500

export function useLiveVideoList(only, {events = ['ready'], publicUpdates = false, channelId = null} = {}) {
    let timer = null

    const refresh = () => {
        clearTimeout(timer)
        timer = setTimeout(() => router.reload({only, preserveScroll: true, preserveState: true}), REFRESH_DEBOUNCE_MS)
    }

    const offOwn = onVideoEvent(type => events.includes(type) && refresh())

    const offPublic = publicUpdates
        ? listen('videos', 'videos.changed', event => (!channelId || event.channel_id === channelId) && refresh())
        : () => {}

    onBeforeUnmount(() => {
        offOwn()
        offPublic()
        clearTimeout(timer)
    })
}
