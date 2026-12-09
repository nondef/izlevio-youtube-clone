// k6 senaryolarının ortak parçaları: veri, yük profilleri, giriş, video izleme (sayfa + HLS).
import http from 'k6/http'
import {check, group, sleep} from 'k6'
import {SharedArray} from 'k6/data'
import {Counter} from 'k6/metrics'

export const BASE_URL = (__ENV.BASE_URL || 'http://localhost:8000').replace(/\/$/, '')
export const PASSWORD = __ENV.PASSWORD || 'password'
// Docker'daki k6 bilgisayara host.docker.internal ile ulaşır; medya adresleri (localhost) buna çevrilir
const HOST_ALIAS = __ENV.HOST_ALIAS || ''
// Kullanıcı başına kaç HLS parçası indirilsin (0: HLS atlanır)
const HLS_SEGMENTS = Number(__ENV.HLS_SEGMENTS ?? 3)

const data = JSON.parse(open('./data.json'))
export const users = new SharedArray('users', () => data.users)
export const videos = new SharedArray('videos', () => data.videos)
export const channels = new SharedArray('channels', () => data.channels)
export const terms = new SharedArray('terms', () => data.terms.length ? data.terms : ['video'])

/**
 * PROFILE ortam değişkeniyle seçilir. VUS hedef sanal kullanıcı sayısını, DURATION sabit kalınan süreyi değiştirir.
 *   smoke   birkaç kullanıcı, senaryolar çalışıyor mu
 *   load    beklenen trafik
 *   stress  kademeli artış, sistemin sınırını bulmak için
 *   spike   ani yükseliş ve iniş
 */
export function stages(defaultVus) {
    const vus = Number(__ENV.VUS || defaultVus)
    const hold = __ENV.DURATION || '5m'

    switch (__ENV.PROFILE || 'smoke') {
        case 'smoke':
            return [{duration: __ENV.DURATION || '30s', target: Math.min(vus, 3)}]
        case 'load':
            return [{duration: '1m', target: vus}, {duration: hold, target: vus}, {duration: '30s', target: 0}]
        case 'stress':
            return [
                {duration: '2m', target: vus},
                {duration: '2m', target: vus * 2},
                {duration: '2m', target: vus * 3},
                {duration: '2m', target: vus * 4},
                {duration: '1m', target: 0},
            ]
        case 'spike':
            return [
                {duration: '30s', target: Math.ceil(vus / 10)},
                {duration: '10s', target: vus * 3},
                {duration: '1m', target: vus * 3},
                {duration: '10s', target: Math.ceil(vus / 10)},
                {duration: '1m', target: Math.ceil(vus / 10)},
                {duration: '10s', target: 0},
            ]
        default:
            throw new Error(`Bilinmeyen PROFILE: ${__ENV.PROFILE} (smoke, load, stress, spike)`)
    }
}

// Sayfalar ve JSON uçları ayrı etiketlenir; eşikler ve özet ikisini ayrı gösterir
export const thresholds = {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{kind:page}': ['p(95)<800'],
    'http_req_duration{kind:api}': ['p(95)<400'],
    'http_req_duration{kind:media}': ['p(95)<1000'],
    checks: ['rate>0.99'],
}

export const loginFailures = new Counter('login_failures')

export const pick =list => list[Math.floor(Math.random() * list.length)]
export const think = (min = 1, max = 3) => sleep(min + Math.random() * (max - min))

// k6'da tarayıcıdaki URL sınıfı yok; listelerdeki göreli adresler için bu kadarı yeter
const resolve = (relative, base) => (/^https?:\/\//.test(relative) ? relative : base.replace(/[^/]*([?#].*)?$/, '') + relative)
const pathname = url => url.replace(/^https?:\/\/[^/]+/, '').replace(/[?#].*$/, '') || '/'

const media = url =>(HOST_ALIAS ? url.replace(/\/\/(localhost|127\.0\.0\.1)([:/])/, `//${HOST_ALIAS}$2`) : url)

/** Laravel'in XSRF-TOKEN çerezi; POST/PUT isteklerinde X-XSRF-TOKEN başlığına konur. */
function xsrf() {
    const cookie = http.cookieJar().cookiesForURL(BASE_URL)['XSRF-TOKEN']

    return cookie ? decodeURIComponent(cookie[0]) : ''
}

const jsonHeaders = () => ({
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-XSRF-TOKEN': xsrf(),
})

export function page(path, name = path) {
    const res = http.get(`${BASE_URL}${path}`, {tags: {kind: 'page', name}})
    check(res, {[`${name} 200`]: r => r.status === 200})

    return res
}

export function api(method, path, body = null, name = path) {
    const res = http.request(method, `${BASE_URL}${path}`, body && JSON.stringify(body), {
        headers: {...jsonHeaders(), 'Content-Type': 'application/json'},
        tags: {kind: 'api', name},
    })
    check(res, {[`${name} 2xx`]: r => r.status >= 200 && r.status < 300})

    return res
}

/** Fortify girişi: önce sayfa (XSRF çerezi gelir), sonra form. Başarılıysa /login'den yönlendirilir. */
export function login(email) {
    http.get(`${BASE_URL}/login`, {tags: {kind: 'page', name: '/login'}})
    const res = http.post(`${BASE_URL}/login`, {email, password: PASSWORD}, {
        headers: {'X-XSRF-TOKEN': xsrf()},
        tags: {kind: 'page', name: 'POST /login'},
    })

    const ok = check(res, {'giriş başarılı': r => r.status === 200 && !pathname(r.url).startsWith('/login')})
    if (!ok) loginFailures.add(1)

    return ok
}

/** Oynatıcının yaptığı gibi: ana liste → ilk kalite listesi → ilk birkaç parça. */
function hls(url) {
    if (!url || !HLS_SEGMENTS) return

    const master = http.get(media(url), {tags: {kind: 'media', name: 'master.m3u8'}})
    if (!check(master, {'master.m3u8 200': r => r.status === 200})) return

    const variant = master.body.split('\n').map(line => line.trim()).find(line => line && !line.startsWith('#'))
    if (!variant) return

    const variantUrl = resolve(variant, master.url)
    const playlist = http.get(variantUrl, {tags: {kind: 'media', name: 'variant.m3u8'}})
    if (!check(playlist, {'variant.m3u8 200': r => r.status === 200})) return

    const segments = playlist.body.split('\n').map(line => line.trim()).filter(line => line && !line.startsWith('#'))
    for (const segment of segments.slice(0, HLS_SEGMENTS)) {
        const res = http.get(resolve(segment, playlist.url), {
            responseType: 'none',
            tags: {kind: 'media', name: 'segment'},
        })
        check(res, {'segment 200': r => r.status === 200})
        sleep(1)
    }
}

/** Video sayfası, yorumlar ve HLS. Giriş yapılmışsa izleme kaydı ve konum da gönderilir. */
export function watch(video, {loggedIn = false} = {}) {
    group('izle', () => {
        page(`/view?v=${video.id}`, '/view')
        api('GET', `/videos/${video.id}/comments`, null, '/videos/:id/comments')

        if (loggedIn) api('PUT', `/videos/${video.id}/watch`, null, 'PUT /videos/:id/watch')

        hls(video.url)

        if (loggedIn) api('POST', `/videos/${video.id}/progress`, {position: 10 + Math.floor(Math.random() * 60)}, 'POST /videos/:id/progress')
    })
}
