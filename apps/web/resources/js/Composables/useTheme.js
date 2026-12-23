import {nextTick} from "vue";
import {useColorMode} from "@vueuse/core";
import {prefersReducedMotion, supportsViewTransitions} from "../Utils/viewTransition.js";

// app.blade.php içindeki ön-yükleme betiği de aynı 'theme' anahtarını ve
// 'auto' | 'light' | 'dark' değerlerini okur; ikisi birlikte değişmeli.
const mode = useColorMode({
    storageKey: 'theme',
    emitAuto: true,
    initialValue: 'auto',
})

const resolvesToDark = value => value === 'dark'
    || (value === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches)

/**
 * Temayı değiştirir. Görünen tema gerçekten değişiyorsa yeni tema, tıklanan yerden
 * büyüyen bir daire olarak sayfaya yayılır (View Transitions; bkz. app.css .theme-transition).
 */
const setMode = (value, event) => {
    const changesLook = resolvesToDark(value) !== document.documentElement.classList.contains('dark')

    if (!changesLook || !supportsViewTransitions || prefersReducedMotion() || document.visibilityState === 'hidden') {
        mode.value = value
        return
    }

    // Dairenin merkezi: tıklanan nokta; klavyeyle seçildiyse elemanın ortası
    const rect = event?.currentTarget?.getBoundingClientRect?.()
    const x = event?.clientX || (rect ? rect.left + rect.width / 2 : window.innerWidth / 2)
    const y = event?.clientY || (rect ? rect.top + rect.height / 2 : 0)
    const radius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y))

    const root = document.documentElement
    root.style.setProperty('--theme-x', `${x}px`)
    root.style.setProperty('--theme-y', `${y}px`)
    root.style.setProperty('--theme-r', `${radius}px`)
    root.classList.add('theme-transition')

    const transition = document.startViewTransition(async () => {
        mode.value = value
        await nextTick()
    })

    // Geçiş atlanırsa (ör. sekme gizlendiyse) "ready" reddedilir; tema yine değişir
    transition.ready.catch(() => {})
    transition.finished.finally(() => root.classList.remove('theme-transition'))
}

export function useTheme() {
    const cycle = event => setMode({auto: 'light', light: 'dark', dark: 'auto'}[mode.value] ?? 'auto', event)

    return {mode, setMode, cycle}
}
