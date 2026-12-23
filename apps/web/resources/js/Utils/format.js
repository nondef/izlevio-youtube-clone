/** Sayı, süre ve boyut biçimlendirme (arayüz dilinde) */
import {intlLocale, tc} from './i18n.js'

const compact = new Intl.NumberFormat(intlLocale, {notation: 'compact', maximumFractionDigits: 1})

// 1234 -> "1,2 B", 168615 -> "168,6 B", 2500000 -> "2,5 Mn" (İngilizcede 1.2K, 2.5M)
export function formatCompactNumber(value) {
    return compact.format(Number(value) || 0)
}

// 1234 -> "1,2 B görüntülenme" / "1.2K views"
export function formatViews(value) {
    return tc(':count görüntülenme', Number(value) || 0, {count: formatCompactNumber(value)})
}

// 75 -> "1:15", 3725 -> "1:02:05" (video platformlarındaki gibi baştaki sıfır olmadan)
export function formatDuration(duration) {
    if (!duration || isNaN(duration)) return '0:00'

    const padZero = value => value.toString().padStart(2, '0')

    const hours = Math.floor(duration / 3600)
    const minutes = Math.floor((duration % 3600) / 60)
    const seconds = Math.floor(duration % 60)

    return hours > 0
        ? `${hours}:${padZero(minutes)}:${padZero(seconds)}`
        : `${minutes}:${padZero(seconds)}`
}

// 1536 -> "2 KB", 1610612736 -> "1,5 GB"
export const formatBytes = bytes => {
    if (!bytes) return '0 MB'
    const units = ['B', 'KB', 'MB', 'GB']
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
    return `${new Intl.NumberFormat(intlLocale, {maximumFractionDigits: index > 2 ? 1 : 0}).format(bytes / 1024 ** index)} ${units[index]}`
}
