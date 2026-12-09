// Başka sitelere yerleştirilen oynatıcı (resources/views/embed.blade.php):
// Inertia, canlı güncellemeler ve service worker olmadan; yalnızca Plyr + HLS
import Plyr from "plyr";
import Hls from "hls.js";
import "plyr/dist/plyr.css";
import "../css/player.css";
import "../css/embed.css";
import { plyrBaseOptions } from "./Composables/plyrOptions.js";

const root = document.getElementById('embed')

if (root) {
    const video = root.querySelector('video')
    const watchLink = root.querySelector('[data-watch-link]')
    const { src, watchUrl } = root.dataset
    const start = Number(root.dataset.start) || 0
    const autoplay = root.dataset.autoplay === '1'

    const options = {
        ...plyrBaseOptions,
        autoplay,
        // Tarayıcılar sesli otomatik oynatmaya izin vermez
        muted: autoplay,
    }

    // Başlığa tıklanınca video sitede o anki saniyeden açılır, buradaki durur
    const setup = player => {
        watchLink.addEventListener('click', () => {
            const url = new URL(watchUrl)
            const seconds = Math.floor(player.currentTime)

            if (seconds > 0) {
                url.searchParams.set('t', seconds)
            }

            watchLink.href = url.toString()
            player.pause()
        })
    }

    if (!Hls.isSupported()) {
        // Safari HLS'i kendisi oynatır
        video.src = src

        if (start) {
            video.addEventListener('loadedmetadata', () => video.currentTime = start, { once: true })
        }

        setup(new Plyr(video, options))
    } else {
        const hls = new Hls({ startPosition: start || -1 })
        hls.loadSource(src)
        hls.attachMedia(video)

        hls.on(Hls.Events.MANIFEST_PARSED, () => {
            const heights = [...new Set(hls.levels.map(level => level.height))].sort((a, b) => b - a)

            setup(new Plyr(video, {
                ...options,
                quality: {
                    default: 0,
                    options: [0, ...heights],
                    forced: true,
                    onChange: height => {
                        hls.currentLevel = height === 0
                            ? -1
                            : hls.levels.findIndex(level => level.height === height)
                    },
                },
            }))
        })
    }
}
