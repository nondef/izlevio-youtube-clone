// Giriş yapmış kullanıcı: akışlar, bildirimler, video izleme (izleme kaydı ve konum ile), beğeni.
// Her sanal kullanıcı data.json'daki bir demo kullanıcıyla bir kez giriş yapar; oturum çerezi saklanır.
//
//   npm run k6 -- member.js -e PROFILE=load -e VUS=50
//   WRITES=false: beğeni gibi veriyi değiştiren istekler atlanır (izleme kaydı yine tutulur)
import exec from 'k6/execution'
import {group} from 'k6'
import {api, login, page, pick, stages, think, thresholds, users, videos, watch} from './lib.js'

const WRITES = (__ENV.WRITES ?? 'true') !== 'false'

export const options = {
    stages: stages(30),
    // k6 çerezleri her turda siler; oturum çerezi turlar arasında kalsın
    noCookiesReset: true,
    thresholds: {...thresholds, login_failures: ['count==0']},
}

let loggedIn = false

export default function () {
    if (!loggedIn) {
        // Sanal kullanıcı numarasına göre: aynı VU hep aynı kullanıcı (kullanıcıdan çok VU varsa paylaşılır)
        const email = users[(exec.vu.idInTest - 1) % users.length]
        loggedIn = login(email)
        // Yanlış şifreyle denemeyi sürdürmek yalnızca Fortify'ın giriş sınırına takılır
        if (!loggedIn) exec.test.abort(`${email} ile giriş yapılamadı: şifreyi -e PASSWORD=... ile verin`)
    }

    group('ana sayfa', () => {
        page('/', '/')
        api('GET', '/notifications', null, '/notifications')
    })
    think()

    if (Math.random() < 0.4) {
        group('abonelikler', () => page('/feed/subscriptions', '/feed/subscriptions'))
        think()
    }

    if (Math.random() < 0.2) {
        group('geçmiş', () => page('/feed/history', '/feed/history'))
        think()
    }

    if (videos.length) {
        const video = pick(videos)
        watch(video, {loggedIn: true})

        if (WRITES && Math.random() < 0.2) {
            api('POST', `/votes/${video.id}/up`, null, 'POST /votes/:id/up')
        }
    }
    think(2, 5)
}
