import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest'
import {createPoller} from '../../../resources/js/Utils/poller.js'

describe('createPoller', () => {
    beforeEach(() => vi.useFakeTimers())
    afterEach(() => vi.useRealTimers())

    it('her tur bitince bir sonrakini zamanlar', async () => {
        const task = vi.fn().mockResolvedValue()
        const poller = createPoller(task, {interval: 1000})

        poller.start()
        await vi.advanceTimersByTimeAsync(3000)

        expect(task).toHaveBeenCalledTimes(3)
        poller.stop()
    })

    it('ikinci start ikinci bir döngü açmaz', async () => {
        const task = vi.fn().mockResolvedValue()
        const poller = createPoller(task, {interval: 1000})

        poller.start()
        poller.start()
        await vi.advanceTimersByTimeAsync(1000)

        expect(task).toHaveBeenCalledTimes(1)
        poller.stop()
    })

    it('durdurulduktan sonra süren tur döngüyü yeniden kurmaz', async () => {
        let finish
        const task = vi.fn(() => new Promise(resolve => finish = resolve))
        const poller = createPoller(task, {interval: 1000})

        poller.start()
        await vi.advanceTimersByTimeAsync(1000)
        poller.stop()
        finish()
        await vi.advanceTimersByTimeAsync(5000)

        expect(task).toHaveBeenCalledTimes(1)
        expect(poller.running).toBe(false)
    })

    it('hatalı tur döngüyü durdurmaz ve bekleme delay ile hesaplanır', async () => {
        const task = vi.fn().mockRejectedValueOnce(new Error('ağ')).mockResolvedValue()
        const poller = createPoller(task, {interval: 1000, delay: ms => ms * 2})

        poller.start()
        await vi.advanceTimersByTimeAsync(1999)
        expect(task).toHaveBeenCalledTimes(0)

        await vi.advanceTimersByTimeAsync(2001)
        expect(task).toHaveBeenCalledTimes(2)
        poller.stop()
    })
})
