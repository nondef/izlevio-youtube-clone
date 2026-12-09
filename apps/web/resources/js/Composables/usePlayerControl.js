/**
 * Video sayfasındaki oynatıcı ile diğer bileşenler arasındaki köprü:
 * açıklamadaki zaman damgaları oynatıcıyı o ana götürür; sıradaki videoya
 * geçilirken yeni video kendiliğinden başlar.
 */

import {ref} from "vue";

let seekHandler = null

// Oynatıcının o anki zamanı (saniye); açıklamadaki bölüm listesi oynayan bölümü vurgular
export const playerTime = ref(0)

/** VideoPlayer kendini kaydeder; sayfadan çıkınca null verir */
export const registerSeek = handler => seekHandler = handler

export const seekTo = seconds => seekHandler?.(seconds)

// Sıradaki videoya otomatik geçişte true; yeni oynatıcı bunu okuyup sıfırlar
let continuePlayback = false

export const markContinuePlayback = () => continuePlayback = true

export const takeContinuePlayback = () => {
    const value = continuePlayback
    continuePlayback = false
    return value
}

/*
 * Resim içinde resim: video ayrı pencerede oynarken sayfa değişirse oynatıcı yok edilmez,
 * sayfadan ayrılıp oynamaya devam eder. Kapatma işlevi burada tutulur; pencere kapanınca
 * ya da yeni bir video sayfası açılınca çağrılır.
 */
let detachedPlayer = null

/** Sayfadan ayrılan oynatıcıyı kaydeder; kapatma işlevi {id, time} döndürür */
export const keepDetachedPlayer = teardown => {
    releaseDetachedPlayer()
    detachedPlayer = teardown
}

/** Ayrılmış oynatıcı varsa kapatır; kaldığı yeri ({id, time}) döndürür, yoksa null */
export const releaseDetachedPlayer = () => {
    const teardown = detachedPlayer
    detachedPlayer = null

    return teardown ? teardown() : null
}
