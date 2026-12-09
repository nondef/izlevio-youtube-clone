// 75 -> "1:15", 3725 -> "1:02:05" (video platformlarındaki gibi baştaki sıfır olmadan)
export function useFormattedDuration(duration) {
    if (!duration || isNaN(duration)) return '0:00'

    const padZero = value => value.toString().padStart(2, '0')

    const hours = Math.floor(duration / 3600)
    const minutes = Math.floor((duration % 3600) / 60)
    const seconds = Math.floor(duration % 60)

    return hours > 0
        ? `${hours}:${padZero(minutes)}:${padZero(seconds)}`
        : `${minutes}:${padZero(seconds)}`
}
