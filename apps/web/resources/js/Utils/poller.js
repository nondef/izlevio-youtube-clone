/**
 * İptal belirteçli sorgu döngüsü: task bitince bir sonraki tur zamanlanır (istekler üst üste
 * binmez). stop() sırasında süren bir tur bittiğinde döngü yeniden kurulmaz; start() ikinci kez
 * çağrılırsa ikinci bir döngü açılmaz.
 *
 * @param {() => Promise<unknown>} task  her turda çalışacak iş; hatası döngüyü durdurmaz
 * @param {{interval: number, delay?: (interval: number) => number}} options
 *        delay: her tur öncesi bekleme (ör. WebSocket bağlıyken seyrekleştirmek için pollDelay)
 */
export function createPoller(task, {interval, delay = ms => ms}) {
    let timer = null
    let running = false
    // Her stop() ile artar; eski turun sonunda yeni zamanlayıcı kurulmasın
    let generation = 0

    const schedule = current => {
        timer = setTimeout(async () => {
            try {
                await task()
            } catch {
                // Bir turun hatası sonraki turları engellemez
            }

            if (current === generation) schedule(current)
        }, delay(interval))
    }

    return {
        start() {
            if (running) return
            running = true
            schedule(generation)
        },
        stop() {
            if (!running) return
            running = false
            generation++
            clearTimeout(timer)
        },
        get running() {
            return running
        },
    }
}
