// Misafir ziyaretçi: ana sayfa, kanal, arama, video izleme. Sitenin en yoğun trafiği budur.
//
//   npm run k6 -- guest.js                       (smoke)
//   npm run k6 -- guest.js -e PROFILE=load -e VUS=100
import {group} from 'k6'
import {api, channels, page, pick, stages, terms, think, thresholds, videos, watch} from './lib.js'

export const options = {
    stages: stages(50),
    thresholds,
}

export default function () {
    group('ana sayfa', () => page('/', '/'))
    think()

    if (Math.random() < 0.3 && channels.length) {
        group('kanal', () => page(`/@${pick(channels)}`, '/@:channel'))
        think()
    }

    if (Math.random() < 0.3) {
        const q = pick(terms)
        group('arama', () => {
            api('GET', `/search?q=${encodeURIComponent(q)}`, null, '/search')
            page(`/results?q=${encodeURIComponent(q)}`, '/results')
        })
        think()
    }

    if (videos.length) watch(pick(videos))
    think(2, 5)
}
