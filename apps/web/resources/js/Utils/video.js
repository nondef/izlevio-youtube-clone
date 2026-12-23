/** Verilen yüksekliklerden tercihe en yakın olanı (üstüne çıkmadan) seçer */
export const closestHeight = (heights, preferred) => {
    const sorted = [...heights].sort((a, b) => b - a)
    return sorted.find(height => height <= preferred) ?? sorted.at(-1)
}
