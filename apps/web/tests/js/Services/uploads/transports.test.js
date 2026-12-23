import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest'
import * as api from '../../../../resources/js/Api/uploads.js'
import {
    CHUNK_RETRY_LIMIT,
    PARALLEL_PARTS,
    errorMessage,
    percentOf,
    RATE_LIMIT_RETRY_LIMIT,
    UnfinishedUploadError,
    uploadFile,
} from '../../../../resources/js/Services/uploads/transports.js'

// Sunucu istekleri sahte; iptal yardımcıları (axios) gerçek
vi.mock('../../../../resources/js/Api/uploads.js', async importOriginal => ({
    ...await importOriginal(),
    requestPartUrl: vi.fn(),
    putPart: vi.fn(),
    completeUpload: vi.fn(),
    sendChunk: vi.fn(),
}))

const MB = 1024 * 1024
const video = {id: 'v1', title: 'Video'}
const file = size => new Blob([new Uint8Array(size)])
const httpError = (status, data = {}, headers = {}) => Object.assign(new Error(`HTTP ${status}`), {response: {status, data, headers}})
const networkError = () => new Error('Network Error')

const directSession = (size, partSize, uploaded = {}) => ({
    mode: 'direct',
    part_size: partSize,
    parts_total: Math.ceil(size / partSize),
    uploaded_parts: uploaded,
})

function run(blob, session, extra = {}) {
    const progress = []
    const controller = new AbortController()
    const promise = uploadFile(blob, session, {
        uploadId: 'u1',
        signal: controller.signal,
        onProgress: percent => progress.push(percent),
        ...extra,
    })

    return {promise, progress, controller}
}

/** Bekleme süreleri (geri çekilme, Retry-After) sahte saatle geçirilir */
async function settle(promise) {
    const result = promise.then(value => ({value}), error => ({error}))
    await vi.runAllTimersAsync()
    return result
}

beforeEach(() => {
    vi.useFakeTimers()
    vi.resetAllMocks()
    api.requestPartUrl.mockImplementation(async (uploadId, part) => `https://storage.test/part-${part}`)
    api.putPart.mockResolvedValue({})
    api.completeUpload.mockResolvedValue({video})
})

afterEach(() => vi.useRealTimers())

describe('direct', () => {
    it('depolamada olan parçaları atlar, kalanları gönderip videoyu döner', async () => {
        const {promise, progress} = run(file(3 * MB), directSession(3 * MB, MB, {1: MB}))

        expect(await promise).toEqual(video)
        expect(api.requestPartUrl.mock.calls.map(call => call[1])).toEqual([2, 3])
        expect(api.completeUpload).toHaveBeenCalledOnce()
        // Sunucu birleştirene kadar %100 gösterilmez
        expect(Math.max(...progress)).toBe(99)
    })

    it('depolama hatasında parçayı yeni adresle yeniden dener ve yarım denemenin ilerlemesini geri alır', async () => {
        api.putPart
            .mockImplementationOnce(async (url, blob, {onUploadProgress}) => {
                onUploadProgress({loaded: blob.size / 2})
                throw httpError(500)
            })
            .mockResolvedValue({})

        const {promise, progress} = run(file(2 * MB), directSession(2 * MB, MB))
        const {value} = await settle(promise)

        expect(value).toEqual(video)
        expect(api.requestPartUrl).toHaveBeenCalledTimes(3)
        // [başlangıç 0, yarım deneme 25, hata sonrası geri 0, ...]
        expect(progress.slice(0, 3)).toEqual([0, 25, 0])
    })

    it('parçaları en fazla PARALLEL_PARTS kadar aynı anda gönderir', async () => {
        let active = 0
        let peak = 0
        api.putPart.mockImplementation(async () => {
            peak = Math.max(peak, ++active)
            await new Promise(resolve => setTimeout(resolve, 10))
            active--
        })

        const promise = run(file(6 * MB), directSession(6 * MB, MB)).promise
        await vi.advanceTimersByTimeAsync(100)
        const {value} = await settle(promise)

        expect(value).toEqual(video)
        expect(peak).toBe(PARALLEL_PARTS)
        expect(api.putPart).toHaveBeenCalledTimes(6)
    })

    it('Laravel parçayı reddederse (4xx) yeniden denemez', async () => {
        api.requestPartUrl.mockRejectedValue(httpError(403))

        const {error} = await settle(run(file(MB), directSession(MB, MB)).promise)

        expect(error.response.status).toBe(403)
        expect(api.requestPartUrl).toHaveBeenCalledOnce()
    })

    it('geçici hatalarda sınır kadar dener, sonra asıl hatayı fırlatır', async () => {
        const cause = httpError(503)
        api.putPart.mockRejectedValue(cause)

        const {error} = await settle(run(file(MB), directSession(MB, MB)).promise)

        expect(error).toBe(cause)
        expect(api.putPart).toHaveBeenCalledTimes(CHUNK_RETRY_LIMIT + 1)
    })

    it('429 gelince Retry-After kadar bekler; sınırsız beklemez', async () => {
        api.requestPartUrl.mockRejectedValue(httpError(429, {}, {'retry-after': '2'}))

        const {error} = await settle(run(file(MB), directSession(MB, MB)).promise)

        expect(error.response.status).toBe(429)
        expect(api.requestPartUrl).toHaveBeenCalledTimes(RATE_LIMIT_RETRY_LIMIT + 1)
        expect(errorMessage(error)).toContain('çok fazla istek')
    })

    it('birleştirme eksik parça bildirirse (409) yalnızca eksikleri gönderip tekrar dener', async () => {
        api.completeUpload
            .mockRejectedValueOnce(httpError(409, {uploaded_parts: {1: MB}}))
            .mockResolvedValue({video})

        const {value} = await settle(run(file(2 * MB), directSession(2 * MB, MB)).promise)

        expect(value).toEqual(video)
        expect(api.requestPartUrl.mock.calls.map(call => call[1])).toEqual([1, 2, 2])
        expect(api.completeUpload).toHaveBeenCalledTimes(2)
    })

    it('iptal edilince bekleme kesilir ve iptal hatası fırlatılır', async () => {
        api.putPart.mockRejectedValue(networkError())

        const {promise, controller} = run(file(MB), directSession(MB, MB))
        const result = promise.then(() => null, error => error)

        await vi.advanceTimersByTimeAsync(0)
        controller.abort()

        expect(api.isCanceled(await result)).toBe(true)
        expect(api.putPart).toHaveBeenCalledOnce()
    })

    it('sayfa kapanırken kesilen istek yeniden denenmez', async () => {
        api.putPart.mockRejectedValue(networkError())

        const {error} = await settle(run(file(MB), directSession(MB, MB), {isUnloading: () => true}).promise)

        expect(error.message).toBe('Network Error')
        expect(api.putPart).toHaveBeenCalledOnce()
    })
})

describe('proxy', () => {
    const proxySession = (offset, chunkSize) => ({mode: 'proxy', offset, chunk_size: chunkSize})

    it('parçaları sırayla gönderir, sunucu başka konumdaysa (409) oradan devam eder', async () => {
        api.sendChunk
            .mockResolvedValueOnce({offset: MB})
            .mockRejectedValueOnce(httpError(409, {offset: 2 * MB}))
            .mockResolvedValueOnce({video})

        const {value} = await settle(run(file(3 * MB), proxySession(0, MB)).promise)

        expect(value).toEqual(video)
        expect(api.sendChunk.mock.calls.map(call => call[2])).toEqual([0, MB, 2 * MB])
    })

    it('son parçadan sonra video dönmezse tamamlanmış saymaz', async () => {
        api.sendChunk.mockResolvedValue({offset: MB})

        const {error} = await settle(run(file(MB), proxySession(0, MB)).promise)

        expect(error).toBeInstanceOf(UnfinishedUploadError)
        expect(errorMessage(error)).toContain('yeniden yükleyin')
    })
})

it('yüzde sunucu bitirene kadar 99\'u geçmez', () => {
    expect(percentOf(0, 10)).toBe(0)
    expect(percentOf(5, 10)).toBe(50)
    expect(percentOf(10, 10)).toBe(99)
})

it('proxy: dosyanın tamamı sunucudaysa yalnızca son adımı (boş parça) yeniden dener', async () => {
    const video = {id: 'v1'}
    api.sendChunk.mockResolvedValueOnce({video})

    const {value} = await settle(run(file(MB), {mode: 'proxy', offset: MB, chunk_size: MB}).promise)

    expect(value).toEqual(video)
    expect(api.sendChunk).toHaveBeenCalledTimes(1)
    expect(api.sendChunk.mock.calls[0][1].size).toBe(0)
    expect(api.sendChunk.mock.calls[0][2]).toBe(MB)
})

it('proxy: son adım da video döndürmezse yükleme tamamlanmış sayılmaz', async () => {
    api.sendChunk.mockResolvedValueOnce({offset: MB})

    const {error} = await settle(run(file(MB), {mode: 'proxy', offset: MB, chunk_size: MB}).promise)

    expect(error).toBeInstanceOf(UnfinishedUploadError)
})
