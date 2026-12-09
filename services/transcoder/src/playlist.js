import {AUDIO_BITRATE, outputSize} from './ladder.js'

const AUDIO_GROUP = 'audio'

/**
 * Ana oynatma listesi (master.m3u8): oynatıcıya hangi kalitelerin olduğunu ve her birinin
 * oynatma listesinin yerini söyler. Kaliteler ayrı işlerde üretildiği için bu liste FFmpeg'e
 * değil servise aittir ve her kalite bittiğinde o ana kadar bitenlerle yeniden yazılır.
 *
 * Kalitelerin listelerinde yalnızca görüntü vardır; ses ayrı bir listededir (audio/index.m3u8) ve
 * ses grubuyla (EXT-X-MEDIA) bütün kalitelere bağlanır. Oynatıcı kalite değiştirirken ses kesilmez.
 *
 * @param renditions  hazır olan kaliteler (ladder.js'deki biçimde)
 * @param source      kaynak bilgisi: {width, height, hasAudio}
 */
export function buildMasterPlaylist(renditions, source) {
    const audio = source.hasAudio ? AUDIO_BITRATE : 0
    const lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-INDEPENDENT-SEGMENTS']

    if (source.hasAudio) {
        lines.push(`#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="${AUDIO_GROUP}",NAME="Ses",DEFAULT=YES,AUTOSELECT=YES,URI="audio/index.m3u8"`)
    }

    for (const rendition of [...renditions].sort((a, b) => b.height - a.height)) {
        const {width, height} = outputSize(source, rendition.height)
        const group = source.hasAudio ? `,AUDIO="${AUDIO_GROUP}"` : ''

        lines.push(
            // BANDWIDTH tepe değer (maxrate), AVERAGE-BANDWIDTH ortalama; ikisi de bit/sn ve sesi de kapsar
            `#EXT-X-STREAM-INF:BANDWIDTH=${(rendition.maxrate + audio) * 1000},AVERAGE-BANDWIDTH=${(rendition.videoBitrate + audio) * 1000},RESOLUTION=${width}x${height}${group}`,
            `${rendition.name}/index.m3u8`,
        )
    }

    return `${lines.join('\n')}\n`
}

/**
 * Bir kalitenin oynatma listesi (index.m3u8). Kalitenin parçaları ayrı işlerde üretilir; her
 * parçanın segmentleri sırayla uç uca eklenir.
 *
 * @param segments  [{duration, uri}] bütün parçaların segmentleri, sırayla
 */
export function buildMediaPlaylist(segments) {
    // Her segmentin süresi (yuvarlanınca) hedef süreyi aşmamalı
    const target = Math.max(1, ...segments.map(segment => Math.ceil(segment.duration)))
    const lines = [
        '#EXTM3U',
        '#EXT-X-VERSION:3',
        `#EXT-X-TARGETDURATION:${target}`,
        '#EXT-X-MEDIA-SEQUENCE:0',
        '#EXT-X-PLAYLIST-TYPE:VOD',
        '#EXT-X-INDEPENDENT-SEGMENTS',
    ]

    for (const {duration, uri} of segments) {
        lines.push(`#EXTINF:${duration.toFixed(6)},`, uri)
    }

    lines.push('#EXT-X-ENDLIST')

    return `${lines.join('\n')}\n`
}

/** FFmpeg'in bir parça için yazdığı oynatma listesinden segmentler: [{duration, uri}] */
export function parseMediaPlaylist(text) {
    const segments = []
    let duration = null

    for (const line of text.split(/\r?\n/).map(value => value.trim())) {
        const extinf = line.match(/^#EXTINF:([\d.]+)/)

        if (extinf) {
            duration = Number(extinf[1])
        } else if (line && !line.startsWith('#') && duration !== null) {
            segments.push({duration, uri: line})
            duration = null
        }
    }

    return segments
}
