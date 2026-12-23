import {describe, expect, it} from 'vitest'
import {mergeStatus} from '../../../resources/js/Api/transcode.js'

const status = (transcode_status, processing_percentage = 0) => ({id: 'v1', transcode_status, processing_percentage})

describe('mergeStatus', () => {
    it('ilk durumu olduğu gibi kabul eder', () => {
        expect(mergeStatus(undefined, status('queued'))).toEqual(status('queued'))
    })

    it('gecikmiş cevap hazır videoyu geri almaz', () => {
        expect(mergeStatus(status('ready', 100), status('processing', 60))).toEqual(status('ready', 100))
    })

    it('bitmemiş video daha önceki bir aşamaya dönmez', () => {
        expect(mergeStatus(status('processing', 20), status('queued'))).toEqual(status('processing', 20))
        expect(mergeStatus(status('processing', 20), status('pending'))).toEqual(status('processing', 20))
    })

    it('aynı aşamada ilerleme geri gitmez', () => {
        expect(mergeStatus(status('processing', 70), status('processing', 40)).processing_percentage).toBe(70)
        expect(mergeStatus(status('processing', 40), status('processing', 70)).processing_percentage).toBe(70)
    })

    it('ileri aşamaları ve başarısızlık sonrası yeniden sırayı kabul eder', () => {
        expect(mergeStatus(status('queued'), status('processing', 5))).toEqual(status('processing', 5))
        expect(mergeStatus(status('processing', 90), status('ready', 100))).toEqual(status('ready', 100))
        expect(mergeStatus(status('processing', 90), status('failed'))).toEqual(status('failed'))
        expect(mergeStatus(status('failed'), status('queued'))).toEqual(status('queued'))
    })
})
