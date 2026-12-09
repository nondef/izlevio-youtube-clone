import {test} from 'node:test'
import assert from 'node:assert/strict'
import {spawnSync} from 'node:child_process'
import {randomUUID} from 'node:crypto'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import {GetObjectCommand, HeadObjectCommand, ListObjectsV2Command, PutObjectCommand} from '@aws-sdk/client-s3'
import {run as runCommand} from '../src/ffmpeg.js'
import {STATUS} from '../src/status.js'
import {S3Storage, SourceNotFoundError} from '../src/storage.js'
import {createHarness, fakeFfmpeg, skipWithoutRedis, waitFor} from './helpers.js'

/**
 * S3 uyumlu bir servis gerektiren testler TEST_S3_ENDPOINT tanımlıysa çalışır.
 * Ör: transcoder klasöründe "docker compose up -d storage" ve
 *     TEST_S3_ENDPOINT=http://127.0.0.1:8333 TEST_S3_ACCESS_KEY=... TEST_S3_SECRET_KEY=... npm test
 */
const endpoint = process.env.TEST_S3_ENDPOINT
const skip = !endpoint && 'TEST_S3_ENDPOINT tanımlı değil'
const hasFfmpeg = spawnSync('ffmpeg', ['-version']).status === 0

// Her test çalıştırması kendi bucket'larını kullanır (servis ilk yazmada oluşturur)
const run = randomUUID().slice(0, 8)

function createStorage() {
    const workDir = fs.mkdtempSync(path.join(os.tmpdir(), 'transcoder-s3-'))
    return new S3Storage({
        endpoint,
        region: 'us-east-1',
        accessKey: process.env.TEST_S3_ACCESS_KEY,
        secretKey: process.env.TEST_S3_SECRET_KEY,
        pathStyle: true,
        inputBucket: `test-uploads-${run}`,
        outputBucket: `test-media-${run}`,
        workDir,
    })
}

const put = (storage, bucket, key, body) =>
    storage.client.send(new PutObjectCommand({Bucket: bucket, Key: key, Body: body}))

const read = async (storage, bucket, key) =>
    (await storage.client.send(new GetObjectCommand({Bucket: bucket, Key: key}))).Body.transformToString()

const keys = async (storage, prefix) =>
    ((await storage.client.send(new ListObjectsV2Command({Bucket: storage.outputBucket, Prefix: prefix}))).Contents ?? [])
        .map(object => object.Key).sort()

test('kaynak indirilmez, imzalı adresle okunur; parçaların segmentleri aynı klasörde birleşir', {skip}, async () => {
    const storage = createStorage()
    const job = {id: 'j1', input: 'raw-video-files/a.mp4', outputDir: 'media/v1/hls/j1'}

    await put(storage, storage.inputBucket, job.input, 'kaynak-icerik')

    // Aynı kalitenin iki parçası aynı anda hazırlanabilir; çalışma klasörleri ayrı olmalı
    const first = await storage.prepare(job, new AbortController().signal, '720p:0')
    const second = await storage.prepare(job, new AbortController().signal, '720p:1')
    assert.notEqual(first.scratchDir, second.scratchDir)

    // Girdi süreli, imzalı bir adres; anahtar olmadan okunabilir (FFmpeg gibi)
    assert.match(first.input, /^https?:\/\/.*X-Amz-Signature=/)
    assert.equal(await (await fetch(first.input)).text(), 'kaynak-icerik')

    fs.writeFileSync(path.join(first.outputDir, 'index.m3u8'), '#EXTM3U')
    fs.writeFileSync(path.join(first.outputDir, 'segment_00000.ts'), 'ts0')
    fs.writeFileSync(path.join(second.outputDir, 'index.m3u8'), '#EXTM3U')
    fs.writeFileSync(path.join(second.outputDir, 'segment_00010.ts'), 'ts10')
    await storage.publishSegments(job, first.outputDir, '720p')
    await storage.publishSegments(job, second.outputDir, '720p')
    await storage.writeFile(job, '720p/index.m3u8', '#EXTM3U\nsegment_00000.ts\nsegment_00010.ts\n')
    await storage.writeFile(job, 'thumbnail.jpg', Buffer.from('jpg'))
    await storage.cleanup(first)
    await storage.cleanup(second)

    assert.equal(storage.location(job), 'media/v1/hls/j1')
    // Parçaların kendi oynatma listeleri yüklenmez; kalitenin listesini servis birleştirip yazar
    assert.deepEqual(await keys(storage, 'media/v1/'), [
        'media/v1/hls/j1/720p/index.m3u8',
        'media/v1/hls/j1/720p/segment_00000.ts',
        'media/v1/hls/j1/720p/segment_00010.ts',
        'media/v1/hls/j1/thumbnail.jpg',
    ])

    // Oynatıcı doğru içerik türünü almalı; listeler güncellendiği için önbelleğe alınmamalı
    const head = await storage.client.send(new HeadObjectCommand({Bucket: storage.outputBucket, Key: 'media/v1/hls/j1/720p/index.m3u8'}))
    assert.equal(head.ContentType, 'application/vnd.apple.mpegurl')
    assert.equal(head.CacheControl, 'no-cache')

    assert.equal(fs.existsSync(first.scratchDir), false)
})

test('olmayan kaynak anlaşılır bir hatayla biter', {skip}, async () => {
    const storage = createStorage()
    // Bucket'ın var olduğundan emin ol
    await put(storage, storage.inputBucket, 'baska.mp4', 'x')

    await assert.rejects(
        storage.prepare({id: 'j2', input: 'yok.mp4', outputDir: 'media/v2/hls'}, new AbortController().signal, 'prepare'),
        SourceNotFoundError,
    )
})

test('kuyruktaki iş S3 üzerinden uçtan uca işlenir', {skip: skip || skipWithoutRedis}, async () => {
    const storage = createStorage()
    const h = await createHarness({runCommand: fakeFfmpeg()})

    try {
        await put(storage, storage.inputBucket, 'video.mp4', 'sahte')

        const worker = h.makeWorker({storage})
        await worker.start()
        await h.enqueue()

        await waitFor(() => h.events.some(e => e.event === 'job.completed'))
        await worker.stop()

        const completed = h.events.find(e => e.event === 'job.completed')
        assert.equal(completed.result.playlist, 'media/video-1/hls/master.m3u8')
        assert.equal(completed.result.thumbnail, 'media/video-1/hls/thumbnail.jpg')
        assert.deepEqual(completed.result.renditions.map(r => r.name), ['720p', '480p', '360p'])
        assert.match(await read(storage, storage.outputBucket, 'media/video-1/hls/master.m3u8'), /^#EXTM3U/)
        assert.deepEqual((await read(storage, storage.outputBucket, 'media/video-1/hls/360p/index.m3u8')).match(/^segment_\d+\.ts$/gm).length, 3)
    } finally {
        await h.cleanup()
    }
})

test('gerçek FFmpeg kaynağı imzalı adresten parça parça okur', {skip: skip || skipWithoutRedis || (!hasFfmpeg && 'FFmpeg bulunamadı')}, async () => {
    const storage = createStorage()
    const h = await createHarness({runCommand, concurrency: 3})

    try {
        const sample = path.join(h.config.inputRoot, 'sample.mp4')
        const generated = spawnSync('ffmpeg', [
            '-hide_banner', '-loglevel', 'error', '-y',
            '-f', 'lavfi', '-i', 'testsrc2=size=640x360:rate=30:duration=5',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=5',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', sample,
        ])
        assert.equal(generated.status, 0, generated.stderr?.toString())
        await put(storage, storage.inputBucket, 'raw/sample.mp4', fs.readFileSync(sample))

        const worker = h.makeWorker({storage, config: {...h.config, segmentSeconds: 2, chunkSeconds: 2}})
        await worker.start()
        const {jobId} = await h.enqueue({input: 'raw/sample.mp4', output_dir: 'media/s3/hls/is-1'})

        await waitFor(async () => [STATUS.COMPLETED, STATUS.FAILED].includes((await h.statuses.get(jobId))?.status), 120_000)
        await worker.stop()

        const job = await h.statuses.get(jobId)
        assert.equal(job.status, STATUS.COMPLETED, job.error)
        assert.deepEqual(job.result.renditions.map(r => r.name), ['360p'])

        // 2 parça (0-2, 2-5) → 1 + 2 segment; ses ayrı ve tek parça
        const files = await keys(storage, 'media/s3/hls/is-1/')
        assert.deepEqual(files.filter(key => key.includes('/360p/')), [
            'media/s3/hls/is-1/360p/index.m3u8',
            'media/s3/hls/is-1/360p/segment_00000.ts',
            'media/s3/hls/is-1/360p/segment_00001.ts',
            'media/s3/hls/is-1/360p/segment_00002.ts',
        ])
        assert.ok(files.includes('media/s3/hls/is-1/audio/index.m3u8'))
        assert.ok(files.includes('media/s3/hls/is-1/master.m3u8'))
        assert.ok(files.includes('media/s3/hls/is-1/thumbnail.jpg'))
    } finally {
        await h.cleanup()
    }
})
