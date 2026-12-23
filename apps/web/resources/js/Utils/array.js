/**
 * Sonsuz kaydırmalı listeler için: sunucudan gelen ilk sayfayı mevcut listenin başına
 * yerleştirir; daha önce aşağı kaydırılıp yüklenmiş videolar kaybolmaz, tekrar edenler atılır.
 */
export function mergeById(fresh, existing) {
    const ids = new Set(fresh.map(item => item.id))
    return [...fresh, ...existing.filter(item => !ids.has(item.id))]
}
