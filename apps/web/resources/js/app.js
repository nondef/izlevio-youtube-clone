import './bootstrap';
// Inter yazı tipi uygulamayla birlikte paketlenir (dış CDN yok); tarayıcı yalnızca
// sayfadaki karakterlerin alt kümesini (unicode-range) indirir
import '@fontsource/inter/400.css'
import '@fontsource/inter/500.css'
import '@fontsource/inter/600.css'
import '@fontsource/inter/700.css'
import '../css/app.css'

import { createApp, h } from 'vue'
import { createInertiaApp } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { ZiggyVue } from 'ziggy-js'
import { setupRealtime } from "@Services/realtime.js";
import { visitOptions } from "@Utils/viewTransition.js";
import { i18n } from "@Utils/i18n.js";

// Canlı güncellemeler (Reverb / WebSocket)
setupRealtime()

// Çevrimdışı indirmeler (bkz. public/sw.js)
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {
    })
}

// Yüklenemeyen görseller (silinmiş küçük resim vb.) kırık simge yerine yer tutucu gösterir
// (bkz. app.css img[data-broken]). "error" olayı kabarcıklanmaz; yakalama aşamasında dinlenir.
document.addEventListener('error', event => {
    if (event.target instanceof HTMLImageElement) {
        event.target.dataset.broken = ''
    }
}, true)

document.addEventListener('load', event => {
    if (event.target instanceof HTMLImageElement) {
        delete event.target.dataset.broken
    }
}, true)

await createInertiaApp({
    title: title => title,
    // Sayfa değiştiren ziyaretler View Transitions ile (bkz. useViewTransition.js)
    defaults: { visitOptions },
    resolve: name => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n)
            .mount(el)
    },
    progress: {
        color: '#2d3138',
        delay: 300,
    }
})
