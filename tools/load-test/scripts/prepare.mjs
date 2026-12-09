// Yük testi için hazırlık (bir kez çalıştırmak yeter):
//  1. fixtures/ klasörüne farklı uzunlukta deneme videoları üretir (dönüştürücü imajındaki FFmpeg ile)
//  2. Kanalı olan demo kullanıcıları siteden alıp users.json'a yazar
//
// Gereken: Docker açık ve dönüştürücü imajı derlenmiş olmalı (./run.sh dev bir kez çalıştırıldıysa vardır).
//
//   npm run prepare-data

import {execFileSync} from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import {fileURLToPath} from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const fixtures = path.join(root, 'fixtures')
const artisan = path.resolve(root, '../../apps/web/artisan')

// Uzunluklar CHUNK_SECONDS=60 ile seçildi: 30 sn bölünmez, 3 ve 5 dk parçalara bölünür
const VIDEOS = [
    {name: 'kisa-30sn.mp4', seconds: 30},
    {name: 'orta-3dk.mp4', seconds: 180},
    {name: 'uzun-5dk.mp4', seconds: 300},
]

fs.mkdirSync(fixtures, {recursive: true})

for (const {name, seconds} of VIDEOS) {
    if (fs.existsSync(path.join(fixtures, name))) {
        console.log(`✓ ${name} zaten var`)
        continue
    }

    console.log(`… ${name} üretiliyor (${seconds} sn, 1080p, sesli)`)
    execFileSync('docker', [
        'run', '--rm', '-v', `${fixtures}:/out`, 'transcoder-transcoder',
        'ffmpeg', '-hide_banner', '-loglevel', 'error', '-y',
        '-f', 'lavfi', '-i', `testsrc2=size=1920x1080:rate=30:duration=${seconds}`,
        '-f', 'lavfi', '-i', `sine=frequency=440:duration=${seconds}`,
        '-c:v', 'libx264', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
        `/out/${name}`,
    ], {stdio: 'inherit', env: {...process.env, MSYS_NO_PATHCONV: '1'}})
}

// Kanalı olan, yasaklı olmayan demo kullanıcılar (DatabaseSeeder ile oluşturulanlar)
const query = `echo json_encode(App\\Models\\User::has('channel')->whereNull('banned_at')->with('channel:id,user_id')`
    + `->orderBy('id')->limit(10)->get()->map(fn ($user) => ['email' => $user->email, 'channelId' => $user->channel->id]));`
const output = execFileSync('php', [artisan, 'tinker', `--execute=${query}`], {encoding: 'utf8'})
const users = JSON.parse(output.trim().split(/\r?\n/).at(-1))

fs.writeFileSync(path.join(root, 'users.json'), `${JSON.stringify(users, null, 2)}\n`)
console.log(`✓ users.json: ${users.length} kullanıcı`)
