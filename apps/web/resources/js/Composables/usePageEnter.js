import {supportsViewTransitions} from "../Utils/viewTransition.js";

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
