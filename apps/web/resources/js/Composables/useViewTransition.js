/**
 * Sayfa geçişleri. Destekleyen tarayıcılarda Inertia ziyaretleri View Transitions ile
 * yapılır (app.js, resources/css/app.css); desteklemeyenlerde ve ilk açılışta içerik
 * CSS animasyonuyla belirir (usePageEnter).
 */

export const supportsViewTransitions = typeof document !== 'undefined' && 'startViewTransition' in document

export const prefersReducedMotion = () => typeof window !== 'undefined'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches

/**
 * Inertia'nın varsayılan ziyaret seçenekleri: yalnızca sayfa değiştiren ziyaretler
 * geçişle yapılır. Kısmi yenilemeler (filtre, canlı güncelleme) ve durumu koruyan
 * ziyaretler sayfayı soldurmasın.
 */
export const visitOptions = (href, options) => ({
    viewTransition: !prefersReducedMotion() && !options.only?.length && !options.preserveState,
})

/**
 * Video bağlantısına tıklanınca kartın küçük resmi "video-hero" adını alır; video
 * sayfasındaki oynatıcı da aynı adı taşıdığı için küçük resim oynatıcıya dönüşür.
 * Ad sayfada tek olmalı: önceki oynatıcıdan (ör. "Sıradaki"den tıklanınca) kaldırılır.
 *
 * Kullanım: kartın kökünde data-hero-scope, küçük resimde data-hero; bağlantıda @click="markHero"
 */
export function markHero(event) {
    if (!supportsViewTransitions || event.ctrlKey || event.metaKey || event.shiftKey || event.button > 0) {
        return
    }

    document.querySelectorAll('.vt-player').forEach(element => element.style.viewTransitionName = 'none')
    document.querySelectorAll('[data-hero]').forEach(element => element.style.viewTransitionName = '')

    const thumbnail = event.currentTarget.closest('[data-hero-scope]')?.querySelector('[data-hero]')
    if (thumbnail) {
        thumbnail.style.viewTransitionName = 'video-hero'
    }
}

let initialLoad = true

/**
 * Sayfa içeriği CSS animasyonuyla mı belirsin? İlk açılışta her zaman; sonraki
 * ziyaretlerde yalnızca View Transitions yoksa (varsa geçişi o yapar).
 */
export function usePageEnter() {
    const animate = initialLoad || !supportsViewTransitions
    initialLoad = false

    return animate
}
