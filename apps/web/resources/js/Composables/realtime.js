import {configureEcho, echo, echoIsConfigured} from "@laravel/echo-vue";

/**
 * Reverb (WebSocket) bağlantısı. Sunucu, video durumu değiştiğinde olay yayınlar;
 * tarayıcı bunu anında alır. Reverb tanımlı değilse ya da o an bağlanamıyorsa sayfalar
 * eskisi gibi düzenli durum sorgusuyla çalışır (bkz. pollDelay).
 */
export function setupRealtime() {
    // .env'de Reverb yoksa (VITE_REVERB_APP_KEY) WebSocket hiç açılmaz
    if (!import.meta.env.VITE_REVERB_APP_KEY) return

    configureEcho({broadcaster: 'reverb'})
}

// WebSocket bağlıyken durum sorgusu yalnızca yedek: kaçan bir olay olursa yakalar
const REALTIME_POLL_INTERVAL_MS = 30_000

/** WebSocket şu an bağlı mı? */
function realtimeConnected() {
    if (!echoIsConfigured()) return false

    try {
        return echo().connector.pusher.connection.state === 'connected'
    } catch {
        return false
    }
}

/**
 * Durum sorgusu için bekleme süresi: WebSocket bağlıysa güncellemeler zaten anında
 * geldiğinden sorgu seyrekleşir; değilse verilen aralık kullanılır.
 */
export const pollDelay = intervalMs => realtimeConnected() ? REALTIME_POLL_INTERVAL_MS : intervalMs

/**
 * Bir kanaldaki olayı dinler ve dinlemeyi bırakan fonksiyonu döner.
 * Reverb yoksa bir şey yapmaz.
 *
 * @param {boolean} isPrivate  özel kanal (sunucuda routes/channels.php ile yetkilendirilir)
 */
export function listen(channelName, event, callback, {isPrivate = false} = {}) {
    if (!echoIsConfigured()) return () => {}

    const {channel, release} = acquire(channelName, isPrivate)
    channel.listen(`.${event}`, callback)

    return () => {
        channel.stopListening(`.${event}`, callback)
        release()
    }
}

/**
 * Kullanıcıya gelen site içi bildirimleri dinler (bkz. App\Notifications\UserNotification)
 * ve dinlemeyi bırakan fonksiyonu döner. Reverb yoksa bir şey yapmaz.
 */
export function listenForNotifications(userId, callback) {
    if (!echoIsConfigured() || !userId) return () => {}

    const {channel, release} = acquire(`App.Models.User.${userId}`, true)
    channel.notification(callback)

    return () => {
        channel.stopListeningForNotification(callback)
        release()
    }
}

/**
 * Kullanıcıya özel kanallardan ayrılır. Çıkışta çağrılır: sayfa yenilenmeden (Inertia) çıkılınca
 * WebSocket açık kalır; ayrılmazsa önceki kullanıcının özel kanallarının (bildirimler, stüdyo)
 * olayları aynı sekmede gelmeye devam eder. Herkese açık kanallar kalır: çıkıştan sonra açılan
 * sayfa onları zaten dinliyor olabilir.
 */
export function leavePrivateChannels() {
    if (!echoIsConfigured()) return

    for (const key of Object.keys(echo().connector.channels)) {
        if (!key.startsWith('private-')) continue

        subscribers.delete(key)
        echo().leaveChannel(key)
    }
}

// Kanal başına dinleyen sayısı. stopListening yalnızca tarayıcıdaki dinleyiciyi söker; sunucudaki
// abonelik ancak kanaldan ayrılınca biter. Aynı kanalı birden çok bileşen dinleyebildiği için
// (ör. her yorum kendi videosunun yorum kanalını) kanaldan son dinleyici gidince ayrılınır.
const subscribers = new Map()

function acquire(channelName, isPrivate) {
    const key = isPrivate ? `private-${channelName}` : channelName
    const channel = isPrivate ? echo().private(channelName) : echo().channel(channelName)

    if (!subscribers.has(key)) subscribers.set(key, {count: 0})
    const entry = subscribers.get(key)
    entry.count++

    let released = false

    return {
        channel,
        release() {
            // Kanaldan bu arada toplu ayrılındıysa (çıkış) geç gelen bırakma yeni aboneliği etkilemez
            if (released || subscribers.get(key) !== entry) return
            released = true

            if (--entry.count > 0) return

            subscribers.delete(key)
            echo().leaveChannel(key)
        },
    }
}
