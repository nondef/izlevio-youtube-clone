import {defineConfig, devices} from '@playwright/test'

/**
 * Yük testi: birden fazla kullanıcının aynı anda video yüklemesi (bkz. tests/).
 * Testlerin kendisi eşzamanlı tarayıcılar açar; testler birbirini etkilemesin diye sırayla çalışır.
 */
export default defineConfig({
    testDir: './tests',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    // Video işleme dakikalar sürebilir; her test kendi süre sınırını da koyar
    timeout: 30 * 60_000,
    reporter: [['list'], ['html', {open: 'never'}]],
    use: {
        baseURL: process.env.LOAD_TEST_URL ?? 'http://localhost:8000',
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: {...devices['Desktop Chrome']},
        },
    ],
})
