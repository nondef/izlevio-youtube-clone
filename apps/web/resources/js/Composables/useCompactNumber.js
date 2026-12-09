const formatter = new Intl.NumberFormat('tr', {notation: 'compact', maximumFractionDigits: 1})

// 1234 -> "1,2 B", 168615 -> "168,6 B", 2500000 -> "2,5 Mn"
export function useCompactNumber(value) {
    return formatter.format(Number(value) || 0)
}
