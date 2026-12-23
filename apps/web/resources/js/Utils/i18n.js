// Arayüz çevirileri. Anahtarlar Türkçe metnin kendisidir (Laravel'in __() ile aynı düzen):
// Türkçe sayfada anahtar olduğu gibi görünür, diğer dillerde lang/<dil>.json'daki karşılığı.
// Karşılığı olmayan metin Türkçe kalır. Dil sunucuda belirlenir (bkz. SetLocale) ve
// <html lang> ile gelir; dil değişince sayfa yeniden yüklenir (bkz. switchLocale).
import en from '../../../lang/en.json'

const messages = {en}

export const DEFAULT_LOCALE = 'tr'

export const locale = (typeof document !== 'undefined' && document.documentElement.lang?.split('-')[0]) || DEFAULT_LOCALE

/** Intl biçimlendiricileri için (ör. "tr", "en") */
export const intlLocale = locale

// Aynı Türkçe metin farklı anlamlara gelebilir ("Açık": açık tema / açık ayar): anahtara
// "@@bağlam" eklenir, Türkçede bu ek görünmez (t('Açık@@tema'))
const lookup = key => messages[locale]?.[key] || key.split('@@')[0]

const replace = (text, replacements) => {
    // Uzun adlar önce (":counts" ile ":count" karışmasın)
    const entries = Object.entries(replacements).sort(([a], [b]) => b.length - a.length)

    for (const [name, value] of entries) {
        text = text.replaceAll(`:${name}`, value ?? '')
    }

    return text
}

/** t('Merhaba :name', {name: 'Ayşe'}) */
export function t(key, replacements = {}) {
    return replace(lookup(key), replacements)
}

/**
 * Sayıya göre tekil/çoğul: anahtar Türkçe tek biçim (":count video"), İngilizce karşılığı
 * "tekil|çoğul" (":count video|:count videos"). :count kendiliğinden doldurulur.
 */
export function tc(key, count, replacements = {}) {
    const forms = lookup(key).split('|')
    const text = forms.length > 1 && Number(count) !== 1 ? forms[1] : forms[0]

    return replace(text, {count, ...replacements})
}

/** Şablonlarda $t, $tc */
export const i18n = {
    install(app) {
        app.config.globalProperties.$t = t
        app.config.globalProperties.$tc = tc
        app.config.globalProperties.$locale = locale
    },
}
