import {effectScope, watch} from "vue";
import {usePage} from "@inertiajs/vue3";
import {listen} from "./realtime.js";

/**
 * Kanal sahibinin videolarıyla ilgili olaylar. İki tür dinleyici var:
 *
 *  - onStudioVideoChange: stüdyo kanalından (Reverb, App\Events\StudioVideoChanged) gelen ham
 *    değişiklik; veri, durum sorgusunun (video.upload.show) döndürdüğüyle aynı biçimdedir
 *    (bkz. useTranscodeStatus, Stores/uploadStore.js).
 *  - onVideoEvent: listeleri yenilemek için sadeleştirilmiş olaylar: 'uploaded', 'ready',
 *    'deleted' (bkz. useLiveVideoList). Stüdyo kanalından gelenlere ek olarak yükleme
 *    yöneticisi bu sekmedeki yüklemeler için de yayınlar (emitVideoEvent).
 *
 * Stüdyo kanalı ilk dinleyici gelince açılır ve oturumdaki kullanıcının kanalını kendisi izler:
 * çıkışta kapanır, başka kullanıcıyla girişte onun kanalına geçer. Hiçbir bileşene bağlı değildir.
 */

const videoListeners = new Set()
const studioListeners = new Set()

/** Dinlemeyi bırakan fonksiyonu döner */
export function onVideoEvent(listener) {
    startFollowing()
    videoListeners.add(listener)
    return () => videoListeners.delete(listener)
}

export function emitVideoEvent(type, video) {
    for (const listener of videoListeners) listener(type, video)
}

/** Dinlemeyi bırakan fonksiyonu döner */
export function onStudioVideoChange(listener) {
    startFollowing()
    studioListeners.add(listener)
    return () => studioListeners.delete(listener)
}

function dispatch(payload) {
    for (const listener of studioListeners) listener(payload)

    if (payload.type === 'deleted') {
        emitVideoEvent('deleted', payload)
    } else if (payload.type === 'created') {
        emitVideoEvent('uploaded', payload)
    } else if (payload.changes?.includes('transcode_status') && payload.transcode_status === 'ready') {
        emitVideoEvent('ready', payload)
    }
}

let following = false
let followedChannel = null
let stopFollowing = null

function startFollowing() {
    if (following) return
    following = true

    const page = usePage()

    // Bağımsız kapsam: ilk dinleyiciyi açan bileşen kaldırılınca izleme durmasın
    effectScope(true).run(() => {
        watch(() => page.props?.auth?.channel?.id ?? null, follow, {immediate: true})
    })
}

function follow(channelId) {
    if (channelId === followedChannel) return

    stopFollowing?.()
    stopFollowing = null
    followedChannel = channelId

    if (channelId) stopFollowing = listen(`studio.${channelId}`, 'video.changed', dispatch, {isPrivate: true})
}
