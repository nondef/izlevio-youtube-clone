import {expect, test, type BrowserContext, type Page} from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

/**
 * Birden fazla kullanıcının aynı anda video yüklemesini, gerçek tarayıcılarla taklit eder.
 * Her kullanıcı ayrı bir tarayıcı bağlamında (çerezleri ve oturumu ayrı; ayrı bir tarayıcı gibi)
 * giriş yapar, yükleme sayfasından dosya seçer ve videosunun işlenmesini izler.
 *
 * Önce: npm run prepare-data (deneme videoları + users.json), site çalışıyor olmalı (./run.sh dev).
 *
 * Ayarlar (ortam değişkenleri):
 *   LOAD_TEST_USERS          aynı anda yükleyen kullanıcı sayısı (varsayılan 3, en fazla users.json kadar)
 *   LOAD_TEST_VIDEO          fixtures/ altındaki video (varsayılan orta-3dk.mp4)
 *   LOAD_TEST_CHANNEL_LIMIT  Laravel'deki TRANSCODER_PER_CHANNEL_LIMIT (varsayılan 1)
 *   LOAD_TEST_PASSWORD       demo kullanıcıların şifresi (varsayılan: DatabaseSeeder'daki "password")
 */

type User = {email: string; channelId: string}
type Status = {id: string; transcode_status: string; transcode_error: string | null; processing_percentage: number; playable_at: string | null}

const root = path.resolve(__dirname, '..')
const users: User[] = fs.existsSync(path.join(root, 'users.json'))
    ? JSON.parse(fs.readFileSync(path.join(root, 'users.json'), 'utf8'))
    : []

const PASSWORD = process.env.LOAD_TEST_PASSWORD ?? 'password'
const USER_COUNT = Number(process.env.LOAD_TEST_USERS ?? 5)
const VIDEO = process.env.LOAD_TEST_VIDEO ?? 'orta-3dk.mp4'
const CHANNEL_LIMIT = Number(process.env.LOAD_TEST_CHANNEL_LIMIT ?? 1)
const FINAL = ['ready', 'failed']

const fixture = (name: string) => path.join(root, 'fixtures', name)
const seconds = (ms: number | null) => (ms === null ? '-' : (ms / 1000).toFixed(1))

test.beforeAll(() => {
    if (!users.length) throw new Error('users.json yok: önce "npm run prepare-data" çalıştırın')
})

async function login(context: BrowserContext, user: User): Promise<Page> {
    const page = await context.newPage()
    await page.goto('/login')
    await page.getByLabel('E-posta', {exact: true}).fill(user.email)
    await page.getByLabel('Parola', {exact: true}).fill(PASSWORD)
    await page.getByRole('button', {name: 'Giriş yap'}).click()
    await page.waitForURL(url => !url.pathname.startsWith('/login'))

    return page
}

/** Yükleme sayfasından dosyayı seçer; yükleme bitip video kaydı oluşunca videonun kimliğini döner. */
async function upload(page: Page, user: User, file: string): Promise<string> {
    await page.goto(`/channel-dashboard/${user.channelId}/upload`)

    // Yüklemenin son isteği (S3: /complete, yerel disk: son parça) 201 ile videoyu döner
    const created = page.waitForResponse(
        response => /\/channel-dashboard\/uploads\/[^/]+(\/complete)?$/.test(new URL(response.url()).pathname) && response.status() === 201,
        {timeout: 10 * 60_000},
    )
    await page.locator('input[type="file"]').setInputFiles(file)

    return (await (await created).json()).video.id
}

async function status(page: Page, videoId: string): Promise<Status> {
    const response = await page.request.get(`/channel-dashboard/video/${videoId}/status`, {headers: {Accept: 'application/json'}})
    expect(response.ok(), `durum alınamadı (${response.status()})`).toBeTruthy()

    return response.json()
}

/** Video bitene kadar saniyede bir durumunu sorar; önemli anları (testin başından itibaren ms) kaydeder. */
async function track(page: Page, videoId: string, startedAt: number) {
    const moments = {processing: null as number | null, playable: null as number | null, finished: null as number | null}

    for (;;) {
        const current = await status(page, videoId)
        const now = Date.now() - startedAt

        if (current.transcode_status === 'processing' && moments.processing === null) moments.processing = now
        if (current.playable_at && moments.playable === null) moments.playable = now

        if (FINAL.includes(current.transcode_status)) {
            moments.finished = now
            return {...moments, status: current.transcode_status, error: current.transcode_error}
        }

        await page.waitForTimeout(1000)
    }
}

test('farklı kullanıcılar aynı anda video yükler; kimse diğerinin bitmesini beklemez', async ({browser}) => {
    test.setTimeout(30 * 60_000)

    const selected = users.slice(0, USER_COUNT)
    expect(selected.length, `users.json'da en az ${USER_COUNT} kullanıcı olmalı`).toBe(USER_COUNT)

    const contexts = await Promise.all(selected.map(() => browser.newContext()))
    const pages = await Promise.all(selected.map((user, index) => login(contexts[index], user)))

    // Bütün kullanıcılar aynı anda dosyayı seçer
    const startedAt = Date.now()
    const results = await Promise.all(selected.map(async (user, index) => {
        const videoId = await upload(pages[index], user, fixture(VIDEO))
        const uploaded = Date.now() - startedAt
        const tracked = await track(pages[index], videoId, startedAt)

        return {user: user.email, videoId, uploaded, ...tracked}
    }))

    console.log(`\n${USER_COUNT} kullanıcı aynı anda "${VIDEO}" yükledi (süreler testin başından itibaren, saniye):`)
    console.table(results.map(result => ({
        'kullanıcı': result.user,
        'yükleme bitti': seconds(result.uploaded),
        'işleme başladı': seconds(result.processing),
        'izlenebilir': seconds(result.playable),
        'tamamen hazır': seconds(result.finished),
        'durum': result.status,
    })))
    await test.info().attach('sonuclar.json', {body: JSON.stringify(results, null, 2), contentType: 'application/json'})

    for (const result of results) {
        expect(result.status, `${result.user}: ${result.error}`).toBe('ready')
        // Önce izlenebilir olur, sonra tamamlanır (ilk kalite hazır olunca)
        expect(result.playable).not.toBeNull()
    }

    await Promise.all(contexts.map(context => context.close()))
})

test('aynı kullanıcının aynı anda yüklediği videolar sırayla işlenir (kanal başına sınır)', async ({browser}) => {
    test.setTimeout(30 * 60_000)

    const user = users[0]
    const context = await browser.newContext()
    const first = await login(context, user)
    // Aynı oturumda üç sekme: her biri bir video yükler
    const tabs = [first, await context.newPage(), await context.newPage()]

    const videoIds = await Promise.all(tabs.map(tab => upload(tab, user, fixture('kisa-30sn.mp4'))))

    // Kanalın bitmemiş videolarını tek istekte (aynı anın görüntüsü) izle
    let maxInFlight = 0
    const timeline: string[] = []

    await expect.poll(async () => {
        const response = await first.request.get(`/channel-dashboard/${user.channelId}/upload/active`, {headers: {Accept: 'application/json'}})
        const active: Status[] = (await response.json()).filter((video: Status) => videoIds.includes(video.id))
        const inFlight = active.filter(video => ['queued', 'processing'].includes(video.transcode_status)).length

        maxInFlight = Math.max(maxInFlight, inFlight)
        timeline.push(active.map(video => video.transcode_status).join(', ') || 'hepsi bitti')

        return active.length
    }, {timeout: 25 * 60_000, intervals: [1000]}).toBe(0)

    console.log(`\nAynı kanal 3 video: aynı anda en fazla ${maxInFlight} video serviste (sınır ${CHANNEL_LIMIT})`)
    console.log([...new Set(timeline)].map(line => `  ${line}`).join('\n'))

    expect(maxInFlight).toBeLessThanOrEqual(CHANNEL_LIMIT)
    for (const videoId of videoIds) {
        expect((await status(first, videoId)).transcode_status).toBe('ready')
    }

    await context.close()
})
