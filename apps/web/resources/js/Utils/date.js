import {intlLocale, t} from './i18n.js'

const relative = new Intl.RelativeTimeFormat(intlLocale, {numeric: 'auto'})

/** "2 gün önce", "geçen ay", "3 yıl önce"; tarih yoksa null */
export function relativeTime(iso) {
    if (!iso) return null

    const days = Math.round((new Date(iso) - Date.now()) / 86_400_000)

    if (days > -1) return t('bugün')
    if (days > -30) return relative.format(days, 'day')
    if (days > -365) return relative.format(Math.round(days / 30), 'month')
    return relative.format(Math.round(days / 365), 'year')
}

const steps = [
    ['minute', 60],
    ['hour', 3_600],
    ['day', 86_400],
    ['week', 604_800],
    ['month', 2_592_000],
    ['year', 31_536_000],
]

/** Bildirimler için daha ince: "şimdi", "5 dakika önce", "3 saat önce", "geçen hafta" */
export function timeAgo(iso) {
    if (!iso) return null

    const seconds = (new Date(iso) - Date.now()) / 1000

    if (seconds > -60) return t('şimdi')

    // Kendinden bir sonraki birime ulaşmayan en büyük birim
    const [unit, size] = steps.findLast(([, size]) => -seconds >= size)

    return relative.format(Math.round(seconds / size), unit)
}
