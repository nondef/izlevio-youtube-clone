import {test} from 'node:test'
import assert from 'node:assert/strict'
import path from 'node:path'
import {loadConfig} from '../src/config.js'
import {AUDIO_UNIT, chunkLength, planChunks, renditionState, totalUnits, unitId} from '../src/chunks.js'
import {buildAudioArgs, buildChunkArgs, buildThumbnailArgs, FILE_PROTOCOLS, HTTP_PROTOCOLS, probe, PROBE_TIMEOUT_MS, SOURCE_FORMATS} from '../src/ffmpeg.js'
import {checkLimits, jobLimits} from '../src/worker.js'
import {outputSize, RENDITIONS, scaleFilter, selectRenditions} from '../src/ladder.js'
import {buildMasterPlaylist, buildMediaPlaylist, parseMediaPlaylist} from '../src/playlist.js'
import {PathError, resolveInside} from '../src/paths.js'
import {normalizeKey} from '../src/storage.js'
import {EventPublisher} from '../src/events.js'
import {Worker} from '../src/worker.js'

const secret = 'x'.repeat(32)

test('kalite basamakları kaynaktan büyük olamaz', () => {
    assert.deepEqual(selectRenditions({width: 1920, height: 1080}).map(r => r.name), ['1080p', '720p', '480p', '360p'])
    assert.deepEqual(selectRenditions({width: 1280, height: 720}).map(r => r.name), ['720p', '480p', '360p'])
    // Dikey 1080x1920 video kısa kenara göre 1080p sayılır
    assert.deepEqual(selectRenditions({width: 1080, height: 1920}).map(r => r.name), ['1080p', '720p', '480p', '360p'])
    // En küçük basamaktan küçük kaynak kendi boyutunda (çift sayıya yuvarlanarak) tek kalite
    assert.deepEqual(selectRenditions({width: 427, height: 241}).map(r => [r.name, r.height]), [['240p', 240]])
})

test('ölçekleme yataylarda yüksekliği, dikeylerde genişliği hedefler', () => {
    assert.equal(scaleFilter({width: 1920, height: 1080}, 720), 'scale=-2:720')
    assert.equal(scaleFilter({width: 1080, height: 1920}, 720), 'scale=720:-2')
})

test('yollar kök klasörün dışına çıkamaz', () => {
    const root = path.resolve('/data/input')

    assert.equal(resolveInside(root, 'raw/a.mp4'), path.join(root, 'raw', 'a.mp4'))
    for (const bad of ['../secret', 'raw/../../secret', '/etc/passwd', 'C:\\Windows\\win.ini', '', '.', 'a\0b']) {
        assert.throws(() => resolveInside(root, bad), PathError, bad)
    }
})

const rendition = name => RENDITIONS.find(r => r.name === name)

const firstChunk = {index: 0, start: 0, duration: 60, startNumber: 0}

test('parça komutu parçanın tek kalitesini ölçekler, kodlar ve kendi klasörüne HLS olarak yazar', () => {
    const args = buildChunkArgs({
        input: 'in.mp4', outputDir: 'out', source: {width: 1280, height: 720},
        rendition: rendition('480p'), chunk: {index: 2, start: 120, duration: 60, startNumber: 20},
        encoder: 'cpu', segmentSeconds: 6,
    })
    const value = flag => args[args.indexOf(flag) + 1]

    // Girdiden yalnızca parça okunur (girdi seçenekleri -i'den önce)
    assert.deepEqual(args.slice(args.indexOf('-ss'), args.indexOf('-i') + 2), ['-ss', '120', '-t', '60', '-i', 'in.mp4'])
    assert.equal(value('-vf'), 'scale=-2:480')
    assert.equal(value('-c:v'), 'libx264')
    assert.equal(value('-b:v'), '1400k')
    assert.equal(value('-maxrate'), '1498k')
    // Yalnızca görüntü; ses ayrı birimde tek parça kodlanır
    assert.deepEqual(args.filter((arg, i) => args[i - 1] === '-map'), ['0:v:0'])
    assert.ok(!args.includes('-c:a'))
    // Ayrı üretilen kalitelerin ve parçaların segment sınırları aynı yere düşsün diye anahtar kareler zamana göre
    assert.equal(value('-force_key_frames'), 'expr:gte(t,n_forced*6)')
    // Parçanın zaman damgaları ve segment numaraları videodaki yerinden başlar
    assert.equal(value('-output_ts_offset'), '120')
    assert.equal(value('-start_number'), '20')
    assert.equal(value('-hls_segment_filename'), 'out/segment_%05d.ts')
    assert.equal(args.at(-1), 'out/index.m3u8')
    assert.ok(!args.includes('-reconnect'), 'yerel dosyada yeniden bağlanma seçeneği olmaz')
})

test('ilk parça baştan, son parça sona kadar okunur; adresten okurken yeniden bağlanılır', () => {
    const build = (chunk, input = 'in.mp4') => buildChunkArgs({
        input, outputDir: 'out', source: {width: 1280, height: 720},
        rendition: rendition('360p'), chunk, encoder: 'cpu', segmentSeconds: 6,
    })

    assert.ok(!build(firstChunk).includes('-ss'))
    assert.ok(!build({index: 3, start: 180, duration: null, startNumber: 30}).includes('-t'))

    // Parçalara bölünen videoda B-kare yok (parça sınırında çözme zamanı geriye gitmesin); tek parçada var
    assert.equal(build({...firstChunk, total: 4})[build({...firstChunk, total: 4}).indexOf('-bf') + 1], '0')
    assert.ok(!build({...firstChunk, total: 1}).includes('-bf'))

    const remote = build(firstChunk, 'https://storage/uploads/a.mp4?X-Amz-Signature=abc')
    assert.equal(remote[remote.indexOf('-reconnect') + 1], '1')
    assert.ok(remote.indexOf('-reconnect') < remote.indexOf('-i'))
})

test('video segment süresinin katı olan parçalara bölünür; kalan kısım son parçaya eklenir', () => {
    const options = {chunkSeconds: 60, segmentSeconds: 6}

    assert.deepEqual(planChunks(150, options), [
        {index: 0, start: 0, duration: 60, startNumber: 0, total: 2},
        {index: 1, start: 60, duration: null, startNumber: 10, total: 2},
    ])
    // Parça boyundan kısa video tek parça
    assert.deepEqual(planChunks(20, options), [{index: 0, start: 0, duration: null, startNumber: 0, total: 1}])
    assert.equal(planChunks(3600, options).length, 60)
    assert.equal(chunkLength({start: 60, duration: null}, 150), 90)
    assert.equal(chunkLength({start: 0, duration: 60}, 150), 60)
})

test('kalite, bütün parçaları bitince hazır; bir parçası başarısız olunca üretilemez sayılır', () => {
    const plan = {
        renditions: [rendition('720p'), rendition('360p')],
        chunks: planChunks(130, {chunkSeconds: 60, segmentSeconds: 6}),
        source: {duration: 130, hasAudio: true},
    }
    const state = (done, failed) => {
        const {complete, failed: failedRenditions} = renditionState(plan, done, failed)
        return {complete, failed: failedRenditions}
    }

    assert.deepEqual(state(['360p:0'], []), {complete: [], failed: []})
    assert.deepEqual(state(['360p:0', '360p:1', '720p:0'], []), {complete: ['360p'], failed: []})
    assert.deepEqual(state(['360p:0', '360p:1', '720p:0'], ['720p:1']), {complete: ['360p'], failed: ['720p']})
    assert.equal(unitId(rendition('720p'), {index: 4}), '720p:4')

    // Sesli videoda ses de bir birimdir; hazır olmadan kalite oynatılamaz
    assert.equal(totalUnits(plan), 5)
    assert.equal(renditionState(plan, ['360p:0', '360p:1'], []).audioReady, false)
    assert.equal(renditionState(plan, ['360p:0', '360p:1', AUDIO_UNIT], []).audioReady, true)
    assert.equal(renditionState(plan, [], [AUDIO_UNIT]).audioFailed, true)

    const silent = {...plan, source: {duration: 130, hasAudio: false}}
    assert.equal(totalUnits(silent), 4)
    assert.equal(renditionState(silent, [], []).audioReady, true)
})

test('ses tek parça halinde, ayrı bir HLS listesi olarak kodlanır', () => {
    const args = buildAudioArgs({input: 'in.mp4', outputDir: 'out', segmentSeconds: 6})
    const value = flag => args[args.indexOf(flag) + 1]

    assert.ok(args.includes('-vn'))
    assert.equal(value('-map'), '0:a:0')
    assert.equal(value('-c:a'), 'aac')
    assert.equal(value('-b:a'), '128k')
    assert.ok(!args.includes('-ss') && !args.includes('-t'), 'ses parçalara bölünmez')
    assert.equal(value('-hls_segment_filename'), 'out/segment_%05d.ts')
    assert.equal(args.at(-1), 'out/index.m3u8')
})

test('kalitenin oynatma listesi parçaların segmentlerinden birleştirilir', () => {
    const chunkPlaylist = '#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:6\n#EXTINF:6.000000,\nsegment_00010.ts\n#EXTINF:4.533333,\r\nsegment_00011.ts\n#EXT-X-ENDLIST\n'
    const segments = parseMediaPlaylist(chunkPlaylist)
    assert.deepEqual(segments, [{duration: 6, uri: 'segment_00010.ts'}, {duration: 4.533333, uri: 'segment_00011.ts'}])

    const playlist = buildMediaPlaylist([{duration: 6, uri: 'segment_00000.ts'}, {duration: 6.006, uri: 'segment_00001.ts'}, ...segments])
    assert.equal(playlist, [
        '#EXTM3U',
        '#EXT-X-VERSION:3',
        '#EXT-X-TARGETDURATION:7',
        '#EXT-X-MEDIA-SEQUENCE:0',
        '#EXT-X-PLAYLIST-TYPE:VOD',
        '#EXT-X-INDEPENDENT-SEGMENTS',
        '#EXTINF:6.000000,', 'segment_00000.ts',
        '#EXTINF:6.006000,', 'segment_00001.ts',
        '#EXTINF:6.000000,', 'segment_00010.ts',
        '#EXTINF:4.533333,', 'segment_00011.ts',
        '#EXT-X-ENDLIST',
        '',
    ].join('\n'))
})

test('NVENC seçilince ekran kartı kodlayıcısı kullanılır; dikey video genişliğe göre ölçeklenir', () => {
    const args = buildChunkArgs({
        input: 'in.mp4', outputDir: 'out', source: {width: 1080, height: 1920},
        rendition: rendition('720p'), chunk: firstChunk, encoder: 'nvenc', segmentSeconds: 6,
    })

    assert.equal(args[args.indexOf('-c:v') + 1], 'h264_nvenc')
    assert.ok(!args.includes('-sc_threshold'))
    assert.equal(args[args.indexOf('-vf') + 1], 'scale=720:-2')
})

test('çıktı boyutu FFmpeg ile aynı hesaplanır (oran korunur, çift sayıya yuvarlanır)', () => {
    assert.deepEqual(outputSize({width: 1280, height: 720}, 360), {width: 640, height: 360})
    assert.deepEqual(outputSize({width: 1920, height: 1080}, 480), {width: 854, height: 480})
    assert.deepEqual(outputSize({width: 1080, height: 1920}, 720), {width: 720, height: 1280})
    // 4:3 ve garip oranlar
    assert.deepEqual(outputSize({width: 1440, height: 1080}, 720), {width: 960, height: 720})
    assert.deepEqual(outputSize({width: 1000, height: 562}, 360), {width: 640, height: 360})
})

test('ana oynatma listesi verilen kaliteleri büyükten küçüğe listeler ve ortak sesi bağlar', () => {
    const source = {width: 1280, height: 720, hasAudio: true}
    const master = buildMasterPlaylist([rendition('360p'), rendition('720p')], source)

    assert.equal(master, [
        '#EXTM3U',
        '#EXT-X-VERSION:3',
        '#EXT-X-INDEPENDENT-SEGMENTS',
        '#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="audio",NAME="Ses",DEFAULT=YES,AUTOSELECT=YES,URI="audio/index.m3u8"',
        '#EXT-X-STREAM-INF:BANDWIDTH=3124000,AVERAGE-BANDWIDTH=2928000,RESOLUTION=1280x720,AUDIO="audio"',
        '720p/index.m3u8',
        '#EXT-X-STREAM-INF:BANDWIDTH=984000,AVERAGE-BANDWIDTH=928000,RESOLUTION=640x360,AUDIO="audio"',
        '360p/index.m3u8',
        '',
    ].join('\n'))

    // Sessiz videoda ses grubu olmaz, bant genişliğine ses eklenmez
    const silent = buildMasterPlaylist([rendition('360p')], {...source, hasAudio: false})
    assert.match(silent, /BANDWIDTH=856000,AVERAGE-BANDWIDTH=800000,RESOLUTION=640x360\n/)
    assert.doesNotMatch(silent, /EXT-X-MEDIA|AUDIO=/)
})

test('küçük resim videonun ~%10 noktasından alınır', () => {
    const at = args => Number(args[args.indexOf('-ss') + 1])

    assert.equal(at(buildThumbnailArgs({input: 'a', output: 'b', duration: 100})), 10)
    assert.equal(at(buildThumbnailArgs({input: 'a', output: 'b', duration: 1000})), 30)
    assert.equal(at(buildThumbnailArgs({input: 'a', output: 'b', duration: 4})), 1)
    assert.equal(at(buildThumbnailArgs({input: 'a', output: 'b', duration: 1})), 0.5)
})

test('kaynak yalnızca MP4/MOV olarak açılır (".mp4" adlı HLS listesi ya da concat dosyası açılmaz)', async () => {
    const whitelisted = args => {
        const at = args.indexOf('-format_whitelist')
        return at !== -1 && args[at + 1] === SOURCE_FORMATS && at < args.indexOf('-i')
    }
    const source = {width: 1920, height: 1080, duration: 60}
    const chunk = {start: 0, duration: null, startNumber: 0, total: 1}

    assert.equal(SOURCE_FORMATS, 'mov')
    assert.ok(whitelisted(buildThumbnailArgs({input: 'a', output: 'b', duration: 10})))
    assert.ok(whitelisted(buildAudioArgs({input: 'a', outputDir: 'o', segmentSeconds: 4})))
    assert.ok(whitelisted(buildChunkArgs({input: 'a', outputDir: 'o', source, rendition: RENDITIONS[0], chunk, encoder: 'cpu', segmentSeconds: 4})))

    let probed
    const fake = async (command, args, options) => {
        probed = {args, options}
        return {stdout: JSON.stringify({streams: [{codec_type: 'video', width: 2, height: 2}], format: {duration: '1'}})}
    }
    await probe('ffprobe', 'in.mp4', fake)
    assert.ok(probed.args.includes('-format_whitelist'))
    assert.equal(probed.options.timeoutMs, PROBE_TIMEOUT_MS)

    // Kendi ürettiğimiz HLS çıktısı ölçülürken kısıt uygulanmaz
    await probe('ffprobe', 'index.m3u8', fake, {source: false})
    assert.ok(!probed.args.includes('-format_whitelist'))
    assert.ok(!probed.args.includes('-protocol_whitelist'))
})

test('kaynak yalnızca kendi protokolüyle açılır: yerel dosya "file", imzalı adres HTTP(S)', async () => {
    const protocols = args => {
        const at = args.indexOf('-protocol_whitelist')
        // ffprobe girdiyi "-i" olmadan, en sonda alır
        const input = args.includes('-i') ? args.indexOf('-i') : args.length - 1
        assert.ok(at !== -1 && at < input, 'her kaynak girdisinden önce')
        return args[at + 1]
    }
    const source = {width: 1920, height: 1080, duration: 60}
    const chunk = {start: 0, duration: null, startNumber: 0, total: 1}
    const signed = 'https://storage.example.test/uploads/a.mp4?X-Amz-Signature=x'

    for (const [input, expected] of [['/data/input/a.mp4', FILE_PROTOCOLS], ['C:\\data\\a.mp4', FILE_PROTOCOLS], [signed, HTTP_PROTOCOLS]]) {
        assert.equal(protocols(buildThumbnailArgs({input, output: 'b', duration: 10})), expected)
        assert.equal(protocols(buildAudioArgs({input, outputDir: 'o', segmentSeconds: 4})), expected)
        assert.equal(protocols(buildChunkArgs({input, outputDir: 'o', source, rendition: RENDITIONS[0], chunk, encoder: 'cpu', segmentSeconds: 4})), expected)
    }

    assert.equal(FILE_PROTOCOLS, 'file')
    assert.ok(!HTTP_PROTOCOLS.split(',').includes('file'), 'adresten okunan kaynak yerel dosya açamaz')

    let probed
    await probe('ffprobe', signed, async (command, args) => {
        probed = args
        return {stdout: JSON.stringify({streams: [{codec_type: 'video', width: 2, height: 2}], format: {duration: '1'}})}
    })
    assert.equal(protocols(probed), HTTP_PROTOCOLS)
})

test('Laravel\'in gönderdiği sınırlar: eksik ya da geçersiz alan sınır yok demektir', () => {
    assert.deepEqual(jobLimits({}), {maxDuration: null, maxSourceHeight: null, maxRendition: null})
    assert.deepEqual(jobLimits({max_duration: '900', max_source_height: '2160', max_rendition: '720'}), {maxDuration: 900, maxSourceHeight: 2160, maxRendition: 720})
    assert.deepEqual(jobLimits({max_duration: '0', max_source_height: 'abc', max_rendition: '-1'}), {maxDuration: null, maxSourceHeight: null, maxRendition: null})

    const source = {duration: 901, width: 3840, height: 2160}
    assert.throws(() => checkLimits(source, {maxDuration: 900}), /en fazla 15 dakika olabilir; bu video 15 dk 1 sn/)
    assert.throws(() => checkLimits(source, {maxSourceHeight: 1080}), /en fazla 1080p/)
    assert.doesNotThrow(() => checkLimits(source, {}))
    // Dikey video: kısa kenar
    assert.doesNotThrow(() => checkLimits({duration: 10, width: 1080, height: 1920}, {maxSourceHeight: 1080}))

    assert.deepEqual(selectRenditions({width: 1920, height: 1080}, {maxHeight: 720}).map(r => r.name), ['720p', '480p', '360p'])
    assert.deepEqual(selectRenditions({width: 1920, height: 1080}, {maxHeight: null}).map(r => r.name), ['1080p', '720p', '480p', '360p'])
})


test('yapılandırma eksik ya da zayıf anahtarlarla başlamaz', () => {
    assert.throws(() => loadConfig({}), /API_TOKEN tanımlı değil/)
    assert.throws(() => loadConfig({API_TOKEN: 'kisa'}), /en az 32/)
    assert.throws(() => loadConfig({API_TOKEN: secret, ENCODER: 'amd'}), /ENCODER/)
    assert.throws(() => loadConfig({API_TOKEN: secret, CHUNK_SECONDS: '50'}), /CHUNK_SECONDS/)

    const config = loadConfig({API_TOKEN: secret, CLAIM_IDLE_SECONDS: '30'})
    assert.equal(config.concurrency, 1)
    assert.equal(config.stream, 'transcode:jobs')
    assert.equal(config.tasksStream, 'transcode:tasks')
    assert.equal(config.chunkSeconds, 60)
    assert.equal(config.eventsStream, 'transcode:events')
    assert.equal(config.group, 'transcoders')
    assert.equal(config.maxAttempts, 3)
    assert.equal(config.claimIdleMs, 30_000)
})

test('depolama: fs varsayılan, s3 anahtar ister', () => {
    assert.equal(loadConfig({API_TOKEN: secret}).storage.driver, 'fs')
    assert.throws(() => loadConfig({API_TOKEN: secret, STORAGE_DRIVER: 'ftp'}), /STORAGE_DRIVER/)
    assert.throws(() => loadConfig({API_TOKEN: secret, STORAGE_DRIVER: 's3'}), /S3_ACCESS_KEY/)

    const {storage} = loadConfig({
        API_TOKEN: secret,
        STORAGE_DRIVER: 's3', S3_ENDPOINT: 'http://storage:8333', S3_ACCESS_KEY: 'k', S3_SECRET_KEY: 's',
    })
    assert.equal(storage.endpoint, 'http://storage:8333')
    assert.equal(storage.inputBucket, 'uploads')
    assert.equal(storage.outputBucket, 'videos')
    assert.equal(storage.pathStyle, true)
})

test('depolama: HLS herkese açık medya bucket\'ına yazılamaz', () => {
    const s3 = {API_TOKEN: secret, STORAGE_DRIVER: 's3', S3_ACCESS_KEY: 'k', S3_SECRET_KEY: 's'}

    assert.throws(() => loadConfig({...s3, S3_VIDEOS_BUCKET: 'media'}), /S3_VIDEOS_BUCKET/)
    assert.throws(() => loadConfig({...s3, S3_VIDEOS_BUCKET: 'ortak', S3_MEDIA_BUCKET: 'ortak'}), /S3_VIDEOS_BUCKET/)
    assert.equal(loadConfig({...s3, S3_VIDEOS_BUCKET: 'hls'}).storage.outputBucket, 'hls')
})

test('nesne anahtarları göreli olmalı ve üst klasöre çıkamaz', () => {
    assert.equal(normalizeKey('raw-video-files/a.mp4'), 'raw-video-files/a.mp4')
    assert.equal(normalizeKey('media/./x/hls'), 'media/x/hls')
    for (const bad of ['../secret', 'a/../../b', '/etc/passwd', '', 'C:\\Windows']) {
        assert.throws(() => normalizeKey(bad), PathError, bad)
    }
})

test('olaylar Laravel için olay kuyruğuna yazılır; Redis geçici olarak yazılamazsa tekrar denenir', async () => {
    const written = []
    let failures = 2
    const client = {
        async xAdd(stream, id, fields, options) {
            if (failures-- > 0) throw new Error('Connection refused')
            written.push({stream, id, fields, options})
        },
    }

    const publisher = new EventPublisher(client, {stream: 'transcode:events', maxLength: 1000, baseDelayMs: 1})
    const ok = await publisher.publish('job.completed', {job_id: 'j1', external_id: 'v1', status: 'completed', result: {playlist: 'a/master.m3u8'}}, {retries: 3})

    assert.ok(ok)
    assert.equal(written.length, 1)
    assert.equal(written[0].stream, 'transcode:events')
    assert.equal(written[0].fields.event, 'job.completed')
    assert.equal(written[0].fields.job_id, 'j1')
    assert.equal(written[0].fields.external_id, 'v1')
    assert.equal(JSON.parse(written[0].fields.payload).result.playlist, 'a/master.m3u8')
    assert.deepEqual(written[0].options.TRIM, {strategy: 'MAXLEN', strategyModifier: '~', threshold: 1000})

    // İlerleme olayları tekrar denenmez
    failures = 1
    assert.equal(await publisher.publish('job.progress', {job_id: 'j1', external_id: 'v1'}), false)
})

test('kapanış, yeni iş okunmayı beklerken başlarsa gelen mesaj işlenmez', async () => {
    let deliver
    const queue = {
        ensureGroup: async () => {},
        readOwnPending: async () => [],
        claimStale: async () => null,
        // Okuma BLOCK ile bekliyor; mesaj kapanış başladıktan sonra gelir
        readNew: () => new Promise(resolve => { deliver = resolve }),
    }
    const worker = new Worker({
        queue,
        statuses: {},
        storage: {},
        config: {concurrency: 1, consumerName: 'test', claimIdleMs: 60_000},
        logger: {info() {}, warn() {}, error() {}},
        createReader: async () => ({quit: async () => {}}),
    })
    const handled = []
    worker.handle = async message => { handled.push(message) }

    await worker.start()
    await new Promise(resolve => setImmediate(resolve))

    const stopped = worker.stop()
    deliver([{id: '1-0', stream: 'transcode:tasks', fields: {}}])
    await stopped

    assert.deepEqual(handled, [])
})
