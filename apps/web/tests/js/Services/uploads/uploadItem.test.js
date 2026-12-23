import {describe, expect, it} from 'vitest'
import {createItem, fromActiveVideo, fromStored, isProcessing} from '../../../../resources/js/Services/uploads/uploadItem.js'

describe('fromStored', () => {
    const stored = fields => ({fileName: 'a.mp4', state: 'uploading', uploadId: 'u1', key: 1, ...fields})

    it('bitmiş ya da sürdürülemeyecek öğeleri geri getirmez', () => {
        expect(fromStored(stored({state: 'canceled'}))).toBeNull()
        expect(fromStored(stored({state: 'failed', uploadId: null}))).toBeNull()
        expect(fromStored(stored({state: 'uploaded', transcode: {status: 'ready'}}))).toBeNull()
        expect(fromStored(stored({state: 'uploaded', transcode: {status: 'failed'}}))).toBeNull()
        expect(fromStored(null)).toBeNull()
        expect(fromStored('bozuk')).toBeNull()
    })

    it('sürdürülebilir yüklemeyi ve işlenen videoyu geri getirir', () => {
        expect(fromStored(stored()).state).toBe('uploading')
        expect(fromStored(stored({state: 'failed'})).state).toBe('failed')
        expect(fromStored(stored({state: 'uploaded', video: {id: 'v'}, transcode: {status: 'processing', progress: 40}})).transcode.progress).toBe(40)
    })

    it('dosyası saklanmamış yükleme bir kez hata olarak gösterilir', () => {
        const item = fromStored(stored({uploadId: null}))

        expect(item.state).toBe('failed')
        expect(item.error).toContain('yarıda kaldı')
    })

    it('saklanan anahtarı kullanmaz; her öğeye yeni anahtar verir', () => {
        const fresh = createItem({})
        const restored = fromStored(stored({key: fresh.key}))

        expect(restored.key).not.toBe(fresh.key)
        expect(restored.controller).toBeNull()
    })
})

it('başka cihazda yüklenen video işleniyor olarak eklenir', () => {
    const item = fromActiveVideo({id: 'v', title: 'Başlık', transcode_status: 'processing', processing_percentage: 30}, 'c')

    expect(item).toMatchObject({fileName: 'Başlık', channelId: 'c', state: 'uploaded', progress: 100})
    expect(item.transcode).toMatchObject({status: 'processing', progress: 30, playable: false})
    expect(isProcessing(item)).toBe(true)
})
