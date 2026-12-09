import {test} from 'node:test'
import assert from 'node:assert/strict'
import {spawnSync} from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import {probe, run} from '../src/ffmpeg.js'
import {STATUS} from '../src/status.js'
import {createHarness, skipWithoutRedis, waitFor} from './helpers.js'

const hasFfmpeg = spawnSync('ffmpeg', ['-version']).status === 0
const skip = skipWithoutRedis || (!hasFfmpeg && 'FFmpeg bulunamadı')

/**
 * Gerçek FFmpeg + gerçek Redis ile uçtan uca test. İkisi de yoksa atlanır;
 * Docker'da çalıştırmak için README'deki komuta bakın.
 */
test('gerçek FFmpeg ile 720p videodan HLS ve küçük resim üretilir', {skip}, async () => {
    const h = await createHarness({runCommand: run})

    try {
        // 4 saniyelik, sesli, 1280x720 deneme videosu
        const generated = spawnSync('ffmpeg', [
            '-hide_banner', '-loglevel', 'error', '-y',
            '-f', 'lavfi', '-i', 'testsrc2=size=1280x720:rate=30:duration=4',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=4',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
            path.join(h.config.inputRoot, 'sample.mp4'),
        ])
        assert.equal(generated.status, 0, generated.stderr?.toString())

        const {jobId} = await h.enqueue({input: 'sample.mp4', output_dir: 'videos/e2e/hls'})
        const worker = h.makeWorker({config: {...h.config, segmentSeconds: 2}})
        await worker.start()
        await waitFor(async () => [STATUS.COMPLETED, STATUS.FAILED].includes((await h.statuses.get(jobId))?.status), 60_000)
        await worker.stop()

        const finished = await h.statuses.get(jobId)
        assert.equal(finished.status, STATUS.COMPLETED, finished.error)
        assert.deepEqual(finished.result.renditions.map(r => r.name), ['720p', '480p', '360p'])
        assert.equal(finished.result.duration, 4)

        const outputDir = path.join(h.config.outputRoot, 'videos', 'e2e', 'hls')
        const master = fs.readFileSync(path.join(outputDir, 'master.m3u8'), 'utf8')
        assert.equal((master.match(/#EXT-X-STREAM-INF/g) ?? []).length, 3)
        assert.match(master, /RESOLUTION=1280x720/)
        assert.match(master, /RESOLUTION=640x360/)
        assert.ok(fs.statSync(path.join(outputDir, 'thumbnail.jpg')).size > 1000)

        // 360p basamağı gerçekten 360 piksel yüksekliğinde ve 2 sn'lik parçalara bölünmüş
        const segments = fs.readdirSync(path.join(outputDir, '360p')).filter(name => name.endsWith('.ts'))
        assert.ok(segments.length >= 2)
        const rendition = await probe('ffprobe', path.join(outputDir, '360p', 'index.m3u8'), undefined, {source: false})
        assert.equal(rendition.height, 360)
        // Kalitelerde yalnızca görüntü var; ses bütün kalitelerin paylaştığı ayrı listede
        assert.equal(rendition.hasAudio, false)
        assert.match(master, /URI="audio\/index\.m3u8"/)
        const audio = spawnSync('ffprobe', ['-v', 'error', '-show_entries', 'stream=codec_name', '-of', 'csv=p=0', path.join(outputDir, 'audio', 'index.m3u8')])
        assert.match(audio.stdout.toString(), /aac/)

        // Kaliteler ayrı FFmpeg süreçlerinde üretildi; oynatıcı kalite değiştirirken takılmasın diye
        // segment sınırları (sayıları ve süreleri) bütün kalitelerde aynı olmalı
        const durations = name => fs.readFileSync(path.join(outputDir, name, 'index.m3u8'), 'utf8').match(/#EXTINF:[\d.]+/g)
        assert.ok(durations('720p').length >= 2)
        assert.deepEqual(durations('480p'), durations('720p'))
        assert.deepEqual(durations('360p'), durations('720p'))

        assert.equal(h.events.at(-1).event, 'job.completed')
        assert.equal(await h.pendingCount(), 0)
    } finally {
        await h.cleanup()
    }
})

/** Oynatma listesindeki bir akışın paket zamanları (sn), sıralı */
function packetTimes(playlist, stream) {
    const result = spawnSync('ffprobe', ['-v', 'error', '-select_streams', stream, '-show_entries', 'packet=pts_time', '-of', 'csv=p=0', playlist])
    // Satırlar "1.400000" ya da "1.400000," biçiminde olabilir; HLS okuyucusu boş satırlar da ekler
    return result.stdout.toString().split(/\r?\n/)
        .map(line => Number.parseFloat(line))
        .filter(Number.isFinite)
        .sort((a, b) => a - b)
}

const largestGap = times => Math.max(...times.slice(1).map((time, index) => time - times[index]))

test('gerçek FFmpeg ile parçalara bölünen video kesintisiz ve kare kaybı olmadan birleşir', {skip}, async () => {
    const h = await createHarness({runCommand: run, concurrency: 3})

    try {
        // 7 saniyelik, sesli, 30 fps deneme videosu → 2 sn'lik parçalar: 0-2, 2-4, 4-7 (son parça kalanı alır)
        const generated = spawnSync('ffmpeg', [
            '-hide_banner', '-loglevel', 'error', '-y',
            '-f', 'lavfi', '-i', 'testsrc2=size=1280x720:rate=30:duration=7',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=7',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
            path.join(h.config.inputRoot, 'long.mp4'),
        ])
        assert.equal(generated.status, 0, generated.stderr?.toString())

        const {jobId} = await h.enqueue({input: 'long.mp4', output_dir: 'videos/chunks/hls'})
        const worker = h.makeWorker({config: {...h.config, segmentSeconds: 2, chunkSeconds: 2}})
        await worker.start()
        await waitFor(async () => [STATUS.COMPLETED, STATUS.FAILED].includes((await h.statuses.get(jobId))?.status), 120_000)
        await worker.stop()

        const finished = await h.statuses.get(jobId)
        assert.equal(finished.status, STATUS.COMPLETED, finished.error)
        assert.equal(await h.redis.sCard(h.statuses.key(jobId, 'done')), 10, '3 kalite × 3 parça ve ses')

        const outputDir = path.join(h.config.outputRoot, 'videos', 'chunks', 'hls')

        for (const name of ['720p', '480p', '360p']) {
            const playlist = path.join(outputDir, name, 'index.m3u8')
            const text = fs.readFileSync(playlist, 'utf8')

            // Parçaların segmentleri sırayla ve benzersiz adlarla: 1 + 1 + (1 + 1), son segment 1 sn
            assert.deepEqual(text.match(/^segment_\d+\.ts$/gm), ['00000', '00001', '00002', '00003'].map(n => `segment_${n}.ts`), name)
            const total = (text.match(/#EXTINF:([\d.]+)/g) ?? []).reduce((sum, line) => sum + Number(line.slice(8)), 0)
            assert.ok(Math.abs(total - 7) < 0.1, `${name} toplam süre ${total}`)

            // Parça sınırlarında eksik ya da tekrarlanan kare yok: 7 sn × 30 fps
            const frames = spawnSync('ffprobe', ['-v', 'error', '-count_frames', '-select_streams', 'v:0', '-show_entries', 'stream=nb_read_frames', '-of', 'csv=p=0', playlist])
            // (HLS okuyucusu akışı program altında bir kez daha listeler; ilk değer yeterli)
            assert.equal(Number(frames.stdout.toString().trim().split(/\s+/)[0]), 210, `${name} kare sayısı`)

            // Zaman çizelgesi kesintisiz: bir kareden (1/30 sn) uzun boşluk yok
            assert.ok(largestGap(packetTimes(playlist, 'v:0')) < 0.05, `${name} görüntü boşluğu ${largestGap(packetTimes(playlist, 'v:0'))}`)

            // Baştan sona hatasız çözülür
            const decoded = spawnSync('ffmpeg', ['-v', 'error', '-i', playlist, '-f', 'null', '-'])
            assert.equal(decoded.status, 0)
            assert.equal(decoded.stderr.toString().trim(), '', `${name} çözme hatası`)
        }

        // Ses tek parça kodlandığı için kesintisiz: yalnızca en baştaki kodlayıcı ısınması (~23 ms) sessiz
        const audioPlaylist = path.join(outputDir, 'audio', 'index.m3u8')
        const silence = spawnSync('ffmpeg', ['-v', 'info', '-i', audioPlaylist, '-af', 'silencedetect=noise=-40dB:d=0.005', '-f', 'null', '-'])
        const gaps = [...silence.stderr.toString().matchAll(/silence_start: ([\d.]+)[\s\S]*?silence_duration: ([\d.e-]+)/g)]
            .map(([, start, duration]) => ({start: Number(start), duration: Number(duration)}))
            .filter(gap => gap.start > 0.05 && gap.start < 6.95)
        assert.deepEqual(gaps, [], 'videonun içinde ses kesintisi olmamalı')

        // Ses ve görüntü aynı anda başlar (aynı zaman tabanı; bir ses çerçevesinden az fark)
        const firstVideo = packetTimes(path.join(outputDir, '360p', 'index.m3u8'), 'v:0')[0]
        const firstAudio = packetTimes(audioPlaylist, 'a:0')[0]
        assert.ok(Math.abs(firstVideo - firstAudio) < 0.05, `ses ${firstAudio}, görüntü ${firstVideo}`)

        // Ana liste (görüntü + ayrı ses) bir bütün olarak hatasız çözülür
        const master = spawnSync('ffmpeg', ['-v', 'error', '-i', path.join(outputDir, 'master.m3u8'), '-map', '0:v:0', '-map', '0:a:0', '-f', 'null', '-'])
        assert.equal(master.status, 0, master.stderr.toString())

        assert.equal(h.events.at(-1).event, 'job.completed')
        assert.equal(await h.pendingCount(), 0)
    } finally {
        await h.cleanup()
    }
})
