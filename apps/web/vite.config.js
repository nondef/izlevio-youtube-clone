import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import {fileURLToPath, URL} from 'node:url'

// Docker'daki Vite ("./run up:dev"): Windows'tan bağlanan klasörlerde dosya değişikliği bildirimi
// konteynere ulaşmadığı için dosyalar düzenli aralıklarla kontrol edilir
const polling = process.env.VITE_USE_POLLING === 'true'

export default defineConfig({
    server: polling ? {
        watch: {
            usePolling: true,
            interval: 300,
            ignored: ['**/vendor/**', '**/storage/**', '**/public/build/**'],
        },
    } : undefined,
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/embed.js'],
            refresh: true,
        }),
        vue({
            template:{
                transformAssetUrls:{
                    base: null,
                    includeAbsolute: false
                }
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: [
            {find: '@Components', replacement: fileURLToPath(new URL('./resources/js/Components', import.meta.url))},
            {find: '@Composables', replacement: fileURLToPath(new URL('./resources/js/Composables', import.meta.url))},
            {find: '@Utils', replacement: fileURLToPath(new URL('./resources/js/Utils', import.meta.url))},
            {find: '@Config', replacement: fileURLToPath(new URL('./resources/js/Config', import.meta.url))},
            {find: '@Api', replacement: fileURLToPath(new URL('./resources/js/Api', import.meta.url))},
            {find: '@Services', replacement: fileURLToPath(new URL('./resources/js/Services', import.meta.url))},
            {find: '@Stores', replacement: fileURLToPath(new URL('./resources/js/Stores', import.meta.url))},
            {find: '@', replacement: fileURLToPath(new URL('./resources/js/', import.meta.url))},
        ]
    }
});
