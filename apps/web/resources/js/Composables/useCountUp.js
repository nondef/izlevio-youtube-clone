import {onBeforeUnmount, ref, watch} from "vue";
import {prefersReducedMotion} from "../Utils/viewTransition.js";

/**
 * Biçimlenmiş bir sayıyı ("1.234", "%62,5", "—") önceki değerinden yenisine sayarak
 * gösterir. Metindeki ilk sayı (Türkçe biçim: binlik ".", ondalık ",") canlandırılır,
 * önündeki ve arkasındaki metin korunur; sayı yoksa metin olduğu gibi kalır.
 *
 * @param {() => string|number} source
 */
export function useCountUp(source, {duration = 700} = {}) {
    const NUMBER = /\d{1,3}(?:\.\d{3})*(?:,\d+)?|\d+(?:,\d+)?/

    const parse = text => {
        const match = String(text ?? '').match(NUMBER)
        if (!match) return null

        const token = match[0]
        return {
            value: Number(token.replace(/\./g, '').replace(',', '.')),
            decimals: token.includes(',') ? token.split(',')[1].length : 0,
            before: String(text).slice(0, match.index),
            after: String(text).slice(match.index + token.length),
        }
    }

    const display = ref(String(source() ?? ''))
    let frame = null
    let current = 0

    const animate = text => {
        cancelAnimationFrame(frame)
        const target = parse(text)

        // Arka plandaki sekmede kareler çizilmez; sayı 0'da beklemesin, doğrudan gösterilsin
        if (!target || prefersReducedMotion() || document.visibilityState === 'hidden') {
            display.value = String(text ?? '')
            current = target?.value ?? 0
            return
        }

        const from = current
        const format = new Intl.NumberFormat('tr', {minimumFractionDigits: target.decimals, maximumFractionDigits: target.decimals})
        const start = performance.now()

        // İlk karede son değer bir an görünmesin
        display.value = `${target.before}${format.format(from)}${target.after}`

        const step = now => {
            const progress = Math.min((now - start) / duration, 1)
            // Sona doğru yavaşlar
            const eased = 1 - (1 - progress) ** 3
            current = from + (target.value - from) * eased
            display.value = `${target.before}${format.format(current)}${target.after}`

            if (progress < 1) {
                frame = requestAnimationFrame(step)
            } else {
                current = target.value
                display.value = String(text)
            }
        }

        frame = requestAnimationFrame(step)
    }

    watch(source, animate, {immediate: true})
    onBeforeUnmount(() => cancelAnimationFrame(frame))

    return display
}
