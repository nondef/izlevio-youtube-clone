import {fileURLToPath} from 'node:url'
import {defineConfig} from 'vitest/config'

// Arayüz birim testleri (tests/js). Vite yapılandırması (Laravel eklentisi) yüklenmez:
// test edilen modüller tarayıcıya ve Inertia'ya bağlı değildir.
export default defineConfig({
    resolve: {
        alias: [
            // Çeviri yardımcısı (t, tc); testlerde belge olmadığı için Türkçe döner
            {find: '@Utils', replacement: fileURLToPath(new URL('./resources/js/Utils', import.meta.url))},
        ],
    },
    test: {
        include: ['tests/js/**/*.test.js'],
        environment: 'node',
    },
})
